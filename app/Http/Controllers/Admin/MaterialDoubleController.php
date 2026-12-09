<?php

namespace App\Http\Controllers\Admin;

use App\Exports\MaterialDoubleExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeleteMaterialDoubleRequest;
use App\Http\Requests\MaterialDoubleGroupRequest;
use App\Http\Requests\MaterialDoubleScanRequest;
use App\Models\Location;
use App\Models\MasterMaterial;
use App\Models\MaterialDoubleValidation;
use App\Models\Plant;
use App\Models\ScanResult;
use App\Models\StoCode;
use App\Services\ActiveStoService;
use App\Services\ActivityLogService;
use App\Services\MaterialDoubleQueryService;
use App\Services\MaterialWeightService;
use App\Services\OverviewService;
use App\Services\ScanService;
use App\Services\ShapeFormatter;
use App\Support\StoCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class MaterialDoubleController extends Controller
{
    /** Material Double is a Raw Material-only module. */
    private const CATEGORY = StoCategory::RAW_MATERIAL;

    public function __construct(
        private ScanService $scanService,
        private ActivityLogService $activityLog,
        private MaterialDoubleQueryService $materialDoubleQuery,
    ) {}

    public function index(Request $request): View
    {
        $filterLimit = max((int) config('sto.admin_filter_options_limit', 500), 1);

        return view('admin.material-double', [
            'routes' => [
                'datatable' => route('admin.api.material-double'),
                'detail' => route('admin.api.material-double.detail'),
                'locations' => route('admin.api.material-double.locations'),
                'validate' => route('admin.api.material-double.validate'),
                'scan' => route('admin.api.material-double.scan'),
                'deleteSelected' => route('admin.api.material-double.delete-selected'),
                'exportExcel' => route('admin.api.material-double.export.excel'),
                'scanResultsUrl' => route('admin.scan-results'),
            ],
            'plants' => Plant::active()->orderBy('name')->limit($filterLimit)->get(),
            'locations' => Location::active()->forCategory(self::CATEGORY)->with('plant:id,name')->orderBy('name')->get(['id', 'plant_id', 'name']),
            'materials' => MasterMaterial::active()->orderBy('material_code')->limit($filterLimit)->get(),
            'stoCodes' => StoCode::orderByDesc('is_active')->orderByDesc('created_at')->limit($filterLimit)->pluck('code'),
        ]);
    }

    public function datatable(Request $request): JsonResponse
    {
        $category = self::CATEGORY;
        $query = $this->duplicateGroupQuery(array_merge($request->all(), ['category' => $category]));

        $search = $request->input('search.value');
        if ($search) {
            $rawSearch = str_replace(['%', '_'], ['\\%', '\\_'], $search);
            $query->where(function ($searchQuery) use ($rawSearch) {
                $searchQuery->where('scan_results.barcode_material', 'like', "%{$rawSearch}%")
                    ->orWhere('scan_results.barcode_raw', 'like', "%{$rawSearch}%")
                    ->orWhere('scan_results.material_name', 'like', "%{$rawSearch}%")
                    ->orWhere('scan_results.material_code', 'like', "%{$rawSearch}%")
                    ->orWhere('scan_results.shape_name', 'like', "%{$rawSearch}%")
                    ->orWhere('scan_results.lot_number', 'like', "%{$rawSearch}%")
                    ->orWhere('scan_results.sto_code', 'like', "%{$rawSearch}%")
                    ->orWhere('scan_results.keterangan', 'like', "%{$rawSearch}%")
                    ->orWhere('plants.name', 'like', "%{$rawSearch}%")
                    ->orWhere('locations.name', 'like', "%{$rawSearch}%");
            });
        }

        $filteredRecords = DB::query()
            ->fromSub((clone $query), 'material_double_count')
            ->count();

        $maxLength = max((int) config('sto.datatable_max_length', 100), 1);
        $start = max((int) $request->input('start', 0), 0);
        $length = min(max((int) $request->input('length', 25), 1), $maxLength);

        $this->applyGroupOrdering($query, $request);

        $data = $query->skip($start)->take($length)->get();

        return response()->json([
            'draw' => (int) $request->input('draw'),
            'recordsTotal' => $filteredRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $data->map(function ($item, int $index) use ($filteredRecords, $start) {
                $size = MaterialWeightService::formatSize(
                    $item->shape_code,
                    $item->thickness !== null ? (int) $item->thickness : null,
                    $item->width !== null ? (int) $item->width : null,
                    $item->diameter !== null ? (int) $item->diameter : null,
                    $item->d_inner !== null ? (int) $item->d_inner : null,
                    $item->d_outer !== null ? (int) $item->d_outer : null,
                    $item->length !== null ? (int) $item->length : null,
                );

                return [
                    'no' => $filteredRecords - $start - $index,
                    'barcode_material' => $item->barcode_material,
                    'material_name' => $item->material_name,
                    'shape_name' => ShapeFormatter::name($item->shape_code, $item->shape_name),
                    'size' => $size,
                    'plant_id' => (int) $item->plant_id,
                    'plant' => $item->plant_name ?: '-',
                    'location_id' => (int) $item->location_id,
                    'location' => $item->location_name ?: '-',
                    'duplicate_count' => (int) $item->duplicate_count,
                    'total_kg' => round((float) $item->total_kg, 4),
                    'is_validated' => $item->validated_at !== null,
                    'validated_at' => $item->validated_at,
                    'validated_by_name' => $item->validated_by_name,
                ];
            })->values(),
        ]);
    }

    public function locations(Request $request): JsonResponse
    {
        $category = self::CATEGORY;
        $validated = $request->validate([
            'plant_id' => ['nullable', 'integer', 'exists:plants,id'],
        ]);

        $locations = Location::active()
            ->forCategory($category)
            ->with('plant:id,name')
            ->when(! empty($validated['plant_id']), fn (Builder $query) => $query->where('plant_id', $validated['plant_id']))
            ->orderBy('name')
            ->get(['id', 'plant_id', 'name'])
            ->map(fn (Location $location) => [
                'id' => $location->id,
                'plant_id' => $location->plant_id,
                'plant_name' => $location->plant?->name ?? '-',
                'name' => $location->name,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => $locations,
        ]);
    }

    public function showDuplicateDetail(MaterialDoubleGroupRequest $request): JsonResponse
    {
        $category = self::CATEGORY;
        $query = $this->detailQuery(array_merge($request->validated(), ['category' => $category]))
            ->with(['plant', 'location', 'user']);

        $search = $request->input('search.value');
        if ($search) {
            $rawSearch = str_replace(['%', '_'], ['\\%', '\\_'], $search);
            $query->where(function ($searchQuery) use ($rawSearch) {
                $searchQuery->where('barcode_material', 'like', "%{$rawSearch}%")
                    ->orWhere('barcode_raw', 'like', "%{$rawSearch}%")
                    ->orWhere('material_name', 'like', "%{$rawSearch}%")
                    ->orWhere('material_code', 'like', "%{$rawSearch}%")
                    ->orWhere('shape_name', 'like', "%{$rawSearch}%")
                    ->orWhere('lot_number', 'like', "%{$rawSearch}%")
                    ->orWhere('sto_code', 'like', "%{$rawSearch}%")
                    ->orWhere('keterangan', 'like', "%{$rawSearch}%")
                    ->orWhereHas('user', fn ($uQuery) => $uQuery->where('name', 'like', "%{$rawSearch}%"))
                    ->orWhereHas('plant', fn ($pQuery) => $pQuery->where('name', 'like', "%{$rawSearch}%"))
                    ->orWhereHas('location', fn ($lQuery) => $lQuery->where('name', 'like', "%{$rawSearch}%"));
            });
        }

        $records = (clone $query)->count();
        $maxLength = max((int) config('sto.datatable_max_length', 100), 1);
        $start = max((int) $request->input('start', 0), 0);
        $length = min(max((int) $request->input('length', 25), 1), $maxLength);

        $rows = $query->latestFirst()->skip($start)->take($length)->get();

        return response()->json([
            'draw' => (int) $request->input('draw'),
            'recordsTotal' => $records,
            'recordsFiltered' => $records,
            'data' => $rows->map(function (ScanResult $scanResult, int $index) use ($records, $start) {
                return [
                    'id' => $scanResult->id,
                    'no' => $records - $start - $index,
                    'barcode_material' => $scanResult->barcode_material,
                    'material_name' => $scanResult->material_name,
                    'shape_name' => ShapeFormatter::name($scanResult->shape_code, $scanResult->shape_name),
                    'user_name' => $scanResult->user ? $scanResult->user->name : '-',
                    'lot_number' => $scanResult->lot_number ?: '-',
                    'qty' => (int) $scanResult->qty,
                    'total_kg' => $scanResult->total_kg !== null ? round((float) $scanResult->total_kg, 4) : null,
                    'scan_time' => $scanResult->created_at?->format('Y-m-d H:i:s') ?? '-',
                ];
            })->values(),
        ]);
    }

    public function validateDuplicate(MaterialDoubleGroupRequest $request): JsonResponse
    {
        $category = self::CATEGORY;
        $payload = $request->validated();

        $this->markDuplicateValidated($request, $payload, $category);

        return response()->json([
            'success' => true,
            'message' => 'Duplicate QR berhasil diverifikasi.',
        ]);
    }

    public function deleteSelected(DeleteMaterialDoubleRequest $request): JsonResponse
    {
        $category = self::CATEGORY;
        $payload = $request->validated();
        $requestedIds = collect($payload['ids'])->map(fn ($id) => (int) $id)->unique()->sort()->values();

        $result = DB::transaction(function () use ($requestedIds, $request, $payload, $category) {
            $groupIds = $this->detailQuery(array_merge($payload, ['category' => $category]))
                ->lockForUpdate()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values();
            $allowedIds = $groupIds->intersect($requestedIds)->sort()->values();

            if ($requestedIds->all() !== $allowedIds->all()) {
                return ['error' => 'Data yang dipilih tidak sesuai dengan group duplicate ini.'];
            }

            if ($requestedIds->count() >= $groupIds->count()) {
                return ['error' => 'Anda tidak bisa menghapus semua data sekaligus. Sisakan minimal 1 data utama.'];
            }

            foreach ($requestedIds as $scanResultId) {
                $this->scanService->deleteFromMaterialDouble($request->user(), $scanResultId);
            }

            $activeStoId = app(ActiveStoService::class)->active()?->id;
            $validation = MaterialDoubleValidation::query()
                ->where('sto_code_id', $activeStoId)
                ->where('category', $category)
                ->where('barcode_material', $payload['barcode_material'])
                ->where('plant_id', $payload['plant_id'])
                ->where('location_id', $payload['location_id'])
                ->first();

            if ($validation) {
                $oldValues = $validation->toArray();
                $this->activityLog->recordOrFail(
                    $request->user(),
                    'material_double.validation_cleared',
                    $validation,
                    oldValues: $oldValues,
                );
                $validation->delete();
            }

            return ['deleted_count' => $requestedIds->count()];
        });

        if (isset($result['error'])) {
            return response()->json([
                'success' => false,
                'message' => $result['error'],
            ], 422);
        }

        OverviewService::forgetAdminDashboardCache();

        return response()->json([
            'success' => true,
            'message' => 'Data duplicate terpilih berhasil dihapus. Status tetap Need Check sampai tombol Valid digunakan.',
            'deleted_count' => $result['deleted_count'],
        ]);
    }

    public function scan(MaterialDoubleScanRequest $request): JsonResponse
    {
        $result = $this->scanService->storeMaterialDoubleScan(
            $request->user(),
            $request->validated(),
            self::CATEGORY,
        );

        if (! $result['success']) {
            return response()->json(
                collect($result)->except('status')->all(),
                $result['status'] ?? 422
            );
        }

        return response()->json($result, 201);
    }

    public function exportExcel(Request $request)
    {
        $filters = array_merge(
            $request->only(['sto_code', 'plant_id', 'location_id', 'material_code', 'date_from', 'date_to', 'status']),
            ['category' => self::CATEGORY],
        );
        $fileName = 'Material_Double_'.now()->format('Ymd_His').'.xlsx';

        return Excel::download(new MaterialDoubleExport($filters), $fileName);
    }

    public function duplicateGroupQuery(array $filters): Builder
    {
        return $this->materialDoubleQuery->duplicateGroupQuery($filters);
    }

    private function detailQuery(array $filters): Builder
    {
        $query = ScanResult::query()
            ->where('barcode_material', $filters['barcode_material'])
            ->where('plant_id', $filters['plant_id'])
            ->where('location_id', $filters['location_id']);

        $this->materialDoubleQuery->applyScanFilters($query, $filters);

        return $query;
    }

    private function applyGroupOrdering(Builder $query, Request $request): void
    {
        $orderInfo = $request->input('order.0');
        $columns = $request->input('columns');

        if (! $orderInfo || ! isset($columns[$orderInfo['column']])) {
            $query->orderByDesc('duplicate_count')->orderByDesc('scan_results.barcode_material');

            return;
        }

        $columnData = $columns[$orderInfo['column']]['data'];
        $dir = $orderInfo['dir'] === 'asc' ? 'asc' : 'desc';

        $sortableColumns = [
            'barcode_material' => 'scan_results.barcode_material',
            'material_name' => 'scan_results.material_name',
            'shape_name' => 'scan_results.shape_name',
            'plant' => 'plants.name',
            'location' => 'locations.name',
            'duplicate_count' => 'duplicate_count',
            'total_kg' => 'total_kg',
        ];

        if (isset($sortableColumns[$columnData])) {
            $query->orderBy($sortableColumns[$columnData], $dir);
        } else {
            $query->orderByDesc('duplicate_count');
        }
    }

    private function markDuplicateValidated(Request $request, array $payload, string $category): MaterialDoubleValidation
    {
        $activeStoId = app(ActiveStoService::class)->active()?->id;

        $validation = DB::transaction(function () use ($request, $payload, $activeStoId, $category) {
            $groupCount = $this->detailQuery(array_merge($payload, ['category' => $category]))
                ->lockForUpdate()
                ->count();
            if ($groupCount < 2) {
                throw ValidationException::withMessages([
                    'barcode_material' => 'Group ini tidak lagi memiliki data duplicate untuk divalidasi.',
                ]);
            }

            $validation = MaterialDoubleValidation::updateOrCreate(
                [
                    'sto_code_id' => $activeStoId,
                    'category' => $category,
                    'barcode_material' => $payload['barcode_material'],
                    'plant_id' => $payload['plant_id'],
                    'location_id' => $payload['location_id'],
                ],
                [
                    'validated_by' => $request->user()->id,
                    'validated_at' => now(),
                ]
            );

            $this->activityLog->recordOrFail($request->user(), 'material_double.validated', $validation, newValues: [
                'category' => $category,
                'barcode_material' => $validation->barcode_material,
                'plant_id' => $validation->plant_id,
                'location_id' => $validation->location_id,
                'validated_at' => $validation->validated_at?->format('Y-m-d H:i:s'),
            ]);

            return $validation;
        });

        OverviewService::forgetAdminDashboardCache();

        return $validation;
    }
}

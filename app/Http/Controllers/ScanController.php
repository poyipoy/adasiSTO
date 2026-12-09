<?php

namespace App\Http\Controllers;

use App\Exports\MaterialSummaryExport;
use App\Http\Requests\CheckDuplicateScanRequest;
use App\Http\Requests\PreviewScanRequest;
use App\Http\Requests\StoreLocationRequest;
use App\Http\Requests\StoreScanRequest;
use App\Http\Requests\StoreSetupRequest;
use App\Models\Location;
use App\Models\Plant;
use App\Models\ScanResult;
use App\Services\ActiveStoService;
use App\Services\LocationService;
use App\Services\MaterialWeightService;
use App\Services\OverviewService;
use App\Services\ScanService;
use App\Services\ShapeFormatter;
use App\Support\StoCategory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class ScanController extends Controller
{
    private const RECENT_SCAN_PER_PAGE = 50;

    public function __construct(
        private ScanService $scanService,
        private ActiveStoService $activeStoService,
        private OverviewService $overviewService,
        private LocationService $locationService,
    ) {}

    public function overview(Request $request): View
    {
        $scopeUser = $request->user();
        $category = $scopeUser->stoCategory();
        $isFinishedGood = $category === StoCategory::FINISHED_GOOD;

        $scanOverview = $this->overviewService->scanOverview($scopeUser);
        $scanPerDay = $this->overviewService->scanPerDay($scopeUser);

        $validatorOverview = $scopeUser->isValidator()
            ? $this->overviewService->validatorOverview(['category' => $category])
            : null;
        $validationByScanner = $scopeUser->isValidator()
            ? $this->overviewService->validationByScanner(['category' => $category])
            : collect();

        return view('scan.overview', compact(
            'scanOverview',
            'scanPerDay',
            'validatorOverview',
            'validationByScanner',
            'category',
            'isFinishedGood',
        ));
    }

    public function overviewData(Request $request): JsonResponse
    {
        $scopeUser = $request->user();
        $category = $scopeUser->stoCategory();

        return response()->json([
            'success' => true,
            'data' => [
                'scan_overview' => $this->overviewService->scanOverview($scopeUser),
                'scan_per_day' => $this->overviewService->scanPerDay($scopeUser),
                'validator_overview' => $scopeUser->isValidator()
                    ? $this->overviewService->validatorOverview(['category' => $category])
                    : null,
                'validation_by_scanner' => $scopeUser->isValidator()
                    ? $this->overviewService->validationByScanner(['category' => $category])
                    : null,
            ],
        ]);
    }

    public function setup(Request $request): View
    {
        $activeSto = $this->activeStoService->active();
        $plants = Plant::active()->orderBy('name')->get();
        $category = $request->user()->stoCategory();
        $isFinishedGood = $category === StoCategory::FINISHED_GOOD;
        $rawContext = session('scan_context');
        $scanContext = ($rawContext && ($rawContext['category'] ?? StoCategory::RAW_MATERIAL) === $category)
            ? $rawContext
            : null;

        return view('scan.setup', compact('activeSto', 'plants', 'scanContext', 'category', 'isFinishedGood'));
    }

    public function storeSetup(StoreSetupRequest $request)
    {
        $activeSto = $this->activeStoService->active();

        if (! $activeSto) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => ActiveStoService::NO_ACTIVE_STO_MESSAGE], 422);
            }

            return back()->with('error', ActiveStoService::NO_ACTIVE_STO_MESSAGE);
        }

        session([
            'scan_context' => [
                'category' => $request->user()->stoCategory(),
                'plant_id' => $request->integer('plant_id'),
                'location_id' => $request->integer('location_id'),
            ],
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->to(route('scan.scanner', [], false));
    }

    public function scanner(Request $request): View
    {
        $activeSto = $this->activeStoService->active();
        $category = $request->user()->stoCategory();
        $isFinishedGood = $category === StoCategory::FINISHED_GOOD;
        $scanContext = session('scan_context');

        if (! $activeSto) {
            return view('scan.no-session', ['message' => ActiveStoService::NO_ACTIVE_STO_MESSAGE]);
        }

        if (! $scanContext || ($scanContext['category'] ?? StoCategory::RAW_MATERIAL) !== $category) {
            return view('scan.no-session', ['message' => 'Silakan setup STO terlebih dahulu sebelum memulai scan.']);
        }

        $plant = Plant::find($scanContext['plant_id']);
        $location = $plant
            ? Location::active()
                ->forCategory($category)
                ->where('plant_id', $plant->id)
                ->find($scanContext['location_id'])
            : null;

        if (! $plant || ! $location) {
            return view('scan.no-session', ['message' => 'Context lokasi tidak valid untuk kategori Anda. Silakan setup STO ulang.']);
        }

        $recentScans = $this->recentScanPaginator($request->user()->id, $category, (int) $request->input('page', 1), $plant->id, $location->id);
        $recentMeta = $this->recentScanMeta($recentScans);
        $totalToday = ScanResult::forUser(auth()->id())
            ->forCategory($category)
            ->today()
            ->where('plant_id', $plant->id)
            ->where('location_id', $location->id)
            ->count();

        $locations = Location::active()
            ->forCategory($category)
            ->where('plant_id', $plant->id)
            ->orderBy('name')
            ->get();

        return view('scan.scanner', compact(
            'activeSto',
            'plant',
            'location',
            'locations',
            'recentScans',
            'recentMeta',
            'totalToday',
            'category',
            'isFinishedGood',
        ));
    }

    public function historyPage(Request $request): View
    {
        $category = $request->user()->stoCategory();
        $isFinishedGood = $category === StoCategory::FINISHED_GOOD;
        $filterOptions = $this->scanService->historyFilterOptions($request->user());

        return view('scan.results', compact('filterOptions', 'category', 'isFinishedGood'));
    }

    public function materialSummary(Request $request): View
    {
        $category = $request->user()->stoCategory();

        return view('scan.material-summary', [
            'plants' => Plant::active()->orderBy('name')->get(),
            'locations' => Location::active()->forCategory($category)->orderBy('name')->get(),
            'isFinishedGood' => $category === StoCategory::FINISHED_GOOD,
            'isGlobalScope' => $request->user()->isValidator(),
        ]);
    }

    public function materialSummaryData(Request $request): JsonResponse
    {
        $scopeUser = $request->user()->isValidator() ? null : $request->user();
        $filters = array_merge($request->all(), ['category' => $request->user()->stoCategory()]);
        $query = $this->overviewService->materialSummaryQuery($scopeUser, $filters);
        $this->overviewService->applyMaterialSummarySearch($query, $request->input('search.value'));

        $meta = $this->overviewService->materialSummaryMetadata($query);
        $filteredRecords = $meta['records_count'];

        $maxLength = max((int) config('sto.datatable_max_length', 100), 1);
        $start = max((int) $request->input('start', 0), 0);
        $length = min(max((int) $request->input('length', 25), 1), $maxLength);

        $orderInfo = $request->input('order.0');
        $columns = $request->input('columns');

        if ($orderInfo && isset($columns[$orderInfo['column']])) {
            $columnData = $columns[$orderInfo['column']]['data'];
            $dir = $orderInfo['dir'] === 'asc' ? 'asc' : 'desc';
            $sortableColumns = [
                'barcode_material' => 'barcode_material',
                'material_code' => 'material_code',
                'material_name' => 'material_name',
                'plant' => 'plant_name',
                'location' => 'location_name',
                'shape_name' => 'shape_name',
                'qty_total' => 'qty_total',
                'kg_total' => 'kg_total',
                'scan_count' => 'scan_count',
                'max_created_at' => 'max_created_at',
            ];

            if (isset($sortableColumns[$columnData])) {
                $query->orderBy($sortableColumns[$columnData], $dir);
            } else {
                $query->orderByDesc('max_created_at');
            }
        } else {
            $query->orderByDesc('max_created_at');
        }

        $data = $query->skip($start)->take($length)->get();

        return response()->json([
            'draw' => (int) $request->input('draw'),
            'recordsTotal' => $filteredRecords,
            'recordsFiltered' => $filteredRecords,
            'total_scan_count' => $meta['total_scan_count'],
            'total_kg' => $meta['total_kg'],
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
                    'material_code' => $item->material_code,
                    'material_name' => $item->material_name,
                    'plant' => $item->plant_name ?? '-',
                    'location' => $item->location_name ?? '-',
                    'shape_name' => ShapeFormatter::name($item->shape_code, $item->shape_name),
                    'size' => $size,
                    'qty_total' => (int) $item->qty_total,
                    'kg_total' => round((float) $item->kg_total, 4),
                    'scan_count' => (int) $item->scan_count,
                ];
            })->values(),
        ]);
    }

    public function exportMaterialSummaryExcel(Request $request)
    {
        $validated = $request->validate([
            'plant_id' => ['nullable', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'material_code' => ['nullable', 'string', 'max:50'],
            'material_name' => ['nullable', 'string', 'max:255'],
            'shape_code' => ['nullable', 'string', 'max:10'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'search' => ['nullable'],
        ]);

        $scopeUser = $request->user()->isValidator() ? null : $request->user();
        $validated['category'] = $request->user()->stoCategory();
        $searchInput = $request->input('search');
        $search = is_array($searchInput) ? ($searchInput['value'] ?? '') : (string) $searchInput;
        $fileName = 'STO_Material_Summary_'.now()->format('Ymd_His').'.xlsx';

        return Excel::download(
            new MaterialSummaryExport($scopeUser, $validated, $search),
            $fileName
        );
    }

    public function locations(Request $request): JsonResponse
    {
        $request->validate([
            'plant_id' => ['required', 'integer', 'exists:plants,id'],
        ]);

        $locations = Location::active()
            ->forCategory($request->user()->stoCategory())
            ->where('plant_id', $request->integer('plant_id'))
            ->orderBy('name')
            ->get(['id', 'plant_id', 'category', 'name']);

        return response()->json([
            'success' => true,
            'data' => $locations,
        ]);
    }

    public function storeLocation(StoreLocationRequest $request): JsonResponse
    {
        $category = $request->user()->stoCategory();
        $location = $this->locationService->create($request->user(), [
            'plant_id' => $request->integer('plant_id'),
            'category' => $category,
            'name' => $request->string('name')->toString(),
            'is_active' => true,
        ], 'location.created_from_scanner_setup');

        return response()->json([
            'success' => true,
            'message' => 'Location/Rack berhasil ditambahkan.',
            'data' => [
                'id' => $location->id,
                'plant_id' => $location->plant_id,
                'category' => $location->category,
                'name' => $location->name,
            ],
        ], 201);
    }

    public function destroyLocation(Request $request, int $id): JsonResponse
    {
        $location = Location::findOrFail($id);
        $category = $request->user()->stoCategory();

        if (
            (int) $location->created_by_user_id !== (int) $request->user()->id
            || ($location->category ?? StoCategory::RAW_MATERIAL) !== $category
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses untuk menghapus Location/Rack ini.',
            ], 403);
        }

        $this->locationService->delete($request->user(), $location, 'location.deleted_from_scanner_setup');

        return response()->json([
            'success' => true,
            'message' => 'Location/Rack berhasil dihapus.',
        ]);
    }

    public function preview(PreviewScanRequest $request): JsonResponse
    {
        $result = $this->scanService->preview(
            $request->string('qr')->toString(),
            $request->user()->stoCategory(),
        );

        if (! $result['valid']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
            ], 422);
        }

        unset($result['valid']);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    public function checkDuplicate(CheckDuplicateScanRequest $request): JsonResponse
    {
        $activeSto = $this->activeStoService->active();

        if (! $activeSto) {
            return response()->json([
                'success' => false,
                'message' => ActiveStoService::NO_ACTIVE_STO_MESSAGE,
            ], 422);
        }

        $duplicate = $this->scanService->isDuplicate(
            $request->string('barcode_material')->toString(),
            $request->filled('plant_id') ? $request->integer('plant_id') : null,
            $request->filled('location_id') ? $request->integer('location_id') : null,
            $request->user()->stoCategory(),
        );

        return response()->json([
            'success' => true,
            'duplicate' => $duplicate,
            'message' => $duplicate ? 'Barcode sudah pernah discan sebelumnya.' : null,
        ]);
    }

    public function store(StoreScanRequest $request): JsonResponse
    {
        $result = $this->scanService->store($request->user(), $request->validated());

        if (! $result['success']) {
            return response()->json(
                collect($result)->except('status')->all(),
                $result['status'] ?? 422
            );
        }

        return response()->json($result);
    }

    public function history(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 25), 1), 100);
        $page = max((int) $request->input('page', 1), 1);

        $paginator = $this->scanService
            ->historyQuery($request->user(), $request->only(['date_from', 'date_to', 'search', 'barcode_material', 'material_code', 'plant_id', 'location_id']))
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'success' => true,
            'data' => $paginator->getCollection()
                ->map(fn (ScanResult $scanResult) => $this->scanService->serializeScan($scanResult))
                ->values(),
            'meta' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function recent(Request $request): JsonResponse
    {
        $category = $request->user()->stoCategory();
        $scanContext = session('scan_context');
        $contextMatches = $scanContext && (($scanContext['category'] ?? StoCategory::RAW_MATERIAL) === $category);
        $plantId = $contextMatches ? ($scanContext['plant_id'] ?? null) : null;
        $locationId = $contextMatches ? ($scanContext['location_id'] ?? null) : null;

        $paginator = $this->recentScanPaginator($request->user()->id, $category, (int) $request->input('page', 1), $plantId, $locationId);
        $totalToday = ScanResult::forUser($request->user()->id)
            ->forCategory($category)
            ->today()
            ->when($plantId, fn ($q) => $q->where('plant_id', $plantId))
            ->when($locationId, fn ($q) => $q->where('location_id', $locationId))
            ->count();

        return response()->json([
            'success' => true,
            'data' => $paginator->getCollection()
                ->map(fn (ScanResult $scanResult) => $this->scanService->serializeScan($scanResult))
                ->values(),
            'meta' => $this->recentScanMeta($paginator),
            'total_today' => $totalToday,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $this->scanService->deleteForScanner($request->user(), $id);
        } catch (AuthorizationException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Scan berhasil dihapus.',
        ]);
    }

    private function recentScanPaginator(int $userId, string $category, int $page, ?int $plantId = null, ?int $locationId = null)
    {
        return ScanResult::query()
            ->with(['plant', 'location'])
            ->forCategory($category)
            ->forUser($userId)
            ->today()
            ->when($plantId, fn ($query) => $query->where('plant_id', $plantId))
            ->when($locationId, fn ($query) => $query->where('location_id', $locationId))
            ->latestFirst()
            ->paginate(self::RECENT_SCAN_PER_PAGE, ['*'], 'page', max($page, 1));
    }

    private function recentScanMeta($paginator): array
    {
        return [
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Exports\MaterialSummaryExport;
use App\Exports\ScanResultsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdminUpsertScanResultRequest;
use App\Models\Location;
use App\Models\MasterKeterangan;
use App\Models\MasterMaterial;
use App\Models\Plant;
use App\Models\RackConfirmation;
use App\Models\ScanResult;
use App\Models\User;
use App\Services\ActiveStoService;
use App\Services\BarcodeParserService;
use App\Services\ExportService;
use App\Services\MaterialWeightService;
use App\Services\OverviewService;
use App\Services\ScanService;
use App\Services\ShapeFormatter;
use App\Support\StoCategory;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class DashboardController extends Controller
{
    public function __construct(
        private ScanService $scanService,
        private ExportService $exportService,
        private OverviewService $overviewService,
    ) {}

    public function index(Request $request): View
    {
        $selectedCategory = StoCategory::isValid($request->input('category'))
            ? (string) $request->input('category')
            : null;
        $baseQuery = $this->dashboardScanQuery($request);
        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        $dashboardFilters = array_merge(
            $request->only(['plant_id', 'date_from', 'date_to']),
            ['category' => $selectedCategory],
        );
        $cacheVersion = OverviewService::adminDashboardCacheVersion();
        $cacheKey = 'admin_dashboard_stats_v'.$cacheVersion.'_'.md5(serialize($dashboardFilters).'_'.app(ActiveStoService::class)->active()?->id);

        $showRackKpis = $selectedCategory !== StoCategory::FINISHED_GOOD;

        $stats = Cache::remember($cacheKey, 60, function () use ($baseQuery, $todayStart, $todayEnd, $monthStart, $monthEnd, $dashboardFilters, $selectedCategory, $showRackKpis) {
            // Combine 4 count queries into 1 using SUM(CASE...)
            $counts = (clone $baseQuery)->selectRaw("
                SUM(CASE WHEN scan_results.created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as total_today,
                SUM(CASE WHEN scan_results.created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as total_month,
                SUM(CASE WHEN keterangan = 'OK' THEN 1 ELSE 0 END) as total_valid,
                SUM(CASE WHEN keterangan != 'OK' THEN 1 ELSE 0 END) as total_invalid
            ", [$todayStart, $todayEnd, $monthStart, $monthEnd])->first();

            $totalScanToday = (int) ($counts->total_today ?? 0);
            $totalScanMonth = (int) ($counts->total_month ?? 0);
            $totalValid = (int) ($counts->total_valid ?? 0);
            $totalInvalid = (int) ($counts->total_invalid ?? 0);
            $totalScanKg = round((float) (clone $baseQuery)->sum('total_kg'), 4);

            $duplicateQuery = (clone $baseQuery)
                ->select('category', 'barcode_material', 'plant_id', 'location_id')
                ->groupBy('category', 'barcode_material', 'plant_id', 'location_id')
                ->havingRaw('COUNT(*) > 1');
            $totalDuplicate = DB::query()->fromSub($duplicateQuery, 'duplicate_scan_groups')->count();

            $scanPerUser = (clone $baseQuery)
                ->join('users', 'users.id', '=', 'scan_results.user_id')
                ->selectRaw('scan_results.user_id, users.name, COUNT(*) as total')
                ->groupBy('scan_results.user_id', 'users.name')
                ->orderByDesc('total')
                ->limit(10)
                ->get()
                ->map(fn ($item) => ['name' => $item->name ?? 'Unknown', 'total' => $item->total]);

            // Show plants scoped to active category filter (or all), without plant_id filter
            $scanPerPlant = ScanResult::query()
                ->forCategory($selectedCategory)
                ->join('plants', 'plants.id', '=', 'scan_results.plant_id')
                ->selectRaw('scan_results.plant_id, plants.name, COUNT(*) as total')
                ->groupBy('scan_results.plant_id', 'plants.name')
                ->get()
                ->map(fn ($item) => ['id' => $item->plant_id, 'name' => $item->name ?? 'Unknown', 'total' => $item->total]);

            $scanPerDay = (clone $baseQuery)->selectRaw('DATE(scan_results.created_at) as date, COUNT(*) as total')
                ->where('scan_results.created_at', '>=', now()->subDays(6)->startOfDay())
                ->groupBy('date')
                ->orderBy('date')
                ->get()
                ->map(fn ($item) => ['date' => $item->date, 'total' => $item->total]);

            $validatorOverview = $this->overviewService->validatorOverview($dashboardFilters);
            $validationByScanner = $this->overviewService->validationByScanner($dashboardFilters);

            // Rack Confirmation only covers Raw Material locations; the FG filter hides these KPIs.
            $activeStoId = $showRackKpis ? app(ActiveStoService::class)->active()?->id : null;
            $locQuery = Location::active()
                ->forCategory(StoCategory::RAW_MATERIAL)
                ->when(! empty($dashboardFilters['plant_id']), fn ($q) => $q->where('locations.plant_id', $dashboardFilters['plant_id']));
            $total_locations = $showRackKpis ? (clone $locQuery)->count() : 0;
            $validated_locations = $activeStoId
                ? (clone $locQuery)
                    ->whereHas('rackConfirmations', fn ($q) => $q
                        ->where('sto_code_id', $activeStoId)
                        ->where('status', RackConfirmation::STATUS_VALIDATED))
                    ->count()
                : 0;
            $confirmed_locations = $activeStoId
                ? (clone $locQuery)
                    ->whereHas('rackConfirmations', fn ($q) => $q
                        ->where('sto_code_id', $activeStoId)
                        ->where('status', RackConfirmation::STATUS_CONFIRMED))
                    ->count()
                : 0;

            return compact(
                'totalScanToday',
                'totalScanMonth',
                'totalScanKg',
                'totalValid',
                'totalDuplicate',
                'totalInvalid',
                'scanPerUser',
                'scanPerPlant',
                'scanPerDay',
                'validatorOverview',
                'validationByScanner',
                'total_locations',
                'validated_locations',
                'confirmed_locations',
            );
        });

        extract($stats);

        return view('admin.dashboard', compact(
            'selectedCategory',
            'totalScanToday',
            'totalScanMonth',
            'totalScanKg',
            'totalValid',
            'totalDuplicate',
            'totalInvalid',
            'scanPerUser',
            'scanPerPlant',
            'scanPerDay',
            'validatorOverview',
            'validationByScanner',
            'showRackKpis',
            'total_locations',
            'validated_locations',
            'confirmed_locations',
        ));
    }

    public function latestScanData(Request $request): JsonResponse
    {
        $baseQuery = $this->dashboardScanQuery($request)
            ->with([
                'user:id,name',
                'plant:id,name',
                'location:id,name',
            ])
            ->select([
                'id',
                'user_id',
                'category',
                'plant_id',
                'location_id',
                'sto_code',
                'barcode_material',
                'material_code',
                'material_name',
                'lot_number',
                'created_at',
            ]);

        $totalRecords = (clone $baseQuery)->count();

        $search = trim((string) $request->input('search.value', ''));
        if ($search !== '') {
            $searchData = BarcodeParserService::normalizeSearch($search);
            $normalizedSearch = str_replace(['%', '_'], ['\\%', '\\_'], $searchData['normalized']);
            $firstPartSearch = str_replace(['%', '_'], ['\\%', '\\_'], $searchData['first_part']);

            $baseQuery->where(function ($query) use ($normalizedSearch, $firstPartSearch) {
                $query->where('barcode_material', 'like', "%{$firstPartSearch}%")
                    ->orWhere('barcode_raw', 'like', "%{$normalizedSearch}%")
                    ->orWhere('material_name', 'like', "%{$normalizedSearch}%")
                    ->orWhere('material_code', 'like', "%{$normalizedSearch}%")
                    ->orWhere('lot_number', 'like', "%{$normalizedSearch}%")
                    ->orWhere('sto_code', 'like', "%{$normalizedSearch}%")
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('name', 'like', "%{$normalizedSearch}%"))
                    ->orWhereHas('plant', fn ($plantQuery) => $plantQuery->where('name', 'like', "%{$normalizedSearch}%"))
                    ->orWhereHas('location', fn ($locationQuery) => $locationQuery->where('name', 'like', "%{$normalizedSearch}%"));
            });
        }

        $filteredRecords = (clone $baseQuery)->count();
        $maxLength = max((int) config('sto.dashboard_latest_max_length', 50), 1);
        $start = max((int) $request->input('start', 0), 0);
        $length = min(max((int) $request->input('length', $maxLength), 1), $maxLength);

        $data = $baseQuery
            ->latestFirst()
            ->skip($start)
            ->take($length)
            ->get();

        return response()->json([
            'draw' => (int) $request->input('draw'),
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $data->map(fn (ScanResult $scanResult) => [
                'category' => $scanResult->category ?? StoCategory::RAW_MATERIAL,
                'category_label' => StoCategory::label($scanResult->category ?? StoCategory::RAW_MATERIAL),
                'barcode_material' => $scanResult->barcode_material,
                'material_name' => $scanResult->material_name,
                'material_code' => $scanResult->material_code,
                'lot_number' => $scanResult->lot_number,
                'user' => $scanResult->user->name ?? '-',
                'plant' => $scanResult->plant->name ?? '-',
                'location_name' => $scanResult->location->name ?? '-',
                'sto_code' => $scanResult->sto_code,
                'created_at' => $scanResult->created_at?->format('Y-m-d H:i:s'),
            ])->values(),
        ]);
    }

    public function scanResults(Request $request): View
    {
        $category = $this->category($request);
        $isFinishedGood = $category === StoCategory::FINISHED_GOOD;
        $operatorRole = $isFinishedGood ? User::ROLE_SCANNER_FG : User::ROLE_SCANNER;
        $filterLimit = max((int) config('sto.admin_filter_options_limit', 500), 1);

        $routes = $isFinishedGood
            ? [
                'datatable' => route('admin.fg.api.scan-results'),
                'store' => route('admin.fg.api.scan-results.store'),
                'updateBase' => url('/admin/finished-good/api/scan-results'),
                'deleteBase' => url('/admin/finished-good/api/scan-results'),
                'exportExcel' => route('admin.fg.export.scan-results.excel'),
                'exportPdf' => route('admin.fg.export.scan-results.pdf'),
            ]
            : [
                'datatable' => route('admin.api.scan-results'),
                'store' => route('admin.api.scan-results.store'),
                'updateBase' => url('/admin/api/scan-results'),
                'deleteBase' => url('/admin/api/scan-results'),
                'exportExcel' => route('admin.export.scan-results.excel'),
                'exportPdf' => route('admin.export.scan-results.pdf'),
            ];

        return view('admin.scan-results', [
            'category' => $category,
            'isFinishedGood' => $isFinishedGood,
            'pageTitle' => $isFinishedGood ? 'All Scan Results (FG)' : 'All Scan Results',
            'routes' => $routes,
            'plants' => Plant::active()->orderBy('name')->limit($filterLimit)->get(),
            'locations' => Location::active()->forCategory($category)->select('name')->distinct()->orderBy('name')->limit($filterLimit)->get(),
            'users' => User::where('role', $operatorRole)->where('is_active', true)->orderBy('name')->limit($filterLimit)->get(),
            'materials' => MasterMaterial::active()->orderBy('material_code')->limit($filterLimit)->get(),
            'keteranganList' => MasterKeterangan::active()->orderBy('name')->pluck('name'),
        ]);
    }

    private function dashboardScanQuery(Request $request)
    {
        $query = ScanResult::query();

        if (StoCategory::isValid($request->input('category'))) {
            $query->forCategory((string) $request->input('category'));
        }

        if ($request->filled('plant_id')) {
            $query->where('scan_results.plant_id', $request->input('plant_id'));
        }

        if ($request->filled('date_from')) {
            $query->where('scan_results.created_at', '>=', Carbon::parse($request->input('date_from'))->startOfDay());
        }

        if ($request->filled('date_to')) {
            $query->where('scan_results.created_at', '<=', Carbon::parse($request->input('date_to'))->endOfDay());
        }

        return $query;
    }

    public function datatable(Request $request): JsonResponse
    {
        $category = $this->category($request);
        $baseQuery = $this->exportService->filteredScanResults(array_merge($request->all(), ['category' => $category]));
        $activeStoId = app(ActiveStoService::class)->active()?->id ?? 0;
        $totalRecords = Cache::remember(
            "scan_results_total_count_{$category}_{$activeStoId}",
            60,
            fn () => ScanResult::forCategory($category)->count(),
        );

        $search = $request->input('search.value');
        if ($search) {
            $searchData = BarcodeParserService::normalizeSearch($search);
            $normalizedSearch = str_replace(['%', '_'], ['\\%', '\\_'], $searchData['normalized']);
            $firstPartSearch = str_replace(['%', '_'], ['\\%', '\\_'], $searchData['first_part']);
            $rawSearch = str_replace(['%', '_'], ['\\%', '\\_'], $search);

            $baseQuery->where(function ($query) use ($normalizedSearch, $firstPartSearch, $rawSearch) {
                $query->where('barcode_material', 'like', "%{$firstPartSearch}%")
                    ->orWhere('barcode_raw', 'like', "%{$normalizedSearch}%")
                    ->orWhere('material_name', 'like', "%{$normalizedSearch}%")
                    ->orWhere('material_code', 'like', "%{$normalizedSearch}%")
                    ->orWhere('lot_number', 'like', "%{$normalizedSearch}%")
                    ->orWhere('sto_code', 'like', "%{$normalizedSearch}%")
                    ->orWhere('shape_name', 'like', "%{$rawSearch}%")
                    ->orWhere('keterangan', 'like', "%{$rawSearch}%")
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('name', 'like', "%{$rawSearch}%"))
                    ->orWhereHas('plant', fn ($plantQuery) => $plantQuery->where('name', 'like', "%{$rawSearch}%"))
                    ->orWhereHas('location', fn ($locQuery) => $locQuery->where('name', 'like', "%{$rawSearch}%"));
            });
        }

        $filteredRecords = (clone $baseQuery)->count();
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
                'material_name' => 'material_name',
                'shape_name' => 'shape_name',
                'thickness' => 'thickness',
                'width' => 'width',
                'diameter' => 'diameter',
                'd_outer' => 'd_outer',
                'd_inner' => 'd_inner',
                'length' => 'length',
                'lot_number' => 'lot_number',
                'qty' => 'qty',
                'total_kg' => 'total_kg',
                'created_at' => 'scan_results.created_at',
                'keterangan' => 'keterangan',
            ];

            if (isset($sortableColumns[$columnData])) {
                $baseQuery->reorder($sortableColumns[$columnData], $dir);
            } elseif ($columnData === 'user') {
                $baseQuery->join('users', 'scan_results.user_id', '=', 'users.id')
                    ->select('scan_results.*')
                    ->reorder('users.name', $dir);
            } elseif ($columnData === 'plant') {
                $baseQuery->join('plants', 'scan_results.plant_id', '=', 'plants.id')
                    ->select('scan_results.*')
                    ->reorder('plants.name', $dir);
            } elseif ($columnData === 'location_name') {
                $baseQuery->join('locations', 'scan_results.location_id', '=', 'locations.id')
                    ->select('scan_results.*')
                    ->reorder('locations.name', $dir);
            }
        }

        $data = $baseQuery
            ->with(['user:id,name', 'plant:id,name', 'location:id,name'])
            ->skip($start)->take($length)->get();

        return response()->json([
            'draw' => (int) $request->input('draw'),
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $data->map(function (ScanResult $scanResult, int $index) use ($filteredRecords, $start) {
                $row = $this->scanService->serializeScanForDatatable($scanResult);

                return array_merge($row, [
                    'no' => $filteredRecords - $start - $index,
                    'user' => $scanResult->user->name ?? '-',
                    'user_id' => $scanResult->user_id,
                    'sto_code_id' => $scanResult->sto_code_id,
                    'plant' => $scanResult->plant->name ?? '-',
                    'plant_id' => $scanResult->plant_id,
                    'location_id' => $scanResult->location_id,
                    'location_name' => $scanResult->location->name ?? '-',
                ]);
            })->values(),
        ]);
    }

    public function store(AdminUpsertScanResultRequest $request): JsonResponse
    {
        $category = $this->category($request);
        $result = $this->scanService->storeByAdmin($request->user(), $request->validated(), $category);

        if (! $result['success']) {
            return response()->json(
                collect($result)->except('status')->all(),
                $result['status'] ?? 422
            );
        }

        return response()->json($result, 201);
    }

    public function update(AdminUpsertScanResultRequest $request, int $id): JsonResponse
    {
        $this->scanService->updateByAdmin($request->user(), $id, $request->validated(), $this->category($request));

        return response()->json([
            'success' => true,
            'message' => 'Data scan berhasil diperbarui.',
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->scanService->deleteByAdmin($request->user(), $id, $this->category($request));

        return response()->json([
            'success' => true,
            'message' => 'Data scan berhasil dihapus.',
        ]);
    }

    public function materialSummary(Request $request): View
    {
        $category = $this->category($request);
        $isFinishedGood = $category === StoCategory::FINISHED_GOOD;

        return view('admin.barcode-overview', [
            'category' => $category,
            'isFinishedGood' => $isFinishedGood,
            'pageTitle' => $isFinishedGood ? 'Material Summary (FG)' : 'Material Summary',
            'routes' => $isFinishedGood
                ? [
                    'datatable' => route('admin.fg.api.material-summary'),
                    'exportExcel' => route('admin.fg.export.material-summary.excel'),
                ]
                : [
                    'datatable' => route('admin.api.material-summary'),
                    'exportExcel' => route('admin.export.material-summary.excel'),
                ],
            'plants' => Plant::active()->orderBy('name')->get(),
            'locations' => Location::active()->forCategory($category)->orderBy('name')->get(),
        ]);
    }

    public function materialSummaryData(Request $request): JsonResponse
    {
        $category = $this->category($request);
        $filters = array_merge($request->all(), ['category' => $category]);
        $query = $this->overviewService->materialSummaryQuery(null, $filters);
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
            } elseif ($columnData === 'size') {
                $query->orderBy('thickness', $dir)->orderBy('diameter', $dir)->orderBy('d_outer', $dir);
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
        $category = $this->category($request);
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

        $validated['category'] = $category;
        $searchInput = $request->input('search');
        $search = is_array($searchInput) ? ($searchInput['value'] ?? '') : (string) $searchInput;
        $prefix = $category === StoCategory::FINISHED_GOOD ? 'STO_FG_Material_Summary_' : 'STO_Material_Summary_';
        $fileName = $prefix.now()->format('Ymd_His').'.xlsx';

        return Excel::download(
            new MaterialSummaryExport(null, $validated, $search),
            $fileName
        );
    }

    public function exportExcel(Request $request)
    {
        $category = $this->category($request);
        $filters = array_merge(
            $request->only(['plant_id', 'location_id', 'location_name', 'user_id', 'material_code', 'lot_number', 'date_from', 'date_to']),
            ['category' => $category],
        );
        $prefix = $category === StoCategory::FINISHED_GOOD ? 'STO_FG_Scan_Results_' : 'STO_Scan_Results_';
        $fileName = $prefix.now()->format('Ymd_His').'.xlsx';

        return Excel::download(new ScanResultsExport($filters), $fileName);
    }

    public function exportPdf(Request $request)
    {
        $category = $this->category($request);
        $filters = array_merge(
            $request->only(['plant_id', 'location_id', 'location_name', 'user_id', 'material_code', 'lot_number', 'date_from', 'date_to']),
            ['category' => $category],
        );
        $rows = $this->exportService->filteredScanResults($filters)
            ->limit((int) config('sto.export_pdf_row_limit', 5000))
            ->get();

        $prefix = $category === StoCategory::FINISHED_GOOD ? 'STO_FG_Scan_Results_' : 'STO_Scan_Results_';
        $fileName = $prefix.now()->format('Ymd_His').'.pdf';

        $pdf = Pdf::loadView('exports.scan-results-pdf', compact('rows', 'filters'))
            ->setPaper('a4', 'landscape');

        return $pdf->download($fileName);
    }

    private function category(Request $request): string
    {
        return StoCategory::fromRequest($request);
    }
}

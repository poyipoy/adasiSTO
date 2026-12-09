<?php

namespace App\Services;

use App\Models\Location;
use App\Models\MaterialDoubleValidation;
use App\Models\RackConfirmation;
use App\Models\ScanResult;
use App\Models\User;
use App\Support\StoCategory;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OverviewService
{
    public function __construct(private MaterialDoubleQueryService $materialDoubleQuery) {}

    public function scanOverview(?User $scopeUser = null, array $filters = []): array
    {
        $activeStoId = app(ActiveStoService::class)->active()?->id;
        $cacheVersion = self::adminDashboardCacheVersion();
        $category = $this->resolveCategory($scopeUser, $filters);
        $cacheKey = 'scan_overview:v'.$cacheVersion.':'.($scopeUser?->id ?? 'all').':'.($category ?? 'all').':'.md5(serialize($filters)).':'.$activeStoId;

        return Cache::remember($cacheKey, 15, function () use ($scopeUser, $filters, $activeStoId, $category) {
            $baseQuery = $this->scanQuery($scopeUser, $filters);

            $overview = [
                'total_today' => (clone $baseQuery)
                    ->whereBetween('scan_results.created_at', [now()->startOfDay(), now()->endOfDay()])
                    ->count(),
                'total_kg' => round((float) (clone $baseQuery)->sum('total_kg'), 4),
                'valid_scans' => (clone $baseQuery)->where('keterangan', 'OK')->count(),
                'duplicate_scans' => $this->duplicateGroupCount(clone $baseQuery),
                'invalid_scans' => (clone $baseQuery)->where('keterangan', '!=', 'OK')->count(),
            ];

            // Rack Confirmation only covers Raw Material locations, so FG has no rack KPIs.
            if ($category === StoCategory::FINISHED_GOOD) {
                return $overview;
            }

            return $overview + $this->rackLocationCounts($activeStoId);
        });
    }

    /**
     * @return array{locations_total: int, locations_validated: int, locations_confirmed: int}
     */
    private function rackLocationCounts(?int $activeStoId): array
    {
        $locBase = Location::active()->forCategory(StoCategory::RAW_MATERIAL);
        $countWithStatus = fn (string $status): int => $activeStoId
            ? (clone $locBase)
                ->whereHas('rackConfirmations', fn ($q) => $q
                    ->where('sto_code_id', $activeStoId)
                    ->where('status', $status))
                ->count()
            : 0;

        return [
            'locations_total' => (clone $locBase)->count(),
            'locations_validated' => $countWithStatus(RackConfirmation::STATUS_VALIDATED),
            'locations_confirmed' => $countWithStatus(RackConfirmation::STATUS_CONFIRMED),
        ];
    }

    public function activityOverview(?User $scopeUser = null, array $filters = []): Collection
    {
        return $this->scanQuery($scopeUser, $filters)
            ->join('users', 'users.id', '=', 'scan_results.user_id')
            ->selectRaw('scan_results.user_id, users.name, COUNT(*) as total')
            ->groupBy('scan_results.user_id', 'users.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($item) => [
                'name' => $item->name ?? 'Unknown',
                'total' => (int) $item->total,
            ]);
    }

    public function scanPerDay(?User $scopeUser = null, array $filters = [], int $days = 7): Collection
    {
        return $this->scanQuery($scopeUser, $filters)
            ->selectRaw('DATE(scan_results.created_at) as date, COUNT(*) as total')
            ->where('scan_results.created_at', '>=', now()->subDays($days - 1)->startOfDay())
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn ($item) => [
                'date' => $item->date,
                'total' => (int) $item->total,
            ]);
    }

    /**
     * Consolidated validator overview: runs duplicateGroupQuery only ONCE
     * instead of 3 separate times (was: total_barcode, valid, need_check = 3 subqueries).
     */
    public function validatorOverview(array $filters = []): array
    {
        unset($filters['status']);

        $activeStoId = app(ActiveStoService::class)->active()?->id;
        $cacheVersion = self::adminDashboardCacheVersion();
        $cacheKey = 'validator_overview:v'.$cacheVersion.':'.md5(serialize($filters)).':'.$activeStoId;

        return Cache::remember($cacheKey, 30, function () use ($filters) {
            $groups = $this->materialDoubleQuery->duplicateGroupQuery($filters);

            // Single query — count all three metrics at once
            $result = DB::query()
                ->fromSub($groups, 'validator_groups')
                ->selectRaw('COUNT(*) as total_barcode')
                ->selectRaw('SUM(CASE WHEN validated_at IS NOT NULL THEN 1 ELSE 0 END) as valid')
                ->selectRaw('SUM(CASE WHEN validated_at IS NULL THEN 1 ELSE 0 END) as need_check')
                ->first();

            return [
                'total_barcode' => (int) ($result->total_barcode ?? 0),
                'valid' => (int) ($result->valid ?? 0),
                'need_check' => (int) ($result->need_check ?? 0),
            ];
        });
    }

    public function validationByScanner(array $filters = []): Collection
    {
        unset($filters['status']);

        $activeStoId = app(ActiveStoService::class)->active()?->id;
        $cacheVersion = self::adminDashboardCacheVersion();
        $cacheKey = 'validation_by_scanner:v'.$cacheVersion.':'.md5(serialize($filters)).':'.$activeStoId;

        return Cache::remember($cacheKey, 30, function () use ($filters) {
            $groups = $this->materialDoubleQuery->duplicateGroupQuery($filters);

            $query = MaterialDoubleValidation::query()
                ->joinSub($groups, 'material_double_groups', function ($join) {
                    $join->on('material_double_groups.sto_code_id', '=', 'material_double_validations.sto_code_id')
                        ->on('material_double_groups.category', '=', 'material_double_validations.category')
                        ->on('material_double_groups.barcode_material', '=', 'material_double_validations.barcode_material')
                        ->on('material_double_groups.plant_id', '=', 'material_double_validations.plant_id')
                        ->on('material_double_groups.location_id', '=', 'material_double_validations.location_id');
                })
                ->join('users', 'material_double_validations.validated_by', '=', 'users.id')
                ->where(function ($query) {
                    $query->where('users.role', User::ROLE_ADMIN)
                        ->orWhere(function ($scannerQuery) {
                            $scannerQuery->where('users.role', User::ROLE_SCANNER)
                                ->where('users.is_validator', true);
                        });
                })
                ->selectRaw('users.id, users.name, COUNT(*) as total')
                ->groupBy('users.id', 'users.name')
                ->orderByDesc('total');

            return $query->get()->map(fn ($item) => [
                'name' => $item->name,
                'total' => (int) $item->total,
            ]);
        });
    }

    public static function adminDashboardCacheVersion(): int
    {
        return (int) Cache::get('admin_dashboard_stats_version', 1);
    }

    public static function forgetAdminDashboardCache(): void
    {
        Cache::forever('admin_dashboard_stats_version', self::adminDashboardCacheVersion() + 1);
    }

    public function materialSummaryQuery(?User $scopeUser = null, array $filters = []): Builder
    {
        $query = $this->scanQuery($scopeUser, $filters)
            ->leftJoin('plants', 'scan_results.plant_id', '=', 'plants.id')
            ->leftJoin('locations', 'scan_results.location_id', '=', 'locations.id')
            ->selectRaw('barcode_material, material_code, material_name, shape_code, MAX(LOWER(shape_name)) as shape_name, thickness, width, diameter, d_inner, d_outer, length, scan_results.plant_id, scan_results.location_id, plants.name as plant_name, locations.name as location_name, SUM(qty) as qty_total, COALESCE(SUM(total_kg), 0) as kg_total, COUNT(*) as scan_count, MAX(scan_results.created_at) as max_created_at')
            ->groupBy('barcode_material', 'material_code', 'material_name', 'shape_code', 'thickness', 'width', 'diameter', 'd_inner', 'd_outer', 'length', 'scan_results.plant_id', 'scan_results.location_id', 'plants.name', 'locations.name');

        if (! empty($filters['material_code'])) {
            $searchMatCode = str_replace(['%', '_'], ['\\%', '\\_'], $filters['material_code']);
            $query->where('material_code', 'like', '%'.$searchMatCode.'%');
        }

        if (! empty($filters['material_name'])) {
            $searchMatName = str_replace(['%', '_'], ['\\%', '\\_'], $filters['material_name']);
            $query->where('material_name', 'like', '%'.$searchMatName.'%');
        }

        if (! empty($filters['shape_code'])) {
            $shapeFilter = trim((string) $filters['shape_code']);
            $shapeLetter = ShapeFormatter::shapeLetterFromKey($shapeFilter);
            if ($shapeLetter !== null) {
                $query->where('scan_results.shape_code', 'like', '_'.$shapeLetter);
            } else {
                $query->where('scan_results.shape_code', strtoupper($shapeFilter));
            }
        }

        return $query;
    }

    public function applyMaterialSummarySearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);

        if ($search === '') {
            return $query;
        }

        $searchData = BarcodeParserService::normalizeSearch($search);
        $normalizedSearch = str_replace(['%', '_'], ['\\%', '\\_'], $searchData['normalized']);
        $firstPartSearch = str_replace(['%', '_'], ['\\%', '\\_'], $searchData['first_part']);
        $rawSearch = str_replace(['%', '_'], ['\\%', '\\_'], $search);

        return $query->where(function ($q) use ($normalizedSearch, $firstPartSearch, $rawSearch) {
            $q->where('barcode_material', 'like', "%{$firstPartSearch}%")
                ->orWhere('barcode_raw', 'like', "%{$normalizedSearch}%")
                ->orWhere('material_name', 'like', "%{$rawSearch}%")
                ->orWhere('material_code', 'like', "%{$rawSearch}%")
                ->orWhere('shape_name', 'like', "%{$rawSearch}%")
                ->orWhere('plants.name', 'like', "%{$rawSearch}%")
                ->orWhere('locations.name', 'like', "%{$rawSearch}%");
        });
    }

    public function materialSummaryMetadata(Builder $query): array
    {
        $meta = DB::query()
            ->fromSub((clone $query), 'material_summary_meta')
            ->selectRaw('COUNT(*) as records_count, COALESCE(SUM(scan_count), 0) as total_scan_count, COALESCE(SUM(kg_total), 0) as total_kg')
            ->first();

        return [
            'records_count' => (int) ($meta->records_count ?? 0),
            'total_scan_count' => (int) ($meta->total_scan_count ?? 0),
            'total_kg' => round((float) ($meta->total_kg ?? 0), 4),
        ];
    }

    public function scanQuery(?User $scopeUser = null, array $filters = []): Builder
    {
        $query = ScanResult::query();
        $category = $this->resolveCategory($scopeUser, $filters);

        if ($category !== null) {
            $query->forCategory($category);
        }

        if ($scopeUser) {
            $query->where('scan_results.user_id', $scopeUser->id);
        }

        if (! empty($filters['plant_id'])) {
            $query->where('scan_results.plant_id', $filters['plant_id']);
        }

        if (! empty($filters['location_id'])) {
            $query->where('scan_results.location_id', $filters['location_id']);
        }

        if (! empty($filters['date_from'])) {
            $query->where('scan_results.created_at', '>=', Carbon::parse($filters['date_from'])->startOfDay());
        }

        if (! empty($filters['date_to'])) {
            $query->where('scan_results.created_at', '<=', Carbon::parse($filters['date_to'])->endOfDay());
        }

        return $query;
    }

    private function resolveCategory(?User $scopeUser, array $filters): ?string
    {
        if (! empty($filters['category']) && StoCategory::isValid($filters['category'])) {
            return $filters['category'];
        }

        if ($scopeUser !== null) {
            return $scopeUser->stoCategory();
        }

        return null;
    }

    private function duplicateGroupCount(Builder $query): int
    {
        $groups = $query
            ->select('category', 'barcode_material', 'plant_id', 'location_id')
            ->groupBy('category', 'barcode_material', 'plant_id', 'location_id')
            ->havingRaw('COUNT(*) > 1');

        return DB::query()->fromSub($groups, 'duplicate_groups')->count();
    }
}

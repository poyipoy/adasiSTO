<?php

namespace App\Services;

use App\Models\Location;
use App\Models\MaterialDoubleValidation;
use App\Models\ScanResult;
use App\Models\ScanResultLog;
use App\Models\StoCode;
use App\Models\User;
use App\Support\StoCategory;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

class ScanService
{
    public function __construct(
        private BarcodeParserService $barcodeParser,
        private ActiveStoService $activeStoService,
        private ActivityLogService $activityLog,
        private BarcodeDeleteHistoryService $deleteHistory,
        private LocationService $locationService,
        private MaterialWeightService $materialWeight,
    ) {}

    public function preview(string $qr, string $category = StoCategory::RAW_MATERIAL): array
    {
        return $this->barcodeParser->parse($qr, $category);
    }

    public function isDuplicate(
        string $barcodeMaterial,
        ?int $plantId = null,
        ?int $locationId = null,
        string $category = StoCategory::RAW_MATERIAL,
    ): bool {
        return $this->duplicateCount($barcodeMaterial, $plantId, $locationId, $category) > 0;
    }

    public function duplicateCount(
        string $barcodeMaterial,
        ?int $plantId = null,
        ?int $locationId = null,
        string $category = StoCategory::RAW_MATERIAL,
    ): int {
        $query = ScanResult::query()
            ->forCategory($category)
            ->where('barcode_material', strtoupper(trim($barcodeMaterial)));

        if ($plantId !== null) {
            $query->where('plant_id', $plantId);
        }

        if ($locationId !== null) {
            $query->where('location_id', $locationId);
        }

        return $query->count();
    }

    public function store(User $user, array $payload): array
    {
        $activeSto = $this->activeStoService->active();

        if (! $activeSto) {
            return [
                'success' => false,
                'status' => 422,
                'message' => ActiveStoService::NO_ACTIVE_STO_MESSAGE,
            ];
        }

        $category = $user->stoCategory();

        try {
            $result = DB::transaction(function () use ($user, $payload, $activeSto, $category) {
                $parsed = $this->barcodeParser->parse($payload['qr'], $category);

                if (! $parsed['valid']) {
                    return [
                        'success' => false,
                        'status' => 422,
                        'message' => $parsed['message'],
                    ];
                }

                $validLocation = Location::query()
                    ->whereKey($payload['location_id'])
                    ->where('plant_id', $payload['plant_id'])
                    ->where('category', $category)
                    ->where('is_active', true)
                    ->exists();

                if (! $validLocation) {
                    return [
                        'success' => false,
                        'status' => 422,
                        'message' => 'Location tidak valid untuk plant atau kategori yang dipilih.',
                    ];
                }

                $duplicateCount = $this->duplicateCount(
                    $parsed['barcode_material'],
                    $payload['plant_id'] ?? null,
                    $payload['location_id'] ?? null,
                    $category,
                );
                if ($duplicateCount > 0 && empty($payload['force_save'])) {
                    return [
                        'success' => false,
                        'status' => 409,
                        'duplicate' => true,
                        'message' => "Barcode {$parsed['barcode_material']} (Material: {$parsed['material_name']}) sudah pernah discan sebanyak {$duplicateCount} kali. Tetap simpan?",
                    ];
                }

                $scanResult = ScanResult::create([
                    'user_id' => $user->id,
                    'sto_code_id' => $activeSto->id,
                    'category' => $category,
                    'plant_id' => $payload['plant_id'],
                    'location_id' => $payload['location_id'],
                    'sto_code' => $activeSto->code,
                    'barcode_raw' => $payload['qr'],
                    'barcode_material' => $parsed['barcode_material'],
                    'lot_number' => $parsed['lot_number'],
                    'qty' => $parsed['qty'],
                    'material_code' => $parsed['material_code'],
                    'material_name' => $parsed['material_name'],
                    'shape_code' => $parsed['shape_code'],
                    'shape_name' => $parsed['shape_name'],
                    'thickness' => $parsed['thickness'],
                    'width' => $parsed['width'],
                    'diameter' => $parsed['diameter'],
                    'd_inner' => $parsed['d_inner'] ?? null,
                    'd_outer' => $parsed['d_outer'] ?? null,
                    'length' => $parsed['length'],
                    'unit_kg' => $parsed['unit_kg'] ?? null,
                    'total_kg' => $parsed['total_kg'] ?? null,
                    'keterangan' => $this->defaultKeterangan(),
                    'scan_source' => $payload['scan_source'] ?? 'manual',
                ]);

                $this->logSnapshot($scanResult, $user->id, 'created', newValue: $scanResult->toArray());
                $this->activityLog->record($user, 'scan.created', $scanResult, newValues: $this->auditValues($scanResult));

                $this->clearMaterialDoubleValidation(
                    $parsed['barcode_material'],
                    $payload['plant_id'],
                    $payload['location_id'],
                    $activeSto->id,
                    $category,
                );

                return [
                    'success' => true,
                    'scan_result' => $scanResult,
                ];
            });
        } catch (Throwable $exception) {
            Log::error('Scan store failed', [
                'user_id' => $user->id,
                'category' => $category,
                'plant_id' => $payload['plant_id'] ?? null,
                'location_id' => $payload['location_id'] ?? null,
                'exception' => $exception::class,
            ]);

            throw $exception;
        }

        if (! $result['success']) {
            return $result;
        }

        $scanResult = $result['scan_result'];

        // Bust the history filter-options cache so the next history page load
        // always shows freshly added barcodes/materials in the filter dropdowns.
        Cache::forget("user_{$user->id}_{$category}_history_filters");
        Cache::forget("scan_results_total_count_{$category}_{$activeSto->id}");
        OverviewService::forgetAdminDashboardCache();

        return [
            'success' => true,
            'message' => 'Scan berhasil disimpan.',
            'data' => $this->serializeScan($scanResult->load(['user', 'plant', 'location'])),
        ];
    }

    public function historyQuery(User $user, array $filters = []): Builder
    {
        $query = ScanResult::query()
            ->with(['plant', 'location'])
            ->forCategory($user->stoCategory())
            ->forUser($user->id)
            ->latestFirst();

        if (! empty($filters['date_from'])) {
            $query->where('scan_results.created_at', '>=', Carbon::parse($filters['date_from'])->startOfDay());
        }

        if (! empty($filters['date_to'])) {
            $query->where('scan_results.created_at', '<=', Carbon::parse($filters['date_to'])->endOfDay());
        }

        if (! empty($filters['barcode_material'])) {
            $query->where('scan_results.barcode_material', strtoupper(trim($filters['barcode_material'])));
        }

        if (! empty($filters['material_code'])) {
            $query->where('scan_results.material_code', strtoupper(trim($filters['material_code'])));
        }

        if (! empty($filters['plant_id'])) {
            $query->where('scan_results.plant_id', (int) $filters['plant_id']);
        }

        if (! empty($filters['location_id'])) {
            $query->where('scan_results.location_id', (int) $filters['location_id']);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $searchData = BarcodeParserService::normalizeSearch($search);
            $normalizedSearch = $searchData['normalized'];
            $firstPartSearch = $searchData['first_part'];

            $query->where(function ($q) use ($normalizedSearch, $firstPartSearch) {
                $q->where('scan_results.barcode_material', 'like', "%{$firstPartSearch}%")
                    ->orWhere('scan_results.barcode_raw', 'like', "%{$normalizedSearch}%")
                    ->orWhere('scan_results.material_name', 'like', "%{$normalizedSearch}%")
                    ->orWhere('scan_results.material_code', 'like', "%{$normalizedSearch}%")
                    ->orWhere('scan_results.lot_number', 'like', "%{$normalizedSearch}%");
            });
        }

        return $query;
    }

    public function historyFilterOptions(User $user): array
    {
        $limit = max((int) config('sto.scan_history_filter_limit', 250), 1);
        $category = $user->stoCategory();

        return Cache::remember("user_{$user->id}_{$category}_history_filters", 300, function () use ($user, $limit, $category) {
            return [
                'barcodes' => ScanResult::query()
                    ->forCategory($category)
                    ->forUser($user->id)
                    ->select('barcode_material')
                    ->selectRaw('MAX(created_at) as latest_created_at')
                    ->selectRaw('MAX(id) as latest_id')
                    ->groupBy('barcode_material')
                    ->orderByDesc('latest_created_at')
                    ->orderByDesc('latest_id')
                    ->limit($limit)
                    ->get()
                    ->map(fn (ScanResult $scanResult) => [
                        'value' => $scanResult->barcode_material,
                        'label' => $scanResult->barcode_material,
                    ])
                    ->values(),
                'materials' => ScanResult::query()
                    ->forCategory($category)
                    ->forUser($user->id)
                    ->select('material_code', 'material_name')
                    ->selectRaw('MAX(created_at) as latest_created_at')
                    ->selectRaw('MAX(id) as latest_id')
                    ->groupBy('material_code', 'material_name')
                    ->orderByDesc('latest_created_at')
                    ->orderByDesc('latest_id')
                    ->limit($limit)
                    ->get()
                    ->map(fn (ScanResult $scanResult) => [
                        'value' => $scanResult->material_code,
                        'label' => "{$scanResult->material_name} ({$scanResult->material_code})",
                    ])
                    ->values(),
                'plants' => ScanResult::query()
                    ->join('plants', 'plants.id', '=', 'scan_results.plant_id')
                    ->where('scan_results.category', $category)
                    ->where('scan_results.user_id', $user->id)
                    ->select('plants.id', 'plants.name')
                    ->selectRaw('MAX(scan_results.created_at) as latest_created_at')
                    ->selectRaw('MAX(scan_results.id) as latest_id')
                    ->groupBy('plants.id', 'plants.name')
                    ->orderByDesc('latest_created_at')
                    ->orderByDesc('latest_id')
                    ->limit($limit)
                    ->get()
                    ->map(fn ($plant) => [
                        'value' => $plant->id,
                        'label' => $plant->name,
                    ])
                    ->values(),
                'locations' => ScanResult::query()
                    ->join('locations', 'locations.id', '=', 'scan_results.location_id')
                    ->where('scan_results.category', $category)
                    ->where('scan_results.user_id', $user->id)
                    ->select('locations.id', 'locations.name')
                    ->selectRaw('MAX(scan_results.created_at) as latest_created_at')
                    ->selectRaw('MAX(scan_results.id) as latest_id')
                    ->groupBy('locations.id', 'locations.name')
                    ->orderByDesc('latest_created_at')
                    ->orderByDesc('latest_id')
                    ->limit($limit)
                    ->get()
                    ->map(fn ($location) => [
                        'value' => $location->id,
                        'label' => $location->name,
                    ])
                    ->values(),
            ];
        });
    }

    public function deleteForScanner(User $user, int $id): void
    {
        $scanResult = ScanResult::query()
            ->forCategory($user->stoCategory())
            ->findOrFail($id);
        Gate::forUser($user)->authorize('delete', $scanResult);

        $this->deleteWithAudit(
            $scanResult,
            $user,
            BarcodeDeleteHistoryService::SOURCE_SCAN_HISTORY,
        );
    }

    public function updateByAdmin(
        User $admin,
        int $id,
        array $payload,
        string $category = StoCategory::RAW_MATERIAL,
    ): ScanResult {
        $updated = DB::transaction(function () use ($admin, $id, $payload, $category) {
            $scanResult = ScanResult::query()
                ->forCategory($category)
                ->findOrFail($id);
            Gate::forUser($admin)->authorize('update', $scanResult);

            $oldValues = $this->auditValues($scanResult);
            $stoCode = $this->activeStoService->active();
            if (! $stoCode) {
                throw new \Exception(ActiveStoService::NO_ACTIVE_STO_MESSAGE);
            }
            $location = $this->resolveLocation($admin, $payload['plant_id'], $payload['location_name'], $category);

            $scanResult->forceFill($this->manualScanAttributes($payload, $stoCode, $location, $category));
            $scanResult->created_at = Carbon::parse($payload['created_at']);
            $scanResult->save();
            $scanResult->refresh();

            $newValues = $this->auditValues($scanResult);
            $hasChanges = false;

            foreach ($newValues as $field => $newValue) {
                $oldValue = $oldValues[$field] ?? null;
                if ((string) $oldValue !== (string) $newValue) {
                    $hasChanges = true;
                    $this->logFieldChange($scanResult, $admin->id, $field, $oldValue, $newValue);
                }
            }

            if ($hasChanges) {
                $this->activityLog->record($admin, 'scan.updated', $scanResult, $oldValues, $newValues);

                // Jika barcode/plant/location berubah, hapus validasi di kombinasi lama dan baru
                if (
                    $oldValues['barcode_material'] !== $newValues['barcode_material'] ||
                    $oldValues['plant_id'] !== $newValues['plant_id'] ||
                    $oldValues['location_id'] !== $newValues['location_id']
                ) {
                    $this->clearMaterialDoubleValidation(
                        $oldValues['barcode_material'],
                        $oldValues['plant_id'],
                        $oldValues['location_id'],
                        $oldValues['sto_code_id'],
                        $category,
                    );
                }

                $this->clearMaterialDoubleValidation(
                    $newValues['barcode_material'],
                    $newValues['plant_id'],
                    $newValues['location_id'],
                    $newValues['sto_code_id'],
                    $category,
                );
            }

            return $scanResult->refresh();
        });

        OverviewService::forgetAdminDashboardCache();

        return $updated;
    }

    public function storeByAdmin(
        User $admin,
        array $payload,
        string $category = StoCategory::RAW_MATERIAL,
    ): array {
        $stoCode = $this->activeStoService->active();
        if (! $stoCode) {
            return [
                'success' => false,
                'status' => 422,
                'message' => ActiveStoService::NO_ACTIVE_STO_MESSAGE,
            ];
        }
        $barcodeMaterial = strtoupper(trim($payload['barcode_material']));
        $locationId = $payload['location_id'] ?? Location::query()
            ->where('plant_id', $payload['plant_id'])
            ->where('category', $category)
            ->where('name', trim((string) $payload['location_name']))
            ->value('id');

        $duplicateCount = ($payload['location_id'] ?? null) !== null || $locationId !== null
            ? $this->duplicateCount($barcodeMaterial, $payload['plant_id'] ?? null, $locationId, $category)
            : 0;
        if ($duplicateCount > 0 && empty($payload['force_save'])) {
            $parsed = $this->barcodeParser->parse($payload['barcode_raw'] ?? $barcodeMaterial.'|LOT|1', $category);
            $matName = $parsed['valid'] ? $parsed['material_name'] : ($payload['material_name'] ?? '-');

            return [
                'success' => false,
                'status' => 409,
                'duplicate' => true,
                'message' => "Barcode {$barcodeMaterial} (Material: {$matName}) sudah pernah discan sebanyak {$duplicateCount} kali. Tetap simpan?",
            ];
        }

        $scanResult = DB::transaction(function () use ($admin, $payload, $stoCode, $barcodeMaterial, $category) {
            $location = $this->resolveLocation($admin, $payload['plant_id'], $payload['location_name'], $category);
            $scanResult = new ScanResult($this->manualScanAttributes($payload, $stoCode, $location, $category));
            $scanResult->created_at = Carbon::parse($payload['created_at']);
            $scanResult->updated_at = now();
            $scanResult->save();

            $this->logSnapshot($scanResult, $admin->id, 'created', newValue: $scanResult->toArray());
            $this->activityLog->record($admin, 'scan.created', $scanResult, newValues: $this->auditValues($scanResult));

            $this->clearMaterialDoubleValidation(
                $barcodeMaterial,
                $payload['plant_id'],
                $location->id,
                $stoCode->id,
                $category,
            );

            return $scanResult;
        });

        Cache::forget("user_{$scanResult->user_id}_{$category}_history_filters");
        Cache::forget("scan_results_total_count_{$category}_{$stoCode->id}");
        OverviewService::forgetAdminDashboardCache();

        return [
            'success' => true,
            'message' => 'Data scan berhasil ditambahkan.',
            'data' => $this->serializeScan($scanResult->load(['user', 'plant', 'location'])),
        ];
    }

    public function storeMaterialDoubleScan(
        User $admin,
        array $payload,
        string $category = StoCategory::RAW_MATERIAL,
    ): array {
        $activeSto = $this->activeStoService->active();

        if (! $activeSto) {
            return [
                'success' => false,
                'status' => 422,
                'message' => ActiveStoService::NO_ACTIVE_STO_MESSAGE,
            ];
        }

        $parsed = $this->barcodeParser->parse($payload['qr'], $category);

        if (! $parsed['valid']) {
            return [
                'success' => false,
                'status' => 422,
                'message' => $parsed['message'],
            ];
        }

        $expectedBarcode = strtoupper(trim($payload['barcode_material']));
        if ($parsed['barcode_material'] !== $expectedBarcode) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'QR yang discan tidak sesuai dengan barcode material pada baris Material Double.',
            ];
        }

        $duplicateCount = $this->duplicateCount(
            $parsed['barcode_material'],
            $payload['plant_id'],
            $payload['location_id'],
            $category,
        );
        if ($duplicateCount > 0 && empty($payload['force_save'])) {
            return [
                'success' => false,
                'status' => 409,
                'duplicate' => true,
                'message' => "Barcode {$parsed['barcode_material']} (Material: {$parsed['material_name']}) sudah pernah discan sebanyak {$duplicateCount} kali. Tetap simpan?",
            ];
        }

        $scanResult = DB::transaction(function () use ($admin, $payload, $activeSto, $parsed, $category) {
            $location = Location::query()
                ->whereKey($payload['location_id'])
                ->where('plant_id', $payload['plant_id'])
                ->where('category', $category)
                ->firstOrFail();

            $shapeCode = $parsed['shape_code'];
            $shapeKey = ShapeFormatter::shapeKey($shapeCode);

            $scanResult = ScanResult::create([
                'user_id' => $admin->id,
                'sto_code_id' => $activeSto->id,
                'category' => $category,
                'plant_id' => $payload['plant_id'],
                'location_id' => $location->id,
                'sto_code' => $activeSto->code,
                'barcode_raw' => $payload['qr'],
                'barcode_material' => $parsed['barcode_material'],
                'lot_number' => $parsed['lot_number'],
                'qty' => $parsed['qty'],
                'material_code' => $parsed['material_code'],
                'material_name' => $parsed['material_name'],
                'shape_code' => $shapeCode,
                'shape_name' => $parsed['shape_name'],
                'thickness' => $shapeKey === 'flat' ? $parsed['thickness'] : null,
                'width' => $shapeKey === 'flat' ? $parsed['width'] : null,
                'diameter' => $shapeKey === 'round' ? $parsed['diameter'] : null,
                'd_inner' => $shapeKey === 'hollow' ? ($parsed['d_inner'] ?? null) : null,
                'd_outer' => $shapeKey === 'hollow' ? ($parsed['d_outer'] ?? null) : null,
                'length' => $parsed['length'],
                'unit_kg' => $parsed['unit_kg'] ?? null,
                'total_kg' => $parsed['total_kg'] ?? null,
                'keterangan' => $this->defaultKeterangan(),
                'scan_source' => 'material_double_scan',
            ]);

            $this->logSnapshot($scanResult, $admin->id, 'created', newValue: $scanResult->toArray());
            $this->activityLog->record($admin, 'scan.created', $scanResult, newValues: $this->auditValues($scanResult));

            $this->clearMaterialDoubleValidation(
                $parsed['barcode_material'],
                $payload['plant_id'],
                $location->id,
                $activeSto->id,
                $category,
            );

            return $scanResult;
        });

        OverviewService::forgetAdminDashboardCache();

        return [
            'success' => true,
            'message' => 'Scan Material Double berhasil disimpan.',
            'data' => $this->serializeScan($scanResult->load(['user', 'plant', 'location'])),
        ];
    }

    public function deleteByAdmin(
        User $admin,
        int $id,
        string $category = StoCategory::RAW_MATERIAL,
    ): void {
        $scanResult = ScanResult::query()->forCategory($category)->findOrFail($id);
        Gate::forUser($admin)->authorize('delete', $scanResult);

        $this->deleteWithAudit(
            $scanResult,
            $admin,
            BarcodeDeleteHistoryService::SOURCE_ADMIN_SCAN_RESULTS,
        );
    }

    public function deleteFromMaterialDouble(User $validator, int $id): void
    {
        // Material Double is a Raw Material-only module.
        $scanResult = ScanResult::query()->forCategory(StoCategory::RAW_MATERIAL)->findOrFail($id);
        Gate::forUser($validator)->authorize('deleteFromMaterialDouble', $scanResult);

        $this->deleteWithAudit(
            $scanResult,
            $validator,
            BarcodeDeleteHistoryService::SOURCE_MATERIAL_DOUBLE,
        );
    }

    public function serializeScan(ScanResult $scanResult): array
    {
        return [
            'id' => $scanResult->id,
            'user_id' => $scanResult->user_id,
            'sto_code_id' => $scanResult->sto_code_id,
            'category' => $scanResult->category ?? StoCategory::RAW_MATERIAL,
            'plant_id' => $scanResult->plant_id,
            'location_id' => $scanResult->location_id,
            'barcode_raw' => $scanResult->barcode_raw,
            'barcode_material' => $scanResult->barcode_material,
            'material_code' => $scanResult->material_code,
            'material_name' => $scanResult->material_name,
            'shape_code' => $scanResult->shape_code,
            'shape_name' => $scanResult->shape_name,
            'thickness' => $scanResult->thickness,
            'width' => $scanResult->width,
            'diameter' => $scanResult->diameter,
            'd_inner' => $scanResult->d_inner,
            'd_outer' => $scanResult->d_outer,
            'length' => $scanResult->length,
            'lot_number' => $scanResult->lot_number,
            'qty' => $scanResult->qty,
            'unit_kg' => $scanResult->unit_kg,
            'total_kg' => $scanResult->total_kg,
            'sto_code' => $scanResult->sto_code,
            'keterangan' => $scanResult->keterangan,
            'scan_source' => $scanResult->scan_source,
            'plant' => $scanResult->plant?->name,
            'location' => $scanResult->location?->name,
            'created_at' => $scanResult->created_at?->format('Y-m-d H:i:s'),
            'time' => $scanResult->created_at?->format('H:i:s'),
            'size' => $scanResult->size,
            'display_size' => $scanResult->size,
            'recent_detail' => $scanResult->recent_detail,
        ];
    }

    public function serializeScanForDatatable(ScanResult $scanResult): array
    {
        return [
            'id' => $scanResult->id,
            'barcode_material' => $scanResult->barcode_material,
            'material_code' => $scanResult->material_code,
            'material_name' => $scanResult->material_name,
            'shape_code' => $scanResult->shape_code,
            'shape_name' => $scanResult->shape_name,
            'thickness' => $scanResult->thickness,
            'width' => $scanResult->width,
            'diameter' => $scanResult->diameter,
            'd_inner' => $scanResult->d_inner,
            'd_outer' => $scanResult->d_outer,
            'length' => $scanResult->length,
            'size' => $scanResult->size,
            'lot_number' => $scanResult->lot_number,
            'qty' => $scanResult->qty,
            'unit_kg' => $scanResult->unit_kg,
            'total_kg' => $scanResult->total_kg,
            'sto_code' => $scanResult->sto_code,
            'keterangan' => $scanResult->keterangan,
            'created_at' => $scanResult->created_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function deleteWithAudit(
        ScanResult $scanResult,
        User $actor,
        string $source,
        ?string $reason = null,
    ): void {
        DB::transaction(function () use ($scanResult, $actor, $source, $reason) {
            $scanResult = ScanResult::withoutGlobalScope('active_sto')
                ->with(['user', 'plant', 'location'])
                ->lockForUpdate()
                ->findOrFail($scanResult->id);
            $oldValues = $scanResult->toArray();

            $this->deleteHistory->create($scanResult, $actor, $source, $reason);
            $this->logSnapshot($scanResult, $actor->id, 'deleted', oldValue: $oldValues);
            $this->activityLog->recordOrFail(
                $actor,
                'scan.deleted',
                $scanResult,
                oldValues: $oldValues,
                metadata: ['deletion_source' => $source, 'deletion_reason' => $reason],
            );
            $scanResult->delete();

            $cat = $scanResult->category ?? StoCategory::RAW_MATERIAL;
            Cache::forget("user_{$scanResult->user_id}_{$cat}_history_filters");
            Cache::forget("scan_results_total_count_{$cat}_".($scanResult->sto_code_id ?? 0));
            OverviewService::forgetAdminDashboardCache();
        });
    }

    private function resolveLocation(
        User $actor,
        int $plantId,
        string $locationName,
        string $category = StoCategory::RAW_MATERIAL,
    ): Location {
        return $this->locationService->resolveForScan($actor, $plantId, $locationName, $category);
    }

    private function manualScanAttributes(
        array $payload,
        StoCode $stoCode,
        Location $location,
        string $category = StoCategory::RAW_MATERIAL,
    ): array {
        $shapeCode = strtoupper(trim((string) $payload['shape_code']));
        $shapeKey = ShapeFormatter::shapeKey($shapeCode, $payload['shape_name'] ?? null);
        $shapeName = ShapeFormatter::name($shapeCode, $payload['shape_name'] ?? null);
        $attributes = [
            'user_id' => $payload['user_id'],
            'sto_code_id' => $stoCode->id,
            'category' => $category,
            'plant_id' => $payload['plant_id'],
            'location_id' => $location->id,
            'sto_code' => $stoCode->code,
            'barcode_raw' => $payload['barcode_raw'],
            'barcode_material' => strtoupper($payload['barcode_material']),
            'lot_number' => $payload['lot_number'],
            'qty' => $payload['qty'],
            'material_code' => strtoupper($payload['material_code']),
            'material_name' => $payload['material_name'],
            'shape_code' => $shapeCode,
            'shape_name' => $shapeName,
            'thickness' => $shapeKey === 'flat' ? $payload['thickness'] : null,
            'width' => $shapeKey === 'flat' ? $payload['width'] : null,
            'diameter' => $shapeKey === 'round' ? $payload['diameter'] : null,
            'd_inner' => $shapeKey === 'hollow' ? ($payload['d_inner'] ?? null) : null,
            'd_outer' => $shapeKey === 'hollow' ? ($payload['d_outer'] ?? null) : null,
            'length' => $payload['length'],
            'keterangan' => $payload['keterangan'],
            'scan_source' => $payload['scan_source'] ?? 'admin',
        ];
        $weights = $this->materialWeight->tryCalculateForAttributes($attributes);
        $attributes['unit_kg'] = $weights['unit_kg'];
        $attributes['total_kg'] = $weights['total_kg'];

        return $attributes;
    }

    private function auditValues(ScanResult $scanResult): array
    {
        return [
            'user_id' => $scanResult->user_id,
            'sto_code_id' => $scanResult->sto_code_id,
            'category' => $scanResult->category ?? StoCategory::RAW_MATERIAL,
            'plant_id' => $scanResult->plant_id,
            'location_id' => $scanResult->location_id,
            'sto_code' => $scanResult->sto_code,
            'barcode_raw' => $scanResult->barcode_raw,
            'barcode_material' => $scanResult->barcode_material,
            'lot_number' => $scanResult->lot_number,
            'qty' => $scanResult->qty,
            'unit_kg' => $scanResult->unit_kg,
            'total_kg' => $scanResult->total_kg,
            'material_code' => $scanResult->material_code,
            'material_name' => $scanResult->material_name,
            'shape_code' => $scanResult->shape_code,
            'shape_name' => $scanResult->shape_name,
            'thickness' => $scanResult->thickness,
            'width' => $scanResult->width,
            'diameter' => $scanResult->diameter,
            'd_inner' => $scanResult->d_inner,
            'd_outer' => $scanResult->d_outer,
            'length' => $scanResult->length,
            'keterangan' => $scanResult->keterangan,
            'scan_source' => $scanResult->scan_source,
            'created_at' => $scanResult->created_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function logFieldChange(ScanResult $scanResult, int $userId, string $field, mixed $oldValue, mixed $newValue): void
    {
        ScanResultLog::create([
            'scan_result_id' => $scanResult->id,
            'user_id' => $userId,
            'action' => 'updated',
            'field_name' => $field,
            'old_value' => is_scalar($oldValue) || $oldValue === null ? $oldValue : json_encode($oldValue),
            'new_value' => is_scalar($newValue) || $newValue === null ? $newValue : json_encode($newValue),
        ]);
    }

    private function logSnapshot(
        ScanResult $scanResult,
        int $userId,
        string $action,
        ?array $oldValue = null,
        ?array $newValue = null,
    ): void {
        ScanResultLog::create([
            'scan_result_id' => $scanResult->id,
            'user_id' => $userId,
            'action' => $action,
            'field_name' => null,
            'old_value' => $oldValue ? json_encode($oldValue) : null,
            'new_value' => $newValue ? json_encode($newValue) : null,
        ]);
    }

    private function defaultKeterangan(): string
    {
        return (string) config('sto.default_keterangan', 'OK');
    }

    private function clearMaterialDoubleValidation(
        string $barcodeMaterial,
        int $plantId,
        int $locationId,
        int $stoCodeId,
        string $category = StoCategory::RAW_MATERIAL,
    ): void {
        MaterialDoubleValidation::query()
            ->where('sto_code_id', $stoCodeId)
            ->where('category', $category)
            ->where('barcode_material', strtoupper(trim($barcodeMaterial)))
            ->where('plant_id', $plantId)
            ->where('location_id', $locationId)
            ->delete();
    }
}

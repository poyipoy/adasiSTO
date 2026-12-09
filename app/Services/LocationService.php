<?php

namespace App\Services;

use App\Exceptions\LocationDeletionBlockedException;
use App\Models\BarcodeRequest;
use App\Models\Location;
use App\Models\RackConfirmation;
use App\Models\RackConfirmationHistory;
use App\Models\ScanResult;
use App\Models\User;
use App\Support\StoCategory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LocationService
{
    public function __construct(private ActivityLogService $activityLog) {}

    public function create(User $actor, array $attributes, string $action = 'master.location.created'): Location
    {
        return DB::transaction(function () use ($actor, $attributes, $action) {
            $location = Location::create($this->attributes($attributes, $actor));

            $this->activityLog->recordOrFail(
                $actor,
                $action,
                $location,
                newValues: $location->toArray(),
            );

            Cache::forget('sidebar_badges');
            OverviewService::forgetAdminDashboardCache();

            return $location;
        });
    }

    public function update(User $actor, Location $location, array $attributes): Location
    {
        $updated = DB::transaction(function () use ($actor, $location, $attributes) {
            $location = Location::query()->lockForUpdate()->findOrFail($location->id);
            $newCategory = StoCategory::normalize($attributes['category'] ?? ($location->category ?? StoCategory::RAW_MATERIAL));

            if (($location->category ?? StoCategory::RAW_MATERIAL) !== $newCategory) {
                $this->assertNotInUse(
                    $location,
                    'Kategori lokasi tidak dapat diubah karena sudah digunakan untuk scan.',
                    'Kategori lokasi tidak dapat diubah karena sudah digunakan pada Request Barcode.',
                    'Kategori lokasi tidak dapat diubah karena memiliki riwayat Konfirmasi Rak.'
                );
                $this->deletePlaceholderConfirmations($location);
            }

            $oldValues = $location->toArray();
            $location->update([
                'name' => trim((string) $attributes['name']),
                'old_location_name' => $this->nullableString($attributes['old_location_name'] ?? null),
                'description' => $this->nullableString($attributes['description'] ?? null),
                'warehouse' => $this->nullableString($attributes['warehouse'] ?? null),
                'plant_id' => (int) $attributes['plant_id'],
                'category' => $newCategory,
                'is_active' => array_key_exists('is_active', $attributes) ? (bool) $attributes['is_active'] : $location->is_active,
            ]);

            $fresh = $location->fresh();
            $this->activityLog->record($actor, 'master.location.updated', $location, $oldValues, $fresh->toArray());

            return $fresh;
        });

        Cache::forget('sidebar_badges');
        OverviewService::forgetAdminDashboardCache();

        return $updated;
    }

    public function resolveForScan(
        User $actor,
        int $plantId,
        string $name,
        string $category = StoCategory::RAW_MATERIAL,
    ): Location {
        return DB::transaction(function () use ($actor, $plantId, $name, $category) {
            $normalizedName = trim($name);
            $normalizedCategory = StoCategory::normalize($category);
            $location = Location::query()
                ->where('plant_id', $plantId)
                ->where('category', $normalizedCategory)
                ->where('name', $normalizedName)
                ->lockForUpdate()
                ->first();

            if (! $location) {
                return $this->create($actor, [
                    'plant_id' => $plantId,
                    'category' => $normalizedCategory,
                    'name' => $normalizedName,
                    'is_active' => true,
                ], 'location.created_from_scan');
            }

            if (! $location->is_active) {
                $oldValues = $location->toArray();
                $location->update(['is_active' => true]);
                $this->activityLog->recordOrFail(
                    $actor,
                    'location.reactivated_from_scan',
                    $location,
                    oldValues: $oldValues,
                    newValues: $location->fresh()->toArray(),
                );
                Cache::forget('sidebar_badges');
                OverviewService::forgetAdminDashboardCache();
            }

            return $location;
        });
    }

    public function delete(User $actor, Location $location, string $action): void
    {
        DB::transaction(function () use ($actor, $location, $action) {
            $location = Location::query()->lockForUpdate()->findOrFail($location->id);
            $this->assertCanDelete($location);
            $this->deletePlaceholderConfirmations($location);

            $oldValues = $location->toArray();

            $this->activityLog->recordOrFail($actor, $action, $location, oldValues: $oldValues);
            $location->delete();
        });

        Cache::forget('sidebar_badges');
        OverviewService::forgetAdminDashboardCache();
    }

    private function assertCanDelete(Location $location): void
    {
        $this->assertNotInUse(
            $location,
            'Lokasi tidak dapat dihapus karena sudah digunakan untuk scan. Nonaktifkan lokasi jika tidak lagi digunakan.',
            'Lokasi tidak dapat dihapus karena sudah digunakan pada Request Barcode. Nonaktifkan lokasi jika tidak lagi digunakan.',
            'Lokasi tidak dapat dihapus karena memiliki riwayat Konfirmasi Rak. Nonaktifkan lokasi untuk menjaga histori audit.',
        );
    }

    private function assertNotInUse(
        Location $location,
        string $scanMessage,
        string $requestMessage,
        string $rackMessage,
    ): void {
        if (ScanResult::query()
            ->withoutGlobalScope('active_sto')
            ->where('location_id', $location->id)
            ->exists()) {
            throw new LocationDeletionBlockedException($scanMessage);
        }

        if (BarcodeRequest::query()->where('location_id', $location->id)->exists()) {
            throw new LocationDeletionBlockedException($requestMessage);
        }

        $hasRackHistory = RackConfirmationHistory::query()
            ->where('location_id', $location->id)
            ->exists();
        $hasProcessedConfirmation = RackConfirmation::query()
            ->where('location_id', $location->id)
            ->where(function ($query) {
                $query->where('status', '!=', RackConfirmation::STATUS_PENDING)
                    ->orWhereNotNull('finished_by_user_id')
                    ->orWhereNotNull('finished_at')
                    ->orWhereNotNull('validated_by_user_id')
                    ->orWhereNotNull('validated_at')
                    ->orWhereNotNull('confirmed_by_user_id')
                    ->orWhereNotNull('confirmed_at')
                    ->orWhereNotNull('note');
            })
            ->exists();

        if ($hasRackHistory || $hasProcessedConfirmation) {
            throw new LocationDeletionBlockedException($rackMessage);
        }
    }

    private function deletePlaceholderConfirmations(Location $location): void
    {
        // A pending row without history is only a workflow placeholder.
        RackConfirmation::query()
            ->where('location_id', $location->id)
            ->where('status', RackConfirmation::STATUS_PENDING)
            ->whereNull('finished_by_user_id')
            ->whereNull('finished_at')
            ->whereNull('validated_by_user_id')
            ->whereNull('validated_at')
            ->whereNull('confirmed_by_user_id')
            ->whereNull('confirmed_at')
            ->whereNull('note')
            ->whereDoesntHave('histories')
            ->delete();
    }

    private function attributes(array $attributes, User $actor): array
    {
        return [
            'plant_id' => (int) $attributes['plant_id'],
            'category' => StoCategory::normalize($attributes['category'] ?? null),
            'name' => trim((string) $attributes['name']),
            'old_location_name' => $this->nullableString($attributes['old_location_name'] ?? null),
            'description' => $this->nullableString($attributes['description'] ?? null),
            'warehouse' => $this->nullableString($attributes['warehouse'] ?? null),
            'is_active' => array_key_exists('is_active', $attributes) ? (bool) $attributes['is_active'] : true,
            'created_by_user_id' => $actor->id,
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}

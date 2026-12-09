<?php

namespace App\Policies;

use App\Models\ScanResult;
use App\Models\User;
use App\Support\StoCategory;
use Illuminate\Auth\Access\Response;

class ScanResultPolicy
{
    public function view(User $user, ScanResult $scanResult): Response
    {
        $isOwner = $scanResult->user_id === $user->id
            && ($scanResult->category ?? StoCategory::RAW_MATERIAL) === $user->stoCategory();

        return $user->isAdmin() || $isOwner
            ? Response::allow()
            : Response::deny('Anda tidak memiliki akses untuk melihat data ini.');
    }

    public function update(User $user, ScanResult $scanResult): Response
    {
        return $user->isAdmin()
            ? Response::allow()
            : Response::deny('Anda tidak memiliki akses untuk mengubah data ini.');
    }

    public function delete(User $user, ScanResult $scanResult): Response
    {
        $isOwner = $scanResult->user_id === $user->id
            && ($scanResult->category ?? StoCategory::RAW_MATERIAL) === $user->stoCategory();

        return $user->isAdmin() || $isOwner
            ? Response::allow()
            : Response::deny('Anda tidak memiliki akses untuk menghapus data ini.');
    }

    public function deleteFromMaterialDouble(User $user, ScanResult $scanResult): Response
    {
        $allowed = ($scanResult->category ?? StoCategory::RAW_MATERIAL) === StoCategory::RAW_MATERIAL
            && $user->canAccessMaterialDouble();

        return $allowed
            ? Response::allow()
            : Response::deny('Anda tidak memiliki akses untuk menghapus data Material Double.');
    }
}

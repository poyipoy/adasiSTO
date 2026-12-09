<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

final class StoCategory
{
    public const RAW_MATERIAL = 'raw_material';

    public const FINISHED_GOOD = 'finished_good';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::RAW_MATERIAL,
            self::FINISHED_GOOD,
        ];
    }

    public static function isValid(?string $category): bool
    {
        return in_array($category, self::all(), true);
    }

    public static function normalize(?string $category, string $default = self::RAW_MATERIAL): string
    {
        return self::isValid($category) ? (string) $category : $default;
    }

    public static function forUser(?User $user): string
    {
        return $user?->isScannerFg() ? self::FINISHED_GOOD : self::RAW_MATERIAL;
    }

    public static function fromRequest(Request $request): string
    {
        $attribute = $request->attributes->get('sto_category');
        if (is_string($attribute) && self::isValid($attribute)) {
            return $attribute;
        }

        return $request->routeIs('admin.fg.*')
            ? self::FINISHED_GOOD
            : self::RAW_MATERIAL;
    }

    public static function label(string $category): string
    {
        return match ($category) {
            self::FINISHED_GOOD => 'Finished Good',
            default => 'Raw Material',
        };
    }
}

<?php

namespace App\Services;

use App\Models\MasterMaterial;
use InvalidArgumentException;

class MaterialWeightService
{
    public const FACTORS = [
        'flat_steel' => 0.00785,
        'flat_aluminium' => 0.00273,
        'round_hollow' => 0.006167,
    ];

    /**
     * @param  array<string, mixed>  $dimensions
     * @return array{unit_kg: float, total_kg: float, factor: float}
     */
    public function calculate(
        string $shape,
        array $dimensions,
        string $densityProfile = MasterMaterial::DENSITY_STEEL,
        int $quantity = 1,
    ): array {
        $originalShape = $shape;
        $shape = ShapeFormatter::shapeKey($shape, $shape);
        if ($shape === null) {
            throw new InvalidArgumentException("Shape tidak valid: {$originalShape}");
        }
        $densityProfile = strtolower(trim($densityProfile)) === MasterMaterial::DENSITY_ALUMINIUM
            ? MasterMaterial::DENSITY_ALUMINIUM
            : MasterMaterial::DENSITY_STEEL;

        $requiredFields = match ($shape) {
            'flat' => ['thickness', 'width', 'length'],
            'round' => ['d_outer', 'length'],
            'hollow' => ['d_inner', 'd_outer', 'length'],
        };

        foreach ($requiredFields as $field) {
            $val = $dimensions[$field] ?? null;
            if ($val === null || $val === '' || ! is_numeric($val) || (float) $val <= 0) {
                throw new InvalidArgumentException("Dimensi '{$field}' harus angka > 0.");
            }
        }

        $thickness = (float) ($dimensions['thickness'] ?? 0);
        $inner = (float) ($dimensions['d_inner'] ?? 0);
        $outer = (float) ($dimensions['d_outer'] ?? 0);
        $width = (float) ($dimensions['width'] ?? 0);
        $length = (float) ($dimensions['length'] ?? 0);

        if ($shape === 'hollow' && $inner >= $outer) {
            throw new InvalidArgumentException('d_inner harus lebih kecil dari d_outer.');
        }

        if ($shape === 'flat') {
            $factor = $densityProfile === MasterMaterial::DENSITY_ALUMINIUM
                ? self::FACTORS['flat_aluminium']
                : self::FACTORS['flat_steel'];
            $rawWeight = ($thickness * $width * $length * $factor) / 1000;
        } elseif ($shape === 'round') {
            $factor = self::FACTORS['round_hollow'];
            $rawWeight = ($outer * $outer * $length * $factor) / 1000;
        } else {
            $factor = self::FACTORS['round_hollow'];
            $rawWeight = (((($outer * $outer) - ($inner * $inner)) * $length * $factor) / 1000);
        }

        $unitKg = round($rawWeight, 4, PHP_ROUND_HALF_UP);
        $totalKg = round($unitKg * max(1, $quantity), 4, PHP_ROUND_HALF_UP);

        return [
            'unit_kg' => $unitKg,
            'total_kg' => $totalKg,
            'factor' => $factor,
        ];
    }

    /**
     * Safely compute weight from scan/request attributes, returning nulls for incomplete legacy rows.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{unit_kg: float|null, total_kg: float|null}
     */
    public function tryCalculateForAttributes(
        array $attributes,
        ?string $densityProfile = null,
        ?int $quantity = null,
    ): array {
        $shape = strtolower(ShapeFormatter::name(
            $attributes['shape_code'] ?? null,
            $attributes['shape_name'] ?? null,
        ));

        $resolvedDensity = $densityProfile ?? $this->resolveDensityProfile(
            $attributes['material_code'] ?? null,
            $attributes['material_name'] ?? null,
        );

        $qty = max(1, (int) ($quantity ?? ($attributes['qty'] ?? 1)));

        $dimensions = match ($shape) {
            'flat' => [
                'thickness' => $attributes['thickness'] ?? null,
                'width' => $attributes['width'] ?? null,
                'length' => $attributes['length'] ?? null,
            ],
            'round' => [
                'd_outer' => $attributes['d_outer'] ?? $attributes['diameter'] ?? null,
                'length' => $attributes['length'] ?? null,
            ],
            'hollow' => [
                'd_inner' => $attributes['d_inner'] ?? null,
                'd_outer' => $attributes['d_outer'] ?? null,
                'length' => $attributes['length'] ?? null,
            ],
            default => [],
        };

        try {
            $result = $this->calculate($shape, $dimensions, $resolvedDensity, $qty);

            return [
                'unit_kg' => $result['unit_kg'],
                'total_kg' => $result['total_kg'],
            ];
        } catch (InvalidArgumentException) {
            return [
                'unit_kg' => null,
                'total_kg' => null,
            ];
        }
    }

    public function resolveDensityProfile(?string $materialCode, ?string $materialName = null): string
    {
        $code = strtoupper(trim((string) $materialCode));
        if ($code !== '') {
            $material = MasterMaterial::query()
                ->where('material_code', $code)
                ->first(['material_code', 'material_name', 'density_profile']);

            if ($material) {
                return $material->densityProfile();
            }
        }

        if (
            in_array($code, MasterMaterial::ALUMINIUM_CODES, true)
            || str_contains(strtolower((string) $materialName), 'aluminium')
        ) {
            return MasterMaterial::DENSITY_ALUMINIUM;
        }

        return MasterMaterial::DENSITY_STEEL;
    }

    public static function formatSize(
        ?string $shapeCode,
        ?int $thickness,
        ?int $width,
        ?int $diameter,
        ?int $dInner,
        ?int $dOuter,
        ?int $length,
        bool $includeHollowLabels = true,
    ): string {
        $shapeKey = ShapeFormatter::shapeKey($shapeCode);
        $fmt = static fn (?int $value): string => $value === null ? '-' : (string) $value;

        if ($shapeKey === 'flat') {
            return "{$fmt($thickness)} x {$fmt($width)} x {$fmt($length)}";
        }

        if ($shapeKey === 'round') {
            return "\u{2300}{$fmt($diameter)} x {$fmt($length)}";
        }

        if ($shapeKey === 'hollow') {
            if ($dOuter !== null || $dInner !== null) {
                return $includeHollowLabels
                    ? "OD {$fmt($dOuter)} x ID {$fmt($dInner)} x {$fmt($length)}"
                    : "{$fmt($dOuter)} x {$fmt($dInner)} x {$fmt($length)}";
            }

            if ($thickness !== null || $width !== null) {
                return "{$fmt($thickness)} x {$fmt($width)} x {$fmt($length)}";
            }

            return $includeHollowLabels
                ? "OD - x ID - x {$fmt($length)}"
                : "- x - x {$fmt($length)}";
        }

        return '-';
    }

    public static function formatKg(float|int|string|null $value, int $decimals = 4): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $numeric = round((float) $value, $decimals, PHP_ROUND_HALF_UP);
        $formatted = number_format($numeric, $decimals, '.', '');
        $trimmed = rtrim(rtrim($formatted, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }
}

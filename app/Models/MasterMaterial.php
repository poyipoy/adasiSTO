<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MasterMaterial extends Model
{
    use HasFactory;

    public const DENSITY_STEEL = 'steel';

    public const DENSITY_ALUMINIUM = 'aluminium';

    public const DENSITY_PROFILE_OPTIONS = [
        'Alloy Steel',
        'Carbon Steel',
        'High Speed Tool Steel',
        'Tool Steel',
        'Honed Tube Steel',
        'Other',
        self::DENSITY_ALUMINIUM,
        self::DENSITY_STEEL,
    ];

    public const ALUMINIUM_CODES = ['6B', '6C', '6D', '6E'];

    protected $fillable = ['material_code', 'material_name', 'density_profile', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function densityProfile(): string
    {
        $profile = strtolower(trim((string) $this->density_profile));
        $code = strtoupper(trim((string) $this->material_code));
        $name = strtolower((string) $this->material_name);

        if (
            $profile === self::DENSITY_ALUMINIUM
            || in_array($code, self::ALUMINIUM_CODES, true)
            || str_contains($name, 'aluminium')
        ) {
            return self::DENSITY_ALUMINIUM;
        }

        return self::DENSITY_STEEL;
    }

    // ─── Static Helpers ───

    /**
     * Find a material by its code.
     * Returns null if not found or inactive.
     */
    public static function findByCode(string $code): ?self
    {
        return static::where('material_code', strtoupper($code))
            ->where('is_active', true)
            ->first();
    }

    // ─── Scopes ───

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}

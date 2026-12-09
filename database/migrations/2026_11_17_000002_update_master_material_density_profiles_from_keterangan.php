<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('master_materials', function (Blueprint $table) {
            $table->string('density_profile', 50)->default('Other')->change();
        });

        // Prioritas: Kolom F-G pada sheet "master material", fallback Kolom A-B, sisanya "Other".
        // Hanya memperbarui material yang sudah ada di database tanpa menambah material baru.
        $profileMap = [
            // Alloy Steel (F-G)
            '1A' => 'Alloy Steel',
            '1B' => 'Alloy Steel',
            '1C' => 'Alloy Steel',
            '1D' => 'Alloy Steel',
            '1E' => 'Alloy Steel',
            '1F' => 'Alloy Steel',
            '1H' => 'Alloy Steel',
            '1I' => 'Alloy Steel',
            '1J' => 'Alloy Steel',
            '2A' => 'Alloy Steel',
            '2B' => 'Alloy Steel',
            '2C' => 'Alloy Steel',
            '2D' => 'Alloy Steel',
            '2E' => 'Alloy Steel',
            '2F' => 'Alloy Steel',
            '2G' => 'Alloy Steel',
            '2H' => 'Alloy Steel',
            '2I' => 'Alloy Steel',
            '2J' => 'Alloy Steel',
            '2K' => 'Alloy Steel',
            '2L' => 'Alloy Steel',
            '2N' => 'Alloy Steel',
            '2O' => 'Alloy Steel',
            '2P' => 'Alloy Steel',
            '2Q' => 'Alloy Steel',
            '2S' => 'Alloy Steel',
            '3D' => 'Alloy Steel',
            '3E' => 'Alloy Steel',
            '3F' => 'Alloy Steel',
            '3H' => 'Alloy Steel',
            '4A' => 'Alloy Steel',
            '4B' => 'Alloy Steel',
            '4C' => 'Alloy Steel',
            '4E' => 'Alloy Steel',
            '4F' => 'Alloy Steel',
            '4G' => 'Alloy Steel',
            '4J' => 'Alloy Steel',
            '4K' => 'Alloy Steel',
            '4L' => 'Alloy Steel',
            '4M' => 'Alloy Steel',
            '5G' => 'Alloy Steel',
            '5H' => 'Alloy Steel',
            '5I' => 'Alloy Steel',
            '5J' => 'Alloy Steel',
            '5K' => 'Alloy Steel',
            '5P' => 'Alloy Steel',

            // High Speed Tool Steel (F-G)
            '3A' => 'High Speed Tool Steel',
            '3B' => 'High Speed Tool Steel',
            '3C' => 'High Speed Tool Steel',
            '3G' => 'High Speed Tool Steel',

            // Carbon Steel (F-G)
            '5B' => 'Carbon Steel',
            '5C' => 'Carbon Steel',
            '5O' => 'Carbon Steel',

            // Honed Tube Steel (F-G)
            '5M' => 'Honed Tube Steel',

            // Tool Steel (fallback A-B)
            '2M' => 'Tool Steel',
            '4O' => 'Tool Steel',

            // Other (F-G & fallback A-B)
            '4H' => 'Other',
            '5L' => 'Other',
            '6A' => 'Other',
            '6B' => 'Other',
            '6C' => 'Other',
            '6D' => 'Other',
            '6E' => 'Other',
            '7A' => 'Other',
            '7B' => 'Other',
        ];

        $byProfile = [];
        foreach ($profileMap as $code => $profile) {
            $byProfile[$profile][] = $code;
        }

        $now = now();
        foreach ($byProfile as $profile => $codes) {
            DB::table('master_materials')
                ->whereIn('material_code', $codes)
                ->update([
                    'density_profile' => $profile,
                    'updated_at' => $now,
                ]);
        }

        // Material di DB yang tidak ada pada sheet "master material" diset ke "Other"
        DB::table('master_materials')
            ->whereNotIn('material_code', array_keys($profileMap))
            ->update([
                'density_profile' => 'Other',
                'updated_at' => $now,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $now = now();

        DB::table('master_materials')
            ->where(function ($query) {
                $query->whereIn(DB::raw('UPPER(material_code)'), ['6B', '6C', '6D', '6E'])
                    ->orWhereRaw("LOWER(material_name) LIKE '%aluminium%'");
            })
            ->update([
                'density_profile' => 'aluminium',
                'updated_at' => $now,
            ]);

        DB::table('master_materials')
            ->whereNotIn('density_profile', ['steel', 'aluminium'])
            ->update([
                'density_profile' => 'steel',
                'updated_at' => $now,
            ]);
    }
};

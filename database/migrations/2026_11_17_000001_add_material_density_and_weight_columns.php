<?php

use App\Services\MaterialWeightService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('master_materials', function (Blueprint $table) {
            $table->string('density_profile', 20)->default('steel')->after('material_name');
        });

        DB::table('master_materials')
            ->where(function ($query) {
                $query->whereIn(DB::raw('UPPER(material_code)'), ['6B', '6C', '6D', '6E'])
                    ->orWhereRaw("LOWER(material_name) LIKE '%aluminium%'");
            })
            ->update(['density_profile' => 'aluminium']);

        Schema::table('scan_results', function (Blueprint $table) {
            $table->unsignedInteger('d_inner')->nullable()->after('diameter');
            $table->unsignedInteger('d_outer')->nullable()->after('d_inner');
            $table->decimal('unit_kg', 14, 4)->nullable()->after('qty');
            $table->decimal('total_kg', 14, 4)->nullable()->after('unit_kg');
        });

        Schema::table('barcode_requests', function (Blueprint $table) {
            $table->unsignedInteger('d_inner')->nullable()->after('diameter');
            $table->unsignedInteger('d_outer')->nullable()->after('d_inner');
        });

        Schema::table('barcode_delete_histories', function (Blueprint $table) {
            $table->unsignedInteger('d_inner')->nullable()->after('diameter');
            $table->unsignedInteger('d_outer')->nullable()->after('d_inner');
            $table->decimal('unit_kg', 14, 4)->nullable()->after('qty');
            $table->decimal('total_kg', 14, 4)->nullable()->after('unit_kg');
        });

        $this->backfillWeights();
    }

    public function down(): void
    {
        Schema::table('barcode_delete_histories', function (Blueprint $table) {
            $table->dropColumn(['d_inner', 'd_outer', 'unit_kg', 'total_kg']);
        });

        Schema::table('barcode_requests', function (Blueprint $table) {
            $table->dropColumn(['d_inner', 'd_outer']);
        });

        Schema::table('scan_results', function (Blueprint $table) {
            $table->dropColumn(['d_inner', 'd_outer', 'unit_kg', 'total_kg']);
        });

        Schema::table('master_materials', function (Blueprint $table) {
            $table->dropColumn('density_profile');
        });
    }

    private function backfillWeights(): void
    {
        $weightService = app(MaterialWeightService::class);
        $profiles = DB::table('master_materials')
            ->pluck('density_profile', 'material_code')
            ->mapWithKeys(fn ($profile, $code) => [strtoupper((string) $code) => (string) $profile])
            ->all();

        foreach (['scan_results', 'barcode_delete_histories'] as $table) {
            DB::table($table)
                ->select([
                    'id',
                    'material_code',
                    'material_name',
                    'shape_code',
                    'shape_name',
                    'thickness',
                    'width',
                    'diameter',
                    'd_inner',
                    'd_outer',
                    'length',
                    'qty',
                ])
                ->orderBy('id')
                ->chunkById(250, function ($rows) use ($table, $weightService, $profiles) {
                    foreach ($rows as $row) {
                        $code = strtoupper((string) ($row->material_code ?? ''));
                        $profile = $profiles[$code]
                            ?? (str_contains(strtolower((string) ($row->material_name ?? '')), 'aluminium') ? 'aluminium' : 'steel');

                        $calculated = $weightService->tryCalculateForAttributes([
                            'shape_code' => $row->shape_code,
                            'shape_name' => $row->shape_name,
                            'thickness' => $row->thickness,
                            'width' => $row->width,
                            'diameter' => $row->diameter,
                            'd_inner' => $row->d_inner,
                            'd_outer' => $row->d_outer,
                            'length' => $row->length,
                        ], $profile, (int) ($row->qty ?? 1));

                        if ($calculated['unit_kg'] !== null) {
                            DB::table($table)
                                ->where('id', $row->id)
                                ->update([
                                    'unit_kg' => $calculated['unit_kg'],
                                    'total_kg' => $calculated['total_kg'],
                                ]);
                        }
                    }
                });
        }
    }
};

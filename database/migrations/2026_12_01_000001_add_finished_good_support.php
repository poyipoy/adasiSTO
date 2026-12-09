<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 50)->default('scanner')->change();
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->string('category', 30)->default('raw_material')->after('plant_id');
            $table->unique(['plant_id', 'category', 'name'], 'locations_plant_category_name_unique');
            $table->index(['category', 'is_active', 'plant_id'], 'locations_category_active_plant_idx');
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique('locations_plant_id_name_unique');
        });

        Schema::table('scan_results', function (Blueprint $table) {
            $table->string('category', 30)->default('raw_material')->after('sto_code_id');
            $table->index(['sto_code_id', 'category', 'created_at'], 'scan_results_sto_cat_created_idx');
            $table->index(['sto_code_id', 'category', 'barcode_material', 'plant_id', 'location_id'], 'scan_results_sto_cat_dup_idx');
            $table->index(['user_id', 'category', 'created_at'], 'scan_results_user_cat_created_idx');
        });

        Schema::table('material_double_validations', function (Blueprint $table) {
            $table->string('category', 30)->default('raw_material')->after('sto_code_id');
            $table->unique(
                ['sto_code_id', 'category', 'barcode_material', 'plant_id', 'location_id'],
                'material_double_cat_unique_group'
            );
        });

        Schema::table('material_double_validations', function (Blueprint $table) {
            $table->dropUnique('material_double_unique_group');
        });

        Schema::table('barcode_delete_histories', function (Blueprint $table) {
            $table->string('category', 30)->default('raw_material')->after('sto_code_id');
            $table->index(['category', 'deleted_at'], 'barcode_delete_cat_deleted_idx');
        });
    }

    public function down(): void
    {
        Schema::table('barcode_delete_histories', function (Blueprint $table) {
            $table->dropIndex('barcode_delete_cat_deleted_idx');
            $table->dropColumn('category');
        });

        Schema::table('material_double_validations', function (Blueprint $table) {
            $table->unique(['sto_code_id', 'barcode_material', 'plant_id', 'location_id'], 'material_double_unique_group');
        });

        Schema::table('material_double_validations', function (Blueprint $table) {
            $table->dropUnique('material_double_cat_unique_group');
            $table->dropColumn('category');
        });

        Schema::table('scan_results', function (Blueprint $table) {
            $table->dropIndex('scan_results_sto_cat_created_idx');
            $table->dropIndex('scan_results_sto_cat_dup_idx');
            $table->dropIndex('scan_results_user_cat_created_idx');
            $table->dropColumn('category');
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->unique(['plant_id', 'name'], 'locations_plant_id_name_unique');
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique('locations_plant_category_name_unique');
            $table->dropIndex('locations_category_active_plant_idx');
            $table->dropColumn('category');
        });

        if (DB::table('users')->whereNotIn('role', ['admin', 'scanner'])->doesntExist()) {
            Schema::table('users', function (Blueprint $table) {
                $table->enum('role', ['admin', 'scanner'])->default('scanner')->change();
            });
        }
    }
};

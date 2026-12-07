<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $singleNameTables = [
            'countries'       => 100,
            'cities'          => 100,
            'truck_types'     => 255,
            'truck_sub_types' => 100,
            'truck_brands'    => 100,
            'truck_models'    => 100,
            'shipment_types'  => 100,
            'shipment_natures'=> 100,
        ];

        foreach ($singleNameTables as $table => $len) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'name_ur')) {
                Schema::table($table, function (Blueprint $t) use ($len) {
                    $t->string('name_ur', $len)->nullable()->after('name_ar');
                });
            }
        }

        if (Schema::hasTable('company_required_documents')) {
            Schema::table('company_required_documents', function (Blueprint $t) {
                if (!Schema::hasColumn('company_required_documents', 'name_ur')) {
                    $t->string('name_ur')->nullable()->after('name_ar');
                }
                if (!Schema::hasColumn('company_required_documents', 'description_ur')) {
                    $t->text('description_ur')->nullable()->after('description_ar');
                }
            });
        }

        if (Schema::hasTable('onboarding_screens')) {
            Schema::table('onboarding_screens', function (Blueprint $t) {
                if (!Schema::hasColumn('onboarding_screens', 'title_ur')) {
                    $t->string('title_ur')->nullable()->after('title_ar');
                }
                if (!Schema::hasColumn('onboarding_screens', 'description_ur')) {
                    $t->text('description_ur')->nullable()->after('description_ar');
                }
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'countries',
            'cities',
            'truck_types',
            'truck_sub_types',
            'truck_brands',
            'truck_models',
            'shipment_types',
            'shipment_natures',
        ] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'name_ur')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('name_ur'));
            }
        }

        if (Schema::hasTable('company_required_documents')) {
            Schema::table('company_required_documents', function (Blueprint $t) {
                foreach (['name_ur', 'description_ur'] as $col) {
                    if (Schema::hasColumn('company_required_documents', $col)) {
                        $t->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('onboarding_screens')) {
            Schema::table('onboarding_screens', function (Blueprint $t) {
                foreach (['title_ur', 'description_ur'] as $col) {
                    if (Schema::hasColumn('onboarding_screens', $col)) {
                        $t->dropColumn($col);
                    }
                }
            });
        }
    }
};

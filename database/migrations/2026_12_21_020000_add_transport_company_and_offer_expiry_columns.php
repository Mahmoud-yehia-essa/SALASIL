<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('driver_profiles')) {
            Schema::table('driver_profiles', function (Blueprint $table) {
                if (!Schema::hasColumn('driver_profiles', 'account_type')) {
                    $table->string('account_type', 32)->default('individual')->index()->after('user_id');
                }
                if (!Schema::hasColumn('driver_profiles', 'parent_company_id')) {
                    $table->unsignedBigInteger('parent_company_id')->nullable()->index()->after('account_type');
                }
                if (!Schema::hasColumn('driver_profiles', 'transport_company_name')) {
                    $table->string('transport_company_name')->nullable()->after('parent_company_id');
                }
                if (!Schema::hasColumn('driver_profiles', 'commercial_register')) {
                    $table->string('commercial_register', 100)->nullable()->after('transport_company_name');
                }
                if (!Schema::hasColumn('driver_profiles', 'assigned_truck_id')) {
                    $table->unsignedBigInteger('assigned_truck_id')->nullable()->after('truck_type_id');
                }
                if (!Schema::hasColumn('driver_profiles', 'company_access_pin')) {
                    $table->string('company_access_pin', 64)->nullable()->after('rejection_reason');
                }
            });
        }

        if (Schema::hasTable('scheduled_trip_driver_invitations')) {
            Schema::table('scheduled_trip_driver_invitations', function (Blueprint $table) {
                if (!Schema::hasColumn('scheduled_trip_driver_invitations', 'transport_company_id')) {
                    $table->unsignedBigInteger('transport_company_id')->nullable()->index()->after('driver_id');
                }
            });
        }

        if (Schema::hasTable('scheduled_trip_orders')) {
            Schema::table('scheduled_trip_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('scheduled_trip_orders', 'offer_duration_hours')) {
                    $table->integer('offer_duration_hours')->default(24)->after('number_of_trucks');
                }
                if (!Schema::hasColumn('scheduled_trip_orders', 'offer_expires_at')) {
                    $table->timestamp('offer_expires_at')->nullable()->after('offer_duration_hours');
                }
            });
        }
    }

    public function down(): void
    {
        // Non-destructive rollback safety
    }
};

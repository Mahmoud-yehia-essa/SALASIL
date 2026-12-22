<?php

namespace App\Services;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Lightweight, cached production schema self-healer for cPanel / MySQL deployments.
 * Prevents 500 ENUM truncation and missing-column errors even when SSH `php artisan migrate` was not run.
 */
class ProductionSchemaGuard
{
    protected static bool $checkedInProcess = false;

    public static function ensure(bool $force = false): void
    {
        if (self::$checkedInProcess && !$force) {
            return;
        }
        self::$checkedInProcess = true;

        try {
            $cacheKey = 'salasil_prod_schema_guard_v3';
            if (!$force) {
                try {
                    if (Cache::store('file')->get($cacheKey) === true) {
                        return;
                    }
                } catch (\Throwable $e) {}
            }

            TransportCompanyService::ensureSchema();
            DriverSharedDocumentService::ensureTable();
            FcmPushService::ensureSchema();

            $driver = DB::connection()->getDriverName();

            // 1. Expand restrictive MySQL ENUMs to VARCHAR so lifecycle stages never throw 500 Data truncated
            if ($driver === 'mysql') {
                if (Schema::hasTable('shipments')) {
                    DB::statement("ALTER TABLE `shipments` MODIFY COLUMN `status` VARCHAR(40) NOT NULL DEFAULT 'new'");
                    DB::statement("ALTER TABLE `shipments` MODIFY COLUMN `payment_status` VARCHAR(30) NOT NULL DEFAULT 'unpaid'");
                }
                if (Schema::hasTable('shipment_driver_invitations')) {
                    DB::statement("ALTER TABLE `shipment_driver_invitations` MODIFY COLUMN `status` VARCHAR(30) NOT NULL DEFAULT 'pending'");
                }
                if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'shipment_id')) {
                    DB::statement("ALTER TABLE `invoices` MODIFY COLUMN `shipment_id` BIGINT UNSIGNED NULL");
                }
            }

            // 2. Ensure 50%/50% split payout & multi-truck columns exist across core tables
            if (Schema::hasTable('scheduled_trips')) {
                Schema::table('scheduled_trips', function (Blueprint $table) {
                    if (!Schema::hasColumn('scheduled_trips', 'driver_price')) {
                        $table->decimal('driver_price', 12, 3)->nullable();
                    }
                    if (!Schema::hasColumn('scheduled_trips', 'driver_payment_type')) {
                        $table->string('driver_payment_type', 30)->default('full_after');
                    }
                });
            }

            if (Schema::hasTable('scheduled_trip_orders')) {
                Schema::table('scheduled_trip_orders', function (Blueprint $table) {
                    if (!Schema::hasColumn('scheduled_trip_orders', 'driver_price')) {
                        $table->decimal('driver_price', 12, 3)->nullable();
                    }
                    if (!Schema::hasColumn('scheduled_trip_orders', 'driver_payment_type')) {
                        $table->string('driver_payment_type', 30)->nullable();
                    }
                    if (!Schema::hasColumn('scheduled_trip_orders', 'number_of_trucks')) {
                        $table->unsignedInteger('number_of_trucks')->default(1);
                    }
                });
            }

            if (Schema::hasTable('scheduled_trip_driver_invitations')) {
                Schema::table('scheduled_trip_driver_invitations', function (Blueprint $table) {
                    if (!Schema::hasColumn('scheduled_trip_driver_invitations', 'driver_stage')) {
                        $table->string('driver_stage', 40)->nullable();
                    }
                    if (!Schema::hasColumn('scheduled_trip_driver_invitations', 'upfront_paid_at')) {
                        $table->timestamp('upfront_paid_at')->nullable();
                    }
                    if (!Schema::hasColumn('scheduled_trip_driver_invitations', 'final_paid_at')) {
                        $table->timestamp('final_paid_at')->nullable();
                    }
                });
            }

            if (Schema::hasTable('wallet_transactions')) {
                Schema::table('wallet_transactions', function (Blueprint $table) {
                    if (!Schema::hasColumn('wallet_transactions', 'scheduled_trip_order_id')) {
                        $table->unsignedBigInteger('scheduled_trip_order_id')->nullable()->index();
                    }
                    if (!Schema::hasColumn('wallet_transactions', 'scheduled_trip_invitation_id')) {
                        $table->unsignedBigInteger('scheduled_trip_invitation_id')->nullable()->index();
                    }
                });
            }

            if (Schema::hasTable('proof_of_deliveries') && !Schema::hasColumn('proof_of_deliveries', 'scheduled_trip_invitation_id')) {
                Schema::table('proof_of_deliveries', function (Blueprint $table) {
                    $table->unsignedBigInteger('scheduled_trip_invitation_id')->nullable()->index();
                });
            }

            try {
                Cache::store('file')->put($cacheKey, true, 86400);
            } catch (\Throwable $e) {}
        } catch (\Throwable $e) {
            Log::warning('ProductionSchemaGuard warning: ' . $e->getMessage());
        }
    }
}

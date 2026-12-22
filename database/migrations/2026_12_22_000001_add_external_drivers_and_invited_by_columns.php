<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('scheduled_trip_orders') && !Schema::hasColumn('scheduled_trip_orders', 'external_drivers')) {
            Schema::table('scheduled_trip_orders', function (Blueprint $table) {
                $table->json('external_drivers')->nullable()->after('documents');
            });
        }

        if (Schema::hasTable('scheduled_trip_driver_invitations') && !Schema::hasColumn('scheduled_trip_driver_invitations', 'invited_by')) {
            Schema::table('scheduled_trip_driver_invitations', function (Blueprint $table) {
                $table->string('invited_by', 32)->nullable()->after('channel');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('scheduled_trip_orders') && Schema::hasColumn('scheduled_trip_orders', 'external_drivers')) {
            Schema::table('scheduled_trip_orders', function (Blueprint $table) {
                $table->dropColumn('external_drivers');
            });
        }

        if (Schema::hasTable('scheduled_trip_driver_invitations') && Schema::hasColumn('scheduled_trip_driver_invitations', 'invited_by')) {
            Schema::table('scheduled_trip_driver_invitations', function (Blueprint $table) {
                $table->dropColumn('invited_by');
            });
        }
    }
};

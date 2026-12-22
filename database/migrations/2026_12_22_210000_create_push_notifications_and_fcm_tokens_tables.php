<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_fcm_tokens')) {
            Schema::create('user_fcm_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('token', 512);
                $table->char('token_hash', 64)->unique();
                $table->string('platform', 20)->default('unknown')->index(); // android | ios | web
                $table->string('app_type', 20)->default('unknown')->index(); // customer | driver
                $table->string('device_name', 150)->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('push_notification_logs')) {
            Schema::create('push_notification_logs', function (Blueprint $table) {
                $table->id();
                $table->string('title_en', 255);
                $table->string('title_ar', 255)->nullable();
                $table->string('title_ur', 255)->nullable();
                $table->text('body_en');
                $table->text('body_ar')->nullable();
                $table->text('body_ur')->nullable();
                $table->string('type', 40)->default('system')->index();
                $table->string('target_audience', 32)->default('all')->index(); // all | customers | drivers | specific
                $table->unsignedBigInteger('target_user_id')->nullable()->index();
                $table->string('action_route', 120)->nullable();
                $table->boolean('saved_to_bell')->default(true);
                $table->unsignedInteger('total_recipients')->default(0);
                $table->unsignedInteger('fcm_sent_count')->default(0);
                $table->unsignedInteger('fcm_failed_count')->default(0);
                $table->unsignedBigInteger('sent_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('push_notification_logs');
        Schema::dropIfExists('user_fcm_tokens');
    }
};

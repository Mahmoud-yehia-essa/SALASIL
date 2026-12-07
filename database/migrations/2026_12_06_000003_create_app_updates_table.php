<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_updates')) {
            Schema::create('app_updates', function (Blueprint $table) {
                $table->id();
                $table->enum('app_type', ['customer', 'driver']);
                $table->enum('platform', ['ios', 'android']);
                $table->boolean('is_active')->default(false);
                $table->boolean('is_force_update')->default(false);
                $table->string('latest_version', 32)->default('1.0.0');
                $table->string('store_url', 500)->nullable();
                $table->string('title_en', 255)->nullable();
                $table->string('title_ar', 255)->nullable();
                $table->string('title_ur', 255)->nullable();
                $table->text('description_en')->nullable();
                $table->text('description_ar')->nullable();
                $table->text('description_ur')->nullable();
                $table->timestamps();

                $table->unique(['app_type', 'platform'], 'app_updates_app_platform_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_updates');
    }
};

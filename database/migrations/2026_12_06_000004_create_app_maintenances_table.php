<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_maintenances')) {
            Schema::create('app_maintenances', function (Blueprint $table) {
                $table->id();
                $table->enum('app_type', ['customer', 'driver']);
                $table->enum('platform', ['ios', 'android']);
                $table->boolean('is_maintenance')->default(false);
                $table->string('estimated_return', 120)->nullable();
                $table->string('title_en', 255)->nullable();
                $table->string('title_ar', 255)->nullable();
                $table->string('title_ur', 255)->nullable();
                $table->text('message_en')->nullable();
                $table->text('message_ar')->nullable();
                $table->text('message_ur')->nullable();
                $table->timestamps();

                $table->unique(['app_type', 'platform'], 'app_maintenances_app_platform_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_maintenances');
    }
};

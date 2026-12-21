<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('driver_shared_documents')) {
            Schema::create('driver_shared_documents', function (Blueprint $table) {
                $table->id();
                $table->string('doc_uid', 64)->index();
                $table->unsignedBigInteger('driver_id')->nullable()->index();
                $table->unsignedBigInteger('scheduled_trip_order_id')->nullable()->index();
                $table->unsignedBigInteger('scheduled_trip_id')->nullable()->index();
                $table->string('sender_role', 24)->default('customer')->index(); // customer | admin
                $table->unsignedBigInteger('sender_id')->nullable();
                $table->string('sender_name')->nullable();
                $table->string('title');
                $table->text('note')->nullable();
                $table->string('file_name');
                $table->string('original_name')->nullable();
                $table->string('file_path');
                $table->string('file_size', 64)->nullable();
                $table->string('file_type', 32)->nullable();
                $table->boolean('is_required')->default(false);
                $table->timestamp('seen_at')->nullable();
                $table->json('seen_by_json')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_shared_documents');
    }
};

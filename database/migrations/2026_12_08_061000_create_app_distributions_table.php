<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('app_distributions', function (Blueprint $table) {
            $table->id();
            $table->string('token', 32)->unique();
            $table->enum('platform', ['android', 'ios'])->index();
            $table->string('app_name', 255);
            $table->string('bundle_identifier', 255)->nullable();
            $table->string('version', 64)->nullable();
            $table->string('build_number', 64)->nullable();
            $table->string('original_filename', 255);
            $table->string('file_path', 500);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->text('notes')->nullable();
            $table->string('password', 255)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('downloads_count')->default(0);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('app_distributions');
    }
};

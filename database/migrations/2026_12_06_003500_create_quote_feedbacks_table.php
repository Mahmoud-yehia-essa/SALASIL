<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('quote_feedbacks')) {
            Schema::create('quote_feedbacks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('user_name')->nullable();
                $table->string('user_email')->nullable();
                $table->string('user_phone')->nullable();
                $table->unsignedBigInteger('scheduled_trip_id')->nullable()->index();
                $table->string('from_city')->nullable();
                $table->string('to_city')->nullable();
                $table->string('truck_type')->nullable();
                $table->decimal('quoted_price', 12, 3)->nullable();
                $table->string('currency', 16)->default('KWD');
                $table->string('reason_code', 40)->default('other')->index();
                $table->string('reason_label');
                $table->string('locale', 10)->default('ar');
                $table->string('status', 30)->default('new')->index();
                $table->text('admin_notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_feedbacks');
    }
};

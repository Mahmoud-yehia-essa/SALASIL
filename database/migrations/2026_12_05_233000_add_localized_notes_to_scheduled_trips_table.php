<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduled_trips', function (Blueprint $table) {
            if (!Schema::hasColumn('scheduled_trips', 'notes_ar')) {
                $table->text('notes_ar')->nullable()->after('notes');
            }
            if (!Schema::hasColumn('scheduled_trips', 'notes_ur')) {
                $table->text('notes_ur')->nullable()->after('notes_ar');
            }
        });
    }

    public function down(): void
    {
        Schema::table('scheduled_trips', function (Blueprint $table) {
            if (Schema::hasColumn('scheduled_trips', 'notes_ur')) {
                $table->dropColumn('notes_ur');
            }
            if (Schema::hasColumn('scheduled_trips', 'notes_ar')) {
                $table->dropColumn('notes_ar');
            }
        });
    }
};

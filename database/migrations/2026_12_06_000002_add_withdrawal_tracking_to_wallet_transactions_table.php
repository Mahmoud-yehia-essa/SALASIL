<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            if (!Schema::hasColumn('wallet_transactions', 'withdrawal_status')) {
                $table->string('withdrawal_status', 30)->nullable()->after('description');
            }
            if (!Schema::hasColumn('wallet_transactions', 'bank_name')) {
                $table->string('bank_name', 120)->nullable()->after('withdrawal_status');
            }
            if (!Schema::hasColumn('wallet_transactions', 'iban')) {
                $table->string('iban', 60)->nullable()->after('bank_name');
            }
            if (!Schema::hasColumn('wallet_transactions', 'account_holder')) {
                $table->string('account_holder', 120)->nullable()->after('iban');
            }
            if (!Schema::hasColumn('wallet_transactions', 'transfer_reference')) {
                $table->string('transfer_reference', 120)->nullable()->after('account_holder');
            }
            if (!Schema::hasColumn('wallet_transactions', 'transfer_proof_file')) {
                $table->string('transfer_proof_file', 255)->nullable()->after('transfer_reference');
            }
            if (!Schema::hasColumn('wallet_transactions', 'admin_note')) {
                $table->string('admin_note', 255)->nullable()->after('transfer_proof_file');
            }
            if (!Schema::hasColumn('wallet_transactions', 'processed_at')) {
                $table->timestamp('processed_at')->nullable()->after('admin_note');
            }
        });
    }

    public function down(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $cols = [
                'withdrawal_status',
                'bank_name',
                'iban',
                'account_holder',
                'transfer_reference',
                'transfer_proof_file',
                'admin_note',
                'processed_at',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('wallet_transactions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

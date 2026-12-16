<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom Split Bill (sebagian tunai + sebagian bank non-tunai) ke medicine_transactions.
     */
    public function up(): void
    {
        Schema::table('medicine_transactions', function (Blueprint $table) {
            if (!Schema::hasColumn('medicine_transactions', 'is_split_bill')) {
                $afterCol = Schema::hasColumn('medicine_transactions', 'transfer_bank_name')
                    ? 'transfer_bank_name'
                    : 'payment_method';
                $table->boolean('is_split_bill')->default(false)->after($afterCol);
            }

            if (!Schema::hasColumn('medicine_transactions', 'split_cash_amount')) {
                $table->decimal('split_cash_amount', 15, 2)->default(0)->after('is_split_bill');
            }

            if (!Schema::hasColumn('medicine_transactions', 'split_bank_amount')) {
                $table->decimal('split_bank_amount', 15, 2)->default(0)->after('split_cash_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('medicine_transactions', function (Blueprint $table) {
            if (Schema::hasColumn('medicine_transactions', 'split_bank_amount')) {
                $table->dropColumn('split_bank_amount');
            }
            if (Schema::hasColumn('medicine_transactions', 'split_cash_amount')) {
                $table->dropColumn('split_cash_amount');
            }
            if (Schema::hasColumn('medicine_transactions', 'is_split_bill')) {
                $table->dropColumn('is_split_bill');
            }
        });
    }
};

<?php

use App\Models\MedicineTransactions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Backfill kolom Split Bill di medicine_transactions dari finance_payments
     * untuk transaksi Split Bill yang sempat terinput sebelum migrasi dijalankan.
     */
    public function up(): void
    {
        MedicineTransactions::ensureSplitBillColumnsExist();

        if (
            !Schema::hasTable('medicine_transactions')
            || !Schema::hasTable('finance_payments')
            || !Schema::hasColumn('medicine_transactions', 'is_split_bill')
        ) {
            return;
        }

        $grouped = DB::table('finance_payments')
            ->whereNotNull('medicine_transaction_id')
            ->whereIn('payment_type', ['PENJUALAN TUNAI', 'PENJUALAN NON TUNAI'])
            ->where('notes', 'like', 'Penerimaan penjualan split bill%')
            ->select([
                'medicine_transaction_id',
                DB::raw("SUM(CASE WHEN payment_type = 'PENJUALAN TUNAI' THEN amount ELSE 0 END) as cash_amount"),
                DB::raw("SUM(CASE WHEN payment_type = 'PENJUALAN NON TUNAI' THEN amount ELSE 0 END) as bank_amount"),
            ])
            ->groupBy('medicine_transaction_id')
            ->get();

        foreach ($grouped as $row) {
            $cash = round((float) ($row->cash_amount ?? 0), 2);
            $bank = round((float) ($row->bank_amount ?? 0), 2);
            if ($cash <= 0 || $bank <= 0) {
                continue;
            }

            DB::table('medicine_transactions')
                ->where('id', (int) $row->medicine_transaction_id)
                ->where(function ($q) {
                    $q->whereNull('is_split_bill')
                        ->orWhere('is_split_bill', 0)
                        ->orWhere('split_cash_amount', '<=', 0);
                })
                ->update([
                    'is_split_bill' => 1,
                    'split_cash_amount' => $cash,
                    'split_bank_amount' => $bank,
                ]);
        }
    }

    /**
     * Data backfill bersifat non-destruktif terhadap skema.
     */
    public function down(): void
    {
        // Intentional no-op.
    }
};

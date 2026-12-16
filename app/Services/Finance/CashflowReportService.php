<?php

namespace App\Services\Finance;

use Carbon\CarbonPeriod;
use App\Support\FinanceShift;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CashflowReportService
{
    private const BANKS = ['BNI', 'BRI', 'MANDIRI', 'BCA', 'BPD', 'BTN', 'OTHER'];

    /** Build the daily cashflow sheet for a bounded date period. */
    public function build(array $pharmacyIds, string $startDate, string $endDate): array
    {
        $cartSummary = DB::table('medicine_cart')
            ->select('transaction_id')
            ->selectRaw("COUNT(*) as item_count")
            ->selectRaw("SUM(ROUND(COALESCE(final_price, total_price, (ROUND(COALESCE(item_price, 0)) * COALESCE(quantity, 0)) - ROUND(COALESCE(discount, 0))))) as items_netto")
            ->selectRaw("SUM(GREATEST(CAST(COALESCE(NULLIF(total_price, ''), '0') AS DECIMAL(15,2)) - CAST(COALESCE(NULLIF(final_price, ''), NULLIF(total_price, ''), '0') AS DECIMAL(15,2)), 0)) as item_discount")
            ->where('status', 1)
            ->groupBy('transaction_id');

        $start = FinanceShift::start($startDate);
        $until = FinanceShift::endExclusive($endDate);
        $effectiveAt = 'COALESCE(mt.created_at, mt.updated_at)';
        $operationalDate = FinanceShift::sqlOperationalDate($effectiveAt);
        $shiftExpression = "CASE WHEN TIME({$effectiveAt}) BETWEEN '".FinanceShift::MORNING_START."' AND '".FinanceShift::MORNING_END."' THEN 'PAGI' ELSE 'SORE' END";
        $isJasaExpr = "UPPER(TRIM(COALESCE(mt.transaction_type, ''))) = 'JASA'";

        $hasSplitBillCols = Schema::hasColumn('medicine_transactions', 'is_split_bill')
            && Schema::hasColumn('medicine_transactions', 'split_cash_amount');
        $splitSelect = $hasSplitBillCols
            ? 'COALESCE(mt.is_split_bill, 0) as is_split_bill, CAST(COALESCE(NULLIF(mt.split_cash_amount, \'\'), \'0\') AS DECIMAL(15,2)) as split_cash_amount'
            : '0 as is_split_bill, 0 as split_cash_amount';

        $salesByTransaction = DB::table('medicine_transactions as mt')
            ->leftJoinSub($cartSummary, 'cart_discounts', fn ($join) => $join->on('cart_discounts.transaction_id', '=', 'mt.id'))
            ->where(function ($status) {
                $status->where('mt.status', 1)
                    ->orWhere(function ($unpaid) {
                        $unpaid->whereNotNull('mt.transaction_code')
                            ->whereExists(function ($cart) {
                                $cart->selectRaw('1')->from('medicine_cart as mc')->whereColumn('mc.transaction_id', 'mt.id')->where('mc.status', 1);
                            })
                            ->where(function ($type) {
                                $type->whereRaw("UPPER(TRIM(COALESCE(mt.payment_method, ''))) = 'BELUM BAYAR'")
                                    ->orWhereIn('mt.transaction_type', ['KREDIT', 'RESEP KREDIT']);
                            });
                    })
                    ->orWhere(function ($return) {
                        $return->whereIn('mt.transaction_type', ['RETUR JUAL', 'RETUR KREDIT'])->where('mt.transaction_code', 'RT');
                    });
            })
            ->where(function ($excludePureJasa) {
                $excludePureJasa->whereRaw("UPPER(TRIM(COALESCE(mt.transaction_type, ''))) != 'JASA'")
                    ->orWhereRaw('COALESCE(cart_discounts.item_count, 0) > 0');
            })
            ->whereIn('mt.pharmacy_id', $pharmacyIds)
            ->whereRaw("{$effectiveAt} >= ? AND {$effectiveAt} < ?", [$start, $until])
            ->selectRaw("{$operationalDate} as sale_date, {$shiftExpression} as shift_name, UPPER(TRIM(COALESCE(mt.payment_method, ''))) as payment_method, TRIM(COALESCE(mt.transfer_bank_name, '')) as bank_name, mt.transaction_type, {$splitSelect}, (CASE WHEN {$isJasaExpr} THEN COALESCE(cart_discounts.items_netto, 0) ELSE CAST(COALESCE(NULLIF(mt.subtotal, ''), '0') AS DECIMAL(15,2)) END) - CAST(COALESCE(NULLIF(mt.discount, ''), '0') AS DECIMAL(15,2)) as amount, (CASE WHEN {$isJasaExpr} THEN COALESCE(cart_discounts.items_netto, 0) ELSE CAST(COALESCE(NULLIF(mt.subtotal, ''), '0') AS DECIMAL(15,2)) END) + COALESCE(cart_discounts.item_discount, 0) as gross_amount, CAST(COALESCE(NULLIF(mt.discount, ''), '0') AS DECIMAL(15,2)) as transaction_discount, COALESCE(cart_discounts.item_discount, 0) as item_discount");

        // Aggregate only the derived columns. Grouping by the same CASE expressions
        // directly can still fail with MySQL ONLY_FULL_GROUP_BY on production.
        $records = DB::query()
            ->fromSub($salesByTransaction, 'sales')
            ->selectRaw('sale_date, shift_name, payment_method, bank_name, transaction_type, is_split_bill, COUNT(*) as transaction_count, SUM(amount) as amount, SUM(gross_amount) as gross_amount, SUM(transaction_discount) as transaction_discount, SUM(item_discount) as item_discount, SUM(CASE WHEN is_split_bill = 1 AND split_cash_amount > 0 THEN (CASE WHEN amount <= 0 THEN 0 WHEN split_cash_amount < amount THEN split_cash_amount ELSE amount END) ELSE 0 END) as split_cash_amount')
            ->groupBy('sale_date', 'shift_name', 'payment_method', 'bank_name', 'transaction_type', 'is_split_bill')
            ->orderBy('sale_date')
            ->get();

        $emptyShift = function () {
            $banks = [];
            foreach (self::BANKS as $bank) {
                $banks[$bank] = ['edc' => 0, 'transfer' => 0, 'qris' => 0, 'edcCount' => 0, 'transferCount' => 0, 'qrisCount' => 0];
            }

            return ['cash' => 0, 'cashCount' => 0, 'banks' => $banks, 'otherMethods' => [], 'discount' => 0, 'itemDiscount' => 0, 'total' => 0, 'grossTotal' => 0, 'edcPending' => 0, 'directDeposit' => 0, 'count' => 0];
        };

        $days = [];
        foreach ($records as $record) {
            $date = $record->sale_date;
            $day = $days[$date] ?? [
                'date' => $date,
                'morning' => $emptyShift(),
                'evening' => $emptyShift(),
                'otherShift' => $emptyShift(),
            ];

            $shiftName = mb_strtolower(trim((string) $record->shift_name));
            $shiftKey = str_contains($shiftName, 'pagi') ? 'morning' : 'evening';
            $method = $record->payment_method;
            $bank = mb_strtoupper(trim((string) $record->bank_name));
            $bankKey = 'OTHER';
            foreach (['BNI', 'BRI', 'MANDIRI', 'BCA', 'BPD', 'BTN'] as $knownBank) {
                if (str_contains($bank, $knownBank)) {
                    $bankKey = $knownBank;
                    break;
                }
            }

            $amount = (float) $record->amount;
            $grossAmount = (float) $record->gross_amount;
            if (in_array($record->transaction_type, ['RETUR JUAL', 'RETUR KREDIT'], true)) {
                $amount = -abs($amount);
                $grossAmount = -abs($grossAmount);
            }
            $count = (int) $record->transaction_count;
            $shift = &$day[$shiftKey];
            $shift['count'] += $count;
            $shift['discount'] += (float) $record->transaction_discount;
            $shift['itemDiscount'] += (float) $record->item_discount;
            // Cashflow total reconciles to LIPH Netto Akhir; gross is retained separately.
            $shift['total'] += $amount;
            $shift['grossTotal'] += $grossAmount;

            $isSplitBillRow = (int) ($record->is_split_bill ?? 0) === 1
                && (float) ($record->split_cash_amount ?? 0) > 0
                && !in_array($record->transaction_type, ['RETUR JUAL', 'RETUR KREDIT'], true)
                && in_array($method, ['DEBIT', 'EDC', 'QRIS', 'TRANSFER'], true);

            if ($isSplitBillRow) {
                $cashPart = round(min(max(0.0, $amount), (float) $record->split_cash_amount), 2);
                $bankPart = round(max(0.0, $amount - $cashPart), 2);

                if ($cashPart > 0) {
                    $shift['cash'] += $cashPart;
                    $shift['cashCount'] += $count;
                    $shift['directDeposit'] += $cashPart;
                }
                if (in_array($method, ['DEBIT', 'EDC'], true)) {
                    $shift['banks'][$bankKey]['edc'] += $bankPart;
                    if ($bankPart > 0) {
                        $shift['banks'][$bankKey]['edcCount'] += $count;
                    }
                    $shift['edcPending'] += $bankPart;
                } elseif ($method === 'QRIS') {
                    $shift['banks'][$bankKey]['transfer'] += $bankPart;
                    $shift['banks'][$bankKey]['qris'] += $bankPart;
                    if ($bankPart > 0) {
                        $shift['banks'][$bankKey]['transferCount'] += $count;
                        $shift['banks'][$bankKey]['qrisCount'] += $count;
                    }
                    $shift['directDeposit'] += $bankPart;
                } elseif ($method === 'TRANSFER') {
                    $shift['banks'][$bankKey]['transfer'] += $bankPart;
                    if ($bankPart > 0) {
                        $shift['banks'][$bankKey]['transferCount'] += $count;
                    }
                    $shift['directDeposit'] += $bankPart;
                }
            } elseif (in_array($method, ['CASH', 'TUNAI'], true)) {
                $shift['cash'] += $amount;
                $shift['cashCount'] += $count;
                $shift['directDeposit'] += $amount;
            } elseif (in_array($method, ['DEBIT', 'EDC'], true)) {
                $shift['banks'][$bankKey]['edc'] += $amount;
                $shift['banks'][$bankKey]['edcCount'] += $count;
                $shift['edcPending'] += $amount;
            } elseif ($method === 'QRIS') {
                $shift['banks'][$bankKey]['transfer'] += $amount;
                $shift['banks'][$bankKey]['qris'] += $amount;
                $shift['banks'][$bankKey]['transferCount'] += $count;
                $shift['banks'][$bankKey]['qrisCount'] += $count;
                $shift['directDeposit'] += $amount;
            } elseif ($method === 'TRANSFER') {
                $shift['banks'][$bankKey]['transfer'] += $amount;
                $shift['banks'][$bankKey]['transferCount'] += $count;
                $shift['directDeposit'] += $amount;
            } else {
                $methodLabel = $method !== '' ? $method : 'Metode tidak tercatat';
                $shift['otherMethods'][$methodLabel] ??= ['label' => $methodLabel, 'amount' => 0, 'count' => 0];
                $shift['otherMethods'][$methodLabel]['amount'] += $amount;
                $shift['otherMethods'][$methodLabel]['count'] += $count;
            }

            unset($shift);
            $days[$date] = $day;
        }

        foreach (CarbonPeriod::create($startDate, $endDate) as $date) {
            $key = $date->toDateString();
            $days[$key] ??= ['date' => $key, 'morning' => $emptyShift(), 'evening' => $emptyShift(), 'otherShift' => $emptyShift()];
        }

        ksort($days);
        foreach ($days as &$day) {
            foreach (['morning', 'evening', 'otherShift'] as $shiftKey) {
                $day[$shiftKey]['otherMethods'] = array_values($day[$shiftKey]['otherMethods']);
            }
            $day['total'] = $day['morning']['total'] + $day['evening']['total'] + $day['otherShift']['total'];
            $day['deposit'] = $day['morning']['directDeposit'] + $day['evening']['directDeposit'] + $day['otherShift']['directDeposit'];
            $day['edcPending'] = $day['morning']['edcPending'] + $day['evening']['edcPending'] + $day['otherShift']['edcPending'];
        }
        unset($day);

        return array_values($days);
    }
}

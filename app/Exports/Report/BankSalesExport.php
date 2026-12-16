<?php

namespace App\Exports\Report;

use App\Models\MedicineTransactions;
use App\Support\LiphTransactionScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class BankSalesExport implements WithMultipleSheets
{
    protected $pharmacyId;
    protected $startDate;
    protected $endDate;
    protected $pharmacyName;
    protected $pharmacyAddress;
    protected $shift;
    protected $shiftType;

    public const STANDARD_BANKS = ['CASH', 'BELUM BAYAR',
        'TRANSFER MANDIRI', 'TRANSFER BNI', 'TRANSFER BCA', 'TRANSFER BRI', 'TRANSFER BTN',
        'DEBIT MANDIRI', 'DEBIT BNI', 'DEBIT BCA', 'DEBIT BRI', 'DEBIT BTN',
        'QRIS MANDIRI', 'QRIS BNI', 'QRIS BCA', 'QRIS BRI', 'QRIS BTN'];

    public function __construct(
        $pharmacyId,
        $startDate,
        $endDate,
        $pharmacyName = 'APOTEK SAHABAT',
        $pharmacyAddress = '',
        $shift = null,
        $shiftType = 'semua'
    ) {
        $this->pharmacyId      = $pharmacyId;
        $this->startDate       = Carbon::parse($startDate)->startOfDay();
        $this->endDate         = Carbon::parse($endDate)->endOfDay();
        $this->pharmacyName    = $pharmacyName;
        $this->pharmacyAddress = $pharmacyAddress;
        $this->shift           = $shift;
        $this->shiftType       = $shiftType;
    }

    public static function resolveCategory($trx): string
    {
        return \App\Support\PaymentMethod::label($trx->payment_method ?? null, $trx->transfer_bank_name ?? null);
    }

    public static function resolveShippingCategory($trx): ?string
    {
        if (empty($trx->has_doctor_shipping_fee) || (float) ($trx->doctor_shipping_fee ?? 0) <= 0) {
            return null;
        }

        $method = !empty($trx->doctor_shipping_payment_method)
            ? $trx->doctor_shipping_payment_method
            : ($trx->payment_method ?? null);
        $bank = !empty($trx->doctor_shipping_payment_method)
            ? ($trx->doctor_shipping_bank_name ?? null)
            : ($trx->transfer_bank_name ?? null);

        return \App\Support\PaymentMethod::label($method, $bank) ?: 'Transfer Lainnya';
    }

    public static function calculateTransactionAmount(object $trx): float
    {
        // Jasa (transaksi tipe JASA) diperlakukan sama seperti ongkir:
        // tidak masuk omzet/akumulasi penjualan obat, hanya tampil sebagai catatan.
        $rawType = strtoupper(trim((string) ($trx->transaction_type ?? '')));
        $isServiceTrx = $rawType === 'JASA';

        $items = $trx->transactions ?? collect();
        $effectiveTrxType = LiphTransactionScope::resolveEffectiveTransactionType($trx);
        $originalMap = LiphExport::TYPE_MAP[$effectiveTrxType] ?? (LiphExport::TYPE_MAP[$trx->transaction_type] ?? null);
        $originalLabel = $originalMap[1] ?? '';
        $isReturnTrx = in_array($originalLabel, ['Retur Tunai', 'Retur Kredit'], true)
            || in_array($rawType, ['RETUR JUAL', 'RETUR KREDIT'], true)
            || str_starts_with(strtoupper(trim((string) ($trx->transaction_code ?? ''))), 'RT');

        $trxDiscount = (!$isReturnTrx && is_numeric($trx->discount ?? null)) ? (int) round((float) $trx->discount) : 0;

        if ($items->isEmpty() || $isReturnTrx) {
            if ($isServiceTrx && !$isReturnTrx) {
                return 0.0;
            }
            $subtotal = is_numeric($trx->subtotal ?? null) ? (int) round((float) $trx->subtotal) : 0;
            if ($isReturnTrx && $subtotal === 0 && $items->isNotEmpty()) {
                $subtotal = (int) $items->sum(function ($item) {
                    $qty = (float) ($item->quantity ?? 0);
                    $price = (int) round((float) ($item->item_price ?? 0));
                    $itemDisc = (int) round((float) ($item->discount ?? 0));
                    return (int) round((float) ($item->final_price ?? ($item->total_price ?? ($qty * $price - $itemDisc))));
                });
            }
            $signedSubtotal = $isReturnTrx ? -abs($subtotal) : $subtotal;
            return (float) ($signedSubtotal - $trxDiscount);
        }

        $trxGross = 0;
        foreach ($items as $item) {
            $qty = (float) ($item->quantity ?? 0);
            $price = (int) round((float) ($item->item_price ?? 0));
            $itemDisc = (int) round((float) ($item->discount ?? 0));
            $final = (int) round((float) ($item->final_price ?? ($item->total_price ?? ($qty * $price - $itemDisc))));
            $effectiveType = !empty($item->cart_type)
                ? (LiphExport::CART_TYPE_ABBR[$item->cart_type] ?? $item->cart_type)
                : $effectiveTrxType;
            $effectiveMap = LiphExport::TYPE_MAP[$effectiveType] ?? $originalMap;
            $isReturn = in_array($effectiveMap[1] ?? $originalLabel, ['Retur Tunai', 'Retur Kredit'], true);

            $signedFinal = $isReturn ? -abs($final) : $final;
            $trxGross += $signedFinal;
        }

        $roundedGross = (int) $trxGross;
        return (float) ($roundedGross - $trxDiscount);
    }

    public function sheets(): array
    {
        @ini_set('memory_limit', '512M');

        // 1. Fetch all transactions within date range (including CASH and Banks) with light column selection
        $selectCols = [
            'id',
            'pharmacy_id',
            'status',
            'created_at',
            'updated_at',
            'transaction_code',
            'transaction_type',
            'service_invoice_type',
            'payment_method',
            'transfer_bank_name',
            'has_doctor_shipping_fee',
            'doctor_shipping_fee',
            'doctor_shipping_payment_method',
            'doctor_shipping_bank_name',
            'subtotal',
            'discount',
            'paid',
            'patient_id',
            'doctor_id',
            'user_id',
            'shift_logs_id',
        ];
        if (Schema::hasColumn('medicine_transactions', 'is_split_bill')) {
            $selectCols[] = 'is_split_bill';
            $selectCols[] = 'split_cash_amount';
            $selectCols[] = 'split_bank_amount';
        }

        $query = MedicineTransactions::select($selectCols)
            ->with([
                'transactions' => function ($q) {
                    $q->select('id', 'transaction_id', 'medicine_id', 'quantity', 'item_price', 'discount', 'total_price', 'final_price', 'status', 'cart_type')
                        ->where('status', 1);
                },
                'transactions.medicine' => function ($q) {
                    $q->select('id', 'code', 'name');
                },
                'patients' => function ($q) {
                    $q->select('id', 'name');
                },
                'doctors' => function ($q) {
                    $q->select('id', 'name');
                },
                'user' => function ($q) {
                    $q->select('id', 'name');
                },
                'shift_logs' => function ($q) {
                    $q->select('id', 'shift_id');
                },
                'service' => function ($q) {
                    $q->select('id', 'medicine_transaction_id', 'service_name', 'price');
                },
            ])
            ->where('pharmacy_id', $this->pharmacyId)
            ->whereIn('transaction_type', array_merge(array_keys(LiphExport::TYPE_MAP), ['JASA']));

        LiphTransactionScope::applySalesStatus($query);
        LiphTransactionScope::applyPeriod(
            $query,
            $this->startDate,
            $this->endDate,
            $this->shiftType,
            $this->shift
        );

        $allTransactions = $query->orderBy('updated_at', 'asc')->get();

        // 2. Classify transactions by bank/category
        $grouped = [];
        $shippingNotesByBank = [];
        $shippingTrxByBank = [];

        foreach ($allTransactions as $trx) {
            $cat = self::resolveCategory($trx) ?: 'Transfer Lainnya';
            $effectiveType = LiphTransactionScope::resolveEffectiveTransactionType($trx);
            $typeGroup = LiphExport::TYPE_MAP[$effectiveType][0] ?? 'tunai';
            $paymentClass = $typeGroup === 'kredit' ? 'KREDIT' : 'CASH';
            $isServiceWithoutItems = strtoupper(trim((string) ($trx->transaction_type ?? ''))) === 'JASA'
                && collect($trx->transactions ?? [])->isEmpty();
            $methodRaw = strtoupper(trim((string) ($trx->payment_method ?? '')));
            $isSplit = $paymentClass !== 'KREDIT'
                && !$isServiceWithoutItems
                && !empty($trx->is_split_bill)
                && (float) ($trx->split_cash_amount ?? 0) > 0
                && !in_array($methodRaw, ['CASH', 'TUNAI', 'BELUM BAYAR', 'KREDIT'], true);

            // Kredit transactions are excluded from the payment recap and detail sheets.
            if ($isSplit) {
                $cashTrx = clone $trx;
                $cashTrx->_split_portion = 'CASH';
                $grouped['CASH'][] = $cashTrx;

                $bankTrx = clone $trx;
                $bankTrx->_split_portion = 'BANK';
                $grouped[$cat][] = $bankTrx;
            } elseif ($paymentClass !== 'KREDIT') {
                $grouped[$cat][] = $trx;
            }

            // Catatan Ongkir dicatat sesuai metode pembayaran ongkirnya (tanpa mengubah akumulasi penjualan)
            $shipCat = self::resolveShippingCategory($trx);
            if ($shipCat !== null && strtoupper(trim($shipCat)) !== 'KREDIT') {
                $shipAmt = (int) round((float) ($trx->doctor_shipping_fee ?? 0));
                if ($shipAmt > 0) {
                    $shippingNotesByBank[$shipCat] = ($shippingNotesByBank[$shipCat] ?? 0) + $shipAmt;
                    $shippingTrxByBank[$shipCat][] = $trx;
                }
            }
        }

        // 3. Prepare master bank list
        $activeCategories = array_values(array_unique(array_merge(
            array_keys($grouped),
            array_keys($shippingNotesByBank)
        )));
        $banksList = array_values(array_unique(array_merge(self::STANDARD_BANKS, $activeCategories)));

        // 4. Build one flat recap from cash and payment methods only.
        $allBanksData = [];
        $activeBanksWithData = [];

        foreach ($banksList as $bank) {
            $bankTransactions = collect($grouped[$bank] ?? []);
            $summary = self::summarizeTransactions($bankTransactions);
            $summary['shipping_note_sum'] = (int) ($shippingNotesByBank[$bank] ?? 0);
            $allBanksData[$bank] = $summary;

            if (
                $bank !== 'KREDIT'
                && ($bankTransactions->isNotEmpty() || !empty($shippingTrxByBank[$bank]) || in_array($bank, self::STANDARD_BANKS, true))
            ) {
                $activeBanksWithData[] = $bank;
            }
        }
        $activeBanksWithData = array_values(array_unique($activeBanksWithData));

        // 5. Build Sheets
        $sheets = [];

        // Sheet 1: Rekap Semua Bank
        $sheets[] = new BankSalesSheetExport(
            $this->pharmacyId,
            $this->startDate,
            $this->endDate,
            $this->pharmacyName,
            $this->pharmacyAddress,
            $this->shift,
            $this->shiftType,
            null,
            true, // isRecap
            $allBanksData,
            []
        );

        // Sheets 2..N: Individual Bank Sheets
        foreach ($activeBanksWithData as $bank) {
            $sheets[] = new BankSalesSheetExport(
                $this->pharmacyId,
                $this->startDate,
                $this->endDate,
                $this->pharmacyName,
                $this->pharmacyAddress,
                $this->shift,
                $this->shiftType,
                $bank,
                false, // isRecap
                [],
                $grouped[$bank] ?? [],
                $shippingTrxByBank[$bank] ?? []
            );
        }

        return $sheets;
    }

    private static function summarizeTransactions($transactions): array
    {
        $summary = [
            'struk_count' => 0,
            'qty_sum' => 0,
            'gross_sum' => 0,
            'discount_sum' => 0,
            'net_sum' => 0,
            'jasa_note_sum' => 0,
            'shipping_note_sum' => 0,
        ];

        foreach ($transactions as $trx) {
            $portion = $trx->_split_portion ?? null;
            $items = collect($trx->transactions ?? []);
            // Nilai jasa dicatat sebagai note terpisah (tidak diakumulasikan ke omzet penjualan).
            $serviceAmount = (float) ($trx->service->price ?? 0);
            $rawType = strtoupper(trim((string) ($trx->transaction_type ?? '')));
            $isServiceTrx = $rawType === 'JASA';
            $effectiveTrxType = LiphTransactionScope::resolveEffectiveTransactionType($trx);
            $originalMap = LiphExport::TYPE_MAP[$effectiveTrxType] ?? (LiphExport::TYPE_MAP[$trx->transaction_type] ?? null);
            $originalLabel = $originalMap[1] ?? '';
            $isReturnTrx = in_array($originalLabel, ['Retur Tunai', 'Retur Kredit'], true)
                || in_array($rawType, ['RETUR JUAL', 'RETUR KREDIT'], true)
                || str_starts_with(strtoupper(trim((string) ($trx->transaction_code ?? ''))), 'RT');

            if (!$isReturnTrx && $portion !== 'CASH') {
                if ($serviceAmount > 0) {
                    $summary['jasa_note_sum'] += (int) round($serviceAmount);
                } elseif ($isServiceTrx && $items->isEmpty() && is_numeric($trx->subtotal)) {
                    $summary['jasa_note_sum'] += (int) round((float) $trx->subtotal);
                }
            }

            // Transaksi JASA murni tanpa item obat hanya mengisi catatan jasa; tidak dihitung sebagai struk/omzet obat.
            if ($isServiceTrx && $items->isEmpty() && !$isReturnTrx) {
                continue;
            }

            $summary['struk_count'] += 1;

            $trxDiscount = (!$isReturnTrx && is_numeric($trx->discount)) ? (int) round((float) $trx->discount) : 0;

            if ($items->isEmpty() || $isReturnTrx) {
                $subtotal = is_numeric($trx->subtotal) ? (int) round((float) $trx->subtotal) : 0;
                if ($isReturnTrx && $subtotal === 0 && $items->isNotEmpty()) {
                    $subtotal = (int) $items->sum(function ($item) {
                        $qty = (float) ($item->quantity ?? 0);
                        $price = (int) round((float) ($item->item_price ?? 0));
                        $itemDisc = (int) round((float) ($item->discount ?? 0));
                        return (int) round((float) ($item->final_price ?? ($item->total_price ?? ($qty * $price - $itemDisc))));
                    });
                }
                $signedSubtotal = $isReturnTrx ? -abs($subtotal) : $subtotal;
                $txNet = $signedSubtotal - $trxDiscount;
                $txQty = ($isReturnTrx ? -max(1, (float) $items->sum('quantity')) : 1);

                if ($portion === 'CASH' && !$isReturnTrx) {
                    $splitCashInt = (int) round(min(max(0, $txNet), max(0, (float) ($trx->split_cash_amount ?? 0))));
                    $summary['gross_sum'] += $splitCashInt;
                    $summary['net_sum'] += $splitCashInt;
                } elseif ($portion === 'BANK' && !$isReturnTrx) {
                    $splitCashInt = (int) round(min(max(0, $txNet), max(0, (float) ($trx->split_cash_amount ?? 0))));
                    $summary['discount_sum'] += $trxDiscount;
                    $summary['qty_sum'] += $txQty;
                    $summary['gross_sum'] += ($signedSubtotal - $splitCashInt);
                    $summary['net_sum'] += ($txNet - $splitCashInt);
                } else {
                    $summary['discount_sum'] += $trxDiscount;
                    $summary['gross_sum'] += $signedSubtotal;
                    $summary['net_sum'] += $txNet;
                    $summary['qty_sum'] += $txQty;
                }
                continue;
            }

            $trxGross = 0;
            $trxQty = 0;
            foreach ($items as $item) {
                $qty = (float) ($item->quantity ?? 0);
                $price = (int) round((float) ($item->item_price ?? 0));
                $itemDisc = (int) round((float) ($item->discount ?? 0));
                $final = (int) round((float) ($item->final_price ?? ($item->total_price ?? ($qty * $price - $itemDisc))));
                $effectiveType = $item->cart_type
                    ? (LiphExport::CART_TYPE_ABBR[$item->cart_type] ?? $item->cart_type)
                    : $effectiveTrxType;
                $effectiveMap = LiphExport::TYPE_MAP[$effectiveType] ?? $originalMap;
                $isReturn = in_array($effectiveMap[1] ?? $originalLabel, ['Retur Tunai', 'Retur Kredit'], true);

                $signedQty = $isReturn ? -abs($qty) : $qty;
                $signedFinal = $isReturn ? -abs($final) : $final;

                $trxQty += $signedQty;
                $trxGross += $signedFinal;
            }

            $roundedGross = (int) $trxGross;
            $txNet = $roundedGross - $trxDiscount;

            if ($portion === 'CASH') {
                $splitCashInt = (int) round(min(max(0, $txNet), max(0, (float) ($trx->split_cash_amount ?? 0))));
                $summary['gross_sum'] += $splitCashInt;
                $summary['net_sum'] += $splitCashInt;
            } elseif ($portion === 'BANK') {
                $splitCashInt = (int) round(min(max(0, $txNet), max(0, (float) ($trx->split_cash_amount ?? 0))));
                $summary['qty_sum'] += $trxQty;
                $summary['discount_sum'] += $trxDiscount;
                $summary['gross_sum'] += ($roundedGross - $splitCashInt);
                $summary['net_sum'] += ($txNet - $splitCashInt);
            } else {
                $summary['qty_sum'] += $trxQty;
                $summary['discount_sum'] += $trxDiscount;
                $summary['gross_sum'] += $roundedGross;
                $summary['net_sum'] += $txNet;
            }
        }

        return $summary;
    }
}

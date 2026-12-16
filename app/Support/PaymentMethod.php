<?php

namespace App\Support;

class PaymentMethod
{
    public static function cleanBankName(?string $bank): string
    {
        $cleanBank = preg_replace('/^(?:(?:TRANSFER|DEBIT|QRIS|EDC|REKENING|BANK)\s+)+/i', '', trim((string) $bank));
        $cleanBank = preg_replace('/\s+/', ' ', strtoupper(trim((string) $cleanBank)));

        return ($cleanBank !== '' && !is_numeric($cleanBank)) ? $cleanBank : '';
    }

    public static function label(?string $method, ?string $bank = null, bool $isSplitBill = false): string
    {
        $method = strtoupper(trim($method ?? ''));
        $bank = strtoupper(trim($bank ?? ''));

        if (in_array($method, ['CASH', 'BELUM BAYAR', 'KREDIT'], true)) {
            return $method;
        }

        if (in_array($method, ['TRANSFER', 'DEBIT', 'QRIS', 'EDC'], true)) {
            // Some historical bank values already include the payment method.
            $bank = preg_replace('/^(TRANSFER|DEBIT|QRIS|EDC)\s+/', '', $bank);
            $base = $method.' '.($bank !== '' && !is_numeric($bank) ? $bank : 'LAINNYA');

            return $isSplitBill ? $base.' + TUNAI' : $base;
        }

        if ($bank !== '' && !is_numeric($bank)) {
            $base = ($method !== '' ? $method : 'METODE TIDAK TERCATAT').' '.$bank;

            return $isSplitBill ? $base.' + TUNAI' : $base;
        }

        $base = $method !== '' ? $method : 'CASH';

        return ($isSplitBill && $base !== 'CASH') ? $base.' + TUNAI' : $base;
    }

    /**
     * Format label metode bayar secara ringkas dan rapi untuk struk penjualan (58mm).
     */
    public static function receiptLabel(
        ?string $method,
        ?string $bank = null,
        ?string $transactionType = null,
        bool $isSplitBill = false
    ): string {
        $method = strtoupper(trim((string) $method));
        $txType = strtoupper(trim((string) $transactionType));

        if ($method === 'CASH') {
            return 'CASH';
        }

        if (in_array($method, ['TUNAI', 'KREDIT', 'BELUM BAYAR'], true)) {
            return $method;
        }

        if ($method === '' && $txType === 'KREDIT') {
            return 'KREDIT';
        }

        $cleanBank = self::cleanBankName($bank);
        $hasBank = $cleanBank !== '';

        if ($isSplitBill) {
            if ($hasBank) {
                return $cleanBank . ' + TUNAI';
            }

            return ($method !== '' ? $method : 'NON-TUNAI') . ' + TUNAI';
        }

        if ($method === '') {
            return $hasBank ? $cleanBank : 'CASH';
        }

        if (in_array($method, ['TRANSFER', 'DEBIT', 'QRIS', 'EDC'], true)) {
            return $hasBank ? $method . ' ' . $cleanBank : $method;
        }

        return $hasBank ? $method . ' ' . $cleanBank : $method;
    }
}

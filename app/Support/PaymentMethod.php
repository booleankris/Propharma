<?php

namespace App\Support;

class PaymentMethod
{
    public static function label(?string $method, ?string $bank = null): string
    {
        $method = strtoupper(trim($method ?? ''));
        $bank = strtoupper(trim($bank ?? ''));

        if (in_array($method, ['CASH', 'BELUM BAYAR'], true)) {
            return $method;
        }

        if (in_array($method, ['TRANSFER', 'DEBIT', 'QRIS'], true)) {
            // Some historical bank values already include the payment method.
            $bank = preg_replace('/^(TRANSFER|DEBIT|QRIS)\s+/', '', $bank);
            return $method.' '.($bank !== '' && !is_numeric($bank) ? $bank : 'LAINNYA');
        }

        if ($bank !== '' && !is_numeric($bank)) {
            return ($method !== '' ? $method : 'METODE TIDAK TERCATAT').' '.$bank;
        }

        return $method !== '' ? $method : 'CASH';
    }

    /**
     * Format label metode bayar secara ringkas dan rapi untuk struk penjualan (58mm).
     */
    public static function receiptLabel(?string $method, ?string $bank = null, ?string $transactionType = null): string
    {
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

        // Hapus prefix berulang seperti "Transfer ", "Bank ", "Rekening " agar tidak kepanjangan di struk.
        $cleanBank = preg_replace('/^(?:(?:TRANSFER|DEBIT|QRIS|EDC|REKENING|BANK)\s+)+/i', '', trim((string) $bank));
        $cleanBank = preg_replace('/\s+/', ' ', strtoupper(trim((string) $cleanBank)));
        $hasBank = $cleanBank !== '' && !is_numeric($cleanBank);

        if ($method === '') {
            return $hasBank ? $cleanBank : 'CASH';
        }

        if (in_array($method, ['TRANSFER', 'DEBIT', 'QRIS', 'EDC'], true)) {
            return $hasBank ? $method . ' ' . $cleanBank : $method;
        }

        return $hasBank ? $method . ' ' . $cleanBank : $method;
    }
}

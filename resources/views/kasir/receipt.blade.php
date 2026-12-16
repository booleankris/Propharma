<style>
    @media print {
        body {
            width: 58mm;
            margin: 0;
            padding: 0;
            font-family: monospace;
            font-size: 11px;
        }

        .page-break {
            page-break-before: always;
        }
    }

    .struk {
        width: 58mm;
        font-family: monospace;
        font-size: 11px;
    }

    .text-center {
        text-align: center;
    }

    .text-right {
        text-align: right;
    }

    hr {
        border: none;
        border-top: 1px dashed #000;
        margin: 4px 0;
    }

    /* =========================
       TABLE ITEM STRUK
    ========================= */
    .table-struk {
        width: 100%;
        table-layout: fixed;
        border-collapse: collapse;
    }

    .table-struk td {
        font-size: 11px;
        padding: 0;
        vertical-align: top;
    }

    .col-name {
        width: 60%;
        word-break: break-word;
        white-space: normal;
    }

    .col-qty {
        width: 15%;
        text-align: center;
    }

    .col-total {
        width: 25%;
        text-align: right;
    }

    .table-struk tr {
        line-height: 1.8;
    }

    .info-table {
        width: 100%;
        border-collapse: collapse;
    }

    .info-table td {
        font-size: 11px;
        padding: 0;
        vertical-align: top;
        line-height: 1.5;
    }

    .info-label {
        width: 30%;
        white-space: nowrap;
    }

    .info-colon {
        width: 5%;
        text-align: center;
    }

    .info-value {
        width: 65%;
        word-break: break-word;
        white-space: normal;
    }

    .summary-table {
        width: 100%;
        border-collapse: collapse;
    }

    .summary-table td {
        font-size: 11px;
        padding: 0;
        vertical-align: top;
        line-height: 1.5;
    }

    .summary-label {
        text-align: left;
        padding-right: 6px;
    }

    .summary-value {
        text-align: right;
        white-space: nowrap;
    }

    .summary-value-text {
        text-align: right;
        word-break: break-word;
        white-space: normal;
    }

    .nowrap {
        white-space: nowrap;
    }
</style>

{{-- ========================= STRUK 1 (CUSTOMER) ========================= --}}
<div class="struk">
    <div class="text-center">
        <strong>APOTEK {{ $pharmacy_name }}</strong><br>
        {{ $pharmacy_address }}<br>
        Telp: {{ $pharmacy_phone }}<br>
        SAMARINDA
    </div>

    <hr>
    <div style="text-align: center">
        Bukti Pembayaran<br>
        {{ $transaction->updated_at->format('d/m/Y H:i:s') }}
    </div>
    <br>

    <table class="info-table">
        <tr>
            <td class="info-label">Nama</td>
            <td class="info-colon">:</td>
            <td class="info-value">{{ $transaction->patients->name ?? '-' }}</td>
        </tr>
        <tr>
            <td class="info-label">Alamat</td>
            <td class="info-colon">:</td>
            <td class="info-value">{{ $transaction->patients->address ?? '-' }}</td>
        </tr>
        <tr>
            <td class="info-label">No.Telp</td>
            <td class="info-colon">:</td>
            <td class="info-value">{{ $transaction->patients->phone ?? '-' }}</td>
        </tr>
        @if (in_array($transaction->transaction_type, ['RESEP TUNAI', 'KREDIT']) || (strtoupper((string) $transaction->transaction_type) === 'JASA' && strtoupper((string) $transaction->service_invoice_type) === 'RESEP TUNAI'))
            <tr>
                <td class="info-label">Dokter</td>
                <td class="info-colon">:</td>
                <td class="info-value">{{ $transaction->doctors->name ?? '-' }}</td>
            </tr>
        @endif
    </table>

    <br>

    {{-- Transaction info --}}
    <table class="info-table">
        <tr>
            <td class="info-label">Nomor</td>
            <td class="info-colon">:</td>
            <td class="info-value">{{ $transaction->transaction_code }}</td>
        </tr>
        <tr>
            <td class="info-label">Operator</td>
            <td class="info-colon">:</td>
            <td class="info-value">{{ $operator }}</td>
        </tr>
    </table>

    <hr>

    {{-- =========================
         ITEM LIST
    ========================= --}}
    @foreach ($transactionCart as $key => $groupItems)
        @if ($key !== 'single')
            <table style="width:100%">
                <tr>
                    <td><strong>Racikan {{ $key }}</strong></td>
                    <td class="text-right">
                        @php
                            // 1. Sum the 'total_price' of all medicines inside this specific Racikan
                            $racikanPrice = $groupItems->sum(fn ($item) => is_numeric($item->total_price) ? (float) $item->total_price : 0);

                            $embalase = $groupItems->sum(fn ($item) => is_numeric($item->embalase) ? (float) $item->embalase : 0);
                        @endphp

                        {{ number_format($racikanPrice + $embalase) }}
                    </td>
                </tr>
            </table>
        @else
            <table class="table-struk">
                {{-- Loop through $groupItems for the single items --}}
                @foreach ($groupItems as $item)
                    <tr>
                        <td class="col-name">
                            {{ $item->medicine?->name ?? '-' }}
                        </td>
                        <td class="col-qty">
                            {{ $item->quantity }}
                        </td>
                        <td class="col-total">
                            {{-- Add the item's specific embalase to its total_price --}}
                            {{ number_format((float) (is_numeric($item->total_price) ? $item->total_price : 0) + (float) (is_numeric($item->embalase) ? $item->embalase : 0)) }}
                        </td>
                    </tr>
                @endforeach
            </table>
        @endif
    @endforeach

    @if (!empty($service))
        <table class="table-struk">
            <tr>
                <td class="col-name">{{ $service->service_name }}</td>
                <td class="col-qty">1</td>
                <td class="col-total">{{ number_format((float) $service->price) }}</td>
            </tr>
        </table>
    @endif

    <hr>

    @php
        $resolvedIsSplitBill = $isSplitBill ?? (!empty($transaction->is_split_bill) && (float) ($transaction->split_cash_amount ?? 0) > 0);
        $resolvedSplitBankLabel = $splitBankLabel ?? (\App\Support\PaymentMethod::cleanBankName($transaction->transfer_bank_name) ?: strtoupper(trim((string) ($transaction->payment_method ?: 'BANK'))));
        $resolvedSplitBankAmount = $splitBankAmount ?? (float) ($transaction->split_bank_amount ?? 0);
        $resolvedSplitCashAmount = $splitCashAmount ?? (float) ($transaction->split_cash_amount ?? 0);
        $resolvedPaymentMethod = $paymentMethodLabel ?? \App\Support\PaymentMethod::receiptLabel(
            $transaction->payment_method,
            $transaction->transfer_bank_name,
            $transaction->transaction_type,
            $resolvedIsSplitBill
        );
    @endphp

    <table class="summary-table">
        <tr>
            <td class="summary-label">Jumlah</td>
            <td class="summary-value">{{ number_format($totalPrice + $totalEmbalase + ($serviceAmount ?? 0)) }}</td>
        </tr>
        <tr>
            <td class="summary-label">Diskon</td>
            <td class="summary-value">-{{ number_format($totaldiscount) }}</td>
        </tr>
        <tr>
            <td class="summary-label"><strong>Total Beli</strong></td>
            <td class="summary-value"><strong>{{ number_format($totalFinalPrice) }}</strong></td>
        </tr>
        @if (($shippingFee ?? 0) > 0)
            <tr>
                <td class="summary-label">Ongkir{{ ($shippingLabel ?? '') !== '' ? ' (' . $shippingLabel . ')' : '' }}</td>
                <td class="summary-value">{{ number_format($shippingFee) }}</td>
            </tr>
            <tr>
                <td class="summary-label"><strong>Total + Ongkir</strong></td>
                <td class="summary-value"><strong>{{ number_format($totalFinalPrice + $shippingFee) }}</strong></td>
            </tr>
        @endif
        <tr>
            <td class="summary-label">Bayar</td>
            <td class="summary-value">{{ number_format((float) (is_numeric($transaction->paid) ? $transaction->paid : 0)) }}</td>
        </tr>
        <tr>
            <td class="summary-label">Kembalian</td>
            <td class="summary-value">{{ number_format((float) (is_numeric($transaction->changes) ? $transaction->changes : 0)) }}</td>
        </tr>
        <tr>
            <td class="summary-label nowrap">Metode</td>
            <td class="summary-value-text">{{ $resolvedPaymentMethod }}</td>
        </tr>
        @if ($resolvedIsSplitBill)
            <tr>
                <td class="summary-label nowrap">- {{ $resolvedSplitBankLabel }}</td>
                <td class="summary-value">{{ number_format($resolvedSplitBankAmount) }}</td>
            </tr>
            <tr>
                <td class="summary-label nowrap">- TUNAI</td>
                <td class="summary-value">{{ number_format($resolvedSplitCashAmount) }}</td>
            </tr>
        @endif
    </table>

    <hr>

    <div class="text-center">
        Terima Kasih<br>
        Semoga Sehat Selalu
    </div>
</div>

<script>
    window.onload = () => {
        window.print();
        window.onafterprint = () => window.close();
    }
</script>

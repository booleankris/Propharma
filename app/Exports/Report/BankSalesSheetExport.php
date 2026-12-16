<?php

namespace App\Exports\Report;

use App\Models\MedicineTransactions;
use App\Models\Pharmacies;
use App\Support\LiphTransactionScope;
use App\Support\PaymentMethod;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BankSalesSheetExport implements FromArray, WithStyles, WithColumnWidths, WithTitle
{
    protected $pharmacyId;
    protected $startDate;
    protected $endDate;
    protected $pharmacyName;
    protected $pharmacyAddress;
    protected $shift;
    protected $shiftType;
    protected $bankName;
    protected $isRecap;
    protected $allBanksData;
    protected $transactions;
    protected $shippingTransactions;
    protected $hasTrxDiscount = false;

    /**
     * Urutan tampil baris "TOTAL <BANK>" pada sheet rekapitulasi pembayaran.
     */
    public const BANK_NAME_ORDER = ['MANDIRI', 'BCA', 'BNI', 'BRI', 'BTN'];

    public function __construct(
        $pharmacyId,
        $startDate,
        $endDate,
        $pharmacyName = '',
        $pharmacyAddress = '',
        $shift = null,
        $shiftType = 'semua',
        $bankName = null,
        $isRecap = false,
        $allBanksData = [],
        $transactions = null,
        $shippingTransactions = []
    ) {
        $this->pharmacyId           = $pharmacyId;
        $this->startDate            = Carbon::parse($startDate)->startOfDay();
        $this->endDate              = Carbon::parse($endDate)->endOfDay();
        $this->pharmacyName         = $pharmacyName ?: 'APOTEK SAHABAT';
        $this->pharmacyAddress      = $pharmacyAddress ?: '';
        $this->shift                = $shift;
        $this->shiftType            = $shiftType;
        $this->bankName             = $bankName;
        $this->isRecap              = $isRecap;
        $this->allBanksData         = $allBanksData;
        $this->transactions         = $transactions;
        $this->shippingTransactions = $shippingTransactions;
    }

    public function title(): string
    {
        if ($this->isRecap) {
            return 'Rekap Pembayaran';
        }

        $title = $this->bankName ?: 'Lainnya';
        // Clean Excel sheet title (max 31 chars, no invalid chars)
        $cleanTitle = preg_replace('/[\\\\\\/?*\\[\\]:]/', '', $title);
        return mb_substr($cleanTitle, 0, 31);
    }

    public function array(): array
    {
        $pharmacy = Pharmacies::find($this->pharmacyId);
        $pharmacyName = $pharmacy->name ?? $this->pharmacyName;
        $pharmacyAddress = $pharmacy->address ?? $this->pharmacyAddress;

        $header = [
            [$pharmacyName],
            [$pharmacyAddress],
            [''],
            [$this->isRecap ? 'REKAPITULASI PENJUALAN PER PEMBAYARAN' : 'LAPORAN PENJUALAN : ' . strtoupper($this->bankName ?: 'METODE BAYAR')],
            ['Periode : ' . $this->startDate->format('d/m/Y') . ' s/d ' . $this->endDate->format('d/m/Y') . ($this->shiftType === 'shift' && $this->shift ? ' (Shift ' . $this->shift . ')' : '')],
            [''],
        ];

        $body = $this->isRecap ? $this->buildRecapRows() : $this->buildDetailRows();

        return array_merge($header, $body);
    }

    /**
     * Ambil nama jenis bank dari label kategori pembayaran.
     * Contoh: "TRANSFER MANDIRI", "DEBIT MANDIRI", "QRIS MANDIRI" => "MANDIRI".
     */
    public static function resolveBankBucket(string $paymentLabel): string
    {
        $label = strtoupper(trim($paymentLabel));

        // Buang prefix metode bayar agar nama bank dapat diambil dari sisa label.
        $stripped = trim((string) preg_replace('/^(TRANSFER|DEBIT|QRIS|VA|E-?WALLET|EWALLET)\b\s*/i', '', $label));

        if ($stripped === '') {
            return 'LAINNYA';
        }

        foreach (self::BANK_NAME_ORDER as $bankName) {
            if ($stripped === $bankName || str_contains($stripped, $bankName)) {
                return $bankName;
            }
        }

        return $stripped;
    }

    /**
     * Build rows for the Recap Summary Sheet
     */
    private function buildRecapRows(): array
    {
        $tableHeaders = [
            'No',
            'Pembayaran',
            'Jumlah Struk',
            'Total Qty Obat',
            'Subtotal Kotor',
            'Diskon Transaksi',
            'Total Netto',
        ];

        $rows = [];
        $rows[] = $tableHeaders;

        $no = 1;
        $totalKasStruk = 0;
        $totalKasQty = 0;
        $totalKasGross = 0;
        $totalKasDiscount = 0;
        $totalKasNet = 0;
        $grandTotalJasaNote = 0;
        $grandTotalOngkirNote = 0;

        // Akumulasi per jenis bank (MANDIRI, BCA, BNI, BRI, BTN, ...)
        $bankTotals = [];

        foreach ($this->allBanksData as $paymentMethod => $data) {
            $strukCount  = $data['struk_count'] ?? 0;
            $qtySum      = $data['qty_sum'] ?? 0;
            $grossSum    = $data['gross_sum'] ?? 0;
            $discSum     = $data['discount_sum'] ?? 0;
            $netSum      = $data['net_sum'] ?? 0;
            $jasaNote    = (int) ($data['jasa_note_sum'] ?? 0);
            $ongkirNote  = (int) ($data['shipping_note_sum'] ?? 0);

            $rows[] = [
                $no++,
                $paymentMethod,
                $strukCount,
                $qtySum,
                $grossSum,
                $discSum,
                $netSum,
            ];

            $methodUpper = strtoupper(trim((string) $paymentMethod));
            if (!in_array($methodUpper, ['KREDIT', 'BELUM BAYAR'], true)) {
                $grandTotalJasaNote   += $jasaNote;
                $grandTotalOngkirNote += $ongkirNote;
            }
            if ($methodUpper === 'CASH') {
                $totalKasStruk    += $strukCount;
                $totalKasQty      += $qtySum;
                $totalKasGross    += $grossSum;
                $totalKasDiscount += $discSum;
                $totalKasNet      += $netSum;
            } elseif (!in_array($methodUpper, ['KREDIT', 'BELUM BAYAR'], true)) {
                $bankKey = self::resolveBankBucket((string) $paymentMethod);
                if (! isset($bankTotals[$bankKey])) {
                    $bankTotals[$bankKey] = ['struk' => 0, 'qty' => 0, 'gross' => 0, 'discount' => 0, 'net' => 0];
                }

                $bankTotals[$bankKey]['struk']    += $strukCount;
                $bankTotals[$bankKey]['qty']      += $qtySum;
                $bankTotals[$bankKey]['gross']    += $grossSum;
                $bankTotals[$bankKey]['discount'] += $discSum;
                $bankTotals[$bankKey]['net']      += $netSum;
            }
        }

        // Sembunyikan jenis bank yang tidak memiliki transaksi pada periode ini (semua nilai nol).
        $bankTotals = array_filter($bankTotals, static function (array $total): bool {
            return (float) $total['struk'] != 0.0
                || (float) $total['qty'] != 0.0
                || (float) $total['gross'] != 0.0
                || (float) $total['discount'] != 0.0
                || (float) $total['net'] != 0.0;
        });

        // Urutkan jenis bank: Mandiri, BCA, BNI, BRI, BTN lebih dulu, sisanya alfabetis.
        $orderedBankTotals = [];
        foreach (self::BANK_NAME_ORDER as $bankName) {
            if (isset($bankTotals[$bankName])) {
                $orderedBankTotals[$bankName] = $bankTotals[$bankName];
            }
        }

        $otherBankTotals = array_diff_key($bankTotals, $orderedBankTotals);
        ksort($otherBankTotals);
        $orderedBankTotals += $otherBankTotals;

        // Total Bank dihitung langsung dari akumulasi per jenis bank agar nominalnya selalu sama.
        $totalBankStruk    = (int) array_sum(array_column($orderedBankTotals, 'struk'));
        $totalBankQty      = array_sum(array_column($orderedBankTotals, 'qty'));
        $totalBankGross    = (int) array_sum(array_column($orderedBankTotals, 'gross'));
        $totalBankDiscount = (int) array_sum(array_column($orderedBankTotals, 'discount'));
        $totalBankNet      = (int) array_sum(array_column($orderedBankTotals, 'net'));

        if (count($this->allBanksData) === 0) {
            $rows[] = ['-', 'Tidak ada transaksi pembayaran pada periode ini', 0, 0, 0, 0, 0];
        }

        $grandTotalStruk    = $totalKasStruk + $totalBankStruk;
        $grandTotalQty      = $totalKasQty + $totalBankQty;
        $grandTotalGross    = $totalKasGross + $totalBankGross;
        $grandTotalDiscount = $totalKasDiscount + $totalBankDiscount;
        $grandTotalNet      = $totalKasNet + $totalBankNet;

        // Total Kas Row (100% samakan dengan tipe pembayaran "CASH")
        $rows[] = [
            '',
            'TOTAL KAS',
            $totalKasStruk,
            $totalKasQty,
            $totalKasGross,
            $totalKasDiscount,
            $totalKasNet,
        ];

        // Total per jenis bank (Total Mandiri, Total BCA, dst)
        // Dihitung dari akumulasi yang sama dengan Total Bank sehingga jumlahnya selalu sama.
        foreach ($orderedBankTotals as $bankName => $bankTotal) {
            $rows[] = [
                '',
                'TOTAL ' . strtoupper($bankName),
                (int) $bankTotal['struk'],
                $bankTotal['qty'],
                (int) $bankTotal['gross'],
                (int) $bankTotal['discount'],
                (int) $bankTotal['net'],
            ];
        }

        // Total Bank Row (akumulasi dari semua transaksi non-cash seperti QRIS, Transfer, dan Debit)
        $rows[] = [
            '',
            'TOTAL BANK',
            $totalBankStruk,
            $totalBankQty,
            $totalBankGross,
            $totalBankDiscount,
            $totalBankNet,
        ];

        // Grand Total Row (Total Kas + Total Bank)
        $rows[] = [
            '',
            'TOTAL KESELURUHAN',
            $grandTotalStruk,
            $grandTotalQty,
            $grandTotalGross,
            $grandTotalDiscount,
            $grandTotalNet,
        ];

        // Note Row: Total Jasa & Ongkir (terpisah, tidak diakumulasikan ke Total Keseluruhan)
        $rows[] = [
            '',
            'TOTAL JASA & ONGKIR',
            '-',
            '-',
            '-',
            'Jasa: ' . number_format($grandTotalJasaNote, 0, ',', '.'),
            'Ongkir: ' . number_format($grandTotalOngkirNote, 0, ',', '.'),
        ];

        return $rows;
    }

    /**
     * Build item-level detail rows for a specific Bank
     */
    private function buildDetailRows(): array
    {
        $tableHeaders = [
            'No',
            'Tanggal & Waktu',
            'No. Struk',
            'Jenis Transaksi',
            'Kode Obat',
            'Nama Obat',
            'Qty',
            'Harga Satuan',
            'Diskon Item',
            'Total Item',
            'Pasien / Pelanggan',
            'Dokter',
            'Kasir',
            'Shift',
        ];

        if ($this->transactions !== null) {
            $transactions = is_array($this->transactions) ? collect($this->transactions) : $this->transactions;
        } else {
            $query = MedicineTransactions::with([
                'transactions.medicine',
                'patients',
                'doctors',
                'user',
                'shift_logs',
                'service',
            ])
                ->where('pharmacy_id', $this->pharmacyId);

            \App\Support\LiphTransactionScope::applySalesStatus($query);
            \App\Support\LiphTransactionScope::applyPeriod(
                $query,
                $this->startDate,
                $this->endDate,
                $this->shiftType,
                $this->shift
            );

            $transactions = $query->orderByRaw('COALESCE(created_at, updated_at) ASC')->get()
                ->filter(fn ($trx) => BankSalesExport::resolveCategory($trx) === $this->bankName);
        }

        $rows = [];
        $rows[] = $tableHeaders;

        $no = 1;
        $totalQty = 0;
        $totalItemDiscount = 0;
        $totalItemAmount = 0;
        $totalTrxDiscount = 0;

        foreach ($transactions as $trx) {
            $dateCol = $trx->created_at ?? $trx->updated_at;
            $tgl = $dateCol ? $dateCol->format('d/m/Y H:i') : '-';
            $code = $trx->transaction_code ?? '-';
            $type = $this->formatDisplayTransactionType($trx);
            $pasien = $trx->patients->name ?? '-';
            $dokter = $trx->doctors->name ?? '-';
            $kasir = $trx->user->name ?? '-';
            $shift = $trx->shift_logs->shift_name ?? ($trx->shift_logs_id ? 'Shift ' . $trx->shift_logs_id : '-');

            $originalMap = LiphExport::TYPE_MAP[$trx->transaction_type] ?? null;
            $originalLabel = $originalMap[1] ?? '';
            $isReturnTrx = in_array($originalLabel, ['Retur Tunai', 'Retur Kredit'], true)
                || in_array(strtoupper(trim((string) $trx->transaction_type)), ['RETUR JUAL', 'RETUR KREDIT'], true)
                || str_starts_with(strtoupper(trim((string) ($trx->transaction_code ?? ''))), 'RT');

            $trxDiscount = (!$isReturnTrx && is_numeric($trx->discount)) ? (int) round((float) $trx->discount) : 0;
            $items = $trx->transactions;

            $isServiceTrx = strtoupper(trim((string) ($trx->transaction_type ?? ''))) === 'JASA';
            $splitPortion = $trx->_split_portion ?? null;

            if ($splitPortion === 'CASH' && !$isReturnTrx && !($isServiceTrx && $items->isEmpty())) {
                $txNet = (int) round(BankSalesExport::calculateTransactionAmount($trx));
                $splitCashInt = (int) round(min(max(0, $txNet), max(0, (float) ($trx->split_cash_amount ?? 0))));
                if ($splitCashInt > 0) {
                    $bankShortLabel = PaymentMethod::cleanBankName($trx->transfer_bank_name)
                        ?: strtoupper(trim((string) ($trx->payment_method ?: 'BANK')));
                    $totalItemAmount += $splitCashInt;
                    $rows[] = [
                        $no++,
                        $tgl,
                        $code,
                        $type,
                        '-',
                        "[SPLIT BILL TUNAI - {$bankShortLabel}]",
                        0,
                        $splitCashInt,
                        0,
                        $splitCashInt,
                        $pasien,
                        $dokter,
                        $kasir,
                        $shift,
                    ];
                }
                continue;
            }

            if ($items->isEmpty()) {
                if ($isServiceTrx && !$isReturnTrx) {
                    $serviceRow = $trx->service ?? null;
                    $servicePrice = $serviceRow ? (int) round((float) $serviceRow->price) : (is_numeric($trx->subtotal) ? (int) round((float) $trx->subtotal) : 0);
                    $serviceLabel = $serviceRow && !empty($serviceRow->service_name)
                        ? '[CATATAN JASA - Tidak Diakumulasikan] ' . $serviceRow->service_name
                        : '[CATATAN JASA - Tidak Diakumulasikan]';

                    if ($servicePrice > 0) {
                        $rows[] = [
                            $no++,
                            $tgl,
                            $code,
                            $type,
                            '-',
                            $serviceLabel,
                            0,
                            $servicePrice,
                            0,
                            $servicePrice,
                            $pasien,
                            $dokter,
                            $kasir,
                            $shift,
                        ];
                    }
                    continue;
                }

                // If no cart items found, still show transaction total
                $subtotal = is_numeric($trx->subtotal) ? (int) round((float) $trx->subtotal) : 0;
                $signedSubtotal = $isReturnTrx ? -abs($subtotal) : $subtotal;
                $qty = $isReturnTrx ? -1 : 1;

                $totalQty += $qty;
                $totalItemAmount += $signedSubtotal;

                $rows[] = [
                    $no++,
                    $tgl,
                    $code,
                    $type,
                    '-',
                    $isReturnTrx ? '[RETUR PENJUALAN]' : 'Transaksi Tanpa Detail Item',
                    $qty,
                    $signedSubtotal,
                    0,
                    $signedSubtotal,
                    $pasien,
                    $dokter,
                    $kasir,
                    $shift,
                ];

                if ($trxDiscount > 0 && !$isReturnTrx) {
                    $totalTrxDiscount += $trxDiscount;
                    $rows[] = [
                        $no++,
                        $tgl,
                        $code,
                        $type,
                        '-',
                        '[DISKON TRANSAKSI]',
                        0,
                        0,
                        0,
                        -$trxDiscount,
                        $pasien,
                        $dokter,
                        $kasir,
                        $shift,
                    ];
                }

                if ($splitPortion === 'BANK' && !$isReturnTrx) {
                    $txNet = $signedSubtotal - $trxDiscount;
                    $splitCashInt = (int) round(min(max(0, $txNet), max(0, (float) ($trx->split_cash_amount ?? 0))));
                    if ($splitCashInt > 0) {
                        $totalItemAmount -= $splitCashInt;
                        $rows[] = [
                            $no++,
                            $tgl,
                            $code,
                            $type,
                            '-',
                            '[SPLIT BILL - POTONG TUNAI KE KAS]',
                            0,
                            -$splitCashInt,
                            0,
                            -$splitCashInt,
                            $pasien,
                            $dokter,
                            $kasir,
                            $shift,
                        ];
                    }
                }
                continue;
            }

            $trxItemsTotal = 0;
            foreach ($items as $item) {
                $medicine = $item->medicine;
                $medCode  = $medicine->code ?? '-';
                $medName  = $medicine->name ?? 'Obat Tidak Ditemukan';
                $qty      = (float) ($item->quantity ?? 0);
                $price    = (int) round((float) ($item->item_price ?? 0));
                $itemDiscount = (int) round((float) ($item->discount ?? 0));
                $final    = (int) round((float) ($item->final_price ?? ($item->total_price ?? ($qty * $price - $itemDiscount))));

                $effectiveType = $item->cart_type
                    ? (LiphExport::CART_TYPE_ABBR[$item->cart_type] ?? $item->cart_type)
                    : $trx->transaction_type;
                $effectiveMap = LiphExport::TYPE_MAP[$effectiveType] ?? $originalMap;
                $isReturn = $isReturnTrx || in_array($effectiveMap[1] ?? $originalLabel, ['Retur Tunai', 'Retur Kredit'], true);

                $unitPrice = ($qty > 0)
                    ? (int) round(($item->total_price ?? ($final + $itemDiscount)) / $qty)
                    : $price;

                if ($isReturn) {
                    $qty = -abs($qty);
                    $unitPrice = -abs($unitPrice);
                    $itemDiscount = 0;
                    $final = -abs($final);
                }

                $totalQty += $qty;
                $totalItemDiscount += $itemDiscount;
                $totalItemAmount += $final;
                $trxItemsTotal += $final;

                $rows[] = [
                    $no++,
                    $tgl,
                    $code,
                    $type,
                    $medCode,
                    $medName,
                    $qty,
                    $unitPrice,
                    $itemDiscount,
                    $final,
                    $pasien,
                    $dokter,
                    $kasir,
                    $shift,
                ];
            }

            // Baris catatan jasa (transaksi tipe JASA): tampilkan di detail seperti ongkir,
            // tetapi tidak diakumulasikan ke total omzet penjualan obat.
            $serviceRow = $trx->service ?? null;
            $serviceRowPrice = $serviceRow ? (int) round((float) $serviceRow->price) : 0;

            if ($serviceRow && $serviceRowPrice > 0) {
                $serviceLabel = !empty($serviceRow->service_name)
                    ? '[CATATAN JASA - Tidak Diakumulasikan] ' . $serviceRow->service_name
                    : '[CATATAN JASA - Tidak Diakumulasikan]';

                $rows[] = [
                    $no++,
                    $tgl,
                    $code,
                    $type,
                    '-',
                    $serviceLabel,
                    0,
                    $serviceRowPrice,
                    0,
                    $serviceRowPrice,
                    $pasien,
                    $dokter,
                    $kasir,
                    $shift,
                ];
            }

            if ($trxDiscount > 0 && !$isReturnTrx) {
                $totalTrxDiscount += $trxDiscount;
                $rows[] = [
                    $no++,
                    $tgl,
                    $code,
                    $type,
                    '-',
                    '[DISKON TRANSAKSI]',
                    0,
                    0,
                    0,
                    -$trxDiscount,
                    $pasien,
                    $dokter,
                    $kasir,
                    $shift,
                ];
            }

            if ($splitPortion === 'BANK' && !$isReturnTrx) {
                $txNet = $trxItemsTotal - $trxDiscount;
                $splitCashInt = (int) round(min(max(0, $txNet), max(0, (float) ($trx->split_cash_amount ?? 0))));
                if ($splitCashInt > 0) {
                    $totalItemAmount -= $splitCashInt;
                    $rows[] = [
                        $no++,
                        $tgl,
                        $code,
                        $type,
                        '-',
                        '[SPLIT BILL - POTONG TUNAI KE KAS]',
                        0,
                        -$splitCashInt,
                        0,
                        -$splitCashInt,
                        $pasien,
                        $dokter,
                        $kasir,
                        $shift,
                    ];
                }
            }
        }

        $shippingNoteRows = is_array($this->shippingTransactions) ? collect($this->shippingTransactions) : ($this->shippingTransactions ?? collect());
        if ($this->transactions === null && $shippingNoteRows->isEmpty()) {
            $shipQuery = MedicineTransactions::with(['patients', 'doctors', 'user', 'shift_logs'])
                ->where('pharmacy_id', $this->pharmacyId)
                ->where('has_doctor_shipping_fee', 1)
                ->where('doctor_shipping_fee', '>', 0);

            \App\Support\LiphTransactionScope::applySalesStatus($shipQuery);
            \App\Support\LiphTransactionScope::applyPeriod(
                $shipQuery,
                $this->startDate,
                $this->endDate,
                $this->shiftType,
                $this->shift
            );

            $shippingNoteRows = $shipQuery->orderByRaw('COALESCE(created_at, updated_at) ASC')->get()
                ->filter(fn ($trx) => BankSalesExport::resolveShippingCategory($trx) === $this->bankName);
        }

        foreach ($shippingNoteRows as $shipTrx) {
            $shipFee = (int) round((float) ($shipTrx->doctor_shipping_fee ?? 0));
            if ($shipFee <= 0) {
                continue;
            }
            $dateCol = $shipTrx->created_at ?? $shipTrx->updated_at;
            $tgl = $dateCol ? $dateCol->format('d/m/Y H:i') : '-';
            $code = $shipTrx->transaction_code ?? '-';
            $type = $this->formatDisplayTransactionType($shipTrx);
            $pasien = $shipTrx->patients->name ?? '-';
            $dokter = $shipTrx->doctors->name ?? '-';
            $kasir = $shipTrx->user->name ?? '-';
            $shift = $shipTrx->shift_logs->shift_name ?? ($shipTrx->shift_logs_id ? 'Shift ' . $shipTrx->shift_logs_id : '-');

            // Tampilkan nominal ongkir pada kolom Total Item agar terbaca di detail,
            // tetapi tetap tidak diakumulasikan ke $totalItemAmount / Total Netto.
            $rows[] = [
                $no++,
                $tgl,
                $code,
                $type,
                '-',
                '[CATATAN ONGKIR - Tidak Diakumulasikan]',
                0,
                $shipFee,
                0,
                $shipFee,
                $pasien,
                $dokter,
                $kasir,
                $shift,
            ];
        }

        if ($transactions->isEmpty() && $shippingNoteRows->isEmpty()) {
            $rows[] = ['-', '-', '-', '-', '-', 'Tidak ada transaksi untuk pembayaran ini', 0, 0, 0, 0, '-', '-', '-', '-'];
        }

        $this->hasTrxDiscount = ($totalTrxDiscount > 0);
        $bankTitle = strtoupper($this->bankName ?: 'PEMBAYARAN');

        if ($totalTrxDiscount > 0) {
            $rows[] = [
                '',
                'SUBTOTAL ITEM ' . $bankTitle,
                '',
                '',
                '',
                '',
                $totalQty,
                '',
                (int) $totalItemDiscount,
                (int) $totalItemAmount,
                '',
                '',
                '',
                '',
            ];
            $rows[] = [
                '',
                'TOTAL DISKON TRANSAKSI',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                (int) (-$totalTrxDiscount),
                '',
                '',
                '',
                '',
            ];
            $rows[] = [
                '',
                'TOTAL NETTO ' . $bankTitle,
                '',
                '',
                '',
                '',
                $totalQty,
                '',
                (int) ($totalItemDiscount + $totalTrxDiscount),
                (int) ($totalItemAmount - $totalTrxDiscount),
                '',
                '',
                '',
                '',
            ];
        } else {
            $rows[] = [
                '',
                'TOTAL ' . $bankTitle,
                '',
                '',
                '',
                '',
                $totalQty,
                '',
                (int) $totalItemDiscount,
                (int) $totalItemAmount,
                '',
                '',
                '',
                '',
            ];
        }

        return $rows;
    }

    /**
     * Format jenis transaksi untuk tampilan detail pembayaran (memperjelas JASA + subtipe).
     */
    private function formatDisplayTransactionType(object $trx): string
    {
        $rawType = strtoupper(trim((string) ($trx->transaction_type ?? '')));

        return ($rawType === 'JASA' && !empty($trx->service_invoice_type))
            ? 'JASA (' . LiphTransactionScope::resolveEffectiveCartAbbr($trx) . ')'
            : ($trx->transaction_type ?? '-');
    }

    public function styles(Worksheet $sheet)
    {
        $highestRow = $sheet->getHighestRow();
        $highestColumn = $sheet->getHighestColumn();

        // 1. Pharmacy Title & Header Styling
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A2')->getFont()->setSize(10);
        $sheet->getStyle('A4')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A5')->getFont()->setItalic(true)->setSize(10);
        if ($this->isRecap) {
            $sheet->getStyle('A6')->applyFromArray([
                'font' => [
                    'italic' => true,
                    'size'   => 9,
                    'color'  => ['rgb' => '64748B'],
                ],
            ]);
        }

        // 2. Table Header Row (Row 7)
        $headerRow = 7;
        $sheet->getStyle("A{$headerRow}:{$highestColumn}{$headerRow}")->applyFromArray([
            'font' => [
                'bold'  => true,
                'color' => ['rgb' => '1E293B'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'fill' => [
                'fillType'   => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F1F5F9'],
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'CBD5E1'],
                ],
            ],
        ]);

        // 3. Table Data Borders & Alignment
        if ($highestRow > $headerRow) {
            $sheet->getStyle("A{$headerRow}:{$highestColumn}{$highestRow}")->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color'       => ['rgb' => 'E2E8F0'],
                    ],
                ],
            ]);

            // Number Formats
            if ($this->isRecap) {
                // Column C..G numeric
                $sheet->getStyle("A8:A{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("C8:C{$highestRow}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("D8:D{$highestRow}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("E8:G{$highestRow}")->getNumberFormat()->setFormatCode('#,##0');

                for ($row = 8; $row <= $highestRow; $row++) {
                    $label = strtoupper(trim((string) $sheet->getCell("B{$row}")->getValue()));

                    if ($label === 'KREDIT' || $label === 'CASH') {
                        $sheet->getStyle("A{$row}:G{$row}")->getFont()->setBold(true);
                    } elseif ($label === 'TOTAL KAS') {
                        $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                            'font' => ['bold' => true],
                            'borders' => [
                                'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
                            ],
                        ]);
                    } elseif ($label === 'TOTAL BANK') {
                        $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                            'font' => ['bold' => true],
                            'borders' => [
                                'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                            ],
                        ]);
                    } elseif ($label === 'TOTAL KESELURUHAN') {
                        $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                            'font' => ['bold' => true],
                            'fill' => [
                                'fillType'   => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                                'startColor' => ['rgb' => 'F1F5F9'],
                            ],
                            'borders' => [
                                'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
                                'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => '64748B']],
                            ],
                        ]);
                    } elseif ($label === 'TOTAL JASA & ONGKIR') {
                        $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                            'font' => ['bold' => true, 'italic' => true],
                            'fill' => [
                                'fillType'   => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                                'startColor' => ['rgb' => 'F8FAFC'],
                            ],
                        ]);
                        $sheet->getStyle("C{$row}:E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                        $sheet->getStyle("F{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    } elseif (str_starts_with($label, 'TOTAL ')) {
                        // Baris total per jenis bank: TOTAL MANDIRI, TOTAL BCA, dst.
                        $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                            'font' => ['bold' => true, 'italic' => true],
                        ]);
                    }
                }
            } else {
                // Detail numeric and text format
                $sheet->getStyle("A8:A{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("B8:B{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("C8:C{$highestRow}")->getNumberFormat()->setFormatCode(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT);
                $sheet->getStyle("C8:C{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("D8:D{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("E8:E{$highestRow}")->getNumberFormat()->setFormatCode(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT);
                $sheet->getStyle("E8:E{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("G8:G{$highestRow}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("H8:J{$highestRow}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("J8:J{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("N8:N{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            // Total Bottom Row Highlight (Detail Sheets Only)
            if (! $this->isRecap && $this->hasTrxDiscount && $highestRow >= 10) {
                $subtotalRow = $highestRow - 2;
                $discRow     = $highestRow - 1;
                $netRow      = $highestRow;

                // Subtotal Item row
                $sheet->getStyle("A{$subtotalRow}:{$highestColumn}{$subtotalRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'borders' => [
                        'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
                    ],
                ]);

                // Total Diskon Transaksi row
                $sheet->getStyle("A{$discRow}:{$highestColumn}{$discRow}")->applyFromArray([
                    'font' => ['bold' => true, 'italic' => true],
                ]);

                // Total Netto row
                $sheet->getStyle("A{$netRow}:{$highestColumn}{$netRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType'   => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F8FAFC'],
                    ],
                    'borders' => [
                        'top' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color'       => ['rgb' => '94A3B8'],
                        ],
                        'bottom' => [
                            'borderStyle' => Border::BORDER_DOUBLE,
                            'color'       => ['rgb' => '64748B'],
                        ],
                    ],
                ]);
            } elseif (! $this->isRecap) {
                $sheet->getStyle("A{$highestRow}:{$highestColumn}{$highestRow}")->applyFromArray([
                    'font' => [
                        'bold' => true,
                    ],
                    'fill' => [
                        'fillType'   => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F8FAFC'],
                    ],
                    'borders' => [
                        'top' => [
                            'borderStyle' => Border::BORDER_MEDIUM,
                            'color'       => ['rgb' => '94A3B8'],
                        ],
                        'bottom' => [
                            'borderStyle' => Border::BORDER_DOUBLE,
                            'color'       => ['rgb' => '64748B'],
                        ],
                    ],
                ]);
            }
        }

        return [];
    }

    public function columnWidths(): array
    {
        if ($this->isRecap) {
            return [
                'A' => 6,
                'B' => 28,
                'C' => 16,
                'D' => 16,
                'E' => 20,
                'F' => 22,
                'G' => 24,
            ];
        }

        return [
            'A' => 6,
            'B' => 18,
            'C' => 18,
            'D' => 15,
            'E' => 16,
            'F' => 32,
            'G' => 10,
            'H' => 16,
            'I' => 14,
            'J' => 18,
            'K' => 22,
            'L' => 20,
            'M' => 18,
            'N' => 12,
        ];
    }
}

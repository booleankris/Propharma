<?php

namespace App\Exports\Finance;

use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\Pharmacies;
use App\Services\Finance\JasaReportService;
use App\Support\FinanceAccountBalanceResolver;
use App\Support\KasBankMutationQuery;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class KasBankExport implements FromArray, WithStyles, WithColumnWidths, WithTitle
{
    protected array $targetPharmacyIds;
    protected array $filters;
    protected ?Pharmacies $activePharmacy;
    protected int $activePharmacyId;
    protected int $dataRowCount = 0;
    protected int $dataStartRow = 6;
    protected ?int $totalRow = null;
    protected ?int $netRow = null;
    protected ?int $balanceRow = null;
    protected float $closingBalanceValue = 0.0;
    protected ?int $breakdownTitleRow = null;
    protected ?int $breakdownHeaderRow = null;
    protected array $breakdownDataRows = [];
    protected array $breakdownBridgeRows = [];

    public function __construct(array $targetPharmacyIds, array $filters = [], ?Pharmacies $activePharmacy = null)
    {
        $this->targetPharmacyIds = $targetPharmacyIds;
        $this->filters = $filters;
        $this->activePharmacy = $activePharmacy;
        $this->activePharmacyId = (int) ($activePharmacy?->id ?? (function_exists('getActivePharmacyId') ? getActivePharmacyId() : 1));
        if ($this->activePharmacyId <= 0) {
            $this->activePharmacyId = 1;
        }
    }

    public function title(): string
    {
        return 'Mutasi Kas & Bank';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,  // No
            'B' => 14,  // Tanggal
            'C' => 20,  // No. Dokumen
            'D' => 26,  // Rekening Kas/Bank
            'E' => 25,  // Kategori Transaksi
            'F' => 26,  // Pihak Terkait
            'G' => 44,  // Keterangan / Catatan
            'H' => 20,  // Masuk / Penerimaan (Rp)
            'I' => 20,  // Keluar / Pengeluaran (Rp)
            'J' => 16,  // Petugas / Kasir
        ];
    }

    public function array(): array
    {
        $branchName = $this->activePharmacy ? $this->activePharmacy->name : 'Semua Cabang';

        // 1. Label Periode Tanggal
        $dateRange = KasBankMutationQuery::resolveDateRange(
            $this->filters['start_date'] ?? null,
            $this->filters['end_date'] ?? null,
            '',
            ''
        );
        $startDate = $dateRange['is_custom'] ? $dateRange['start'] : null;
        $endDate = $dateRange['is_custom'] ? $dateRange['end'] : null;
        $filterDateStr = 'Semua Periode';
        if ($startDate && $endDate) {
            $filterDateStr = Carbon::parse($startDate)->format('d/m/Y') . ' s/d ' . Carbon::parse($endDate)->format('d/m/Y');
        }

        // 2. Label Akun Kas/Bank
        $rawAccountId = $this->filters['account_id'] ?? 'all';
        $filterAccountId = ($rawAccountId && $rawAccountId !== 'all') ? (int) $rawAccountId : null;
        $filterAccountName = 'Semua Rekening Kas & Bank';
        $selectedAccount = null;
        if ($filterAccountId) {
            $acc = FinanceAccount::where('pharmacy_id', $this->activePharmacyId)
                ->where('category', 'Kas & Bank')
                ->find($filterAccountId);
            if ($acc) {
                $selectedAccount = $acc;
                $filterAccountName = ($acc->code ? "{$acc->code} - " : '') . $acc->name;
            } else {
                $filterAccountId = null;
            }
        }

        // 3. Label Arah Transaksi
        $filterDirection = strtoupper(trim((string) ($this->filters['direction'] ?? 'ALL')));
        if (!in_array($filterDirection, ['ALL', 'IN', 'OUT'], true)) {
            $filterDirection = 'ALL';
        }
        $filterDirectionName = match ($filterDirection) {
            'IN' => 'Penerimaan / Masuk Saja (Debit)',
            'OUT' => 'Pengeluaran / Keluar Saja (Kredit)',
            default => 'Semua Transaksi (Masuk & Keluar)',
        };

        $hideJasaPassthrough = !empty($this->filters['hide_jasa_passthrough']);
        $modeLabel = $hideJasaPassthrough ? ' | Mode: Tanpa Numpang Lewat Jasa' : '';

        // Header Title Block (Row 1-5)
        $rows = [
            ["APOTEK SAHABAT - {$branchName}"],
            ['BUKU MUTASI KAS & BANK'],
            ["Periode: {$filterDateStr} | Rekening: {$filterAccountName} | Aliran: {$filterDirectionName}{$modeLabel} | Dicetak: " . Carbon::now()->format('d/m/Y H:i')],
            array_fill(0, 10, ''),  // Row 4 Blank
            [  // Row 5 Table Headers
                'No',
                'Tanggal',
                'No. Dokumen / Bukti',
                'Rekening Kas / Bank',
                'Kategori Transaksi',
                'Pihak Terkait',
                'Keterangan / Catatan',
                'Masuk (Debit) (Rp)',
                'Keluar (Kredit) (Rp)',
                'Petugas / Kasir',
            ],
        ];

        // 4. Query Data Mutasi (identik dengan tabel Buku Mutasi Kas & Bank)
        $eagerRelations = [
            'account',
            'expenseAccount',
            'incomeAccount',
            'transferAccount',
            'creator',
            'pharmacy',
            'receivingDetail.creditor',
            'transaction.debtors',
            'transaction.patients',
            'openingInvoice.creditor',
            'openingInvoice.debtor',
        ];
        if (Schema::hasTable('transaction_services')) {
            $eagerRelations[] = 'transaction.service';
        }
        if (Schema::hasTable('doctors')) {
            $eagerRelations[] = 'transaction.doctors';
        }

        $query = FinancePayment::with($eagerRelations);
        $hideJasaPassthrough = !empty($this->filters['hide_jasa_passthrough']);

        KasBankMutationQuery::apply(
            $query,
            $this->activePharmacyId,
            $this->targetPharmacyIds,
            $filterAccountId,
            $filterDirection,
            $startDate,
            $endDate,
            (string) ($this->filters['search'] ?? ''),
            $hideJasaPassthrough
        );

        // Sort ascending by date and id for chronological ledger export
        $payments = $query->orderBy('payment_date', 'asc')->orderBy('id', 'asc')->get();

        // 5. Format Data Rows
        $expandedRows = [];
        $paymentPairs = [];
        $targetAccId = $filterAccountId;

        foreach ($payments as $p) {
            $isTransfer = in_array($p->payment_type, FinanceAccountBalanceResolver::TRANSFER_TYPES, true);

            if (!$isTransfer) {
                $row = $this->formatRowData($p, $targetAccId);
                $expandedRows[] = $row;
                $paymentPairs[] = [$row, $p];
            } elseif ($targetAccId) {
                $row = $this->formatRowData($p, $targetAccId);
                $expandedRows[] = $row;
                $paymentPairs[] = [$row, $p];
            } elseif ($filterDirection === 'IN') {
                if ($p->transfer_account_id) {
                    $row = $this->formatRowData($p, $p->transfer_account_id);
                    $expandedRows[] = $row;
                    $paymentPairs[] = [$row, $p];
                }
            } elseif ($filterDirection === 'OUT') {
                $row = $this->formatRowData($p, null);
                $expandedRows[] = $row;
                $paymentPairs[] = [$row, $p];
            } else {
                // Tampilkan dua sisi mutasi transfer antar akun agar buku kas & bank balance
                $outRow = $this->formatRowData($p, null);
                $expandedRows[] = $outRow;
                $paymentPairs[] = [$outRow, $p];
                if ($p->transfer_account_id) {
                    $inRow = $this->formatRowData($p, $p->transfer_account_id);
                    $expandedRows[] = $inRow;
                    $paymentPairs[] = [$inRow, $p];
                }
            }
        }

        $this->dataRowCount = count($expandedRows);
        $this->breakdownTitleRow = null;
        $this->breakdownHeaderRow = null;
        $this->breakdownDataRows = [];
        $this->breakdownBridgeRows = [];

        $closingDate = $this->resolveClosingDate($endDate, $startDate);
        $balanceSummary = $this->buildClosingBalanceRow($selectedAccount, $closingDate);

        if ($this->dataRowCount === 0) {
            $this->totalRow = null;
            $this->netRow = null;
            $this->balanceRow = $this->dataStartRow + 1;
            $rows[] = [
                'Tidak ada catatan transaksi mutasi kas & bank yang sesuai dengan filter yang dipilih.',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
            ];
            $rows[] = $balanceSummary;
            return $rows;
        }

        $no = 1;
        $totalMasuk = 0.0;
        $totalKeluar = 0.0;

        foreach ($expandedRows as $item) {
            $isPenyesuaian = ($item['category_type'] ?? null) === 'PENYESUAIAN SALDO';
            $masuk = (!$isPenyesuaian && $item['direction'] === 'IN') ? (float) $item['amount'] : 0.0;
            $keluar = (!$isPenyesuaian && $item['direction'] === 'OUT') ? (float) $item['amount'] : 0.0;
            $totalMasuk += $masuk;
            $totalKeluar += $keluar;

            $rows[] = [
                $no++,
                $item['date'],
                $item['document_no'],
                $item['account_name'],
                $item['category_label'],
                $item['party'],
                $item['description'],
                $masuk > 0 ? $masuk : 0,
                $keluar > 0 ? $keluar : 0,
                $item['user'],
            ];
        }

        // Summary Rows
        $this->totalRow = $this->dataStartRow + $this->dataRowCount;
        $this->netRow = $this->totalRow + 1;
        $this->balanceRow = $this->netRow + 1;

        $rows[] = [
            'TOTAL MUTASI',
            '',
            '',
            '',
            '',
            '',
            '',
            $totalMasuk,
            $totalKeluar,
            '',
        ];

        $netCashflow = $totalMasuk - $totalKeluar;
        $rows[] = [
            'ARUS KAS BERSIH (NET CASHFLOW)',
            '',
            '',
            '',
            '',
            '',
            '',
            $netCashflow,
            '',
            $netCashflow >= 0 ? 'Surplus (+)' : 'Defisit (-)',
        ];

        $rows[] = $balanceSummary;

        // 6. Rincian Penyusun Keluar & Masuk (Rekonsiliasi Selisih ke Laporan Pembayaran)
        $reconciliation = $this->buildReconciliationSummaryRows($paymentPairs, $totalMasuk, $totalKeluar, count($rows) + 1);
        foreach ($reconciliation as $recRow) {
            $rows[] = $recRow;
        }

        return $rows;
    }

    /**
     * Susun ringkasan kategori Masuk & Keluar di bagian bawah Excel agar selisih dengan Laporan Pembayaran langsung terlihat.
     */
    protected function buildReconciliationSummaryRows(array $paymentPairs, float $totalMasuk, float $totalKeluar, int $nextRowNum): array
    {
        $inBuckets = [
            'obat' => ['label' => 'Penjualan Obat (Kasir)', 'note' => 'Komponen inti untuk dicocokkan dengan Total Netto di Laporan Pembayaran', 'amount' => 0.0, 'count' => 0],
            'jasa_in' => ['label' => 'Jasa Masuk (Dari Pasien)', 'note' => 'Dipisah ke baris TOTAL JASA & ONGKIR pada Laporan Pembayaran', 'amount' => 0.0, 'count' => 0],
            'ongkir_in' => ['label' => 'Ongkir Masuk (Dari Pasien)', 'note' => 'Dipisah ke baris TOTAL JASA & ONGKIR pada Laporan Pembayaran', 'amount' => 0.0, 'count' => 0],
            'piutang' => ['label' => 'Pelunasan Piutang (Kredit Lama)', 'note' => 'Pembayaran tagihan kredit lama (bukan omzet kasir periode ini)', 'amount' => 0.0, 'count' => 0],
            'transfer_in' => ['label' => 'Transfer / Tarik Tunai / Setor Masuk', 'note' => 'Perpindahan saldo antar rekening kas & bank (bukan penjualan)', 'amount' => 0.0, 'count' => 0],
            'pendapatan' => ['label' => 'Pendapatan Lain-lain', 'note' => 'Penerimaan di luar transaksi kasir', 'amount' => 0.0, 'count' => 0],
        ];

        $outBuckets = [
            'jasa_out' => ['label' => 'Penyerahan Jasa (Numpang Lewat / Talangan Laci)', 'note' => 'Pembayaran jasa dari Kas Apotek (termasuk talangan transaksi QRIS/Transfer Bank)', 'amount' => 0.0, 'count' => 0],
            'ongkir_out' => ['label' => 'Talangan Ongkir (Keluar Laci Kas)', 'note' => 'Pembayaran ongkir dari Kas Apotek (termasuk ongkir QRIS/Transfer Bank)', 'amount' => 0.0, 'count' => 0],
            'retur' => ['label' => 'Retur Penjualan (Refund Kas / Bank)', 'note' => 'Di Laporan Pembayaran langsung memotong angka Total Netto', 'amount' => 0.0, 'count' => 0],
            'transfer_out' => ['label' => 'Setor Kas ke Bank / Tarik / Transfer Keluar', 'note' => 'Perpindahan dana antar rekening kas & bank', 'amount' => 0.0, 'count' => 0],
            'biaya' => ['label' => 'Biaya Operasional Toko', 'note' => 'Pengeluaran beban toko (tidak tercatat di Laporan Pembayaran)', 'amount' => 0.0, 'count' => 0],
            'supplier' => ['label' => 'Pembayaran Supplier / PBF (Hutang / Cash / Konsinyasi)', 'note' => 'Pembelian & pelunasan ke supplier (tidak tercatat di Laporan Pembayaran)', 'amount' => 0.0, 'count' => 0],
        ];

        $hasServicesTable = Schema::hasTable('transaction_services');

        foreach ($paymentPairs as [$item, $p]) {
            if (($item['category_type'] ?? null) === 'PENYESUAIAN SALDO' || ($item['direction'] ?? '') === 'OPENING') {
                continue;
            }

            $amt = (float) ($item['amount'] ?? 0);
            if ($amt <= 0) {
                continue;
            }

            $type = (string) ($item['category_type'] ?? '');
            if (($item['direction'] ?? '') === 'IN') {
                if (in_array($type, ['PENJUALAN TUNAI', 'PENJUALAN NON TUNAI'], true)) {
                    $notesLower = mb_strtolower(trim((string) ($p->notes ?? '')));
                    if (str_starts_with($notesLower, 'penerimaan talangan ongkir')) {
                        $inBuckets['ongkir_in']['amount'] += $amt;
                        $inBuckets['ongkir_in']['count']++;
                    } elseif ($p->transaction && (($hasServicesTable && $p->transaction->service) || strtoupper(trim((string) ($p->transaction->transaction_type ?? ''))) === 'JASA')) {
                        $svcPrice = ($hasServicesTable && $p->transaction->service) ? (float) ($p->transaction->service->price ?? 0) : 0.0;
                        $jasaPortion = $svcPrice > 0 ? min($amt, $svcPrice) : $amt;
                        $obatPortion = round(max(0.0, $amt - $jasaPortion), 2);
                        if ($jasaPortion > 0) {
                            $inBuckets['jasa_in']['amount'] += $jasaPortion;
                            $inBuckets['jasa_in']['count']++;
                        }
                        if ($obatPortion > 0) {
                            $inBuckets['obat']['amount'] += $obatPortion;
                            $inBuckets['obat']['count']++;
                        }
                    } else {
                        $inBuckets['obat']['amount'] += $amt;
                        $inBuckets['obat']['count']++;
                    }
                } elseif ($type === 'PIUTANG') {
                    $inBuckets['piutang']['amount'] += $amt;
                    $inBuckets['piutang']['count']++;
                } elseif ($type === 'PENDAPATAN') {
                    $inBuckets['pendapatan']['amount'] += $amt;
                    $inBuckets['pendapatan']['count']++;
                } else {
                    $inBuckets['transfer_in']['amount'] += $amt;
                    $inBuckets['transfer_in']['count']++;
                }
            } elseif (($item['direction'] ?? '') === 'OUT') {
                if ($type === 'JASA') {
                    $outBuckets['jasa_out']['amount'] += $amt;
                    $outBuckets['jasa_out']['count']++;
                } elseif ($type === 'ONGKIR') {
                    $outBuckets['ongkir_out']['amount'] += $amt;
                    $outBuckets['ongkir_out']['count']++;
                } elseif ($type === 'RETUR PENJUALAN') {
                    $outBuckets['retur']['amount'] += $amt;
                    $outBuckets['retur']['count']++;
                } elseif ($type === 'BIAYA') {
                    $outBuckets['biaya']['amount'] += $amt;
                    $outBuckets['biaya']['count']++;
                } elseif (in_array($type, ['KREDIT', 'CASH', 'KONSINYASI'], true)) {
                    $outBuckets['supplier']['amount'] += $amt;
                    $outBuckets['supplier']['count']++;
                } else {
                    $outBuckets['transfer_out']['amount'] += $amt;
                    $outBuckets['transfer_out']['count']++;
                }
            }
        }

        $sectionRows = [];
        $sectionRows[] = array_fill(0, 10, '');
        $r = $nextRowNum + 1;

        $this->breakdownTitleRow = $r++;
        $sectionRows[] = array_merge(['RINCIAN PENYUSUN KELUAR & MASUK (PENJELASAN SELISIH KE LAPORAN PEMBAYARAN)'], array_fill(0, 9, ''));

        $this->breakdownHeaderRow = $r++;
        $sectionRows[] = [
            'Kategori Penyusun Mutasi',
            '',
            '',
            '',
            '',
            'Keterangan / Perbandingan ke Laporan Pembayaran',
            '',
            'Masuk (Rp)',
            'Keluar (Rp)',
            'Jml Mutasi',
        ];

        foreach ($inBuckets as $key => $b) {
            $val = round($b['amount'], 2);
            if ($val <= 0 && !($key === 'obat' && $totalMasuk > 0)) {
                continue;
            }
            $this->breakdownDataRows[] = $r++;
            $sectionRows[] = [
                'MASUK • ' . $b['label'],
                '',
                '',
                '',
                '',
                $b['note'],
                '',
                $val,
                0,
                $b['count'] . ' baris',
            ];
        }

        foreach ($outBuckets as $b) {
            $val = round($b['amount'], 2);
            if ($val <= 0) {
                continue;
            }
            $this->breakdownDataRows[] = $r++;
            $sectionRows[] = [
                'KELUAR • ' . $b['label'],
                '',
                '',
                '',
                '',
                $b['note'],
                '',
                0,
                $val,
                $b['count'] . ' baris',
            ];
        }

        $obatMasuk = round($inBuckets['obat']['amount'], 2);
        $returKeluar = round($outBuckets['retur']['amount'], 2);
        $obatNetto = round($obatMasuk - $returKeluar, 2);
        $nonObatMasuk = round(max(0.0, $totalMasuk - $obatMasuk), 2);
        $nonReturKeluar = round(max(0.0, $totalKeluar - $returKeluar), 2);

        if ($totalMasuk > 0 || $returKeluar > 0) {
            $this->breakdownBridgeRows[] = ['row' => $r++, 'type' => 'net_obat'];
            $sectionRows[] = [
                'ESTIMASI PENJUALAN OBAT NETTO (Obat Masuk - Retur)',
                '',
                '',
                '',
                '',
                'Angka acuan untuk dicocokkan ke Total Kas / Bank pada Laporan Pembayaran',
                '',
                $obatNetto,
                0,
                'Acuan Obat',
            ];
        }

        if ($nonObatMasuk > 0) {
            $this->breakdownBridgeRows[] = ['row' => $r++, 'type' => 'non_obat_in'];
            $sectionRows[] = [
                'SELISIH MASUK NON-OBAT (Jasa + Ongkir + Piutang + Transfer + Pendapatan)',
                '',
                '',
                '',
                '',
                'Total pemasukan non-obat yang membuat Total Masuk Kas/Bank > Laporan Pembayaran',
                '',
                $nonObatMasuk,
                0,
                'Non-Obat (+)',
            ];
        }

        if ($nonReturKeluar > 0) {
            $this->breakdownBridgeRows[] = ['row' => $r++, 'type' => 'non_obat_out'];
            $sectionRows[] = [
                'PENGELUARAN TALANGAN & NON-PENJUALAN (Jasa + Ongkir + Biaya + Supplier + Setor)',
                '',
                '',
                '',
                '',
                'Uang keluar operasional/talangan bank yang mengurangi Arus Kas Bersih',
                '',
                0,
                $nonReturKeluar,
                'Pengeluaran (-)',
            ];
        }

        return $sectionRows;
    }

    /**
     * Resolve the effective cutoff date for the exported closing balance row.
     */
    protected function resolveClosingDate(?string $endDate, ?string $startDate): string
    {
        if ($endDate) {
            return $endDate;
        }
        if ($startDate) {
            return $startDate;
        }

        $month = (int) ($this->filters['month'] ?? 0);
        $year = (int) ($this->filters['year'] ?? 0);
        if ($month >= 1 && $month <= 12 && $year >= 2000) {
            return Carbon::createFromDate($year, $month, 1)->endOfMonth()->toDateString();
        }

        return Carbon::now()->toDateString();
    }

    /**
     * Build the closing balance summary row as of the exported cutoff date.
     */
    protected function buildClosingBalanceRow(?FinanceAccount $selectedAccount, string $closingDate): array
    {
        $todayDate = Carbon::now()->toDateString();
        $formattedDate = Carbon::parse($closingDate)->format('d/m/Y');

        if ($selectedAccount) {
            $closingBalance = FinanceAccountBalanceResolver::resolveClosingBalanceAsOf(
                $selectedAccount,
                $closingDate,
                $todayDate
            );
            $label = 'SALDO ' . mb_strtoupper($selectedAccount->name) . " PER {$formattedDate}";
        } else {
            $pharmacyIds = $this->activePharmacy
                ? [$this->activePharmacyId]
                : (!empty($this->targetPharmacyIds) ? $this->targetPharmacyIds : [$this->activePharmacyId]);

            $accounts = FinanceAccount::whereIn('pharmacy_id', $pharmacyIds)
                ->where('category', 'Kas & Bank')
                ->where('is_active', true)
                ->get();

            $closingBalance = 0.0;
            foreach ($accounts as $account) {
                $closingBalance += FinanceAccountBalanceResolver::resolveClosingBalanceAsOf(
                    $account,
                    $closingDate,
                    $todayDate
                );
            }
            $label = "TOTAL SALDO KAS & BANK PER {$formattedDate}";
        }

        $this->closingBalanceValue = round((float) $closingBalance, 2);

        return [
            $label,
            '',
            '',
            '',
            '',
            '',
            '',
            $this->closingBalanceValue,
            '',
            $this->closingBalanceValue >= 0 ? 'Saldo Akhir' : 'Saldo Minus',
        ];
    }

    protected function formatRowData($p, $forcedAccountId = null): array
    {
        $isMasuk = in_array($p->payment_type, ['PIUTANG', 'TAMBAHAN PIUTANG', 'PENDAPATAN', 'PENJUALAN TUNAI', 'PENJUALAN NON TUNAI'], true);
        $isSaldoAwal = $p->payment_type === 'SALDO AWAL';
        $isSetor = $p->payment_type === 'SETOR';
        $isTarikTunai = $p->payment_type === 'TARIK TUNAI';
        $isTransferBank = $p->payment_type === 'TRANSFER BANK';
        $isPenyesuaian = $p->payment_type === 'PENYESUAIAN SALDO';
        $isOpnameOut = $isPenyesuaian && $p->reference_number === 'OPNAME-OUT';

        if ($isSaldoAwal) {
            $direction = 'OPENING';
            $catLabel = 'Saldo Awal';
        } elseif ($isPenyesuaian) {
            $direction = $isOpnameOut ? 'OUT' : 'IN';
            $catLabel = $isOpnameOut ? 'Penyesuaian Saldo Riil (-)' : 'Penyesuaian Saldo Riil (+)';
        } elseif ($isSetor) {
            if ($forcedAccountId && $p->transfer_account_id == $forcedAccountId) {
                $direction = 'IN';
                $catLabel = 'Setoran Masuk (Bank)';
            } else {
                $direction = 'OUT';
                $catLabel = 'Setor Kas ke Bank';
            }
        } elseif ($isTarikTunai) {
            if ($forcedAccountId && $p->transfer_account_id == $forcedAccountId) {
                $direction = 'IN';
                $catLabel = 'Penerimaan Tarik Tunai (Kas)';
            } else {
                $direction = 'OUT';
                $catLabel = 'Tarik Tunai dari Bank';
            }
        } elseif ($isTransferBank) {
            if ($forcedAccountId && $p->transfer_account_id == $forcedAccountId) {
                $direction = 'IN';
                $catLabel = 'Transfer Masuk (Bank)';
            } else {
                $direction = 'OUT';
                $catLabel = 'Transfer Antar Bank';
            }
        } elseif ($p->payment_type === 'RETUR PENJUALAN') {
            $direction = 'OUT';
            $catLabel = 'Retur Jual (Refund Kasir)';
        } elseif ($p->payment_type === 'ONGKIR') {
            $direction = 'OUT';
            $catLabel = 'Ongkir';
        } elseif ($p->payment_type === 'JASA') {
            $direction = 'OUT';
            $catLabel = 'Jasa';
        } else {
            $direction = $isMasuk ? 'IN' : 'OUT';
            $catLabel = match ($p->payment_type) {
                'PENJUALAN TUNAI' => 'Penjualan Tunai',
                'PENJUALAN NON TUNAI' => 'Penjualan Non-Tunai',
                'PIUTANG' => 'Penerimaan Piutang',
                'TAMBAHAN PIUTANG' => 'Penambahan Pelunasan Piutang',
                'KREDIT' => 'Pelunasan Hutang (PBF)',
                'TAMBAHAN HUTANG' => 'Penambahan Pelunasan Hutang',
                'CASH' => 'Pembelian Cash',
                'KONSINYASI' => 'Pembayaran Konsinyasi',
                'BIAYA' => 'Biaya Operasional',
                'PENDAPATAN' => 'Pendapatan Lain-lain',
                default => $p->payment_type,
            };
        }

        $pihakTerkait = '-';
        $noDokumen = $p->reference_number ?: ('MUT-' . str_pad($p->id, 5, '0', STR_PAD_LEFT));
        $deskripsi = $p->notes;

        if ($p->payment_type === 'PENJUALAN TUNAI') {
            $pihakTerkait = $p->transaction->debtors->name ?? ($p->transaction->patients->name ?? 'Pelanggan Umum');
            $doc = $p->transaction->transaction_code ?? $p->reference_number;
            if ($doc)
                $noDokumen = $doc;
            $deskripsi = JasaReportService::resolveKasBankDescription($p, 'Penerimaan penjualan tunai kasir');
        } elseif ($p->payment_type === 'PENJUALAN NON TUNAI') {
            $pihakTerkait = $p->transaction->debtors->name ?? ($p->transaction->patients->name ?? 'Pelanggan Umum');
            $doc = $p->transaction->transaction_code ?? $p->reference_number;
            if ($doc)
                $noDokumen = $doc;
            $method = $p->transaction->payment_method ?? 'NON-TUNAI';
            $bank = $p->transaction->transfer_bank_name ?? ($p->account->name ?? 'Bank');
            $deskripsi = JasaReportService::resolveKasBankDescription($p, "Penerimaan penjualan {$method} melalui {$bank}");
        } elseif ($p->payment_type === 'PIUTANG') {
            $pihakTerkait = $p->openingInvoice?->debtor?->name
                ?? $p->transaction?->debtors?->name
                ?? ($p->transaction?->patients?->name ?? 'Pelanggan Umum');
            $doc = $p->openingInvoice?->invoice_number ?? $p->transaction?->invoice_number ?? $p->reference_number;
            if ($doc)
                $noDokumen = $doc;
            if (!$deskripsi)
                $deskripsi = "Penerimaan piutang penjualan dari {$pihakTerkait}";
        } elseif ($p->payment_type === 'TAMBAHAN PIUTANG') {
            $pihakTerkait = $p->recipient ?: 'Pelanggan / Debitur';
            if (!$deskripsi)
                $deskripsi = "Penambahan pembayaran pelunasan piutang dari {$pihakTerkait}";
        } elseif ($p->payment_type === 'KREDIT') {
            $pihakTerkait = $p->openingInvoice?->creditor?->name
                ?? ($p->openingInvoice?->creditor_code ?: null)
                ?? $p->receivingDetail?->creditor?->name
                ?? ($p->receivingDetail?->creditor_code ?? 'PBF / Vendor');
            $doc = $p->openingInvoice?->invoice_number ?? $p->receivingDetail?->invoice_number ?? $p->reference_number;
            if ($doc)
                $noDokumen = $doc;
            if (!$deskripsi)
                $deskripsi = "Pelunasan hutang pembelian ke {$pihakTerkait}";
        } elseif ($p->payment_type === 'TAMBAHAN HUTANG') {
            $pihakTerkait = $p->recipient ?: 'PBF / Vendor';
            if (!$deskripsi)
                $deskripsi = "Penambahan pembayaran pelunasan hutang ke {$pihakTerkait}";
        } elseif ($p->payment_type === 'CASH') {
            $pihakTerkait = $p->receivingDetail->creditor->name ?? ($p->receivingDetail->creditor_code ?? 'PBF / Vendor');
            $doc = $p->receivingDetail->invoice_number ?? $p->reference_number;
            if ($doc)
                $noDokumen = $doc;
            if (!$deskripsi)
                $deskripsi = "Pembelian tunai (cash) ke {$pihakTerkait}";
        } elseif ($p->payment_type === 'KONSINYASI') {
            $pihakTerkait = $p->receivingDetail->creditor->name ?? ($p->receivingDetail->creditor_code ?? 'PBF / Vendor');
            $doc = $p->receivingDetail->invoice_number ?? $p->reference_number;
            if ($doc)
                $noDokumen = $doc;
            if (!$deskripsi)
                $deskripsi = "Pembayaran barang konsinyasi terjual ke {$pihakTerkait}";
        } elseif ($p->payment_type === 'BIAYA') {
            $pihakTerkait = $p->recipient ?: ($p->expenseAccount->name ?? 'Biaya Operasional');
            $doc = $p->reference_number ?: ('BY-' . str_pad($p->id, 5, '0', STR_PAD_LEFT));
            if ($doc)
                $noDokumen = $doc;
            if (!$deskripsi)
                $deskripsi = 'Pengeluaran biaya: ' . ($p->expenseAccount->name ?? 'Operasional');
        } elseif ($p->payment_type === 'PENDAPATAN') {
            $pihakTerkait = $p->recipient ?: ($p->incomeAccount->name ?? 'Pendapatan Lain-lain');
            if (!$p->reference_number)
                $noDokumen = 'PL-' . str_pad($p->id, 5, '0', STR_PAD_LEFT);
            if (!$deskripsi)
                $deskripsi = 'Pendapatan lain-lain: ' . ($p->incomeAccount->name ?? 'Pendapatan');
        } elseif ($p->payment_type === 'RETUR PENJUALAN') {
            $pihakTerkait = $p->transaction->patients->name ?? ($p->transaction->debtors->name ?? 'Pelanggan Umum');
            $doc = $p->reference_number ?: ('RT-' . $p->id);
            if ($doc)
                $noDokumen = $doc;
            if (!$deskripsi)
                $deskripsi = 'Pengembalian dana retur penjualan tunai kasir';
        } elseif ($p->payment_type === 'ONGKIR') {
            $pihakTerkait = $p->transaction->debtors->name ?? ($p->transaction->patients->name ?? 'Pelanggan Umum');
            $doc = $p->transaction->transaction_code ?? $p->reference_number;
            $noDokumen = $doc ?: ('ONG-' . str_pad($p->id, 5, '0', STR_PAD_LEFT));
            if (!$deskripsi)
                $deskripsi = 'Pengeluaran talangan ongkir dari Kas Apotek';
        } elseif ($p->payment_type === 'JASA') {
            $pihakTerkait = $p->transaction->patients->name ?? ($p->transaction->debtors->name ?? 'Pelanggan Umum');
            $doc = $p->transaction->transaction_code ?? $p->reference_number;
            $noDokumen = $doc ?: ('JSA-' . str_pad($p->id, 5, '0', STR_PAD_LEFT));
            $deskripsi = JasaReportService::resolveKasBankDescription($p, 'Pengeluaran pembayaran jasa dari Kas Apotek');
        } elseif ($isSaldoAwal) {
            $pihakTerkait = $p->account->name ?? 'Kas / Bank';
            $noDokumen = 'SA-' . str_pad($p->id, 5, '0', STR_PAD_LEFT);
            $deskripsi = $p->notes ?: 'Saldo awal akun Kas & Bank';
        } elseif ($isSetor) {
            if ($forcedAccountId && $p->transfer_account_id == $forcedAccountId) {
                $pihakTerkait = $p->account->name ?? 'Kas Apotek / Drawer';
                $deskripsi = $p->notes ?: 'Setoran masuk dari kas';
            } else {
                $pihakTerkait = $p->transferAccount->name ?? 'Rekening tujuan';
                $deskripsi = $p->notes ?: 'Setoran kas ke rekening';
            }
        } elseif ($isTarikTunai) {
            if ($forcedAccountId && $p->transfer_account_id == $forcedAccountId) {
                $pihakTerkait = $p->account->name ?? 'Rekening Bank';
                $deskripsi = $p->notes ?: 'Penerimaan tarik tunai dari rekening bank ke kas';
            } else {
                $pihakTerkait = $p->transferAccount->name ?? 'Kas Apotek / Drawer';
                $deskripsi = $p->notes ?: 'Tarik tunai dari rekening bank ke kas';
            }
        } elseif ($isTransferBank) {
            if ($forcedAccountId && $p->transfer_account_id == $forcedAccountId) {
                $pihakTerkait = $p->account->name ?? 'Rekening Bank Asal';
                $deskripsi = $p->notes ?: ('Transfer masuk dari ' . ($p->account->name ?? 'rekening bank'));
            } else {
                $pihakTerkait = $p->transferAccount->name ?? 'Rekening Bank Tujuan';
                $deskripsi = $p->notes ?: ('Transfer keluar ke ' . ($p->transferAccount->name ?? 'rekening bank'));
            }
        } elseif ($isPenyesuaian) {
            $pihakTerkait = $p->account->name ?? 'Kas / Bank';
            $noDokumen = 'OPN-' . str_pad($p->id, 5, '0', STR_PAD_LEFT);
            $deskripsi = $p->notes ?: 'Penyesuaian Saldo Riil (Opname)';
        }

        $accountToShow = ($forcedAccountId && $p->transfer_account_id == $forcedAccountId)
            ? $p->transferAccount
            : $p->account;

        return [
            'account_name' => $accountToShow?->name ?? 'Akun Kas',
            'date' => Carbon::parse($p->payment_date)->format('d/m/Y'),
            'amount' => (float) $p->amount,
            'direction' => $direction,
            'category_type' => $p->payment_type,
            'category_label' => $catLabel,
            'document_no' => $noDokumen,
            'party' => $pihakTerkait,
            'description' => $deskripsi ?: 'Transaksi Keuangan',
            'user' => $p->creator->name ?? 'Admin',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        // 1. Title Block Styling
        $sheet->mergeCells('A1:J1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(22);

        $sheet->mergeCells('A2:J2');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => '1E40AF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(20);

        $sheet->mergeCells('A3:J3');
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '64748B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(18);

        // 2. Table Headers (Row 5)
        $sheet->getStyle('A5:J5')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E293B'],  // Dark Slate
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '0F172A']],
            ],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(28);

        // 3. Data Rows Styling
        if ($this->dataRowCount > 0) {
            $start = $this->dataStartRow;
            $end = $start + $this->dataRowCount - 1;

            for ($row = $start; $row <= $end; $row++) {
                $sheet->getRowDimension($row)->setRowHeight(20);

                // Zebra striping
                if ($row % 2 === 1) {
                    $sheet
                        ->getStyle("A{$row}:J{$row}")
                        ->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()
                        ->setRGB('F8FAFC');
                }

                $sheet->getStyle("A{$row}:J{$row}")->applyFromArray([
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);

                // Alignment per kolom
                foreach (['A', 'B', 'C', 'J'] as $col) {
                    $sheet->getStyle("{$col}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }
                foreach (['D', 'E', 'F', 'G'] as $col) {
                    $sheet->getStyle("{$col}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                }
                $sheet->getStyle("C{$row}")->getFont()->setBold(true);

                // Format mata uang & warna
                $sheet->getStyle("H{$row}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                    'numberFormat' => ['formatCode' => '#,##0'],
                    'font' => ['color' => ['rgb' => '059669'], 'bold' => true],  // Emerald
                ]);
                $sheet->getStyle("I{$row}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                    'numberFormat' => ['formatCode' => '#,##0'],
                    'font' => ['color' => ['rgb' => 'DC2626'], 'bold' => true],  // Red/Rose
                ]);
            }

            // 4. Total Row Styling
            if ($this->totalRow !== null) {
                $tRow = $this->totalRow;
                $sheet->mergeCells("A{$tRow}:G{$tRow}");
                $sheet->getStyle("A{$tRow}:G{$tRow}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
                    'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '1E293B']],
                ]);
                $sheet->getStyle("A{$tRow}:J{$tRow}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                    'borders' => [
                        'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
                        'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                    ],
                    'font' => ['bold' => true, 'size' => 10],
                ]);
                $sheet->getStyle("H{$tRow}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                    'numberFormat' => ['formatCode' => '#,##0'],
                    'font' => ['bold' => true, 'color' => ['rgb' => '059669']],
                ]);
                $sheet->getStyle("I{$tRow}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                    'numberFormat' => ['formatCode' => '#,##0'],
                    'font' => ['bold' => true, 'color' => ['rgb' => 'DC2626']],
                ]);
                $sheet->getRowDimension($tRow)->setRowHeight(24);
            }

            // 5. Net Cashflow Row Styling
            if ($this->netRow !== null) {
                $this->styleMergedSummaryRow($sheet, $this->netRow, [
                    'fill' => 'EFF6FF',
                    'border_top' => '3B82F6',
                    'border_bottom' => '93C5FD',
                    'border_all' => 'BFDBFE',
                    'label_text' => '1E3A8A',
                    'value_text' => '1D4ED8',
                    'tag_text' => '1D4ED8',
                ], $this->balanceRow === null);
            }
        } else {
            // Empty state row styling
            $sheet->mergeCells('A6:J6');
            $sheet->getStyle('A6:J6')->applyFromArray([
                'font' => ['italic' => true, 'color' => ['rgb' => '64748B'], 'size' => 10],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                ],
            ]);
            $sheet->getRowDimension(6)->setRowHeight(32);
        }

        // 6. Closing Bank/Cash Balance Row Styling (both populated and empty periods)
        if ($this->balanceRow !== null) {
            $isNegative = $this->closingBalanceValue < 0;
            $this->styleMergedSummaryRow($sheet, $this->balanceRow, [
                'fill' => $isNegative ? 'FEF2F2' : 'ECFDF5',
                'border_top' => $isNegative ? 'EF4444' : '10B981',
                'border_bottom' => $isNegative ? 'B91C1C' : '047857',
                'border_all' => $isNegative ? 'FECACA' : 'A7F3D0',
                'label_text' => $isNegative ? '7F1D1D' : '064E3B',
                'value_text' => $isNegative ? 'B91C1C' : '047857',
                'tag_text' => $isNegative ? 'B91C1C' : '047857',
            ], true);
        }

        // 7. Reconciliation Summary Section Styling
        if ($this->breakdownTitleRow !== null) {
            $tRow = $this->breakdownTitleRow;
            $sheet->mergeCells("A{$tRow}:J{$tRow}");
            $sheet->getStyle("A{$tRow}:J{$tRow}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '0F172A']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'F59E0B']],
                ],
            ]);
            $sheet->getRowDimension($tRow)->setRowHeight(24);
        }

        if ($this->breakdownHeaderRow !== null) {
            $hRow = $this->breakdownHeaderRow;
            $sheet->mergeCells("A{$hRow}:E{$hRow}");
            $sheet->mergeCells("F{$hRow}:G{$hRow}");
            $sheet->getStyle("A{$hRow}:J{$hRow}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '334155']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '1E293B']],
                ],
            ]);
            $sheet->getRowDimension($hRow)->setRowHeight(22);
        }

        foreach ($this->breakdownDataRows as $dRow) {
            $sheet->mergeCells("A{$dRow}:E{$dRow}");
            $sheet->mergeCells("F{$dRow}:G{$dRow}");
            $sheet->getStyle("A{$dRow}:J{$dRow}")->applyFromArray([
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'font' => ['size' => 9],
            ]);
            $sheet->getStyle("A{$dRow}:E{$dRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
                'font' => ['bold' => true, 'color' => ['rgb' => '1E293B']],
            ]);
            $sheet->getStyle("F{$dRow}:G{$dRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'wrapText' => true],
                'font' => ['color' => ['rgb' => '475569']],
            ]);
            $sheet->getStyle("H{$dRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => '#,##0'],
                'font' => ['bold' => true, 'color' => ['rgb' => '059669']],
            ]);
            $sheet->getStyle("I{$dRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => '#,##0'],
                'font' => ['bold' => true, 'color' => ['rgb' => 'DC2626']],
            ]);
            $sheet->getStyle("J{$dRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getRowDimension($dRow)->setRowHeight(22);
        }

        foreach ($this->breakdownBridgeRows as $bridge) {
            $bRow = $bridge['row'];
            $isNetObat = $bridge['type'] === 'net_obat';
            $isNonObatIn = $bridge['type'] === 'non_obat_in';
            $fill = $isNetObat ? 'DCFCE7' : ($isNonObatIn ? 'EFF6FF' : 'FEF2F2');
            $border = $isNetObat ? '16A34A' : ($isNonObatIn ? '3B82F6' : 'EF4444');
            $textColor = $isNetObat ? '14532D' : ($isNonObatIn ? '1E3A8A' : '7F1D1D');

            $sheet->mergeCells("A{$bRow}:E{$bRow}");
            $sheet->mergeCells("F{$bRow}:G{$bRow}");
            $sheet->getStyle("A{$bRow}:J{$bRow}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fill]],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => $border]],
                ],
                'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $textColor]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getStyle("F{$bRow}:G{$bRow}")->getAlignment()->setWrapText(true);
            $sheet->getStyle("H{$bRow}:I{$bRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => '#,##0'],
            ]);
            $sheet->getStyle("J{$bRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getRowDimension($bRow)->setRowHeight(24);
        }

        return [];
    }

    /**
     * Apply consistent merged-row styling for net cashflow and closing balance summary rows.
     */
    protected function styleMergedSummaryRow(Worksheet $sheet, int $row, array $palette, bool $isGrandTotal = false): void
    {
        $sheet->mergeCells("A{$row}:G{$row}");
        $sheet->mergeCells("H{$row}:I{$row}");
        $sheet->getStyle("A{$row}:J{$row}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $palette['fill']]],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => $palette['border_all']]],
                'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => $palette['border_top']]],
                'bottom' => [
                    'borderStyle' => $isGrandTotal ? Border::BORDER_DOUBLE : Border::BORDER_THIN,
                    'color' => ['rgb' => $palette['border_bottom']],
                ],
            ],
            'font' => ['bold' => true, 'size' => 10],
        ]);
        $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => $palette['label_text']]],
        ]);
        $sheet->getStyle("H{$row}")->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
            'numberFormat' => ['formatCode' => '#,##0'],
            'font' => ['bold' => true, 'color' => ['rgb' => $palette['value_text']]],
        ]);
        $sheet->getStyle("J{$row}")->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $palette['tag_text']]],
        ]);
        $sheet->getRowDimension($row)->setRowHeight($isGrandTotal ? 26 : 24);
    }
}

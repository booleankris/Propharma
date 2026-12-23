<?php

namespace App\Services\Finance;

use App\Models\FinanceAccount;
use App\Models\FinanceOpeningInvoice;
use App\Models\FinancePayment;
use App\Models\MedicineTransactions;
use App\Models\ReceivingDetails;
use App\Support\FinanceAccountBalanceResolver;
use App\Support\LiphTransactionScope;
use App\Support\ReceivingInvoiceTotals;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentImportService
{
    private const CHUNK_SIZE = 500;
    private const CUTOFF_KEYWORDS = ['CUTOFF', 'CUT-OFF', 'PRA-CUTOFF', 'NON-KAS'];

    public function __construct(
        protected PayablesReceivablesService $payablesReceivablesService
    ) {
    }

    /**
     * Validasi dan kembalikan ringkasan + detail baris impor (dry-run / preview).
     */
    public function preview(
        string $mode,
        UploadedFile $file,
        array $pharmacyIds,
        $accounts,
        bool $isCutoffImport = false
    ): array {
        $analysis = $mode === 'hutang'
            ? $this->analyzeHutang($file, $pharmacyIds, $accounts, $isCutoffImport)
            : $this->analyzePiutang($file, $pharmacyIds, $accounts, $isCutoffImport);

        return $this->formatPreviewResponse($analysis);
    }

    /**
     * Eksekusi impor pembayaran hutang atau piutang.
     *
     * Ketika $skipInvalid = false, perilaku ketat (all-or-nothing + ValidationException)
     * dipertahankan agar kompatibel dengan pemanggil lama.
     */
    public function execute(
        string $mode,
        UploadedFile $file,
        array $pharmacyIds,
        $accounts,
        bool $isCutoffImport,
        bool $skipInvalid,
        ?int $cutoffAccountId = null,
        ?callable $cutoffResolver = null
    ): array {
        $analysis = $mode === 'hutang'
            ? $this->analyzeHutang($file, $pharmacyIds, $accounts, $isCutoffImport)
            : $this->analyzePiutang($file, $pharmacyIds, $accounts, $isCutoffImport);

        if (!$skipInvalid) {
            $strictErrors = [];
            foreach ($analysis['rows'] as $row) {
                if (
                    $row['status'] === 'error'
                    || ($row['status'] === 'skipped' && in_array($row['reason_code'] ?? '', ['duplicate', 'already_settled'], true))
                ) {
                    $strictErrors[] = $this->formatStrictError($row);
                }
            }
            if (!$analysis['valid_entries'] && !$strictErrors) {
                $strictErrors[] = 'Tidak ada baris data untuk diimpor.';
            }
            if (!empty($strictErrors)) {
                throw ValidationException::withMessages(['file' => implode("\n", $strictErrors)]);
            }
        }

        $entriesToProcess = array_values(array_filter(
            $analysis['valid_entries'],
            fn (array $entry) => ($entry['row']['status'] ?? '') === 'valid'
        ));

        if (!$skipInvalid && empty($entriesToProcess)) {
            throw ValidationException::withMessages(['file' => 'Tidak ada baris data untuk diimpor.']);
        }

        $hasAnyCutoff = collect($entriesToProcess)->contains(fn (array $e) => !empty($e['is_cutoff']));
        if ($hasAnyCutoff && $cutoffAccountId === null && $cutoffResolver !== null) {
            $cutoffAccountId = $cutoffResolver();
        }

        $skippedRows = array_values(array_filter($analysis['rows'], fn (array $r) => $r['status'] === 'skipped'));
        $errorRows = array_values(array_filter($analysis['rows'], fn (array $r) => $r['status'] === 'error'));
        $processedCount = 0;
        $totalAmount = 0.0;
        $processedRows = [];

        if (!empty($entriesToProcess)) {
            DB::transaction(function () use (
                $mode,
                $entriesToProcess,
                $cutoffAccountId,
                $skipInvalid,
                &$processedCount,
                &$totalAmount,
                &$processedRows,
                &$skippedRows
            ) {
                $fallbackDeltas = [];

                foreach ($entriesToProcess as $entry) {
                    $row = $entry['row'];
                    $entryIsCutoff = !empty($entry['is_cutoff']);
                    $account = $entryIsCutoff
                        ? null
                        : FinanceAccount::whereKey($entry['account']->id)->lockForUpdate()->firstOrFail();

                    $result = $mode === 'hutang'
                        ? $this->processHutangEntry($entry, $account, $cutoffAccountId, $skipInvalid)
                        : $this->processPiutangEntry($entry, $account, $cutoffAccountId, $skipInvalid);

                    if ($result['status'] === 'skipped') {
                        $row['status'] = 'skipped';
                        $row['reason_code'] = 'already_settled';
                        $row['reason'] = $result['reason'];
                        $row['suggestion'] = 'Baris dilewati otomatis karena tagihan sudah lunas/diretur penuh.';
                        $skippedRows[] = $row;
                        continue;
                    }

                    if ($account && abs((float) ($result['account_delta'] ?? 0)) >= 0.005) {
                        $fallbackDeltas[(int) $account->id] = ($fallbackDeltas[(int) $account->id] ?? 0.0) + (float) $result['account_delta'];
                    }

                    $row['amount'] = $result['amount'];
                    $processedRows[] = $row;
                    $processedCount++;
                    $totalAmount += $result['amount'];
                }

                FinanceAccountBalanceResolver::syncLiveBalances($fallbackDeltas);
            });
        }

        $failedRows = array_values(array_merge($errorRows, $skippedRows));
        usort($failedRows, fn (array $a, array $b) => ($a['line'] ?? 0) <=> ($b['line'] ?? 0));

        return [
            'processed_count' => $processedCount,
            'skipped_count' => count($skippedRows),
            'error_count' => count($errorRows),
            'total_amount' => round($totalAmount, 2),
            'failed_rows' => $failedRows,
            'processed_rows' => $processedRows,
            'summary' => [
                'total_rows' => $analysis['summary']['total_rows'],
                'processed_count' => $processedCount,
                'skipped_count' => count($skippedRows),
                'error_count' => count($errorRows),
                'total_amount' => round($totalAmount, 2),
            ],
        ];
    }

    /**
     * Unduh file Excel (.xlsx) berisi daftar faktur belum lunas sebagai template siap isi.
     * Kolom A–C tetap identik dengan format impor sehingga file bisa langsung diunggah kembali.
     */
    public function buildUnpaidTemplateResponse(
        string $mode,
        array $pharmacyIds,
        $accounts
    ): StreamedResponse {
        $isHutang = $mode === 'hutang';
        $dataset = $isHutang
            ? $this->payablesReceivablesService->getHutangDataset($pharmacyIds, ['status' => 'BELUM_LUNAS'], false, null, 1)
            : $this->payablesReceivablesService->getPiutangDataset($pharmacyIds, ['status' => 'BELUM_LUNAS'], false, null, 1);

        $rows = $dataset['rows'] ?? [];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Belum Lunas');

        $headers = [
            'A1' => 'No. Faktur',
            'B1' => 'Tanggal Bayar',
            'C1' => 'Kode Bank',
            'D1' => $isHutang ? 'Supplier / PBF' : 'Debitur / Pasien',
            'E1' => $isHutang ? 'Apotek / Gudang' : 'Apotek / Cabang',
            'F1' => 'Tgl. Faktur',
            'G1' => 'Jatuh Tempo',
            'H1' => 'Sisa Tagihan',
        ];
        foreach ($headers as $cell => $label) {
            $sheet->setCellValue($cell, $label);
        }

        $sheet->getStyle('A1:H1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2E8F0'],
            ],
        ]);
        $sheet->getStyle('B1:C1')->getFill()->getStartColor()->setRGB('FEF3C7');

        $r = 2;
        foreach ($rows as $item) {
            $invoice = (string) ($item['nomor'] ?? '');
            $sheet->setCellValueExplicit("A{$r}", $invoice, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B{$r}", '', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$r}", '', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$r}", (string) ($isHutang ? ($item['vendor'] ?? '-') : ($item['debtor'] ?? '-')), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$r}", (string) ($isHutang ? ($item['gudang'] ?? '-') : ($item['apotek'] ?? '-')), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("F{$r}", (string) ($item['tanggal'] ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("G{$r}", (string) ($item['jatuhTempo'] ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValue("H{$r}", round((float) ($item['sisa'] ?? 0), 2));
            $r++;
        }

        $lastRow = max(2, $r - 1);
        $sheet->getStyle("A2:C{$lastRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle("H2:H{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->freezePane('A2');
        foreach (['A' => 24, 'B' => 16, 'C' => 16, 'D' => 30, 'E' => 20, 'F' => 14, 'G' => 14, 'H' => 18] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        // Sheet 2: Daftar Kode Bank aktif cabang
        $bankSheet = $spreadsheet->createSheet();
        $bankSheet->setTitle('Daftar Kode Bank');
        $bankSheet->setCellValue('A1', 'Kode Bank');
        $bankSheet->setCellValue('B1', 'Nama Akun');
        $bankSheet->setCellValue('C1', 'No. Rekening');
        $bankSheet->setCellValue('D1', 'Kategori');
        $bankSheet->getStyle('A1:D1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2E8F0'],
            ],
        ]);

        $br = 2;
        foreach ($accounts as $acc) {
            $bankSheet->setCellValueExplicit("A{$br}", (string) ($acc->code ?? ''), DataType::TYPE_STRING);
            $bankSheet->setCellValueExplicit("B{$br}", (string) ($acc->name ?? ''), DataType::TYPE_STRING);
            $bankSheet->setCellValueExplicit("C{$br}", (string) ($acc->account_number ?? '-'), DataType::TYPE_STRING);
            $bankSheet->setCellValueExplicit("D{$br}", (string) ($acc->category ?? 'Kas & Bank'), DataType::TYPE_STRING);
            $br++;
        }
        $bankSheet->setCellValueExplicit("A{$br}", 'CUTOFF', DataType::TYPE_STRING);
        $bankSheet->setCellValueExplicit("B{$br}", 'Pelunasan Pra-Cut-off (Non-Kas)', DataType::TYPE_STRING);
        $bankSheet->setCellValueExplicit("C{$br}", '-', DataType::TYPE_STRING);
        $bankSheet->setCellValueExplicit("D{$br}", 'Cut-off', DataType::TYPE_STRING);
        foreach (['A' => 18, 'B' => 34, 'C' => 22, 'D' => 16] as $col => $width) {
            $bankSheet->getColumnDimension($col)->setWidth($width);
        }

        $spreadsheet->setActiveSheetIndex(0);
        $filename = $isHutang ? 'daftar-belum-lunas-hutang.xlsx' : 'daftar-belum-lunas-piutang.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    protected function analyzePiutang(UploadedFile $file, array $pharmacyIds, $accounts, bool $isCutoffImport): array
    {
        $rawRows = $this->readSpreadsheetRows($file, 'File tidak dapat dibaca. Gunakan format kolom impor Piutang.');
        $dataRows = array_slice($rawRows, 1);

        $accountsByCode = $accounts->keyBy(fn ($account) => mb_strtolower(trim((string) $account->code)));
        $normalizedRows = [];
        $invoiceNumbers = [];

        foreach ($dataRows as $index => $row) {
            $line = $index + 2;
            $rawInvoice = $this->normalizeCellText($row[0] ?? '');
            $rawDate = $row[1] ?? null;
            $rawBank = $this->normalizeCellText($row[2] ?? '');

            if ($rawInvoice === '' && ($rawDate === null || trim((string) $rawDate) === '') && $rawBank === '') {
                continue;
            }

            $normalizedRows[] = [
                'line' => $line,
                'invoice' => $rawInvoice,
                'raw_date' => $rawDate,
                'raw_date_text' => trim((string) ($rawDate ?? '')),
                'bank_code' => $rawBank,
            ];
            if ($rawInvoice !== '') {
                $invoiceNumbers[] = $rawInvoice;
            }
        }

        $uniqueInvoices = array_values(array_unique($invoiceNumbers));
        $txByCode = [];
        $openingByCode = [];
        $txIds = [];
        $openingIds = [];
        $fallbackSubtotalIds = [];

        foreach (array_chunk($uniqueInvoices, self::CHUNK_SIZE) as $chunk) {
            $txQuery = MedicineTransactions::query()
                ->whereIn('transaction_type', ['KREDIT', 'RESEP KREDIT'])
                ->whereIn('transaction_code', $chunk)
                ->whereIn('pharmacy_id', $pharmacyIds);
            LiphTransactionScope::applySalesStatus($txQuery);

            $txCols = ['id', 'transaction_code', 'transaction_type', 'debtor_id', 'patient_id', 'pharmacy_id', 'subtotal', 'discount', 'paid'];
            $txList = $txQuery->get($txCols);
            foreach ($txList as $tx) {
                $codeKey = (string) $tx->transaction_code;
                $txByCode[$codeKey][] = $tx;
                $txIds[] = (int) $tx->id;
                if ((float) ($tx->subtotal ?? 0) <= 0) {
                    $fallbackSubtotalIds[] = (int) $tx->id;
                }
            }

            if (Schema::hasTable('finance_opening_invoices')) {
                $openings = FinanceOpeningInvoice::query()
                    ->where('type', 'PIUTANG')
                    ->whereIn('invoice_number', $chunk)
                    ->whereIn('pharmacy_id', $pharmacyIds)
                    ->get();
                foreach ($openings as $oi) {
                    $openingByCode[(string) $oi->invoice_number][] = $oi;
                    $openingIds[] = (int) $oi->id;
                }
            }
        }

        $calcSubtotalByTx = [];
        if (!empty($fallbackSubtotalIds) && Schema::hasTable('medicine_cart')) {
            foreach (array_chunk(array_unique($fallbackSubtotalIds), self::CHUNK_SIZE) as $chunkIds) {
                $cartRows = DB::table('medicine_cart')
                    ->whereIn('transaction_id', $chunkIds)
                    ->select(['transaction_id', 'quantity', 'item_price', 'total_price', 'final_price'])
                    ->get();
                foreach ($cartRows as $c) {
                    $qty = (float) ($c->quantity ?? 0);
                    $harga = (float) ($c->item_price ?? 0);
                    $final = is_numeric($c->final_price ?? null)
                        ? (float) $c->final_price
                        : (is_numeric($c->total_price ?? null) ? (float) $c->total_price : ($qty * $harga));
                    $calcSubtotalByTx[(int) $c->transaction_id] = ($calcSubtotalByTx[(int) $c->transaction_id] ?? 0.0) + $final;
                }
            }
        }

        $paidByTx = [];
        $returByTx = [];
        if (!empty($txIds)) {
            foreach (array_chunk(array_unique($txIds), self::CHUNK_SIZE) as $chunkIds) {
                if (Schema::hasTable('finance_payments')) {
                    $payRows = DB::table('finance_payments')
                        ->whereIn('medicine_transaction_id', $chunkIds)
                        ->select(['medicine_transaction_id', DB::raw('SUM(amount) as total_amount')])
                        ->groupBy('medicine_transaction_id')
                        ->get();
                    foreach ($payRows as $pr) {
                        $paidByTx[(int) $pr->medicine_transaction_id] = (float) $pr->total_amount;
                    }
                }
                if (Schema::hasTable('retur')) {
                    $retRows = DB::table('retur')
                        ->whereIn('transaction_id', $chunkIds)
                        ->select(['transaction_id', DB::raw('SUM(total_retur) as sum_retur')])
                        ->groupBy('transaction_id')
                        ->get();
                    foreach ($retRows as $rr) {
                        $returByTx[(int) $rr->transaction_id] = (float) $rr->sum_retur;
                    }
                }
            }
        }

        $paidByOpening = [];
        if (!empty($openingIds) && Schema::hasTable('finance_payments') && Schema::hasColumn('finance_payments', 'opening_invoice_id')) {
            foreach (array_chunk(array_unique($openingIds), self::CHUNK_SIZE) as $chunkIds) {
                $payRows = DB::table('finance_payments')
                    ->whereIn('opening_invoice_id', $chunkIds)
                    ->where('payment_type', '!=', 'RETUR')
                    ->select(['opening_invoice_id', DB::raw('SUM(amount) as total_amount')])
                    ->groupBy('opening_invoice_id')
                    ->get();
                foreach ($payRows as $pr) {
                    $paidByOpening[(int) $pr->opening_invoice_id] = (float) $pr->total_amount;
                }
            }
        }

        $debtorIds = collect($txByCode)->flatten(1)->pluck('debtor_id')
            ->merge(collect($openingByCode)->flatten(1)->pluck('debtor_id'))
            ->filter()->unique()->values()->all();
        $patientIds = collect($txByCode)->flatten(1)->pluck('patient_id')->filter()->unique()->values()->all();
        $debtorsMap = (!empty($debtorIds) && Schema::hasTable('debtors'))
            ? DB::table('debtors')->whereIn('id', $debtorIds)->pluck('name', 'id')->all()
            : [];
        $patientsMap = (!empty($patientIds) && Schema::hasTable('patients'))
            ? DB::table('patients')->whereIn('id', $patientIds)->pluck('name', 'id')->all()
            : [];

        $missingInvoices = array_values(array_filter(
            $uniqueInvoices,
            fn (string $inv) => empty($txByCode[$inv]) && empty($openingByCode[$inv])
        ));
        $diagnostics = $this->diagnoseMissingPiutang($missingInvoices, $pharmacyIds);

        $seenInvoices = [];
        $resultRows = [];
        $validEntries = [];

        foreach ($normalizedRows as $item) {
            $line = $item['line'];
            $invoiceNumber = $item['invoice'];
            $bankCode = $item['bank_code'];
            $rowIsCutoff = $isCutoffImport || in_array(mb_strtoupper($bankCode), self::CUTOFF_KEYWORDS, true);
            $paymentDate = $this->parsePaymentDate($item['raw_date']);
            $formattedRawDate = $paymentDate ?: $item['raw_date_text'];
            $account = $rowIsCutoff ? null : $accountsByCode->get(mb_strtolower($bankCode));

            $rowResult = [
                'line' => $line,
                'invoice' => $invoiceNumber,
                'payment_date' => $formattedRawDate,
                'bank_code' => $rowIsCutoff && $bankCode === '' ? 'CUTOFF' : $bankCode,
                'raw_bank_code' => $bankCode,
                'account_name' => $rowIsCutoff ? 'Pra-Cut-off (Non-Kas)' : ($account?->name ?? ''),
                'party' => '-',
                'source' => null,
                'amount' => 0.0,
                'status' => 'valid',
                'reason_code' => null,
                'reason' => '',
                'suggestion' => '',
                'is_cutoff' => $rowIsCutoff,
            ];

            $fieldErrors = [];
            if ($invoiceNumber === '') {
                $fieldErrors[] = ['code' => 'empty_invoice', 'msg' => 'No. Faktur/Transaksi kosong.'];
            }
            if (!$rowIsCutoff && $bankCode === '') {
                $fieldErrors[] = ['code' => 'empty_bank', 'msg' => 'Kode Bank kosong.'];
            } elseif (!$rowIsCutoff && !$account && $bankCode !== '') {
                $fieldErrors[] = ['code' => 'invalid_bank', 'msg' => "Kode Bank '{$bankCode}' tidak ditemukan atau tidak aktif."];
            }
            if (!$paymentDate) {
                $fieldErrors[] = ['code' => 'invalid_date', 'msg' => 'Tanggal Bayar harus format YYYY-MM-DD atau DD/MM/YYYY.'];
            }

            if ($invoiceNumber !== '') {
                $invoiceKey = mb_strtolower($invoiceNumber);
                if (isset($seenInvoices[$invoiceKey])) {
                    $rowResult['status'] = 'skipped';
                    $rowResult['reason_code'] = 'duplicate';
                    $rowResult['reason'] = "Duplikat baris {$seenInvoices[$invoiceKey]} (nomor '{$invoiceNumber}' sudah tercantum sebelumnya).";
                    $rowResult['suggestion'] = 'Hapus baris duplikat bila tidak diperlukan.';
                    $resultRows[] = $rowResult;
                    continue;
                }
                $seenInvoices[$invoiceKey] = $line;
            }

            $txMatches = $invoiceNumber !== '' ? ($txByCode[$invoiceNumber] ?? []) : [];
            $openingMatches = $invoiceNumber !== '' ? ($openingByCode[$invoiceNumber] ?? []) : [];
            $totalMatches = count($txMatches) + count($openingMatches);

            if ($invoiceNumber !== '' && $totalMatches === 0) {
                $diag = $diagnostics[$invoiceNumber] ?? null;
                $fieldErrors[] = [
                    'code' => $diag['code'] ?? 'not_found',
                    'msg' => $diag['reason'] ?? "Faktur/Transaksi '{$invoiceNumber}' tidak ditemukan pada cabang yang dapat diakses.",
                    'suggestion' => $diag['suggestion'] ?? 'Periksa cabang aktif, spasi, angka 0 di depan, atau menu Hutang vs Piutang.',
                ];
            } elseif ($totalMatches > 1) {
                $fieldErrors[] = [
                    'code' => 'ambiguous',
                    'msg' => "Nomor '{$invoiceNumber}' cocok ke {$totalMatches} transaksi.",
                    'suggestion' => 'Lunasi manual dari halaman Piutang agar tidak salah pilih faktur.',
                ];
            }

            if (!empty($fieldErrors)) {
                $rowResult['status'] = 'error';
                $rowResult['reason_code'] = $fieldErrors[0]['code'];
                $rowResult['reason'] = implode(' ', array_map(fn ($e) => $e['msg'], $fieldErrors));
                $rowResult['suggestion'] = $fieldErrors[0]['suggestion'] ?? 'Perbaiki data pada baris ini lalu unggah ulang.';
                $resultRows[] = $rowResult;
                continue;
            }

            if (count($openingMatches) === 1) {
                $opening = $openingMatches[0];
                $partyName = $opening->debtor_id ? ($debtorsMap[(int) $opening->debtor_id] ?? 'Saldo Awal') : 'Saldo Awal';
                $alreadyPaid = (float) ($paidByOpening[(int) $opening->id] ?? 0.0);
                $remaining = round(max(0.0, (float) $opening->amount - $alreadyPaid), 2);
                $rowResult['party'] = $partyName;
                $rowResult['source'] = 'Saldo Awal';
                $rowResult['amount'] = $remaining;

                if ($remaining < 0.005) {
                    $rowResult['status'] = 'skipped';
                    $rowResult['reason_code'] = 'already_settled';
                    $rowResult['reason'] = "Tagihan saldo awal piutang '{$opening->invoice_number}' sudah lunas.";
                    $rowResult['suggestion'] = 'Tidak perlu diproses ulang.';
                    $resultRows[] = $rowResult;
                    continue;
                }

                $resultRows[] = $rowResult;
                $validEntries[] = [
                    'row' => $rowResult,
                    'line' => $line,
                    'transaction' => null,
                    'opening' => $opening,
                    'account' => $account,
                    'is_cutoff' => $rowIsCutoff,
                    'payment_date' => $paymentDate,
                ];
                continue;
            }

            $tx = $txMatches[0];
            $debtorName = $tx->debtor_id ? ($debtorsMap[(int) $tx->debtor_id] ?? null) : null;
            $patientName = $tx->patient_id ? ($patientsMap[(int) $tx->patient_id] ?? null) : null;
            $rowResult['party'] = $debtorName ?? ($patientName ? "Pasien: {$patientName}" : 'Pelanggan Umum');
            $rowResult['source'] = 'Transaksi';

            $rawSub = (float) ($tx->subtotal ?? 0);
            $rawTotal = $rawSub > 0 ? $rawSub : (float) ($calcSubtotalByTx[(int) $tx->id] ?? 0.0);
            $txDiscount = is_numeric($tx->discount ?? null) ? max(0.0, (float) $tx->discount) : 0.0;
            $total = round(max(0.0, $rawTotal - $txDiscount), 2);
            $totalRetur = round((float) ($returByTx[(int) $tx->id] ?? 0.0), 2);
            $netTotal = round(max(0.0, $total - $totalRetur), 2);
            $alreadyPaid = max((float) ($paidByTx[(int) $tx->id] ?? 0.0), (float) ($tx->paid ?? 0));
            $remaining = round(max(0.0, $netTotal - $alreadyPaid), 2);
            $rowResult['amount'] = $remaining;

            if ($remaining < 0.005) {
                $rowResult['status'] = 'skipped';
                $rowResult['reason_code'] = 'already_settled';
                $rowResult['reason'] = "Transaksi '{$tx->transaction_code}' sudah lunas atau sudah diretur penuh.";
                $rowResult['suggestion'] = 'Tidak perlu diproses ulang.';
                $resultRows[] = $rowResult;
                continue;
            }

            $resultRows[] = $rowResult;
            $validEntries[] = [
                'row' => $rowResult,
                'line' => $line,
                'transaction' => $tx,
                'opening' => null,
                'account' => $account,
                'is_cutoff' => $rowIsCutoff,
                'payment_date' => $paymentDate,
            ];
        }

        return [
            'mode' => 'piutang',
            'rows' => $resultRows,
            'valid_entries' => $validEntries,
            'summary' => $this->buildSummary($resultRows),
        ];
    }

    protected function analyzeHutang(UploadedFile $file, array $pharmacyIds, $accounts, bool $isCutoffImport): array
    {
        $rawRows = $this->readSpreadsheetRows($file, 'File tidak dapat dibaca. Gunakan template impor Hutang Dagang.');
        if (count($rawRows) < 2) {
            throw ValidationException::withMessages(['file' => 'File belum berisi baris data.']);
        }
        $dataRows = array_slice($rawRows, 1);

        $accountsByCode = $accounts->keyBy(fn ($account) => mb_strtolower(trim((string) $account->code)));
        $normalizedRows = [];
        $invoiceNumbers = [];

        foreach ($dataRows as $index => $row) {
            $line = $index + 2;
            $rawInvoice = $this->normalizeCellText($row[0] ?? '');
            $rawDate = $row[1] ?? null;
            $rawBank = $this->normalizeCellText($row[2] ?? '');

            if ($rawInvoice === '' && $rawBank === '' && ($rawDate === null || trim((string) $rawDate) === '')) {
                continue;
            }

            $normalizedRows[] = [
                'line' => $line,
                'invoice' => $rawInvoice,
                'raw_date' => $rawDate,
                'raw_date_text' => trim((string) ($rawDate ?? '')),
                'bank_code' => $rawBank,
            ];
            if ($rawInvoice !== '') {
                $invoiceNumbers[] = $rawInvoice;
            }
        }

        $uniqueInvoices = array_values(array_unique($invoiceNumbers));
        $detailByCode = [];
        $openingByCode = [];
        $detailIds = [];
        $matchedDetailInvoices = [];
        $openingIds = [];

        foreach (array_chunk($uniqueInvoices, self::CHUNK_SIZE) as $chunk) {
            $details = ReceivingDetails::with(['receiving_items.order_items', 'receiving', 'creditor'])
                ->where('invoice_payment', 'KREDIT')
                ->whereIn('invoice_number', $chunk)
                ->postedToStock()
                ->whereHas('receiving', fn ($query) => $query->whereIn('pharmacy_id', $pharmacyIds))
                ->get();
            foreach ($details as $detail) {
                $codeKey = (string) $detail->invoice_number;
                $detailByCode[$codeKey][] = $detail;
                $detailIds[] = (int) $detail->id;
                if ($codeKey !== '') {
                    $matchedDetailInvoices[] = $codeKey;
                }
            }

            if (Schema::hasTable('finance_opening_invoices')) {
                $openings = FinanceOpeningInvoice::query()
                    ->where('type', 'HUTANG')
                    ->whereIn('invoice_number', $chunk)
                    ->whereIn('pharmacy_id', $pharmacyIds)
                    ->get();
                foreach ($openings as $oi) {
                    $openingByCode[(string) $oi->invoice_number][] = $oi;
                    $openingIds[] = (int) $oi->id;
                }
            }
        }

        $paidByDetail = [];
        $returFinanceByDetail = [];
        $returByDetailId = [];
        $returByInvoice = [];

        if (!empty($detailIds)) {
            $uniqueDetailIds = array_values(array_unique($detailIds));
            foreach (array_chunk($uniqueDetailIds, self::CHUNK_SIZE) as $chunkIds) {
                if (Schema::hasTable('finance_payments')) {
                    $payRows = DB::table('finance_payments')
                        ->whereIn('receiving_detail_id', $chunkIds)
                        ->select([
                            'receiving_detail_id',
                            DB::raw("SUM(CASE WHEN payment_type != 'RETUR' THEN amount ELSE 0 END) as paid_amount"),
                            DB::raw("SUM(CASE WHEN payment_type = 'RETUR' THEN amount ELSE 0 END) as retur_amount"),
                        ])
                        ->groupBy('receiving_detail_id')
                        ->get();
                    foreach ($payRows as $pr) {
                        $dId = (int) $pr->receiving_detail_id;
                        $paidByDetail[$dId] = (float) $pr->paid_amount;
                        $returFinanceByDetail[$dId] = (float) $pr->retur_amount;
                    }
                }

                if (Schema::hasTable('purchase_returns') && Schema::hasTable('purchase_return_items')) {
                    $retByRec = DB::table('purchase_return_items as pri')
                        ->join('purchase_returns as pr', 'pr.id', '=', 'pri.purchase_return_id')
                        ->whereIn('pr.receiving_id', $chunkIds)
                        ->where('pr.status', '!=', 'dibatalkan')
                        ->where('pri.status', 'sudah_potong')
                        ->select(['pr.receiving_id', DB::raw('SUM(pri.subtotal) as sum_retur')])
                        ->groupBy('pr.receiving_id')
                        ->get();
                    foreach ($retByRec as $rr) {
                        $returByDetailId[(int) $rr->receiving_id] = (float) $rr->sum_retur;
                    }
                }
            }
        }

        if (!empty($matchedDetailInvoices) && Schema::hasTable('purchase_returns') && Schema::hasTable('purchase_return_items')) {
            foreach (array_chunk(array_values(array_unique($matchedDetailInvoices)), self::CHUNK_SIZE) as $chunkInvs) {
                $retByInv = DB::table('purchase_return_items as pri')
                    ->join('purchase_returns as pr', 'pr.id', '=', 'pri.purchase_return_id')
                    ->whereIn('pr.invoice_number', $chunkInvs)
                    ->where('pr.status', '!=', 'dibatalkan')
                    ->where('pri.status', 'sudah_potong')
                    ->select(['pr.invoice_number', DB::raw('SUM(pri.subtotal) as sum_retur')])
                    ->groupBy('pr.invoice_number')
                    ->get();
                foreach ($retByInv as $rr) {
                    $returByInvoice[(string) $rr->invoice_number] = (float) $rr->sum_retur;
                }
            }
        }

        $paidByOpening = [];
        if (!empty($openingIds) && Schema::hasTable('finance_payments') && Schema::hasColumn('finance_payments', 'opening_invoice_id')) {
            foreach (array_chunk(array_unique($openingIds), self::CHUNK_SIZE) as $chunkIds) {
                $payRows = DB::table('finance_payments')
                    ->whereIn('opening_invoice_id', $chunkIds)
                    ->where('payment_type', '!=', 'RETUR')
                    ->select(['opening_invoice_id', DB::raw('SUM(amount) as total_amount')])
                    ->groupBy('opening_invoice_id')
                    ->get();
                foreach ($payRows as $pr) {
                    $paidByOpening[(int) $pr->opening_invoice_id] = (float) $pr->total_amount;
                }
            }
        }

        $creditorCodes = collect($openingByCode)->flatten(1)->pluck('creditor_code')->filter()->unique()->values()->all();
        $creditorsByCode = (!empty($creditorCodes) && Schema::hasTable('creditors'))
            ? DB::table('creditors')->whereIn('code', $creditorCodes)->pluck('name', 'code')->all()
            : [];

        $missingInvoices = array_values(array_filter(
            $uniqueInvoices,
            fn (string $inv) => empty($detailByCode[$inv]) && empty($openingByCode[$inv])
        ));
        $diagnostics = $this->diagnoseMissingHutang($missingInvoices, $pharmacyIds);

        $seenInvoices = [];
        $resultRows = [];
        $validEntries = [];

        foreach ($normalizedRows as $item) {
            $line = $item['line'];
            $invoiceNumber = $item['invoice'];
            $bankCode = $item['bank_code'];
            $rowIsCutoff = $isCutoffImport || in_array(mb_strtoupper($bankCode), self::CUTOFF_KEYWORDS, true);
            $paymentDate = $this->parsePaymentDate($item['raw_date']);
            $formattedRawDate = $paymentDate ?: $item['raw_date_text'];
            $account = $rowIsCutoff ? null : $accountsByCode->get(mb_strtolower($bankCode));

            $rowResult = [
                'line' => $line,
                'invoice' => $invoiceNumber,
                'payment_date' => $formattedRawDate,
                'bank_code' => $rowIsCutoff && $bankCode === '' ? 'CUTOFF' : $bankCode,
                'raw_bank_code' => $bankCode,
                'account_name' => $rowIsCutoff ? 'Pra-Cut-off (Non-Kas)' : ($account?->name ?? ''),
                'party' => '-',
                'source' => null,
                'amount' => 0.0,
                'status' => 'valid',
                'reason_code' => null,
                'reason' => '',
                'suggestion' => '',
                'is_cutoff' => $rowIsCutoff,
            ];

            $fieldErrors = [];
            if ($invoiceNumber === '') {
                $fieldErrors[] = ['code' => 'empty_invoice', 'msg' => 'No. Faktur kosong.'];
            }
            if (!$rowIsCutoff && $bankCode === '') {
                $fieldErrors[] = ['code' => 'empty_bank', 'msg' => 'Kode Bank kosong.'];
            } elseif (!$rowIsCutoff && !$account && $bankCode !== '') {
                $fieldErrors[] = ['code' => 'invalid_bank', 'msg' => "Kode Bank '{$bankCode}' tidak ditemukan atau tidak aktif."];
            }
            if (!$paymentDate) {
                $fieldErrors[] = ['code' => 'invalid_date', 'msg' => 'Tanggal Bayar harus format YYYY-MM-DD atau DD/MM/YYYY.'];
            }

            if ($invoiceNumber !== '') {
                $invoiceKey = mb_strtolower($invoiceNumber);
                if (isset($seenInvoices[$invoiceKey])) {
                    $rowResult['status'] = 'skipped';
                    $rowResult['reason_code'] = 'duplicate';
                    $rowResult['reason'] = "Duplikat baris {$seenInvoices[$invoiceKey]} (No. Faktur {$invoiceNumber} sudah tercantum sebelumnya).";
                    $rowResult['suggestion'] = 'Hapus baris duplikat bila tidak diperlukan.';
                    $resultRows[] = $rowResult;
                    continue;
                }
                $seenInvoices[$invoiceKey] = $line;
            }

            $detailMatches = $invoiceNumber !== '' ? ($detailByCode[$invoiceNumber] ?? []) : [];
            $openingMatches = $invoiceNumber !== '' ? ($openingByCode[$invoiceNumber] ?? []) : [];
            $totalMatches = count($detailMatches) + count($openingMatches);

            if ($invoiceNumber !== '' && $totalMatches === 0) {
                $diag = $diagnostics[$invoiceNumber] ?? null;
                $fieldErrors[] = [
                    'code' => $diag['code'] ?? 'not_found',
                    'msg' => $diag['reason'] ?? "Faktur '{$invoiceNumber}' tidak ditemukan pada cabang yang dapat diakses.",
                    'suggestion' => $diag['suggestion'] ?? 'Periksa cabang aktif, spasi, angka 0 di depan, atau status posting faktur.',
                ];
            } elseif ($totalMatches > 1) {
                $fieldErrors[] = [
                    'code' => 'ambiguous',
                    'msg' => "Faktur '{$invoiceNumber}' cocok ke {$totalMatches} data. Periksa nomor faktur.",
                    'suggestion' => 'Lunasi manual dari halaman Hutang Dagang agar tidak salah pilih faktur.',
                ];
            }

            if (!empty($fieldErrors)) {
                $rowResult['status'] = 'error';
                $rowResult['reason_code'] = $fieldErrors[0]['code'];
                $rowResult['reason'] = implode(' ', array_map(fn ($e) => $e['msg'], $fieldErrors));
                $rowResult['suggestion'] = $fieldErrors[0]['suggestion'] ?? 'Perbaiki data pada baris ini lalu unggah ulang.';
                $resultRows[] = $rowResult;
                continue;
            }

            if (count($openingMatches) === 1) {
                $opening = $openingMatches[0];
                $partyName = $opening->creditor_code ? ($creditorsByCode[(string) $opening->creditor_code] ?? $opening->creditor_code) : 'Saldo Awal';
                $alreadyPaid = (float) ($paidByOpening[(int) $opening->id] ?? 0.0);
                $remaining = round(max(0.0, (float) $opening->amount - $alreadyPaid), 2);
                $rowResult['party'] = $partyName;
                $rowResult['source'] = 'Saldo Awal';
                $rowResult['amount'] = $remaining;

                if ($remaining < 0.005) {
                    $rowResult['status'] = 'skipped';
                    $rowResult['reason_code'] = 'already_settled';
                    $rowResult['reason'] = "Tagihan saldo awal '{$opening->invoice_number}' sudah lunas.";
                    $rowResult['suggestion'] = 'Tidak perlu diproses ulang.';
                    $resultRows[] = $rowResult;
                    continue;
                }

                $resultRows[] = $rowResult;
                $validEntries[] = [
                    'row' => $rowResult,
                    'line' => $line,
                    'detail' => null,
                    'opening' => $opening,
                    'account' => $account,
                    'is_cutoff' => $rowIsCutoff,
                    'payment_date' => $paymentDate,
                ];
                continue;
            }

            $detail = $detailMatches[0];
            $dId = (int) $detail->id;
            $ppnType = strtoupper(trim((string) ($detail->invoice_ppn ?? $detail->creditor?->ppn_type ?? 'TANPA')));
            $returSum = max(
                (float) ($returByDetailId[$dId] ?? 0.0),
                (float) ($returByInvoice[(string) $detail->invoice_number] ?? 0.0),
                (float) ($returFinanceByDetail[$dId] ?? 0.0)
            );
            $alreadyPaid = (float) ($paidByDetail[$dId] ?? 0.0);
            $remaining = (float) ReceivingInvoiceTotals::resolveSettlementAmounts($detail->receiving_items, $ppnType, $alreadyPaid, round($returSum, 2))['sisa'];

            $rowResult['party'] = $detail->creditor?->name ?? ($detail->creditor_code ?: 'Supplier');
            $rowResult['source'] = 'Faktur Pembelian';
            $rowResult['amount'] = round($remaining, 2);

            if ($remaining < 0.005) {
                $rowResult['status'] = 'skipped';
                $rowResult['reason_code'] = 'already_settled';
                $rowResult['reason'] = "Faktur '{$detail->invoice_number}' sudah lunas.";
                $rowResult['suggestion'] = 'Tidak perlu diproses ulang.';
                $resultRows[] = $rowResult;
                continue;
            }

            $resultRows[] = $rowResult;
            $validEntries[] = [
                'row' => $rowResult,
                'line' => $line,
                'detail' => $detail,
                'opening' => null,
                'account' => $account,
                'is_cutoff' => $rowIsCutoff,
                'payment_date' => $paymentDate,
            ];
        }

        return [
            'mode' => 'hutang',
            'rows' => $resultRows,
            'valid_entries' => $validEntries,
            'summary' => $this->buildSummary($resultRows),
        ];
    }

    protected function processPiutangEntry(array $entry, ?FinanceAccount $account, ?int $cutoffAccountId, bool $skipInvalid): array
    {
        $entryIsCutoff = !empty($entry['is_cutoff']);

        if (!empty($entry['opening'])) {
            $opening = FinanceOpeningInvoice::whereKey($entry['opening']->id)->lockForUpdate()->firstOrFail();
            $alreadyPaid = (float) FinancePayment::where('opening_invoice_id', $opening->id)
                ->where('payment_type', '!=', 'RETUR')
                ->sum('amount');
            $remaining = round(max(0.0, (float) $opening->amount - $alreadyPaid), 2);
            if ($remaining < 0.005) {
                $msg = "Baris {$entry['line']}: Tagihan saldo awal piutang '{$opening->invoice_number}' sudah lunas.";
                if ($skipInvalid) {
                    return ['status' => 'skipped', 'reason' => $msg, 'amount' => 0.0];
                }
                throw ValidationException::withMessages(['file' => $msg]);
            }

            FinancePayment::create([
                'pharmacy_id' => $opening->pharmacy_id,
                'opening_invoice_id' => $opening->id,
                'account_id' => $entryIsCutoff ? $cutoffAccountId : $account->id,
                'payment_type' => $entryIsCutoff ? 'PIUTANG CUTOFF' : 'PIUTANG',
                'payment_date' => $entry['payment_date'],
                'amount' => $remaining,
                'reference_number' => $entryIsCutoff ? 'CUTOFF-PIUTANG' : null,
                'notes' => $entryIsCutoff
                    ? 'Pelunasan Pra-Cut-off Saldo Awal Piutang melalui impor file (Tanpa Tambah Kas & Bank)'
                    : 'Pelunasan Saldo Awal Piutang melalui impor file',
                'created_by' => Auth::id(),
            ]);
            return [
                'status' => 'processed',
                'amount' => $remaining,
                'account_delta' => (!$entryIsCutoff && $account) ? $remaining : 0.0,
            ];
        }

        $tx = MedicineTransactions::whereKey($entry['transaction']->id)->lockForUpdate()->firstOrFail();
        $tx->load(['transactions', 'returs']);
        $totalRetur = (float) $tx->returs->sum('total_retur');
        $paymentsTotal = (float) FinancePayment::where('medicine_transaction_id', $tx->id)->sum('amount');
        $alreadyPaid = max($paymentsTotal, (float) ($tx->paid ?? 0));
        $calculatedTotal = $tx->transactions->sum(function ($item) {
            return is_numeric($item->final_price ?? null)
                ? (float) $item->final_price
                : (is_numeric($item->total_price ?? null) ? (float) $item->total_price : ((float) ($item->quantity ?? 0) * (float) ($item->item_price ?? 0)));
        });
        $rawTotal = (float) ($tx->subtotal > 0 ? $tx->subtotal : $calculatedTotal);
        $txDiscount = is_numeric($tx->discount ?? null) ? max(0.0, (float) $tx->discount) : 0.0;
        $total = round(max(0.0, $rawTotal - $txDiscount), 2);
        $netTotal = round(max(0.0, $total - $totalRetur), 2);
        $remaining = round(max(0.0, $netTotal - $alreadyPaid), 2);
        if ($remaining < 0.005) {
            $msg = "Baris {$entry['line']}: Transaksi '{$tx->transaction_code}' sudah lunas atau sudah diretur penuh.";
            if ($skipInvalid) {
                return ['status' => 'skipped', 'reason' => $msg, 'amount' => 0.0];
            }
            throw ValidationException::withMessages(['file' => $msg]);
        }

        FinancePayment::create([
            'pharmacy_id' => $tx->pharmacy_id,
            'medicine_transaction_id' => $tx->id,
            'account_id' => $entryIsCutoff ? $cutoffAccountId : $account->id,
            'payment_type' => $entryIsCutoff ? 'PIUTANG CUTOFF' : 'PIUTANG',
            'payment_date' => $entry['payment_date'],
            'amount' => $remaining,
            'reference_number' => $entryIsCutoff ? 'CUTOFF-PIUTANG' : null,
            'notes' => $entryIsCutoff
                ? 'Pelunasan Pra-Cut-off Piutang melalui impor file (Tanpa Tambah Kas & Bank)'
                : 'Pelunasan Piutang melalui impor file',
            'created_by' => Auth::id(),
        ]);
        $tx->paid = (string) round($alreadyPaid + $remaining, 2);
        $tx->save();

        return [
            'status' => 'processed',
            'amount' => $remaining,
            'account_delta' => (!$entryIsCutoff && $account) ? $remaining : 0.0,
        ];
    }

    protected function processHutangEntry(array $entry, ?FinanceAccount $account, ?int $cutoffAccountId, bool $skipInvalid): array
    {
        $entryIsCutoff = !empty($entry['is_cutoff']);

        if (!empty($entry['opening'])) {
            $opening = FinanceOpeningInvoice::whereKey($entry['opening']->id)->lockForUpdate()->firstOrFail();
            $alreadyPaid = (float) FinancePayment::where('opening_invoice_id', $opening->id)
                ->where('payment_type', '!=', 'RETUR')
                ->sum('amount');
            $remaining = round(max(0.0, (float) $opening->amount - $alreadyPaid), 2);
            if ($remaining < 0.005) {
                $msg = "Baris {$entry['line']}: Tagihan saldo awal '{$opening->invoice_number}' sudah lunas.";
                if ($skipInvalid) {
                    return ['status' => 'skipped', 'reason' => $msg, 'amount' => 0.0];
                }
                throw ValidationException::withMessages(['file' => $msg]);
            }

            FinancePayment::create([
                'pharmacy_id' => $opening->pharmacy_id,
                'opening_invoice_id' => $opening->id,
                'account_id' => $entryIsCutoff ? $cutoffAccountId : $account->id,
                'payment_type' => $entryIsCutoff ? 'KREDIT CUTOFF' : 'KREDIT',
                'payment_date' => $entry['payment_date'],
                'amount' => $remaining,
                'reference_number' => $entryIsCutoff ? 'CUTOFF-HUTANG' : null,
                'notes' => $entryIsCutoff
                    ? 'Pelunasan Pra-Cut-off Saldo Awal Hutang melalui impor file (Tanpa Potong Kas & Bank)'
                    : 'Pelunasan Saldo Awal Hutang Dagang melalui impor file',
                'created_by' => Auth::id(),
            ]);
            return [
                'status' => 'processed',
                'amount' => $remaining,
                'account_delta' => (!$entryIsCutoff && $account) ? -$remaining : 0.0,
            ];
        }

        $detail = ReceivingDetails::whereKey($entry['detail']->id)->lockForUpdate()->firstOrFail();
        $detail->load(['receiving_items.order_items', 'creditor', 'receiving']);
        $ppnType = strtoupper(trim((string) ($detail->invoice_ppn ?? $detail->creditor?->ppn_type ?? 'TANPA')));
        $totalRetur = $this->resolveReceivingDetailReturTotal($detail);
        $alreadyPaid = (float) FinancePayment::where('receiving_detail_id', $detail->id)
            ->where('payment_type', '!=', 'RETUR')
            ->sum('amount');
        $remaining = (float) ReceivingInvoiceTotals::resolveSettlementAmounts($detail->receiving_items, $ppnType, $alreadyPaid, $totalRetur)['sisa'];
        if ($remaining < 0.005) {
            $msg = "Baris {$entry['line']}: Faktur '{$detail->invoice_number}' sudah lunas.";
            if ($skipInvalid) {
                return ['status' => 'skipped', 'reason' => $msg, 'amount' => 0.0];
            }
            throw ValidationException::withMessages(['file' => $msg]);
        }

        FinancePayment::create([
            'pharmacy_id' => $detail->receiving?->pharmacy_id,
            'receiving_id' => $detail->receiving_id,
            'receiving_detail_id' => $detail->id,
            'account_id' => $entryIsCutoff ? $cutoffAccountId : $account->id,
            'payment_type' => $entryIsCutoff ? 'KREDIT CUTOFF' : 'KREDIT',
            'payment_date' => $entry['payment_date'],
            'amount' => $remaining,
            'reference_number' => $entryIsCutoff ? 'CUTOFF-HUTANG' : null,
            'notes' => $entryIsCutoff
                ? 'Pelunasan Pra-Cut-off Hutang Dagang melalui impor file (Tanpa Potong Kas & Bank)'
                : 'Pelunasan Hutang Dagang melalui impor file',
            'created_by' => Auth::id(),
        ]);
        if ($detail->receiving) {
            $detail->receiving->update(['status' => 3]);
        }

        return [
            'status' => 'processed',
            'amount' => $remaining,
            'account_delta' => (!$entryIsCutoff && $account) ? -$remaining : 0.0,
        ];
    }

    protected function diagnoseMissingPiutang(array $missingInvoices, array $pharmacyIds): array
    {
        if (empty($missingInvoices)) {
            return [];
        }

        $diagnostics = [];
        $pharmacyNames = Schema::hasTable('pharmacies')
            ? DB::table('pharmacies')->pluck('name', 'id')->all()
            : [];

        $variantToOrig = [];
        $allVariants = [];
        foreach ($missingInvoices as $inv) {
            foreach ($this->buildLeadingZeroVariants($inv) as $variant) {
                $variantToOrig[$variant][] = $inv;
                $allVariants[] = $variant;
            }
        }
        $allVariants = array_values(array_unique($allVariants));

        foreach (array_chunk($missingInvoices, self::CHUNK_SIZE) as $chunk) {
            // 1. Cek di semua cabang & semua status
            $anyTx = DB::table('medicine_transactions')
                ->whereIn('transaction_code', $chunk)
                ->select(['transaction_code', 'pharmacy_id', 'transaction_type', 'status'])
                ->get();
            foreach ($anyTx as $tx) {
                $code = (string) $tx->transaction_code;
                if (isset($diagnostics[$code])) {
                    continue;
                }
                $inBranch = in_array((int) $tx->pharmacy_id, $pharmacyIds, true);
                $typeUpper = strtoupper(trim((string) ($tx->transaction_type ?? '')));
                $isCreditType = in_array($typeUpper, ['KREDIT', 'RESEP KREDIT'], true);
                $branchName = $pharmacyNames[(int) $tx->pharmacy_id] ?? ('Cabang #' . $tx->pharmacy_id);

                if (!$inBranch && $isCreditType) {
                    $diagnostics[$code] = [
                        'code' => 'wrong_branch',
                        'reason' => "Transaksi '{$code}' ada di cabang lain ({$branchName}).",
                        'suggestion' => "Ganti filter cabang ke '{$branchName}' lalu impor ulang.",
                    ];
                } elseif ($inBranch && !$isCreditType) {
                    $diagnostics[$code] = [
                        'code' => 'wrong_type',
                        'reason' => "Transaksi '{$code}' ditemukan, tetapi bertipe '{$typeUpper}' (bukan KREDIT/RESEP KREDIT).",
                        'suggestion' => 'Periksa kembali apakah transaksi memang penjualan kredit.',
                    ];
                } elseif ($inBranch) {
                    $diagnostics[$code] = [
                        'code' => 'not_finalized',
                        'reason' => "Transaksi '{$code}' ditemukan, tetapi status belum selesai (status: {$tx->status}).",
                        'suggestion' => 'Selesaikan atau periksa status transaksi di menu Penjualan.',
                    ];
                }
            }

            // 2. Cek di saldo awal piutang cabang lain
            if (Schema::hasTable('finance_opening_invoices')) {
                $anyOpenings = DB::table('finance_opening_invoices')
                    ->where('type', 'PIUTANG')
                    ->whereIn('invoice_number', $chunk)
                    ->whereNotIn('pharmacy_id', $pharmacyIds)
                    ->select(['invoice_number', 'pharmacy_id'])
                    ->get();
                foreach ($anyOpenings as $oi) {
                    $code = (string) $oi->invoice_number;
                    if (isset($diagnostics[$code])) {
                        continue;
                    }
                    $branchName = $pharmacyNames[(int) $oi->pharmacy_id] ?? ('Cabang #' . $oi->pharmacy_id);
                    $diagnostics[$code] = [
                        'code' => 'wrong_branch',
                        'reason' => "Saldo awal piutang '{$code}' ada di cabang lain ({$branchName}).",
                        'suggestion' => "Ganti filter cabang ke '{$branchName}' lalu impor ulang.",
                    ];
                }
            }

            // 3. Cek apakah nomor ternyata ada di menu Hutang Dagang
            if (Schema::hasTable('receiving_details')) {
                $inHutang = DB::table('receiving_details')
                    ->whereIn('invoice_number', $chunk)
                    ->pluck('invoice_number')
                    ->all();
                foreach ($inHutang as $code) {
                    $code = (string) $code;
                    if (!isset($diagnostics[$code])) {
                        $diagnostics[$code] = [
                            'code' => 'wrong_module',
                            'reason' => "Nomor '{$code}' ditemukan di menu Hutang Dagang, bukan Piutang.",
                            'suggestion' => 'Pastikan file tidak tertukar dengan impor Hutang Dagang.',
                        ];
                    }
                }
            }
        }

        // 4. Cek variasi nol di depan (mis. 0175332 vs 175332 akibat format Excel)
        if (!empty($allVariants)) {
            foreach (array_chunk($allVariants, self::CHUNK_SIZE) as $chunkVariants) {
                $variantMatches = DB::table('medicine_transactions')
                    ->whereIn('pharmacy_id', $pharmacyIds)
                    ->whereIn('transaction_type', ['KREDIT', 'RESEP KREDIT'])
                    ->whereIn('transaction_code', $chunkVariants)
                    ->pluck('transaction_code')
                    ->all();
                foreach ($variantMatches as $foundCode) {
                    $foundCode = (string) $foundCode;
                    foreach ($variantToOrig[$foundCode] ?? [] as $orig) {
                        if (!isset($diagnostics[$orig])) {
                            $diagnostics[$orig] = [
                                'code' => 'leading_zero_mismatch',
                                'reason' => "Faktur '{$orig}' tidak cocok persis, kemungkinan nol di depan berubah di Excel.",
                                'suggestion' => "Ubah nomor di file menjadi '{$foundCode}' (format Text).",
                            ];
                        }
                    }
                }
            }
        }

        return $diagnostics;
    }

    protected function diagnoseMissingHutang(array $missingInvoices, array $pharmacyIds): array
    {
        if (empty($missingInvoices)) {
            return [];
        }

        $diagnostics = [];
        $pharmacyNames = Schema::hasTable('pharmacies')
            ? DB::table('pharmacies')->pluck('name', 'id')->all()
            : [];

        $variantToOrig = [];
        $allVariants = [];
        foreach ($missingInvoices as $inv) {
            foreach ($this->buildLeadingZeroVariants($inv) as $variant) {
                $variantToOrig[$variant][] = $inv;
                $allVariants[] = $variant;
            }
        }
        $allVariants = array_values(array_unique($allVariants));

        foreach (array_chunk($missingInvoices, self::CHUNK_SIZE) as $chunk) {
            // 1. Cek receiving_details di semua cabang/status
            $anyDetails = DB::table('receiving_details as rd')
                ->leftJoin('receiving as r', 'r.id', '=', 'rd.receiving_id')
                ->whereIn('rd.invoice_number', $chunk)
                ->select(['rd.invoice_number', 'rd.invoice_payment', 'r.pharmacy_id', 'r.status as receiving_status'])
                ->get();
            foreach ($anyDetails as $rd) {
                $code = (string) $rd->invoice_number;
                if (isset($diagnostics[$code])) {
                    continue;
                }
                $inBranch = in_array((int) ($rd->pharmacy_id ?? 0), $pharmacyIds, true);
                $paymentType = strtoupper(trim((string) ($rd->invoice_payment ?? '')));
                $branchName = $pharmacyNames[(int) ($rd->pharmacy_id ?? 0)] ?? ('Cabang #' . ($rd->pharmacy_id ?? '-'));

                if (!$inBranch && $paymentType === 'KREDIT') {
                    $diagnostics[$code] = [
                        'code' => 'wrong_branch',
                        'reason' => "Faktur '{$code}' ada di cabang lain ({$branchName}).",
                        'suggestion' => "Ganti filter cabang ke '{$branchName}' lalu impor ulang.",
                    ];
                } elseif ($inBranch && $paymentType !== 'KREDIT') {
                    $diagnostics[$code] = [
                        'code' => 'wrong_type',
                        'reason' => "Faktur '{$code}' ditemukan, tetapi jenis pembayaran '{$paymentType}' (bukan KREDIT).",
                        'suggestion' => 'Cek di menu Pembelian Cash atau perbaiki jenis pembayaran faktur.',
                    ];
                } elseif ($inBranch) {
                    $diagnostics[$code] = [
                        'code' => 'not_posted',
                        'reason' => "Faktur '{$code}' ditemukan, tetapi belum posting ke stok (status penerimaan: {$rd->receiving_status}).",
                        'suggestion' => 'Selesaikan penerimaan/posting stok terlebih dahulu.',
                    ];
                }
            }

            // 2. Cek saldo awal hutang di cabang lain
            if (Schema::hasTable('finance_opening_invoices')) {
                $anyOpenings = DB::table('finance_opening_invoices')
                    ->where('type', 'HUTANG')
                    ->whereIn('invoice_number', $chunk)
                    ->whereNotIn('pharmacy_id', $pharmacyIds)
                    ->select(['invoice_number', 'pharmacy_id'])
                    ->get();
                foreach ($anyOpenings as $oi) {
                    $code = (string) $oi->invoice_number;
                    if (isset($diagnostics[$code])) {
                        continue;
                    }
                    $branchName = $pharmacyNames[(int) $oi->pharmacy_id] ?? ('Cabang #' . $oi->pharmacy_id);
                    $diagnostics[$code] = [
                        'code' => 'wrong_branch',
                        'reason' => "Saldo awal hutang '{$code}' ada di cabang lain ({$branchName}).",
                        'suggestion' => "Ganti filter cabang ke '{$branchName}' lalu impor ulang.",
                    ];
                }
            }

            // 3. Cek apakah nomor ternyata ada di menu Piutang
            if (Schema::hasTable('medicine_transactions')) {
                $inPiutang = DB::table('medicine_transactions')
                    ->whereIn('transaction_code', $chunk)
                    ->whereIn('transaction_type', ['KREDIT', 'RESEP KREDIT'])
                    ->pluck('transaction_code')
                    ->all();
                foreach ($inPiutang as $code) {
                    $code = (string) $code;
                    if (!isset($diagnostics[$code])) {
                        $diagnostics[$code] = [
                            'code' => 'wrong_module',
                            'reason' => "Nomor '{$code}' ditemukan di menu Piutang, bukan Hutang Dagang.",
                            'suggestion' => 'Pastikan file tidak tertukar dengan impor Piutang.',
                        ];
                    }
                }
            }
        }

        // 4. Cek variasi nol di depan
        if (!empty($allVariants)) {
            foreach (array_chunk($allVariants, self::CHUNK_SIZE) as $chunkVariants) {
                $variantMatches = DB::table('receiving_details as rd')
                    ->join('receiving as r', 'r.id', '=', 'rd.receiving_id')
                    ->whereIn('r.pharmacy_id', $pharmacyIds)
                    ->where('rd.invoice_payment', 'KREDIT')
                    ->whereIn('rd.invoice_number', $chunkVariants)
                    ->pluck('rd.invoice_number')
                    ->all();
                foreach ($variantMatches as $foundCode) {
                    $foundCode = (string) $foundCode;
                    foreach ($variantToOrig[$foundCode] ?? [] as $orig) {
                        if (!isset($diagnostics[$orig])) {
                            $diagnostics[$orig] = [
                                'code' => 'leading_zero_mismatch',
                                'reason' => "Faktur '{$orig}' tidak cocok persis, kemungkinan nol di depan berubah di Excel.",
                                'suggestion' => "Ubah nomor di file menjadi '{$foundCode}' (format Text).",
                            ];
                        }
                    }
                }
            }
        }

        return $diagnostics;
    }

    protected function resolveReceivingDetailReturTotal(ReceivingDetails $detail): float
    {
        $sudahPotongItemTotal = 0.0;
        if (Schema::hasTable('purchase_returns') && Schema::hasTable('purchase_return_items')) {
            $sudahPotongItemTotal = (float) DB::table('purchase_return_items as pri')
                ->join('purchase_returns as pr', 'pr.id', '=', 'pri.purchase_return_id')
                ->where(function ($q) use ($detail) {
                    $q->where('pr.receiving_id', $detail->id);
                    if (!empty($detail->invoice_number)) {
                        $q->orWhere('pr.invoice_number', $detail->invoice_number);
                    }
                })
                ->where('pr.status', '!=', 'dibatalkan')
                ->where('pri.status', 'sudah_potong')
                ->sum('pri.subtotal');
        }

        $financeReturTotal = (float) FinancePayment::where('receiving_detail_id', $detail->id)
            ->where('payment_type', 'RETUR')
            ->sum('amount');

        return round(max($sudahPotongItemTotal, $financeReturTotal), 2);
    }

    protected function readSpreadsheetRows(UploadedFile $file, string $errorMessage): array
    {
        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath());
            if ($reader instanceof \PhpOffice\PhpSpreadsheet\Reader\Csv) {
                $firstLine = (string) strtok((string) file_get_contents($file->getRealPath()), "\n");
                $delimiters = [',', ';', "\t"];
                usort($delimiters, fn ($a, $b) => substr_count($firstLine, $b) <=> substr_count($firstLine, $a));
                $reader->setDelimiter($delimiters[0]);
            }
            $spreadsheet = $reader->load($file->getRealPath());
            // Selalu baca sheet pertama (Daftar Belum Lunas), bukan sheet aktif
            // agar file .xlsx tetap terbaca benar meski user menyimpan saat di sheet Daftar Kode Bank.
            return $spreadsheet->getSheet(0)->toArray(null, true, true, false);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['file' => $errorMessage]);
        }
    }

    protected function normalizeCellText($value): string
    {
        $text = (string) ($value ?? '');
        $text = preg_replace('/^\x{FEFF}+/u', '', $text) ?? $text;
        $text = preg_replace('/\x{00A0}/u', ' ', $text) ?? $text;
        $text = trim($text);
        // Bersihkan wrapper Excel ="0175332" bila file CSV hasil unduhan error diunggah ulang.
        if (preg_match('/^="(.+)"$/s', $text, $matches)) {
            $text = trim($matches[1]);
        }

        return $text;
    }

    protected function parsePaymentDate($rawDate): ?string
    {
        if ($rawDate === null) {
            return null;
        }
        $dateText = trim((string) $rawDate);
        if ($dateText === '') {
            return null;
        }

        if (is_numeric($rawDate) && (float) $rawDate > 20000) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $rawDate)->format('Y-m-d');
            } catch (\Throwable $e) {
                return null;
            }
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat('!' . $format, $dateText);
                if ($parsed && $parsed->format($format) === $dateText) {
                    return $parsed->format('Y-m-d');
                }
            } catch (\Throwable $e) {
                // Coba format berikutnya
            }
        }

        return null;
    }

    protected function buildLeadingZeroVariants(string $invoice): array
    {
        if (!preg_match('/^\d+$/', $invoice)) {
            return [];
        }

        $variants = [];
        $trimmed = ltrim($invoice, '0');
        if ($trimmed !== '' && $trimmed !== $invoice) {
            $variants[] = $trimmed;
        }
        for ($i = 1; $i <= 3; $i++) {
            $variants[] = str_repeat('0', $i) . $invoice;
            if ($trimmed !== '' && $trimmed !== $invoice) {
                $variants[] = str_repeat('0', $i) . $trimmed;
            }
        }

        return array_values(array_unique(array_filter($variants, fn ($v) => $v !== $invoice)));
    }

    protected function buildSummary(array $rows): array
    {
        $validCount = 0;
        $skippedCount = 0;
        $errorCount = 0;
        $totalValidAmount = 0.0;

        foreach ($rows as $row) {
            if ($row['status'] === 'valid') {
                $validCount++;
                $totalValidAmount += (float) ($row['amount'] ?? 0);
            } elseif ($row['status'] === 'skipped') {
                $skippedCount++;
            } else {
                $errorCount++;
            }
        }

        return [
            'total_rows' => count($rows),
            'valid_count' => $validCount,
            'skipped_count' => $skippedCount,
            'error_count' => $errorCount,
            'total_valid_amount' => round($totalValidAmount, 2),
        ];
    }

    protected function formatPreviewResponse(array $analysis): array
    {
        return [
            'mode' => $analysis['mode'],
            'summary' => $analysis['summary'],
            'rows' => $analysis['rows'],
        ];
    }

    protected function formatStrictError(array $row): string
    {
        return "Baris {$row['line']}: {$row['reason']}";
    }
}

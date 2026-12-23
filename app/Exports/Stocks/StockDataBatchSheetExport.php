<?php

namespace App\Exports\Stocks;

use App\Models\Pharmacies;
use App\Services\StockDataReportService;
use App\Support\PlainTextNormalizer;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockDataBatchSheetExport extends DefaultValueBinder implements FromArray, WithStyles, WithColumnWidths, WithTitle, WithCustomValueBinder
{
    protected $request;
    protected int $pharmacyId;
    protected string $batchMode; // 'batch_available' | 'batch_all'
    protected bool $canSeeWarehouse;
    protected int $dataRowCount = 0;
    protected int $dataStartRow = 6;
    protected bool $hasDecimalBatchQty = false;
    protected ?Pharmacies $pharmacy = null;
    protected ?Collection $preloadedMedicines;
    protected ?array $preloadedMetricsMap;
    protected ?array $preloadedBatchesByMed;

    public function __construct(
        $request = null,
        int $pharmacyId = 0,
        string $batchMode = 'batch_available',
        ?Collection $preloadedMedicines = null,
        ?array $preloadedMetricsMap = null,
        ?array $preloadedBatchesByMed = null
    ) {
        $this->request = $request;
        $this->pharmacyId = $pharmacyId ?: (int) getActivePharmacyId();
        $this->batchMode = $batchMode === 'batch_all' ? 'batch_all' : 'batch_available';
        $this->canSeeWarehouse = (bool) canAccessWarehouseStock($this->pharmacyId);
        $this->pharmacy = Pharmacies::find($this->pharmacyId);
        $this->preloadedMedicines = $preloadedMedicines;
        $this->preloadedMetricsMap = $preloadedMetricsMap;
        $this->preloadedBatchesByMed = $preloadedBatchesByMed;
    }

    public function bindValue(Cell $cell, $value): bool
    {
        // Preserve leading zeros for KODE OBAT (B) and NO. BATCH (J)
        if (in_array($cell->getColumn(), ['B', 'J'], true) && $cell->getRow() >= $this->dataStartRow) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return $this->batchMode === 'batch_all' ? 'Semua Batch Stok' : 'Stok Batch Tersedia';
    }

    public function headings(): array
    {
        $base = [
            'NO',
            'KODE OBAT',
            'NAMA OBAT',
            'NAMA PABRIK',
            'SATUAN',
            'ISI',
            'HNA',
            'LOKASI',
            'ETALASE',
            'NO. BATCH & ED',
            'EXPIRED DATE',
            'STOK BATCH',
            'DISC BELI (%)',
            'QTY RETUR BELI',
            'QTY RETUR JUAL',
        ];

        if ($this->canSeeWarehouse) {
            return array_merge($base, [
                'STOK GUDANG (OBAT)',
                'STOK PELAYANAN (OBAT)',
                'TOTAL STOK (OBAT)',
                'KETERANGAN',
            ]);
        }

        return array_merge($base, [
            'TOTAL STOK (OBAT)',
            'KETERANGAN',
        ]);
    }

    public function columnWidths(): array
    {
        $base = [
            'A' => 7,
            'B' => 16,
            'C' => 42,
            'D' => 26,
            'E' => 12,
            'F' => 10,
            'G' => 15,
            'H' => 16,
            'I' => 18,
            'J' => 30,
            'K' => 15,
            'L' => 15,
            'M' => 14,
            'N' => 16,
            'O' => 16,
        ];

        if ($this->canSeeWarehouse) {
            return array_merge($base, [
                'P' => 17,
                'Q' => 18,
                'R' => 16,
                'S' => 16,
            ]);
        }

        return array_merge($base, [
            'P' => 16,
            'Q' => 16,
        ]);
    }

    public function array(): array
    {
        $req = $this->request;
        $pharmacyId = $this->pharmacyId;
        $canSeeWarehouse = $this->canSeeWarehouse;

        $branchName = $this->pharmacy ? $this->pharmacy->name : 'Apotek Sahabat';
        $unitLabel = $canSeeWarehouse ? "Gudang Pusat / PMI ({$branchName})" : $branchName;

        $startDate = ($req && $req->filled('start_date')) ? Carbon::parse($req->start_date)->toDateString() : null;
        $endDate = ($req && $req->filled('end_date')) ? Carbon::parse($req->end_date)->toDateString() : null;

        if ($startDate && $endDate) {
            $periodLabel = Carbon::parse($startDate)->format('d/m/Y') . ' s/d ' . Carbon::parse($endDate)->format('d/m/Y');
        } elseif ($startDate) {
            $periodLabel = 'Mulai ' . Carbon::parse($startDate)->format('d/m/Y');
        } elseif ($endDate) {
            $periodLabel = 'Sampai ' . Carbon::parse($endDate)->format('d/m/Y');
        } else {
            $periodLabel = 'Semua Waktu (Stok Real-time Saat Ini)';
        }

        $docTitle = $this->batchMode === 'batch_all'
            ? 'DATA STOK OBAT & SEMUA BATCH (TERMASUK STOK 0 / MINUS)'
            : 'DATA STOK OBAT & BATCH STOK TERSEDIA';

        $rows = [
            ["APOTEK PROPHARMA — {$branchName}"],
            [$docTitle],
            ["Unit: {$unitLabel}  |  Periode: {$periodLabel}  |  Dicetak: " . now()->format('d/m/Y H:i') . ' WIB'],
            [''],
            $this->headings(),
        ];

        if ($this->preloadedMedicines !== null && $this->preloadedMetricsMap !== null) {
            $medicines = $this->preloadedMedicines;
            $metricsMap = $this->preloadedMetricsMap;
        } else {
            [$medicines, $metricsMap] = StockDataSheetExport::fetchMedicinesAndMetrics($req, $pharmacyId);
        }

        if ($medicines->isEmpty()) {
            $this->dataRowCount = 0;
            $rows[] = ['Tidak ada data stok obat & batch yang ditemukan.'];
            return $rows;
        }

        if ($this->preloadedBatchesByMed !== null) {
            $batchesByMed = $this->preloadedBatchesByMed;
        } else {
            $medicineIds = $medicines->pluck('id')->all();
            $isAllMedicines = !($req && ($req->filled('searchMedicine') || $req->filled('medicine_id') || ($req->filled('status') && $req->status !== '1')));
            $batchesByMed = app(StockDataReportService::class)->getBatchStockRows(
                $medicineIds,
                $pharmacyId,
                $this->batchMode,
                $isAllMedicines
            );
        }

        $rowNum = 0;
        $sumBatchStock = 0.0;
        $sumReturnBuy = 0;
        $sumReturnSell = 0;
        $sumStorage = 0;
        $sumCounter = 0;
        $sumTotalStok = 0;
        $this->hasDecimalBatchQty = false;

        foreach ($medicines as $m) {
            $mId = (int) $m->id;
            $medBatches = $batchesByMed[$mId] ?? [];

            if ($this->batchMode === 'batch_available' && empty($medBatches)) {
                continue;
            }

            if (empty($medBatches)) {
                $medBatches = [[
                    'location' => '-',
                    'etalase' => '-',
                    'batch_name' => '-',
                    'expired_date' => '-',
                    'qty' => 0.0,
                    'buy_discount_percent' => null,
                ]];
            }

            $metrics = $metricsMap[$mId] ?? [
                'qty_return_buy' => 0,
                'qty_return_sell' => 0,
                'qty_storage' => 0,
                'qty_counter' => 0,
                'qty_now' => 0,
                'keterangan' => '-',
            ];

            $qtyReturnBuy = (int) ($metrics['qty_return_buy'] ?? 0);
            $qtyReturnSell = (int) ($metrics['qty_return_sell'] ?? 0);
            $qtyStorage = (int) ($metrics['qty_storage'] ?? 0);
            $qtyCounter = (int) ($metrics['qty_counter'] ?? 0);
            $totalStok = (int) ($metrics['qty_now'] ?? 0);
            $keterangan = (string) ($metrics['keterangan'] ?? '-');

            $sumReturnBuy += $qtyReturnBuy;
            $sumReturnSell += $qtyReturnSell;
            $sumStorage += $qtyStorage;
            $sumCounter += $qtyCounter;
            $sumTotalStok += $totalStok;

            $medicineName = PlainTextNormalizer::decodeHtmlEntities($m->name);
            $factoryName = PlainTextNormalizer::decodeHtmlEntities($m->factory_name ?: '-');
            $unit = $m->unit ? strtoupper((string) $m->unit) : '-';
            $contentVal = (float) ($m->content ?: 1);
            $rawPriceVal = (float) str_replace(',', '.', trim((string) ($m->raw_price ?? '0')));

            foreach ($medBatches as $bIdx => $batch) {
                $rowNum++;
                $isFirstRowOfMedicine = ($bIdx === 0);
                $batchQty = (float) ($batch['qty'] ?? 0);
                if (abs($batchQty - round($batchQty)) >= 0.001) {
                    $this->hasDecimalBatchQty = true;
                }
                $sumBatchStock += $batchQty;

                $batchName = (string) ($batch['batch_name'] ?? '-');
                $edDisplay = (string) ($batch['expired_date'] ?? '-');
                $batchWithEd = ($edDisplay !== '' && $edDisplay !== '-')
                    ? "{$batchName} (ED: {$edDisplay})"
                    : $batchName;
                $rawBuyDisc = $batch['buy_discount_percent'] ?? null;
                $buyDiscCell = $rawBuyDisc !== null ? (float) $rawBuyDisc : '-';

                $row = [
                    $rowNum,
                    (string) ($m->code ?? '-'),
                    $medicineName,
                    $factoryName,
                    $unit,
                    $contentVal,
                    $rawPriceVal,
                    $batch['location'] ?? '-',
                    $batch['etalase'] ?? '-',
                    $batchWithEd,
                    $edDisplay,
                    $batchQty,
                    $buyDiscCell,
                    $isFirstRowOfMedicine ? $qtyReturnBuy : '',
                    $isFirstRowOfMedicine ? $qtyReturnSell : '',
                ];

                if ($canSeeWarehouse) {
                    $row[] = $isFirstRowOfMedicine ? $qtyStorage : '';
                    $row[] = $isFirstRowOfMedicine ? $qtyCounter : '';
                    $row[] = $isFirstRowOfMedicine ? $totalStok : '';
                    $row[] = $keterangan;
                } else {
                    $row[] = $isFirstRowOfMedicine ? $totalStok : '';
                    $row[] = $keterangan;
                }

                $rows[] = $row;
            }
            unset($batchesByMed[$mId], $metricsMap[$mId]);
        }
        unset($batchesByMed, $metricsMap, $medicines);

        $this->dataRowCount = $rowNum;
        if ($this->dataRowCount === 0) {
            $rows[] = ['Tidak ada data stok obat & batch yang ditemukan.'];
            return $rows;
        }

        $totalRow = [
            'TOTAL KESELURUHAN',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            round($sumBatchStock, 3),
            '',
            $sumReturnBuy,
            $sumReturnSell,
        ];

        if ($canSeeWarehouse) {
            $totalRow[] = $sumStorage;
            $totalRow[] = $sumCounter;
            $totalRow[] = $sumTotalStok;
            $totalRow[] = '';
        } else {
            $totalRow[] = $sumTotalStok;
            $totalRow[] = '';
        }

        $rows[] = $totalRow;

        return $rows;
    }

    public function styles(Worksheet $sheet)
    {
        $lastCol = $this->canSeeWarehouse ? 'S' : 'Q';
        $stockObatEndCol = $this->canSeeWarehouse ? 'R' : 'P';
        $startRow = $this->dataStartRow;
        $count = $this->dataRowCount;

        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '1E40AF']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(20);

        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9.5, 'color' => ['rgb' => '64748B']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(18);

        $sheet->getRowDimension(4)->setRowHeight(8);
        $sheet->getRowDimension(5)->setRowHeight(30);

        $sheet->getStyle("A5:{$lastCol}5")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '334155']],
            ],
        ]);

        $sheet->getStyle('A5:G5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F172A');
        $sheet->getStyle('H5:K5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E3A8A');
        $sheet->getStyle('L5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('047857');
        $sheet->getStyle('M5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('6D28D9');
        $sheet->getStyle('N5:O5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E3A8A');

        if ($this->canSeeWarehouse) {
            $sheet->getStyle('P5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('B45309');
            $sheet->getStyle('Q5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F766E');
            $sheet->getStyle('R5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('047857');
            $sheet->getStyle('S5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('475569');
        } else {
            $sheet->getStyle('P5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('047857');
            $sheet->getStyle('Q5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('475569');
        }

        if ($count > 0) {
            $endRow = $startRow + $count - 1;
            $batchFmt = $this->hasDecimalBatchQty ? '#,##0.00;[Red]-#,##0.00;0' : '#,##0;[Red]-#,##0;0';

            $sheet->getDefaultRowDimension()->setRowHeight(21);
            $sheet->getRowDimension(5)->setRowHeight(30);

            $sheet->getStyle("A{$startRow}:{$lastCol}{$endRow}")->applyFromArray([
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);

            $sheet->getStyle("A{$startRow}:A{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$startRow}:B{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$startRow}:B{$endRow}")->getFont()->setBold(true)->setSize(9.5)->getColor()->setRGB('334155');

            $sheet->getStyle("C{$startRow}:D{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("C{$startRow}:C{$endRow}")->getFont()->setBold(true)->setSize(9.5)->getColor()->setRGB('0F172A');

            $sheet->getStyle("E{$startRow}:F{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$startRow}:F{$endRow}")->getNumberFormat()->setFormatCode('#,##0');

            $sheet->getStyle("G{$startRow}:G{$endRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => '#,##0'],
            ]);

            $sheet->getStyle("H{$startRow}:J{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("K{$startRow}:K{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("J{$startRow}:J{$endRow}")->getFont()->setBold(true)->setSize(9.5)->getColor()->setRGB('1E293B');

            $sheet->getStyle("L{$startRow}:L{$endRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => $batchFmt],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'ECFDF5']],
                'font' => ['bold' => true, 'color' => ['rgb' => '065F46']],
            ]);

            $sheet->getStyle("M{$startRow}:M{$endRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => '0.00"%"'],
                'font' => ['bold' => true, 'color' => ['rgb' => '6D28D9']],
            ]);

            $sheet->getStyle("N{$startRow}:{$stockObatEndCol}{$endRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => '#,##0'],
            ]);
            $sheet->getStyle("N{$startRow}:N{$endRow}")->getFont()->setBold(true)->getColor()->setRGB('EA580C');
            $sheet->getStyle("O{$startRow}:O{$endRow}")->getFont()->setBold(true)->getColor()->setRGB('0D9488');

            if ($this->canSeeWarehouse) {
                $sheet->getStyle("P{$startRow}:P{$endRow}")->getFont()->setBold(true)->getColor()->setRGB('B45309');
                $sheet->getStyle("Q{$startRow}:Q{$endRow}")->getFont()->setBold(true)->getColor()->setRGB('0369A1');
                $sheet->getStyle("R{$startRow}:R{$endRow}")->getFont()->setBold(true)->getColor()->setRGB('15803D');
            } else {
                $sheet->getStyle("P{$startRow}:P{$endRow}")->getFont()->setBold(true)->getColor()->setRGB('15803D');
            }

            $alertRule = new Conditional();
            $alertRule->setConditionType(Conditional::CONDITION_CELLIS);
            $alertRule->setOperatorType(Conditional::OPERATOR_LESSTHANOREQUAL);
            $alertRule->addCondition('0');
            $alertRule->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getEndColor()->setRGB('FEE2E2');
            $alertRule->getStyle()->getFont()->getColor()->setRGB('DC2626');
            $alertRule->getStyle()->getFont()->setBold(true);
            $sheet->getStyle("L{$startRow}:L{$endRow}")->setConditionalStyles([$alertRule]);

            $sheet->getStyle("{$lastCol}{$startRow}:{$lastCol}{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $totalRow = $endRow + 1;
            $sheet->getRowDimension($totalRow)->setRowHeight(26);
            $sheet->mergeCells("A{$totalRow}:K{$totalRow}");
            $sheet->getStyle("A{$totalRow}:K{$totalRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
            ]);

            $sheet->getStyle("A{$totalRow}:{$lastCol}{$totalRow}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EFF6FF']],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '3B82F6']],
                    'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => '1E3A8A']],
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFDBFE']],
                ],
            ]);

            $sheet->getStyle("L{$totalRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
                'numberFormat' => ['formatCode' => $batchFmt],
                'font' => ['bold' => true, 'color' => ['rgb' => '065F46']],
            ]);
            $sheet->getStyle("M{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("N{$totalRow}:{$stockObatEndCol}{$totalRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
                'numberFormat' => ['formatCode' => '#,##0'],
                'font' => ['bold' => true],
            ]);

            $sheet->freezePane('A6');
            $sheet->setAutoFilter("A5:{$lastCol}{$endRow}");
            $sheet->setShowGridlines(true);
        } else {
            $emptyRow = $startRow;
            $sheet->mergeCells("A{$emptyRow}:{$lastCol}{$emptyRow}");
            $sheet->getStyle("A{$emptyRow}:{$lastCol}{$emptyRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'font' => ['italic' => true, 'color' => ['rgb' => '94A3B8']],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                ],
            ]);
            $sheet->getRowDimension($emptyRow)->setRowHeight(32);
        }

        return [];
    }
}

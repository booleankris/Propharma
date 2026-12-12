<?php

namespace App\Exports\Orders;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SmartOrderExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithStyles, WithTitle, WithColumnFormatting, WithCustomValueBinder
{
    protected array $items;
    protected array $filters;

    public function __construct(array $items, array $filters = [])
    {
        $this->items = $items;
        $this->filters = $filters;
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if ($cell->getColumn() === 'B' && $cell->getRow() >= 7) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Smart Order';
    }

    public function columnFormats(): array
    {
        if ($this->isWarehouseScope()) {
            return [
                'B' => NumberFormat::FORMAT_TEXT,
                'F' => '#,##0',
                'G' => '#,##0',
                'H' => '#,##0',
                'I' => '#,##0',
                'J' => '#,##0',
                'L' => '#,##0',
                'M' => '#,##0',
                'N' => '#,##0',
            ];
        }

        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'F' => '#,##0',
            'G' => '#,##0',
            'H' => '#,##0',
            'I' => '#,##0',
            'K' => '#,##0',
            'L' => '#,##0',
            'M' => '#,##0',
        ];
    }

    private function isWarehouseScope(): bool
    {
        return !empty($this->filters['is_warehouse']);
    }

    public function array(): array
    {
        $now = Carbon::now()->translatedFormat('d F Y H:i');
        $isWarehouse = $this->isWarehouseScope();

        $dateFromFmt = !empty($this->filters['date_from'])
            ? Carbon::parse($this->filters['date_from'])->format('d/m/Y')
            : '-';
        $dateToFmt = !empty($this->filters['date_to'])
            ? Carbon::parse($this->filters['date_to'])->format('d/m/Y')
            : '-';

        $sortLabels = [
            'name_asc' => 'Abjad (A - Z)',
            'sold_desc' => 'Qty Terjual Terbanyak',
            'stock_asc' => 'Sisa Stok Paling Sedikit',
            'sold_desc_stock_asc' => 'Terjual Terbanyak & Stok Sedikit',
        ];
        $sortLabel = $sortLabels[$this->filters['sort'] ?? ''] ?? ($this->filters['sort'] ?? 'Abjad (A - Z)');
        $searchLabel = !empty($this->filters['search']) ? $this->filters['search'] : 'Semua';
        $pharmacyName = $this->filters['pharmacy_name'] ?? 'Apotek';
        $orderCode = $this->filters['order_code'] ?? '-';

        $headers = [
            'No.',
            'Kode Obat',
            'Nama Obat',
            'Nama Pabrik',
            'Kemasan',
            'Isi',
            'HNA',
        ];
        if ($isWarehouse) {
            $headers[] = 'Stok Gudang';
            $headers[] = 'Stok Pelayanan';
        } else {
            $headers[] = 'Sisa Stok';
        }
        array_push($headers, 'Min. Stok', 'Status Stok', 'Jual (Rentang)', 'Jual 1 Bln (30 Hari)', 'Jual 3 Bln (90 Hari)');

        $rows = [
            ['SMART ORDER - REKOMENDASI PESANAN OBAT'],
            ["Apotek: {$pharmacyName} | No. Pesanan / SP: {$orderCode}"],
            ["Rentang Filter Transaksi: {$dateFromFmt} s/d {$dateToFmt} | Urutan: {$sortLabel} | Pencarian: {$searchLabel}"],
            ["Waktu Unduh: {$now} | Total: " . count($this->items) . ' obat'],
            [''], // Baris kosong pemisah
            $headers,
        ];

        if (empty($this->items)) {
            $emptyRow = array_fill(0, count($headers), '');
            $emptyRow[0] = 'Tidak ada data rekomendasi smart order untuk filter yang dipilih.';
            $rows[] = $emptyRow;
            return $rows;
        }

        $no = 1;
        $totalStorage = 0;
        $totalCounter = 0;
        $totalStocks = 0;
        $totalMinStock = 0;
        $totalSoldRange = 0;
        $totalSold1Month = 0;
        $totalSold3Months = 0;

        foreach ($this->items as $item) {
            $storageStock = (int) ($item['storage_stock'] ?? 0);
            $counterStock = (int) ($item['counter_stock'] ?? $item['stocks'] ?? 0);
            $stocks = $isWarehouse ? ($storageStock + $counterStock) : $counterStock;
            $minStock = (int) ($item['min_stock'] ?? 0);
            $isLowStock = $stocks <= $minStock;
            $statusStock = $isLowStock ? 'DI BAWAH MIN' : 'AMAN';

            $totalSold = (int) ($item['total_sold'] ?? 0);
            $sold1M = (int) ($item['sold_1_month'] ?? 0);
            $sold3M = (int) ($item['sold_3_months'] ?? 0);

            $totalStorage += $storageStock;
            $totalCounter += $counterStock;
            $totalStocks += $stocks;
            $totalMinStock += $minStock;
            $totalSoldRange += $totalSold;
            $totalSold1Month += $sold1M;
            $totalSold3Months += $sold3M;

            $row = [
                $no++,
                (string) ($item['code'] ?? '-'),
                (string) ($item['name'] ?? '-'),
                (string) ($item['factory_name'] ?? '-'),
                (string) ($item['packaging'] ?? '-'),
                (float) ($item['content'] ?? 1),
                (float) ($item['raw_price'] ?? 0),
            ];
            if ($isWarehouse) {
                $row[] = $storageStock;
                $row[] = $counterStock;
            } else {
                $row[] = $stocks;
            }
            array_push($row, $minStock, $statusStock, $totalSold, $sold1M, $sold3M);
            $rows[] = $row;
        }

        // Summary row
        $summaryRow = ['', '', 'TOTAL', '', '', '', ''];
        if ($isWarehouse) {
            $summaryRow[] = $totalStorage;
            $summaryRow[] = $totalCounter;
        } else {
            $summaryRow[] = $totalStocks;
        }
        array_push($summaryRow, $totalMinStock, '', $totalSoldRange, $totalSold1Month, $totalSold3Months);
        $rows[] = $summaryRow;

        return $rows;
    }

    public function styles(Worksheet $sheet)
    {
        $lastRow = $sheet->getHighestRow();
        $headerRow = 6;
        $isWarehouse = $this->isWarehouseScope();
        $lastCol = $isWarehouse ? 'N' : 'M';

        // Title styling
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->mergeCells("A4:{$lastCol}4");

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF6B21A8'));
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);
        $sheet->getStyle('A3:A4')->getFont()->setSize(9)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF4B5563'));

        // Table Header Styling
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '7E22CE'], // Purple 700
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);

        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        // Data Rows Borders & Alignment
        if ($lastRow > $headerRow) {
            $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastRow}")->getBorders()->getAllBorders()->applyFromArray([
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => 'E5E7EB'],
            ]);

            // Alignment
            $sheet->getStyle("A7:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B7:B{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C7:D{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("E7:F{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            if ($isWarehouse) {
                $sheet->getStyle("G7:J{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("K7:K{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("L7:N{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            } else {
                $sheet->getStyle("G7:I{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("J7:J{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("K7:M{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }

            // Total row styling
            $sheet->getStyle("A{$lastRow}:{$lastCol}{$lastRow}")->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F3E8FF'], // Purple 100
                ],
            ]);
            $sheet->getStyle("C{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        return [];
    }
}

<?php

namespace App\Exports\Report;

use App\Http\Controllers\Sales\ReturDataController;
use App\Models\Pharmacies;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ReturDataExport implements FromArray, WithStyles, WithColumnWidths, WithTitle
{
    protected $pharmacyId;
    protected $startDate;
    protected $endDate;
    protected $search;
    protected $jenis;
    protected int $summaryRowCount = 1;

    public function __construct(
        $pharmacyId,
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $search = null,
        ?string $jenis = null
    ) {
        $this->pharmacyId = $pharmacyId;
        $this->startDate  = $startDate ?: null;
        $this->endDate    = $endDate ?: null;
        $this->search     = $search !== null ? trim($search) : null;
        $this->jenis      = $jenis !== null ? trim($jenis) : null;
    }

    public function title(): string
    {
        return 'Data Retur';
    }

    public function array(): array
    {
        $pharmacy = $this->pharmacyId ? Pharmacies::find($this->pharmacyId) : null;

        $periodeText = ($this->startDate && $this->endDate)
            ? 'Periode : ' . Carbon::parse($this->startDate)->format('d/m/Y') . ' s/d ' . Carbon::parse($this->endDate)->format('d/m/Y')
            : ($this->startDate
                ? 'Periode : Mulai ' . Carbon::parse($this->startDate)->format('d/m/Y')
                : ($this->endDate
                    ? 'Periode : Sampai ' . Carbon::parse($this->endDate)->format('d/m/Y')
                    : 'Periode : Semua Tanggal'));

        $jenisLabel = match (strtoupper((string) $this->jenis)) {
            'PENJUALAN', 'RETUR PENJUALAN' => ' - Retur Penjualan',
            'PEMBELIAN', 'RETUR PEMBELIAN' => ' - Retur Pembelian',
            default => '',
        };

        $header = [
            [$pharmacy->name ?? 'APOTEK'],
            [$pharmacy->address ?? ''],
            [''],
            ['Laporan Data Retur' . $jenisLabel],
            [$periodeText],
            [''],
        ];

        return array_merge($header, $this->buildBody());
    }

    private function buildBody(): array
    {
        $items = ReturDataController::buildFilteredQuery(
            $this->pharmacyId ? (int) $this->pharmacyId : null,
            $this->startDate,
            $this->endDate,
            $this->search,
            $this->jenis
        )->orderBy('created_at', 'desc')->get();

        $columnHeader = [
            'No',
            'Tanggal',
            'Jam',
            'Kode Transaksi',
            'Pasien',
            'Nama Obat',
            'Jenis',
            'Petugas',
            'Qty Retur',
            'Satuan',
            'Total (Rp)',
        ];

        $rows = [$columnHeader];

        if ($items->isEmpty()) {
            $this->summaryRowCount = 1;
            $rows[] = ['', 'TOTAL RETUR', '', '', '', '', '', '', 0, '', 0];
            return $rows;
        }

        $no           = 1;
        $salesQty     = 0.0;
        $salesTotal   = 0.0;
        $purchQty     = 0.0;
        $purchTotal   = 0.0;
        $hasSales     = false;
        $hasPurchases = false;

        foreach ($items as $row) {
            $dt      = Carbon::parse($row->created_at);
            $qty     = (float) ($row->qty ?? 0);
            $nominal = (float) ($row->total ?? 0);
            $isSales = $row->jenis === 'RETUR PENJUALAN';

            if ($isSales) {
                $hasSales    = true;
                $salesQty   += $qty;
                $salesTotal += $nominal;
            } else {
                $hasPurchases = true;
                $purchQty    += $qty;
                $purchTotal  += $nominal;
            }

            $rows[] = [
                $no++,
                $dt->format('d/m/Y'),
                $dt->format('H:i:s'),
                $row->transaction_code ?? '-',
                $row->patient_name ?: '-',
                $row->medicine_name ?: '-',
                $row->jenis ?? '-',
                $row->actor_name ?: '-',
                $qty,
                $row->medicine_unit ?: '-',
                $nominal != 0.0 ? -$nominal : 0,
            ];
        }

        if ($hasSales && $hasPurchases) {
            $this->summaryRowCount = 3;
            $rows[] = ['', 'SUBTOTAL RETUR PENJUALAN', '', '', '', '', '', '', $salesQty, '', $salesTotal != 0.0 ? -$salesTotal : 0];
            $rows[] = ['', 'SUBTOTAL RETUR PEMBELIAN', '', '', '', '', '', '', $purchQty, '', $purchTotal != 0.0 ? -$purchTotal : 0];
            $grandQty   = $salesQty + $purchQty;
            $grandTotal = $salesTotal + $purchTotal;
            $rows[] = ['', 'GRAND TOTAL RETUR', '', '', '', '', '', '', $grandQty, '', $grandTotal != 0.0 ? -$grandTotal : 0];
        } else {
            $this->summaryRowCount = 1;
            $grandQty   = $salesQty + $purchQty;
            $grandTotal = $salesTotal + $purchTotal;
            $rows[] = ['', 'TOTAL RETUR', '', '', '', '', '', '', $grandQty, '', $grandTotal != 0.0 ? -$grandTotal : 0];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet)
    {
        $lastRow      = $sheet->getHighestRow();
        $dataStartRow = 7;
        $lastCol      = 'K';
        $firstSumRow  = max($dataStartRow + 1, $lastRow - $this->summaryRowCount + 1);
        $dataEndRow   = $firstSumRow - 1;

        foreach ([1, 2, 4, 5] as $r) {
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
        }

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A4')->getFont()->setBold(true)->setSize(11);
        $sheet->getStyle('A4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Table header
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$dataStartRow}")
            ->getFont()->setBold(true)->setSize(10);
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$dataStartRow}")
            ->getFill()->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('D97706');
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$dataStartRow}")
            ->getFont()->getColor()->setRGB('FFFFFF');
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$dataStartRow}")
            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Borders
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$lastRow}")
            ->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        // Alternating row shading on data rows
        for ($i = $dataStartRow + 1; $i <= $dataEndRow; $i++) {
            if ($i % 2 === 0) {
                $sheet->getStyle("A{$i}:{$lastCol}{$i}")
                    ->getFill()->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('FFFBEB');
            }
        }

        // Summary rows styling
        for ($r = $firstSumRow; $r <= $lastRow; $r++) {
            $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
            $sheet->getStyle("A{$r}:{$lastCol}{$r}")
                ->getFill()->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB($r === $lastRow ? 'FEF3C7' : 'F8FAFC');
        }

        for ($i = $dataStartRow; $i <= $lastRow; $i++) {
            $sheet->getRowDimension($i)->setRowHeight(22);
        }

        // Base alignment
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$lastRow}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $firstDataRow = $dataStartRow + 1;

        // Center No, Tanggal, Jam, Jenis, Satuan
        foreach (['A', 'B', 'C', 'G', 'J'] as $col) {
            $sheet->getStyle("{$col}{$firstDataRow}:{$col}{$lastRow}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        // Right-align numeric columns (I = Qty Retur, K = Total)
        foreach (['I', 'K'] as $col) {
            $sheet->getStyle("{$col}{$dataStartRow}:{$col}{$lastRow}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        $sheet->getStyle("I{$firstDataRow}:I{$lastRow}")
            ->getNumberFormat()->setFormatCode('#,##0');

        $sheet->getStyle("K{$firstDataRow}:K{$lastRow}")
            ->getNumberFormat()->setFormatCode('"Rp "#,##0;-"Rp "#,##0;"Rp "0');
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 13,
            'C' => 11,
            'D' => 18,
            'E' => 24,
            'F' => 36,
            'G' => 20,
            'H' => 20,
            'I' => 12,
            'J' => 11,
            'K' => 20,
        ];
    }
}

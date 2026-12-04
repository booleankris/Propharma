<?php

namespace App\Exports\Report;

use App\Models\MedicineTransactions;
use App\Models\Pharmacies;
use App\Support\LiphTransactionScope;
use App\Support\SalesReturnResolver;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

class ReturExport implements FromArray, WithStyles, WithColumnWidths, WithTitle
{
    protected $pharmacyId;
    protected $startDate;
    protected $endDate;
    protected $shift;
    protected $shiftType;

    public function __construct($pharmacyId, $startDate, $endDate, $shift = null, $shiftType = 'semua')
    {
        $this->pharmacyId = $pharmacyId;
        $this->startDate  = Carbon::parse($startDate)->startOfDay();
        $this->endDate    = Carbon::parse($endDate)->endOfDay();
        $this->shift      = $shift;
        $this->shiftType  = $shiftType;
    }

    public function array(): array
    {
        $pharmacy = Pharmacies::find($this->pharmacyId);

        $header = [
            [$pharmacy->name ?? 'APOTEK'],
            [$pharmacy->address ?? ''],
            [''],
            ['Laporan Retur Penjualan'],
            ['Periode : ' . $this->startDate->format('d/m/Y') . ' s/d ' . $this->endDate->format('d/m/Y')],
            [''],
        ];

        return array_merge($header, $this->buildBody());
    }

    private function buildBody(): array
    {
        $query = MedicineTransactions::with(['shift_logs'])
            ->where('pharmacy_id', $this->pharmacyId);

        LiphTransactionScope::applySalesStatus($query);
        LiphTransactionScope::applyPeriod(
            $query,
            $this->startDate,
            $this->endDate,
            $this->shiftType,
            $this->shift
        );

        $transactions = $query->get();

        $returns = SalesReturnResolver::resolveReturns($transactions, $this->pharmacyId);

        $rows   = [];
        $rows[] = ['No.', 'Tanggal', 'No. Retur', 'No. Transaksi Asal', 'Nama Obat', 'Qty Retur', 'Nilai Retur'];

        if (empty($returns)) {
            $rows[] = ['', 'TOTAL RETUR', '', '', '', 0, 0];
            return $rows;
        }

        $no         = 1;
        $grandQty   = 0;
        $grandTotal = 0;

        foreach ($returns as $ret) {
            $tgl   = $ret['date']->format('d/m/Y');
            $qty   = (float) $ret['qty'];
            $total = (int) $ret['total'];

            $rows[] = [
                $no++,
                $tgl,
                $ret['nomor'],
                $ret['origin_code'],
                $ret['name'],
                $qty ? -$qty : 0,
                $total ? -$total : 0,
            ];

            $grandQty   += $qty;
            $grandTotal += $total;
        }

        $rows[] = [
            '',
            'TOTAL RETUR',
            '',
            '',
            '',
            $grandQty ? -$grandQty : 0,
            $grandTotal ? -(int) $grandTotal : 0,
        ];

        return $rows;
    }

    public function styles(Worksheet $sheet)
    {
        $lastCol      = $sheet->getHighestColumn();
        $lastRow      = $sheet->getHighestRow();
        $dataStartRow = 7;

        // Merge header rows
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->mergeCells("A4:{$lastCol}4");
        $sheet->mergeCells("A5:{$lastCol}5");

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A4')->getFont()->setBold(true);

        // Table header bold
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$dataStartRow}")
            ->getFont()->setBold(true);

        // Bold summary rows at bottom
        for ($r = $lastRow; $r >= $dataStartRow; $r--) {
            $cellB = trim((string) $sheet->getCell("B{$r}")->getValue());
            if ($cellB === 'TOTAL RETUR' || str_starts_with($cellB, 'TOTAL')) {
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
            } else {
                break;
            }
        }

        // Borders on data area
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$lastRow}")
            ->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        for ($i = $dataStartRow; $i <= $lastRow; $i++) {
            $sheet->getRowDimension($i)->setRowHeight(22);
        }

        // Default alignment
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$lastRow}")
            ->getAlignment()
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setHorizontal(Alignment::HORIZONTAL_LEFT);

        // Center No and Dates
        $sheet->getStyle("A{$dataStartRow}:B{$lastRow}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Right-align and format numbers (Qty in col F, Nilai in col G)
        $sheet->getStyle("F{$dataStartRow}:G{$lastRow}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $sheet->getStyle("F" . ($dataStartRow + 1) . ":G{$lastRow}")
            ->getNumberFormat()
            ->setFormatCode('#,##0');

        // Retur values in red
        $sheet->getStyle("F" . ($dataStartRow + 1) . ":G{$lastRow}")
            ->getFont()->getColor()->setRGB('B91C1C');
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,   // No.
            'B' => 14,  // Tanggal
            'C' => 18,  // No. Retur
            'D' => 20,  // No. Transaksi Asal
            'E' => 38,  // Nama Obat
            'F' => 14,  // Qty Retur
            'G' => 18,  // Nilai Retur
        ];
    }

    public function title(): string
    {
        return 'Retur Penjualan';
    }
}

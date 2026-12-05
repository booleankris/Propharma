<?php

namespace App\Exports\Finance;

use App\Models\Pharmacies;
use App\Services\Finance\JasaReportService;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class JasaExport implements FromArray, WithStyles, WithColumnWidths, WithTitle
{
    protected array $targetPharmacyIds;
    protected array $filters;
    protected ?Pharmacies $activePharmacy;
    protected JasaReportService $service;
    protected int $dataRowCount = 0;
    protected int $dataStartRow = 6;
    protected ?int $totalRow = null;

    public function __construct(
        array $targetPharmacyIds,
        array $filters = [],
        ?Pharmacies $activePharmacy = null,
        ?JasaReportService $service = null
    ) {
        $this->targetPharmacyIds = $targetPharmacyIds;
        $this->filters = $filters;
        $this->activePharmacy = $activePharmacy;
        $this->service = $service ?? new JasaReportService();
    }

    public function title(): string
    {
        return 'Laporan Jasa Riil';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,   // No
            'B' => 14,  // Tanggal
            'C' => 20,  // No. Transaksi
            'D' => 28,  // Nama Jasa
            'E' => 22,  // Pasien
            'F' => 20,  // Dokter
            'G' => 16,  // Metode Bayar
            'H' => 22,  // Rekening Masuk
            'I' => 48,  // Deskripsi Transaksi
            'J' => 18,  // Nominal Jasa Riil
            'K' => 18,  // Obat Terkait
            'L' => 18,  // Total Dibayar
            'M' => 16,  // Status
            'N' => 16,  // Kasir
        ];
    }

    public function array(): array
    {
        $branchName = $this->activePharmacy ? $this->activePharmacy->name : 'Semua Cabang';
        $startDate = (string) ($this->filters['start_date'] ?? Carbon::now()->startOfMonth()->toDateString());
        $endDate = (string) ($this->filters['end_date'] ?? Carbon::now()->endOfMonth()->toDateString());
        $paymentScope = (string) ($this->filters['payment_scope'] ?? 'all');
        $search = (string) ($this->filters['search'] ?? '');

        $dateLabel = Carbon::parse($startDate)->format('d/m/Y') . ' s/d ' . Carbon::parse($endDate)->format('d/m/Y');
        $scopeLabel = match ($paymentScope) {
            'paid' => 'Lunas Saja (Tunai + Non-Tunai)',
            'cash' => 'Tunai (Kas Apotek)',
            'non_cash' => 'Non-Tunai (QRIS/Debit/Transfer/EDC)',
            'unpaid' => 'Belum Lunas / Piutang',
            default => 'Semua Metode Pembayaran',
        };

        $rows = [
            ["APOTEK SAHABAT - {$branchName}"],
            ['LAPORAN PEMASUKAN JASA RIIL (TANPA DUPLIKASI KASIR / NUMPANG LEWAT)'],
            ["Periode: {$dateLabel} | Filter: {$scopeLabel} | Dicetak: " . Carbon::now()->format('d/m/Y H:i')],
            array_fill(0, 14, ''),
            [
                'No',
                'Tanggal',
                'No. Transaksi',
                'Nama Jasa',
                'Pasien',
                'Dokter',
                'Metode Bayar',
                'Rekening Masuk',
                'Deskripsi Transaksi',
                'Nominal Jasa Riil (Rp)',
                'Obat Terkait (Rp)',
                'Total Tagihan (Rp)',
                'Status',
                'Kasir / Petugas',
            ],
        ];

        $items = $this->service->exportRows($this->targetPharmacyIds, $startDate, $endDate, $paymentScope, $search);
        $this->dataRowCount = $items->count();

        if ($this->dataRowCount === 0) {
            $this->totalRow = null;
            $rows[] = array_merge(['Tidak ada transaksi jasa pada periode dan filter yang dipilih.'], array_fill(0, 13, ''));
            return $rows;
        }

        $no = 1;
        $sumJasa = 0.0;
        $sumObat = 0.0;
        $sumNet = 0.0;

        foreach ($items as $item) {
            $sumJasa += (float) $item['jasa_amount'];
            $sumObat += (float) $item['obat_amount'];
            $sumNet += (float) $item['net_total'];

            $rows[] = [
                $no++,
                $item['date'],
                $item['transaction_code'],
                $item['service_name'],
                $item['patient_name'],
                $item['doctor_name'] ?: '-',
                $item['payment_method_label'],
                $item['account_name'],
                $item['description'],
                (float) $item['jasa_amount'],
                (float) $item['obat_amount'],
                (float) $item['net_total'],
                $item['payment_status_label'],
                $item['cashier_name'],
            ];
        }

        $this->totalRow = $this->dataStartRow + $this->dataRowCount;
        $rows[] = [
            'TOTAL RIIL JASA',
            '',
            "{$this->dataRowCount} Transaksi",
            '',
            '',
            '',
            '',
            '',
            '',
            round($sumJasa, 2),
            round($sumObat, 2),
            round($sumNet, 2),
            '',
            '',
        ];

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->mergeCells('A1:N1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(22);

        $sheet->mergeCells('A2:N2');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'B45309']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(20);

        $sheet->mergeCells('A3:N3');
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '64748B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(18);

        $sheet->getStyle('A5:N5')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E293B'],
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

        if ($this->dataRowCount > 0) {
            $start = $this->dataStartRow;
            $end = $start + $this->dataRowCount - 1;

            for ($row = $start; $row <= $end; $row++) {
                $sheet->getRowDimension($row)->setRowHeight(22);
                if ($row % 2 === 1) {
                    $sheet->getStyle("A{$row}:N{$row}")->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']],
                    ]);
                }
            }

            $sheet->getStyle("A{$start}:N{$end}")->applyFromArray([
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getStyle("A{$start}:B{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$start}:G{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("M{$start}:N{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("I{$start}:I{$end}")->getAlignment()->setWrapText(true);

            $sheet->getStyle("J{$start}:L{$end}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => '#,##0'],
            ]);
            $sheet->getStyle("J{$start}:J{$end}")->getFont()->setBold(true);

            if ($this->totalRow !== null) {
                $r = $this->totalRow;
                $sheet->mergeCells("A{$r}:B{$r}");
                $sheet->mergeCells("D{$r}:I{$r}");
                $sheet->getStyle("A{$r}:N{$r}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'F59E0B']],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle("J{$r}:L{$r}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                    'numberFormat' => ['formatCode' => '#,##0'],
                ]);
                $sheet->getRowDimension($r)->setRowHeight(24);
            }
        } else {
            $r = $this->dataStartRow;
            $sheet->mergeCells("A{$r}:N{$r}");
            $sheet->getStyle("A{$r}:N{$r}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'font' => ['italic' => true, 'color' => ['rgb' => '64748B']],
            ]);
            $sheet->getRowDimension($r)->setRowHeight(26);
        }

        return [];
    }
}

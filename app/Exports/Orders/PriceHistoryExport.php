<?php

namespace App\Exports\Orders;

use App\Http\Controllers\Orders\ReceivingController;
use App\Models\Medicines;
use App\Models\Pharmacies;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PriceHistoryExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    protected $items;
    protected array $filters;

    public function __construct($items, array $filters = [])
    {
        $this->items = $items;
        $this->filters = $filters;
    }

    public function title(): string
    {
        return 'History Perubahan Harga';
    }

    public function array(): array
    {
        $now = Carbon::now()->translatedFormat('d F Y H:i');

        $filterParts = [];
        $startFmt = ReceivingController::formatFlexibleDate($this->filters['start_date'] ?? null, 'd/m/Y', true);
        $endFmt = ReceivingController::formatFlexibleDate($this->filters['end_date'] ?? null, 'd/m/Y', true);

        if ($startFmt && $endFmt) {
            $filterParts[] = 'Periode: ' . $startFmt . ' s/d ' . $endFmt;
        } elseif ($startFmt) {
            $filterParts[] = 'Mulai: ' . $startFmt;
        } elseif ($endFmt) {
            $filterParts[] = 'Sampai: ' . $endFmt;
        }

        if (!empty($this->filters['change_type'])) {
            $typeMap = [
                'naik'     => 'HNA / HET Naik',
                'hna'      => 'HNA Berubah',
                'het'      => 'HET Berubah',
                'het_only' => 'Hanya HET Berubah',
                'both'     => 'HNA & HET Berubah',
            ];
            $filterParts[] = 'Jenis: ' . ($typeMap[$this->filters['change_type']] ?? $this->filters['change_type']);
        }

        if (!empty($this->filters['medicine_id'])) {
            $medLabel = Medicines::whereKey((int) $this->filters['medicine_id'])->value('name');
            $filterParts[] = 'Obat: ' . ($medLabel ?: $this->filters['medicine_id']);
        } elseif (!empty($this->filters['search_medicine'])) {
            $filterParts[] = 'Obat: ' . $this->filters['search_medicine'];
        }

        if (!empty($this->filters['search'])) {
            $filterParts[] = 'Cari: ' . $this->filters['search'];
        }

        if (!empty($this->filters['pharmacy_id']) && $this->filters['pharmacy_id'] !== 'all') {
            $pharmacyName = Pharmacies::whereKey((int) $this->filters['pharmacy_id'])->value('name');
            $filterParts[] = 'Cabang: ' . ($pharmacyName ?: $this->filters['pharmacy_id']);
        } elseif (!empty($this->filters['target_pharmacy_ids'])) {
            $names = Pharmacies::whereIn('id', array_map('intval', (array) $this->filters['target_pharmacy_ids']))
                ->orderBy('id')
                ->pluck('name')
                ->all();
            if (!empty($names)) {
                $filterParts[] = 'Cabang: ' . implode(', ', $names);
            }
        } elseif (($this->filters['pharmacy_id'] ?? '') === 'all') {
            $filterParts[] = 'Cabang: Semua Cabang';
        }

        $filterText = count($filterParts) > 0 ? implode(' | ', $filterParts) : 'Semua Data';

        $data = [
            ['LAPORAN HISTORY PERUBAHAN HARGA OBAT (HNA & HET)'],
            ['Filter: ' . $filterText . ' | Waktu Unduh: ' . $now],
            [''],
            [
                'No',
                'Tanggal Perubahan',
                'Apotek Sumber Perubahan',
                'Keterangan Sumber / Faktur',
                'PBF Pembelian',
                'Info Pembelian PBF',
                'Kode Obat',
                'Nama Obat',
                'Satuan',
                'HNA Lama (Rp)',
                'HNA Baru (Rp)',
                'Status HNA',
                'HET Lama (Rp)',
                'HET Baru (Rp)',
                'Status HET',
                'Diubah Oleh',
            ],
        ];

        $purchaseCache = [];
        $no = 1;

        foreach ($this->items as $row) {
            $sourceItem = $row->sourceReceivingItem;
            if ($sourceItem) {
                $receiving = $sourceItem->receiving_details?->receiving;
                $pharmacyName = $receiving?->pharmacy?->name ?? '-';
                $receipt = $receiving?->code ?? '-';
                $invoice = $sourceItem->receiving_details?->invoice_number ?? '-';
                $sourceMeta = "Terima {$receipt} · Faktur {$invoice}";
            } else {
                $pharmacyName = $row->user?->pharmacy?->name ?: 'Tidak tercatat';
                $sourceMeta = $row->user?->pharmacy?->name ? 'Update Master Obat' : '-';
            }

            $pbfData = ReceivingController::resolvePriceHistoryPurchasePbfData($row, $purchaseCache);
            $pbfName = $pbfData['pbf_name'] ?: ($pbfData['empty_label'] ?: '-');
            $pbfMeta = $pbfData['pbf_name']
                ? ($pbfData['source_label'] ?: '-')
                : '-';

            $hnaDesc = ReceivingController::describePriceChange($row->old_price, $row->new_price);
            $hetDesc = ReceivingController::describePriceChange($row->old_het_price, $row->new_het_price);

            $oldHna = ($row->old_price !== null && $row->old_price !== '' && (float) $row->old_price > 0) ? (float) $row->old_price : '-';
            $newHna = ($row->new_price !== null && $row->new_price !== '') ? (float) $row->new_price : '-';
            $oldHet = ($row->old_het_price !== null && $row->old_het_price !== '' && (float) $row->old_het_price > 0) ? (float) $row->old_het_price : '-';
            $newHet = ($row->new_het_price !== null && $row->new_het_price !== '') ? (float) $row->new_het_price : '-';

            $data[] = [
                $no++,
                $row->created_at?->format('d/m/Y H:i') ?? '-',
                $pharmacyName,
                $sourceMeta,
                $pbfName,
                $pbfMeta,
                $row->medicines?->code ?? '-',
                $row->medicines?->name ?? '-',
                $row->medicines?->unit ?? '-',
                $oldHna,
                $newHna,
                $hnaDesc['label'],
                $oldHet,
                $newHet,
                $hetDesc['label'],
                $row->user?->name ?? '-',
            ];
        }

        return $data;
    }

    public function styles(Worksheet $sheet)
    {
        $highestRow = $sheet->getHighestRow();

        $sheet->mergeCells('A1:P1');
        $sheet->mergeCells('A2:P2');

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2')->getFont()->setSize(10)->getColor()->setRGB('64748B');

        $sheet->getStyle('A4:P4')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 11,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1D4ED8'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);

        $sheet->getRowDimension(4)->setRowHeight(28);

        if ($highestRow >= 5) {
            $dataRange = "A5:P{$highestRow}";

            $sheet->getStyle($dataRange)->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'CBD5E1'],
                    ],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);

            $sheet->getStyle("A5:B{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G5:G{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("I5:I{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("L5:L{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("O5:O{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle("J5:K{$highestRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("J5:K{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("M5:N{$highestRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("M5:N{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            for ($r = 5; $r <= $highestRow; $r++) {
                if ($r % 2 === 0) {
                    $sheet->getStyle("A{$r}:P{$r}")->getFill()->applyFromArray([
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F8FAFC'],
                    ]);
                }
            }
        }

        return [];
    }
}

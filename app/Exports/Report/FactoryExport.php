<?php

namespace App\Exports\Report;

use App\Models\Factory;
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

class FactoryExport implements FromArray, WithStyles, WithColumnWidths, WithTitle
{
    protected $pharmacyId;
    protected $startDate;
    protected $endDate;
    protected $shift;
    protected $shiftType;
    protected $selectedType;
    protected $factoryId;

    public function __construct($pharmacyId, $startDate, $endDate, $shift = null, $shiftType = 'semua', $selectedType = 'rekap', $factoryId = null)
    {
        $this->pharmacyId   = $pharmacyId;
        $this->startDate    = Carbon::parse($startDate)->startOfDay();
        $this->endDate      = Carbon::parse($endDate)->endOfDay();
        $this->shift        = $shift;
        $this->shiftType    = $shiftType;
        $this->selectedType = $selectedType ?: 'rekap';
        $this->factoryId    = $factoryId;
    }

    public function array(): array
    {
        $query = MedicineTransactions::with([
            'transactions' => fn ($q) => $q->where('status', 1),
            'transactions.medicine.factory',
            'shift_logs',
        ])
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
        $returns      = $this->resolveReturns($transactions);

        $pharmacy = Pharmacies::find($this->pharmacyId);

        $factoryName = null;
        if (!empty($this->factoryId)) {
            $factoryObj  = Factory::find($this->factoryId);
            $factoryName = $factoryObj?->name;
        }

        $titleSuffix = $factoryName ? " - {$factoryName}" : '';
        $typeTitle   = $this->selectedType === 'detail'
            ? "Detail Penjualan Per Pabrik{$titleSuffix}"
            : "Rekap Penjualan Per Pabrik{$titleSuffix}";

        $header = [
            [$pharmacy->name ?? 'APOTEK'],
            [$pharmacy->address ?? ''],
            [''],
            ['Laporan Penjualan (' . $typeTitle . ')'],
            ['Periode : ' . $this->startDate->format('d/m/Y') . ' s/d ' . $this->endDate->format('d/m/Y')],
            [''],
        ];

        $body = $this->selectedType === 'detail'
            ? $this->buildDetail($transactions, $returns)
            : $this->buildRecap($transactions, $returns);

        return array_merge($header, $body);
    }

    private function resolveReturns($transactions): array
    {
        return SalesReturnResolver::resolveReturns($transactions, $this->pharmacyId);
    }

    private function buildRecap($transactions, array $returns = []): array
    {
        $grouped = [];

        foreach ($transactions as $trx) {
            $isReturn = in_array(strtoupper(trim((string) $trx->transaction_type)), ['RETUR JUAL', 'RETUR KREDIT'], true)
                || str_starts_with(strtoupper(trim((string) $trx->transaction_code)), 'RT');
            if ($isReturn || LiphTransactionScope::isServiceTransactionWithoutItems($trx)) {
                continue;
            }

            $items = collect($trx->transactions ?? []);
            if ($items->isEmpty()) {
                if (empty($this->factoryId)) {
                    $fallbackTotal = is_numeric($trx->subtotal) ? (int) round((float) $trx->subtotal) : 0;
                    if ($fallbackTotal !== 0) {
                        $factory = 'LAINNYA';
                        if (!isset($grouped[$factory])) {
                            $grouped[$factory] = [
                                'name'        => $factory,
                                'qty'         => 0,
                                'total'       => 0,
                                'qty_retur'   => 0,
                                'total_retur' => 0,
                                'is_retur'    => false,
                            ];
                        }
                        $grouped[$factory]['total'] += $fallbackTotal;
                    }
                }
                continue;
            }

            foreach ($items as $item) {
                $medicine = $item->medicine;
                if ($this->factoryId && ($medicine?->factory_id != $this->factoryId)) {
                    continue;
                }

                $factory = $medicine?->factory?->name ?? 'LAINNYA';

                if (!isset($grouped[$factory])) {
                    $grouped[$factory] = [
                        'name'        => $factory,
                        'qty'         => 0,
                        'total'       => 0,
                        'qty_retur'   => 0,
                        'total_retur' => 0,
                        'is_retur'    => false,
                    ];
                }

                $qty   = (float) ($item->quantity ?? 0);
                $price = (int) round((float) ($item->item_price ?? 0));
                $disc  = (int) round((float) ($item->discount ?? 0));
                $tot   = (int) round((float) ($item->final_price ?? $item->total_price ?? ($price * $qty - $disc)));

                $grouped[$factory]['qty']   += $qty;
                $grouped[$factory]['total'] += $tot;
            }
        }

        foreach ($returns as $ret) {
            if ($this->factoryId && ($ret['factory_id'] != $this->factoryId)) {
                continue;
            }

            $fac = $ret['factory_group'];
            if (!empty($ret['origin_in_period']) && isset($grouped[$fac])) {
                $grouped[$fac]['qty']   -= (float) $ret['qty'];
                $grouped[$fac]['total'] -= (int) ($ret['total'] ?? 0);
                continue;
            }

            $retKey = $fac . '###RETUR';
            if (!isset($grouped[$retKey])) {
                $grouped[$retKey] = [
                    'name'        => $fac . ' (RETUR)',
                    'qty'         => 0,
                    'total'       => 0,
                    'qty_retur'   => 0,
                    'total_retur' => 0,
                    'is_retur'    => true,
                ];
            }
            $grouped[$retKey]['qty_retur']   += (float) $ret['qty'];
            $grouped[$retKey]['total_retur'] += (int) ($ret['total'] ?? 0);
        }

        $grouped = array_filter($grouped, function (array $row) {
            return (float) $row['qty'] != 0.0
                || (int) $row['total'] !== 0
                || (float) $row['qty_retur'] != 0.0
                || (int) $row['total_retur'] !== 0;
        });

        // Sort by highest sales
        uasort($grouped, fn ($a, $b) => ($b['total'] - $b['total_retur']) <=> ($a['total'] - $a['total_retur']));

        $rows   = [];
        $rows[] = ['No', 'Pabrik', 'Qty Jual', 'Nilai Jual', 'Qty Retur', 'Nilai Retur', 'Qty Netto', 'Nilai Netto'];

        $no = 1;
        $grand = array_fill_keys(['qty', 'total', 'qty_retur', 'total_retur'], 0);

        foreach ($grouped as $data) {
            $rows[] = [
                $no++,
                $data['name'],
                $data['qty'],
                (int) $data['total'],
                $data['qty_retur'] ? -$data['qty_retur'] : 0,
                $data['total_retur'] ? -(int) $data['total_retur'] : 0,
                $data['qty'] - $data['qty_retur'],
                (int) ($data['total'] - $data['total_retur']),
            ];

            foreach ($grand as $k => $v) {
                $grand[$k] += $data[$k];
            }
        }

        $rows[] = [
            '', 'TOTAL',
            $grand['qty'],
            (int) $grand['total'],
            $grand['qty_retur'] ? -$grand['qty_retur'] : 0,
            $grand['total_retur'] ? -(int) $grand['total_retur'] : 0,
            $grand['qty'] - $grand['qty_retur'],
            (int) ($grand['total'] - $grand['total_retur']),
        ];

        // Jika menampilkan seluruh pabrik (tidak difilter 1 pabrik tertentu), tampilkan rekonsiliasi diskon transaksi
        if (empty($this->factoryId)) {
            $potonganTransaksi = (int) $transactions->reject(function ($trx) {
                return in_array(strtoupper(trim((string) $trx->transaction_type)), ['RETUR JUAL', 'RETUR KREDIT'], true)
                    || str_starts_with(strtoupper(trim((string) $trx->transaction_code)), 'RT')
                    || LiphTransactionScope::isServiceTransactionWithoutItems($trx);
            })->sum(fn ($t) => is_numeric($t->discount) ? (int) round((float) $t->discount) : 0);

            if ($potonganTransaksi > 0) {
                $rows[] = [
                    '', 'POTONGAN TRANSAKSI (DISKON NOTA)', '',
                    '', '', '', '',
                    -$potonganTransaksi,
                ];

                $rows[] = [
                    '', 'TOTAL NETTO AKHIR', '',
                    '', '', '',
                    $grand['qty'] - $grand['qty_retur'],
                    (int) (($grand['total'] - $grand['total_retur']) - $potonganTransaksi),
                ];
            }
        }

        return $rows;
    }

    private function buildDetail($transactions, array $returns = []): array
    {
        $grouped = [];

        foreach ($transactions as $trx) {
            $isReturn = in_array(strtoupper(trim((string) $trx->transaction_type)), ['RETUR JUAL', 'RETUR KREDIT'], true)
                || str_starts_with(strtoupper(trim((string) $trx->transaction_code)), 'RT');
            if ($isReturn || LiphTransactionScope::isServiceTransactionWithoutItems($trx)) {
                continue;
            }

            $items = collect($trx->transactions ?? []);
            if ($items->isEmpty()) {
                if (empty($this->factoryId)) {
                    $fallbackTotal = is_numeric($trx->subtotal) ? (int) round((float) $trx->subtotal) : 0;
                    if ($fallbackTotal !== 0) {
                        $factory = 'LAINNYA';
                        $key = $factory . '###trx_empty_' . $trx->id;
                        $grouped[$key] = [
                            'factory'     => $factory,
                            'name'        => '[TRANSAKSI TANPA RINCIAN ITEM]',
                            'qty'         => 0,
                            'total'       => $fallbackTotal,
                            'qty_retur'   => 0,
                            'total_retur' => 0,
                        ];
                    }
                }
                continue;
            }

            foreach ($items as $item) {
                $medicine = $item->medicine;
                if ($this->factoryId && ($medicine?->factory_id != $this->factoryId)) {
                    continue;
                }

                $factory = $medicine?->factory?->name ?? 'LAINNYA';
                $medName = $medicine?->name ?? ($item->medicine_name ?? '-');
                $medId   = $medicine?->id ?? $item->medicine_id ?? null;
                $key     = $factory . '###' . ($medId ? ('med_' . $medId) : ('item_' . $item->id));

                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'factory'     => $factory,
                        'name'        => $medName,
                        'sort_name'   => $medName,
                        'qty'         => 0,
                        'total'       => 0,
                        'qty_retur'   => 0,
                        'total_retur' => 0,
                        'is_retur'    => false,
                    ];
                }

                $qty   = (float) ($item->quantity ?? 0);
                $price = (int) round((float) ($item->item_price ?? 0));
                $disc  = (int) round((float) ($item->discount ?? 0));
                $tot   = (int) round((float) ($item->final_price ?? $item->total_price ?? ($price * $qty - $disc)));

                $grouped[$key]['qty']   += $qty;
                $grouped[$key]['total'] += $tot;
            }
        }

        foreach ($returns as $ret) {
            if ($this->factoryId && ($ret['factory_id'] != $this->factoryId)) {
                continue;
            }

            $fac = $ret['factory_group'];
            $salesKey = $fac . '###' . $ret['detail_key'];
            if (!empty($ret['origin_in_period']) && isset($grouped[$salesKey])) {
                $grouped[$salesKey]['qty']   -= (float) $ret['qty'];
                $grouped[$salesKey]['total'] -= (int) ($ret['total'] ?? 0);
                continue;
            }

            $retKey = $salesKey . '###RETUR';
            if (!isset($grouped[$retKey])) {
                $grouped[$retKey] = [
                    'factory'     => $fac,
                    'name'        => $ret['name'] . ' (RETUR)',
                    'sort_name'   => $ret['name'],
                    'qty'         => 0,
                    'total'       => 0,
                    'qty_retur'   => 0,
                    'total_retur' => 0,
                    'is_retur'    => true,
                ];
            }
            $grouped[$retKey]['qty_retur']   += (float) $ret['qty'];
            $grouped[$retKey]['total_retur'] += (int) ($ret['total'] ?? 0);
        }

        $grouped = array_filter($grouped, function (array $row) {
            return (float) $row['qty'] != 0.0
                || (int) $row['total'] !== 0
                || (float) $row['qty_retur'] != 0.0
                || (int) $row['total_retur'] !== 0;
        });

        uasort($grouped, function ($a, $b) {
            $facCmp = strcasecmp($a['factory'], $b['factory']);
            if ($facCmp !== 0) return $facCmp;
            $nameCmp = strcasecmp($a['sort_name'] ?? $a['name'], $b['sort_name'] ?? $b['name']);
            if ($nameCmp !== 0) return $nameCmp;
            return (!empty($a['is_retur']) ? 1 : 0) <=> (!empty($b['is_retur']) ? 1 : 0);
        });

        $rows   = [];
        $rows[] = ['No', 'Pabrik', 'Nama Obat', 'Qty Jual', 'Nilai Jual', 'Qty Retur', 'Nilai Retur', 'Qty Netto', 'Nilai Netto'];

        $no = 1;
        $grand = array_fill_keys(['qty', 'total', 'qty_retur', 'total_retur'], 0);

        foreach ($grouped as $data) {
            $rows[] = [
                $no++,
                $data['factory'],
                $data['name'],
                $data['qty'],
                (int) $data['total'],
                $data['qty_retur'] ? -$data['qty_retur'] : 0,
                $data['total_retur'] ? -(int) $data['total_retur'] : 0,
                $data['qty'] - $data['qty_retur'],
                (int) ($data['total'] - $data['total_retur']),
            ];

            foreach ($grand as $k => $v) {
                $grand[$k] += $data[$k];
            }
        }

        $rows[] = [
            '', 'TOTAL', '',
            $grand['qty'],
            (int) $grand['total'],
            $grand['qty_retur'] ? -$grand['qty_retur'] : 0,
            $grand['total_retur'] ? -(int) $grand['total_retur'] : 0,
            $grand['qty'] - $grand['qty_retur'],
            (int) ($grand['total'] - $grand['total_retur']),
        ];

        if (empty($this->factoryId)) {
            $potonganTransaksi = (int) $transactions->reject(function ($trx) {
                return in_array(strtoupper(trim((string) $trx->transaction_type)), ['RETUR JUAL', 'RETUR KREDIT'], true)
                    || str_starts_with(strtoupper(trim((string) $trx->transaction_code)), 'RT')
                    || LiphTransactionScope::isServiceTransactionWithoutItems($trx);
            })->sum(fn ($t) => is_numeric($t->discount) ? (int) round((float) $t->discount) : 0);

            if ($potonganTransaksi > 0) {
                $rows[] = [
                    '', 'POTONGAN TRANSAKSI (DISKON NOTA)', '',
                    '', '', '', '', '',
                    -$potonganTransaksi,
                ];

                $rows[] = [
                    '', 'TOTAL NETTO AKHIR', '',
                    '', '', '', '',
                    $grand['qty'] - $grand['qty_retur'],
                    (int) (($grand['total'] - $grand['total_retur']) - $potonganTransaksi),
                ];
            }
        }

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
        $sheet->getStyle('A2')->getFont()->setSize(11);
        $sheet->getStyle('A4')->getFont()->setBold(true);

        // Bold column headers
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$dataStartRow}")
            ->getFont()->setBold(true);

        // Bold summary rows at bottom
        for ($r = $lastRow; $r >= $dataStartRow; $r--) {
            $cellB = trim((string) $sheet->getCell("B{$r}")->getValue());
            if ($cellB === 'TOTAL' || str_starts_with($cellB, 'TOTAL') || str_starts_with($cellB, 'POTONGAN')) {
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
                if (str_starts_with($cellB, 'POTONGAN')) {
                    $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->getColor()->setRGB('B91C1C');
                }
            } else {
                break;
            }
        }

        // Borders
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

        // Center No
        $sheet->getStyle("A{$dataStartRow}:A{$lastRow}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $numStartCol = $this->selectedType === 'detail' ? 'D' : 'C';

        // Align numbers right
        $sheet->getStyle("{$numStartCol}{$dataStartRow}:{$lastCol}{$lastRow}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Format numbers
        $sheet->getStyle("{$numStartCol}" . ($dataStartRow + 1) . ":{$lastCol}{$lastRow}")
            ->getNumberFormat()
            ->setFormatCode('#,##0');

        // Retur columns and cross-period (RETUR) rows in red
        $returCols = $this->selectedType === 'detail' ? 'F:G' : 'E:F';
        [$c1, $c2] = explode(':', $returCols);
        $sheet->getStyle("{$c1}" . ($dataStartRow + 1) . ":{$c2}{$lastRow}")
            ->getFont()->getColor()->setRGB('B91C1C');

        $nameCol = $this->selectedType === 'detail' ? 'C' : 'B';
        for ($r = $dataStartRow + 1; $r <= $lastRow; $r++) {
            $label = trim((string) $sheet->getCell("{$nameCol}{$r}")->getValue());
            if (str_ends_with($label, '(RETUR)')) {
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->getColor()->setRGB('B91C1C');
            }
        }
    }

    public function columnWidths(): array
    {
        return $this->selectedType === 'detail'
            ? [
                'A' => 6,   // No
                'B' => 25,  // Pabrik
                'C' => 38,  // Nama Obat
                'D' => 12,  // Qty Jual
                'E' => 16,  // Nilai Jual
                'F' => 12,  // Qty Retur
                'G' => 16,  // Nilai Retur
                'H' => 12,  // Qty Netto
                'I' => 18,  // Nilai Netto
            ]
            : [
                'A' => 6,   // No
                'B' => 30,  // Pabrik
                'C' => 12,  // Qty Jual
                'D' => 18,  // Nilai Jual
                'E' => 12,  // Qty Retur
                'F' => 16,  // Nilai Retur
                'G' => 12,  // Qty Netto
                'H' => 18,  // Nilai Netto
            ];
    }

    public function title(): string
    {
        return $this->selectedType === 'detail'
            ? 'Detail Pabrik Obat'
            : 'Rekap Pabrik Obat';
    }
}

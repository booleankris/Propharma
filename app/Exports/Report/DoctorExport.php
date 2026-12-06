<?php

namespace App\Exports\Report;

use App\Models\Doctors;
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

class DoctorExport implements FromArray, WithStyles, WithColumnWidths, WithTitle
{
    protected $pharmacyId;
    protected $startDate;
    protected $endDate;
    protected $shift;
    protected $shiftType;
    protected $selectedType;
    protected $doctorId;

    public function __construct($pharmacyId, $startDate, $endDate, $shift = null, $shiftType = 'semua', $selectedType = 'rekap', $doctorId = null)
    {
        $this->pharmacyId   = $pharmacyId;
        $this->startDate    = Carbon::parse($startDate)->startOfDay();
        $this->endDate      = Carbon::parse($endDate)->endOfDay();
        $this->shift        = $shift;
        $this->shiftType    = $shiftType;
        $this->selectedType = $selectedType ?: 'rekap';
        $this->doctorId     = $doctorId;
    }

    public function array(): array
    {
        $pharmacy = Pharmacies::find($this->pharmacyId);
        $doctorName = null;
        if (!empty($this->doctorId)) {
            $doctorObj  = Doctors::find($this->doctorId);
            $doctorName = $doctorObj?->name;
        }

        $titleSuffix = $doctorName ? " - {$doctorName}" : '';
        $typeTitle   = $this->selectedType === 'detail'
            ? "Detail Penjualan Dokter{$titleSuffix}"
            : "Rekap Penjualan Dokter{$titleSuffix}";

        $header = [
            [$pharmacy->name ?? 'APOTEK'],
            [$pharmacy->address ?? ''],
            [''],
            ['Laporan Penjualan (' . $typeTitle . ')'],
            ['Periode : ' . $this->startDate->format('d/m/Y') . ' s/d ' . $this->endDate->format('d/m/Y')],
            [''],
        ];

        $query = MedicineTransactions::with([
            'transactions' => fn($q) => $q->where('status', 1)->with('medicine'),
            'doctors',
            'shift_logs',
        ])
            ->where('pharmacy_id', $this->pharmacyId)
            ->where(function ($q) {
                $q->whereIn('transaction_type', ['RESEP TUNAI', 'KREDIT', 'RESEP KREDIT', 'RETUR JUAL', 'RETUR KREDIT'])
                    ->orWhere('transaction_code', 'RT')
                    ->orWhere(function ($jasa) {
                        $jasa->where('transaction_type', 'JASA')
                            ->whereRaw("UPPER(TRIM(COALESCE(service_invoice_type, ''))) IN ('RESEP TUNAI', 'UM', 'KREDIT', 'UK', 'RESEP KREDIT')");
                    });
            });

        LiphTransactionScope::applySalesStatus($query);
        LiphTransactionScope::applyPeriod(
            $query,
            $this->startDate,
            $this->endDate,
            $this->shiftType,
            $this->shift
        );

        if (!empty($this->doctorId)) {
            $query->where(function ($docFilter) {
                $docFilter->where('doctor_id', $this->doctorId)
                    ->orWhereIn('transaction_type', ['RETUR JUAL', 'RETUR KREDIT'])
                    ->orWhere('transaction_code', 'RT');
            });
        }

        $transactions = $query->get();
        $returns      = $this->resolvePrescriptionReturns($transactions);

        $body = $this->selectedType === 'detail'
            ? $this->buildDetail($transactions, $returns)
            : $this->buildRecap($transactions, $returns);

        return array_merge($header, $body);
    }

    /**
     * Resolve sales returns belonging to prescription transactions (including cross-day
     * returns), filtering by doctorId when a specific doctor is selected.
     */
    private function resolvePrescriptionReturns($transactions): array
    {
        $resolved = SalesReturnResolver::resolveReturns(
            $transactions,
            $this->pharmacyId,
            [
                'doctors',
                'transactions' => fn ($q) => $q->where('status', 1),
            ]
        );

        return array_values(array_filter($resolved, function (array $ret) {
            $origin = $ret['origin'];
            if (!$origin) {
                return !empty($ret['header']->doctor_id)
                    && (empty($this->doctorId) || (string) $ret['header']->doctor_id === (string) $this->doctorId);
            }

            $effectiveType = LiphTransactionScope::resolveEffectiveTransactionType($origin);
            if (!in_array($effectiveType, ['RESEP TUNAI', 'KREDIT', 'RESEP KREDIT'], true)) {
                return false;
            }

            if (LiphTransactionScope::isServiceTransactionWithoutItems($origin)) {
                return false;
            }

            if (!empty($this->doctorId)) {
                $docId = $origin->doctor_id ?? $ret['header']->doctor_id;
                return (string) $docId === (string) $this->doctorId;
            }

            return true;
        }));
    }

    // REKAP — 5 Kolom: No, Nama Dokter, Nilai Resep, Lembar, Jumlah R/
    private function buildRecap($transactions, array $returns = []): array
    {
        $grouped     = [];
        $potonganTrx = 0;

        $inPeriodReturnsByOrigin = [];
        $crossPeriodReturns      = [];

        foreach ($returns as $ret) {
            if (!empty($ret['origin_in_period']) && !empty($ret['origin']?->id)) {
                $inPeriodReturnsByOrigin[$ret['origin']->id][] = $ret;
            } else {
                $crossPeriodReturns[] = $ret;
            }
        }

        foreach ($transactions as $trx) {
            if (SalesReturnResolver::isReturnTransaction($trx)) {
                continue;
            }

            $docName = trim($trx->doctors?->name ?? 'TANPA DOKTER');
            if ($docName === '') $docName = 'TANPA DOKTER';
            $groupKey = strtoupper($docName);

            // The report follows transaction_type (resep tunai/kredit), not
            // cart_type: every item in a resep transaction belongs to the
            // doctor, including items invoiced as HV/UPDS.
            $resepItems = collect($trx->transactions ?? []);
            if ($resepItems->isEmpty()) continue;

            if (!isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'doctor_name' => $docName,
                    'sort_doctor' => $docName,
                    'nilai_resep' => 0,
                    'lembar'      => 0,
                    'jumlah_r'    => 0,
                    'is_retur'    => false,
                ];
            }

            $grossNilai = (int) $resepItems->sum(function ($i) {
                $qty   = (float) ($i->quantity ?? 0);
                $price = (int) round((float) ($i->item_price ?? 0));
                $disc  = (int) round((float) ($i->discount ?? 0));
                return (int) round((float) ($i->final_price ?? $i->total_price ?? ($price * $qty - $disc)));
            });

            $inPeriodRet = $inPeriodReturnsByOrigin[$trx->id] ?? [];
            if (!empty($inPeriodRet)) {
                $returSum   = (int) array_sum(array_column($inPeriodRet, 'total'));
                $netNilai   = $grossNilai - $returSum;
                $trxReturs  = collect(array_map(
                    fn (array $ret) => $ret['retur'] ?? (object) [
                        'medicine_id' => null,
                        'qty_retur'   => 0,
                        'total_retur' => $ret['total'],
                        'status'      => 1,
                    ],
                    $inPeriodRet
                ));
                $evaluated  = RecipeExport::evaluateRecipeItemsAfterReturns($resepItems, $trxReturs);
                $remCount   = $evaluated['active_items']->count();
                $trxLembar  = ($evaluated['active_items']->isEmpty() || $netNilai <= 0) ? 0 : 1;
                $trxJumlahR = $trxLembar > 0 ? $remCount : 0;
            } else {
                $netNilai   = $grossNilai;
                $trxLembar  = 1;
                $trxJumlahR = $resepItems->count();
            }

            $grouped[$groupKey]['nilai_resep'] += $netNilai;
            $grouped[$groupKey]['lembar']      += $trxLembar;
            $grouped[$groupKey]['jumlah_r']    += $trxJumlahR;

            $trxDisc = is_numeric($trx->discount) ? (int) round((float) $trx->discount) : 0;
            if ($trxDisc > 0) {
                $potonganTrx += $trxDisc;
            }
        }

        // Remove doctor rows whose in-period sales were completely cancelled by returns.
        $grouped = array_filter($grouped, function (array $row) {
            return (int) $row['nilai_resep'] !== 0
                || (int) $row['lembar'] !== 0
                || (int) $row['jumlah_r'] !== 0;
        });

        // Cross-period returns (e.g., origin sale outside selected period) stay separated.
        $grandReturR = 0;
        foreach ($crossPeriodReturns as $ret) {
            $docName = trim($ret['origin']?->doctors?->name ?? $ret['header']->doctors?->name ?? 'TANPA DOKTER');
            if ($docName === '') {
                $docName = 'TANPA DOKTER';
            }
            $retKey = strtoupper($docName) . '###RETUR';

            if (!isset($grouped[$retKey])) {
                $grouped[$retKey] = [
                    'doctor_name' => $docName . ' (RETUR)',
                    'sort_doctor' => $docName,
                    'nilai_resep' => 0,
                    'lembar'      => 0,
                    'jumlah_r'    => 0,
                    'is_retur'    => true,
                ];
            }

            $grouped[$retKey]['nilai_resep'] -= (int) ($ret['total'] ?? 0);
            $grouped[$retKey]['jumlah_r']    -= 1;
            $grandReturR += 1;
        }

        // Sort alphabetically by Doctor Name (A-Z), placing sales row before return row
        uasort($grouped, function ($a, $b) {
            $cmp = strcasecmp($a['sort_doctor'], $b['sort_doctor']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return ($a['is_retur'] ? 1 : 0) <=> ($b['is_retur'] ? 1 : 0);
        });

        $rows   = [];
        $rows[] = ['No.', 'Nama Dokter', 'Nilai Resep', 'Lembar', 'Jumlah R/'];

        $no           = 1;
        $grandNilai   = 0;
        $grandLembar  = 0;
        $grandJumlahR = 0;

        foreach ($grouped as $doc) {
            $rows[] = [
                $no++,
                $doc['doctor_name'],
                (int) $doc['nilai_resep'],
                $doc['lembar'],
                $doc['jumlah_r'],
            ];

            if (!$doc['is_retur']) {
                $grandNilai   += (int) $doc['nilai_resep'];
                $grandLembar  += $doc['lembar'];
                $grandJumlahR += $doc['jumlah_r'];
            }
        }

        $totalCrossPeriodRetur = (int) array_sum(array_column($crossPeriodReturns, 'total'));
        $totalLabel = $totalCrossPeriodRetur > 0 ? 'TOTAL PENJUALAN' : 'TOTAL';

        $rows[] = ['', $totalLabel, (int) $grandNilai, $grandLembar, $grandJumlahR];

        if ($totalCrossPeriodRetur > 0) {
            $rows[] = [
                '',
                'TOTAL RETUR PENJUALAN',
                -$totalCrossPeriodRetur,
                0,
                -$grandReturR,
            ];
        }

        if ($potonganTrx > 0) {
            $rows[] = [
                '',
                'POTONGAN TRANSAKSI (DISKON NOTA)',
                -(int) $potonganTrx,
                '',
                '',
            ];
        }

        if ($totalCrossPeriodRetur > 0 || $potonganTrx > 0) {
            $rows[] = [
                '',
                'TOTAL NETTO AKHIR',
                (int) ($grandNilai - $totalCrossPeriodRetur - $potonganTrx),
                $grandLembar,
                $grandJumlahR - $grandReturR,
            ];
        }

        return $rows;
    }

    // DETAIL — 5 Kolom: No, Nama Dokter, Nama Obat, Qty, Jumlah
    private function buildDetail($transactions, array $returns = []): array
    {
        $grouped     = [];
        $potonganTrx = 0;

        foreach ($transactions as $trx) {
            if (SalesReturnResolver::isReturnTransaction($trx)) {
                continue;
            }

            $docName = trim($trx->doctors?->name ?? 'TANPA DOKTER');
            if ($docName === '') $docName = 'TANPA DOKTER';
            $groupDoc = strtoupper($docName);

            // All items of a resep transaction count, regardless of cart_type.
            $resepItems = collect($trx->transactions ?? []);
            if ($resepItems->isEmpty()) continue;

            foreach ($resepItems as $item) {
                $med     = $item->medicine;
                $medId   = $med?->id ?? $item->medicine_id ?? ('item_' . $item->id);
                $medName = $med?->name ?? ($item->medicine_name ?? '-');
                $key     = "{$groupDoc}_{$medId}";

                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'doctor'      => $docName,
                        'sort_doctor' => $docName,
                        'medicine'    => $medName,
                        'qty'         => 0,
                        'total'       => 0,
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

            $trxDisc = is_numeric($trx->discount) ? (int) round((float) $trx->discount) : 0;
            if ($trxDisc > 0) {
                $potonganTrx += $trxDisc;
            }
        }

        $crossPeriodReturns = [];
        foreach ($returns as $ret) {
            $docName = trim($ret['origin']?->doctors?->name ?? $ret['header']->doctors?->name ?? 'TANPA DOKTER');
            if ($docName === '') {
                $docName = 'TANPA DOKTER';
            }
            $groupDoc = strtoupper($docName);
            $medId    = $ret['medicine']?->id ?? $ret['raw_medicine_id'] ?? null;
            $salesKey = $medId ? "{$groupDoc}_{$medId}" : null;

            if (!empty($ret['origin_in_period']) && $salesKey && isset($grouped[$salesKey])) {
                $grouped[$salesKey]['qty']   -= (float) ($ret['qty'] ?? 0);
                $grouped[$salesKey]['total'] -= (int) ($ret['total'] ?? 0);
                continue;
            }

            $crossPeriodReturns[] = $ret;
            $retKey = "{$groupDoc}_RETUR_{$ret['detail_key']}";

            if (!isset($grouped[$retKey])) {
                $grouped[$retKey] = [
                    'doctor'      => $docName . ' (RETUR)',
                    'sort_doctor' => $docName,
                    'medicine'    => $ret['name'],
                    'qty'         => 0,
                    'total'       => 0,
                    'is_retur'    => true,
                ];
            }

            $grouped[$retKey]['qty']   -= (float) ($ret['qty'] ?? 0);
            $grouped[$retKey]['total'] -= (int) ($ret['total'] ?? 0);
        }

        // Remove items completely cancelled within the same period
        $grouped = array_filter($grouped, function (array $row) {
            return (float) $row['qty'] != 0.0 || (int) $row['total'] !== 0;
        });

        // Sort by Doctor Name (A-Z), then Medicine Name (A-Z), placing sales before return
        uasort($grouped, function ($a, $b) {
            $cmpDoc = strcasecmp($a['sort_doctor'], $b['sort_doctor']);
            if ($cmpDoc !== 0) {
                return $cmpDoc;
            }
            $cmpMed = strcasecmp($a['medicine'], $b['medicine']);
            if ($cmpMed !== 0) {
                return $cmpMed;
            }
            return ($a['is_retur'] ? 1 : 0) <=> ($b['is_retur'] ? 1 : 0);
        });

        $rows   = [];
        $rows[] = ['No.', 'Nama Dokter', 'Nama Obat', 'Qty', 'Jumlah'];

        $no         = 1;
        $grandQty   = 0;
        $grandTotal = 0;

        foreach ($grouped as $item) {
            $rows[] = [
                $no++,
                $item['doctor'],
                $item['medicine'],
                $item['qty'],
                (int) $item['total'],
            ];

            if (!$item['is_retur']) {
                $grandQty   += $item['qty'];
                $grandTotal += (int) $item['total'];
            }
        }

        $totalReturQty = (float) array_sum(array_column($crossPeriodReturns, 'qty'));
        $totalRetur    = (int) array_sum(array_column($crossPeriodReturns, 'total'));
        $totalLabel    = $totalRetur > 0 ? 'TOTAL PENJUALAN' : 'TOTAL';

        $rows[] = ['', $totalLabel, '', $grandQty, (int) $grandTotal];

        if ($totalRetur > 0) {
            $rows[] = [
                '',
                'TOTAL RETUR PENJUALAN',
                '',
                $totalReturQty ? -$totalReturQty : 0,
                -$totalRetur,
            ];
        }

        if ($potonganTrx > 0) {
            $rows[] = [
                '',
                'POTONGAN TRANSAKSI (DISKON NOTA)',
                '',
                '',
                -(int) $potonganTrx,
            ];
        }

        if ($totalRetur > 0 || $potonganTrx > 0) {
            $rows[] = [
                '',
                'TOTAL NETTO AKHIR',
                '',
                $grandQty - $totalReturQty,
                (int) ($grandTotal - $totalRetur - $potonganTrx),
            ];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet)
    {
        $lastCol      = $sheet->getHighestColumn();
        $lastRow      = $sheet->getHighestRow();
        $dataStartRow = 7;

        // Merge header info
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

        // Highlight per-doctor / per-medicine return rows inside the table
        for ($r = $dataStartRow + 1; $r <= $lastRow; $r++) {
            $cellB = trim((string) $sheet->getCell("B{$r}")->getValue());
            if (str_ends_with($cellB, '(RETUR)')) {
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->getColor()->setRGB('B91C1C');
            }
        }

        // Bold summary rows at bottom
        for ($r = $lastRow; $r >= $dataStartRow; $r--) {
            $cellB = trim((string) $sheet->getCell("B{$r}")->getValue());
            if ($cellB === 'TOTAL' || str_starts_with($cellB, 'TOTAL') || str_starts_with($cellB, 'POTONGAN')) {
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
                if (str_starts_with($cellB, 'POTONGAN') || str_contains($cellB, 'RETUR')) {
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

        if ($this->selectedType === 'rekap') {
            // Align Nilai Resep, Lembar, Jumlah R/ right
            $sheet->getStyle("C{$dataStartRow}:E{$lastRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $sheet->getStyle("C" . ($dataStartRow + 1) . ":E{$lastRow}")
                ->getNumberFormat()
                ->setFormatCode('#,##0');
        } else {
            // Align Qty & Jumlah right
            $sheet->getStyle("D{$dataStartRow}:E{$lastRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            $sheet->getStyle("D" . ($dataStartRow + 1) . ":E{$lastRow}")
                ->getNumberFormat()
                ->setFormatCode('#,##0');
        }
    }

    public function columnWidths(): array
    {
        return $this->selectedType === 'rekap'
            ? [
                'A' => 6,   // No.
                'B' => 38,  // Nama Dokter
                'C' => 20,  // Nilai Resep
                'D' => 12,  // Lembar
                'E' => 14,  // Jumlah R/
            ]
            : [
                'A' => 6,   // No.
                'B' => 32,  // Nama Dokter
                'C' => 38,  // Nama Obat
                'D' => 12,  // Qty
                'E' => 18,  // Jumlah
            ];
    }

    public function title(): string
    {
        return $this->selectedType === 'detail'
            ? 'Detail Dokter'
            : 'Rekap Dokter';
    }
}

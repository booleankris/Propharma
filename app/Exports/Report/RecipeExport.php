<?php

namespace App\Exports\Report;

use App\Models\MedicineTransactions;
use App\Models\Pharmacies;
use App\Models\Shifts;
use App\Models\Retur;
use App\Support\LiphTransactionScope;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RecipeExport implements WithMultipleSheets, FromArray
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

    public function sheets(): array
    {
        return [
            new RecipeDetailSheet(
                $this->pharmacyId,
                $this->startDate,
                $this->endDate,
                $this->shift,
                $this->shiftType
            ),
            new RecipeMonthlySummarySheet(
                $this->pharmacyId,
                $this->startDate
            ),
        ];
    }

    public function array(): array
    {
        return (new RecipeDetailSheet(
            $this->pharmacyId,
            $this->startDate,
            $this->endDate,
            $this->shift,
            $this->shiftType
        ))->array();
    }

    public function title(): string
    {
        return 'Laporan Resep';
    }
}

/**
 * Sheet 1: Daftar Transaksi Resep Harian
 */
class RecipeDetailSheet implements FromArray, WithStyles, WithColumnWidths, WithTitle
{
    protected $pharmacyId;
    protected $startDate;
    protected $endDate;
    protected $shift;
    protected $shiftType;

    public function __construct($pharmacyId, $startDate, $endDate, $shift, $shiftType)
    {
        $this->pharmacyId = $pharmacyId;
        $this->startDate  = $startDate;
        $this->endDate    = $endDate;
        $this->shift      = $shift;
        $this->shiftType  = $shiftType;
    }

    public function title(): string
    {
        return 'DAFTAR RESEP';
    }

    public function array(): array
    {
        $pharmacy   = Pharmacies::find($this->pharmacyId);
        $shift      = $this->shift ? Shifts::find($this->shift) : null;
        $shiftLabel = $shift ? 'Shift ' . ucfirst(strtolower($shift->name)) : 'Semua Shift';

        $header = [
            [$pharmacy->name ?? 'APOTEK'],
            [$pharmacy->address ?? ''],
            [''],
            ['Laporan Daftar Resep (' . $shiftLabel . ')'],
            ['Tanggal : ' . $this->startDate->format('d/m/Y') . ' s/d ' . $this->endDate->format('d/m/Y')],
            [''],
        ];

        $body = $this->buildBody();

        return array_merge($header, $body);
    }

    public function buildBody(): array
    {
        $query = MedicineTransactions::with([
            'transactions' => fn ($q) => $q->where('status', 1),
            'returs' => fn ($q) => $q->where('status', 1),
            'doctors',
            'patients',
            'shift_logs.shift',
        ])
            ->where('pharmacy_id', $this->pharmacyId)
            ->where(function ($q) {
                $q->whereIn('transaction_type', ['RESEP TUNAI', 'KREDIT', 'RESEP KREDIT'])
                    ->orWhere(function ($jasa) {
                        $jasa->where('transaction_type', 'JASA')
                            ->whereRaw("UPPER(TRIM(COALESCE(service_invoice_type, ''))) IN ('RESEP TUNAI', 'UM')");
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

        $transactions = $query->get();

        return $this->buildRows($transactions);
    }

    public function buildRows($transactions): array
    {
        $rows   = [];
        $rows[] = ['No.', 'Tanggal', 'No. Resep', 'Layanan', 'Dokter', 'Pasien', 'Netto', 'Shift'];

        $no          = 1;
        $grandTotal  = 0;
        $potonganTrx = 0;

        foreach ($transactions as $trx) {
            $isKredit = in_array($trx->transaction_type, ['KREDIT', 'RESEP KREDIT'], true);

            if ($isKredit) {
                // Selaras dengan LIPH: semua item di transaksi kredit dihitung masuk Resep Kredit
                $resepItems = $trx->transactions;
                $layanan = 'UK';
            } else {
                // Resep Tunai: selaras dengan LIPH, ambil item yang bertipe resep tunai (bukan HV dan bukan UP)
                $resepItems = $trx->transactions->filter(function ($item) {
                    $ct = strtoupper(trim((string) ($item->cart_type ?? '')));
                    return !in_array($ct, ['HV', 'UP', 'UPDS', 'OBAT BEBAS'], true);
                });
                $layanan = 'UM';
            }

            // Harga jasa tidak masuk LIPH / Daftar Resep; hanya item obatnya saja (jika ada).
            if ($resepItems->isEmpty()) continue;

            // Hitung netto item setelah memperhitungkan retur (selaras dengan Sheet 2 Rekap Lembar Resep)
            $trxReturs = $trx->returs ?? collect();
            $retursByMedicineQty = [];
            $retursByMedicineAmount = [];
            foreach ($trxReturs as $r) {
                $medId = $r->medicine_id;
                if ($medId) {
                    $retursByMedicineQty[$medId] = ($retursByMedicineQty[$medId] ?? 0) + (float) ($r->qty_retur ?: 0);
                    $retursByMedicineAmount[$medId] = ($retursByMedicineAmount[$medId] ?? 0) + (int) round((float) ($r->total_retur ?? 0));
                }
            }

            $totalReturTrx = (int) round((float) $trxReturs->sum('total_retur'));

            $activeResepNetto = 0;
            $hasActiveResepItem = false;

            foreach ($resepItems as $item) {
                $medId     = $item->medicine_id;
                $origQty   = (float) ($item->quantity ?? 0);
                $qty       = $origQty;
                $price     = (int) round((float) ($item->item_price ?? 0));
                $disc      = (int) round((float) ($item->discount ?? 0));
                $itemPrice = (int) round((float) ($item->final_price ?? $item->total_price ?? ($price * $qty - $disc)));

                if ($qty <= 0 && $itemPrice <= 0) {
                    continue;
                }

                // Potong retur per medicine:
                // Prioritaskan pengurangan nominal rupiah (total_retur) yang presisi
                if ($medId && isset($retursByMedicineAmount[$medId]) && $retursByMedicineAmount[$medId] > 0) {
                    if ($retursByMedicineAmount[$medId] >= $itemPrice) {
                        $retursByMedicineAmount[$medId] -= $itemPrice;
                        continue; // Seluruh nilai item ini telah diretur
                    }
                    $itemPrice -= $retursByMedicineAmount[$medId];
                    $retursByMedicineAmount[$medId] = 0;
                } elseif ($medId && isset($retursByMedicineQty[$medId]) && $retursByMedicineQty[$medId] > 0) {
                    // Fallback jika hanya tercatat kuantitas retur
                    if ($retursByMedicineQty[$medId] >= $qty) {
                        $retursByMedicineQty[$medId] -= $qty;
                        continue; // Seluruh kuantitas item ini telah diretur
                    }
                    $qty -= $retursByMedicineQty[$medId];
                    $retursByMedicineQty[$medId] = 0;
                    $itemPrice = max(0, (int) round(($itemPrice / max(1, $origQty)) * $qty));
                }

                if ($itemPrice > 0) {
                    $activeResepNetto += $itemPrice;
                    $hasActiveResepItem = true;
                }
            }

            // Jika seluruh lembar resep telah diretur (tidak ada item aktif tersisa atau netto 0)
            if (!$hasActiveResepItem || $activeResepNetto <= 0) {
                continue;
            }

            // Jika ada retur transaksi yang belum teralokasi per medicine, potong dari netto
            if ($totalReturTrx > 0 && empty($retursByMedicineQty) && empty($retursByMedicineAmount)) {
                $activeResepNetto = max(0, $activeResepNetto - $totalReturTrx);
                if ($activeResepNetto <= 0) {
                    continue;
                }
            }

            $netto = $activeResepNetto;

            $shiftName = $trx->shift_logs?->shift?->name ?? '-';
            $tgl       = Carbon::parse($trx->created_at ?? $trx->updated_at ?? $trx->shift_logs?->clock_in)->format('d/m/Y');

            $rows[] = [
                $no++,
                $tgl,
                $trx->transaction_code ?? '-',
                $layanan,
                $trx->doctors?->name  ?? '-',
                $trx->patients?->name ?? '-',
                (int) $netto,
                $shiftName,
            ];

            $grandTotal += (int) $netto;
            $trxDisc = is_numeric($trx->discount) ? (int) round((float) $trx->discount) : 0;
            if ($trxDisc > 0) {
                $potonganTrx += $trxDisc;
            }
        }

        $rows[] = ['', '', '', '', '', 'TOTAL', (int) $grandTotal, ''];

        if ($potonganTrx > 0) {
            $rows[] = [
                '', '', '', '', '',
                'POTONGAN TRANSAKSI (DISKON NOTA)',
                -(int) $potonganTrx,
                '',
            ];

            $rows[] = [
                '', '', '', '', '',
                'TOTAL NETTO AKHIR',
                (int) ($grandTotal - $potonganTrx),
                '',
            ];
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
        $sheet->getStyle('A4')->getFont()->setBold(true);

        // Column header row bold
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$dataStartRow}")
            ->getFont()->setBold(true);

        // Bold summary rows at bottom
        for ($r = $lastRow; $r >= $dataStartRow; $r--) {
            $cellF = trim((string) $sheet->getCell("F{$r}")->getValue());
            if ($cellF === 'TOTAL' || str_starts_with($cellF, 'TOTAL') || str_starts_with($cellF, 'POTONGAN')) {
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
                if (str_starts_with($cellF, 'POTONGAN')) {
                    $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->getColor()->setRGB('B91C1C');
                }
            } else {
                break;
            }
        }

        // Borders on entire data area
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$lastRow}")
            ->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        // Row height
        for ($i = $dataStartRow; $i <= $lastRow; $i++) {
            $sheet->getRowDimension($i)->setRowHeight(22);
        }

        // Left-align all data rows
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$lastRow}")
            ->getAlignment()
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setHorizontal(Alignment::HORIZONTAL_LEFT);

        // Number format on Netto (col G)
        $sheet->getStyle("G{$dataStartRow}:G{$lastRow}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $sheet->getStyle("G" . ($dataStartRow + 1) . ":G{$lastRow}")
            ->getNumberFormat()
            ->setFormatCode('#,##0');
    }

    public function columnWidths(): array
    {
        return [
            'A' => 5,
            'B' => 15,
            'C' => 15,
            'D' => 10,
            'E' => 30,
            'F' => 30,
            'G' => 20,
            'H' => 15,
        ];
    }
}

/**
 * Sheet 2: Rekapitulasi Lembar Resep per Golongan per Bulan di Tahun Berjalan
 */
class RecipeMonthlySummarySheet implements FromArray, WithStyles, WithColumnWidths, WithTitle
{
    protected $pharmacyId;
    protected $year;

    public function __construct($pharmacyId, $startDate)
    {
        $this->pharmacyId = $pharmacyId;
        $this->year       = $startDate ? Carbon::parse($startDate)->year : (int) date('Y');
    }

    public function title(): string
    {
        return 'REKAP LEMBAR RESEP';
    }

    /**
     * Klasifikasi golongan satu obat:
     * 1. NARKOTIK
     * 2. PSIKOTROPIKA
     * 3. PREKURSOR
     * 4. OOT
     * 5. UMUM
     */
    public static function classifyMedicine($medicine): string
    {
        if (!$medicine) {
            return 'UMUM';
        }

        $type           = strtoupper(trim((string) ($medicine->type ?? '')));
        $catName        = strtoupper(trim((string) ($medicine->category->name ?? '')));
        $isPsychotropic = (int) ($medicine->psychotropic ?? 0) === 1;
        $isPrecursor    = (int) ($medicine->precursor ?? 0) === 1;

        // 1. NARKOTIK
        if (str_contains($type, 'NARKOTIK') || str_contains($catName, 'NARKOTIK')) {
            return 'NARKOTIK';
        }

        // 2. PSIKOTROPIKA
        if ($isPsychotropic || str_contains($type, 'PSIKOTROPIKA') || str_contains($catName, 'PSIKOTROPIKA')) {
            return 'PSIKOTROPIKA';
        }

        // 3. PREKURSOR
        if ($isPrecursor || str_contains($type, 'PREKURSOR') || str_contains($catName, 'PREKURSOR')) {
            return 'PREKURSOR';
        }

        // 4. OOT (Obat-Obat Tertentu)
        if (
            str_contains($type, 'OOT') ||
            str_contains($type, 'OBAT TERTENTU') ||
            str_contains($type, 'OBAT-OBAT TERTENTU') ||
            str_contains($catName, 'OOT') ||
            str_contains($catName, 'OBAT TERTENTU') ||
            str_contains($catName, 'OBAT-OBAT TERTENTU')
        ) {
            return 'OOT';
        }

        // 5. UMUM
        return 'UMUM';
    }

    /**
     * Klasifikasi 1 lembar resep berdasarkan prioritas golongan tertinggi
     */
    public static function classifyPrescription($trx, $activeItems = null): string
    {
        $hasNarkotik  = false;
        $hasPsiko     = false;
        $hasPrekursor = false;
        $hasOot       = false;

        $items = $activeItems !== null ? $activeItems : ($trx->transactions ?? []);

        foreach ($items as $cartItem) {
            $med = $cartItem->medicine;
            if (!$med) {
                continue;
            }

            $cls = self::classifyMedicine($med);
            if ($cls === 'NARKOTIK') {
                $hasNarkotik = true;
                break; // Prioritas tertinggi
            } elseif ($cls === 'PSIKOTROPIKA') {
                $hasPsiko = true;
            } elseif ($cls === 'PREKURSOR') {
                $hasPrekursor = true;
            } elseif ($cls === 'OOT') {
                $hasOot = true;
            }
        }

        if ($hasNarkotik) {
            return 'NARKOTIK';
        }
        if ($hasPsiko) {
            return 'PSIKOTROPIKA';
        }
        if ($hasPrekursor) {
            return 'PREKURSOR';
        }
        if ($hasOot) {
            return 'OOT';
        }
        return 'UMUM';
    }

    public function array(): array
    {
        $pharmacy = Pharmacies::find($this->pharmacyId);

        $header = [
            [$pharmacy->name ?? 'APOTEK'],
            [$pharmacy->address ?? ''],
            [''],
            ['REKAPITULASI LEMBAR RESEP PER GOLONGAN OBAT'],
            ['Tahun : ' . $this->year],
            [''],
        ];

        $yearStart = Carbon::create($this->year, 1, 1, 0, 0, 0)->startOfDay();
        $yearEnd   = Carbon::create($this->year, 12, 31, 23, 59, 59)->endOfDay();

        $query = MedicineTransactions::with([
            'transactions' => fn ($q) => $q->where('status', 1),
            'transactions.medicine.category',
            'returs' => fn ($q) => $q->where('status', 1),
        ])
            ->where('pharmacy_id', $this->pharmacyId)
            ->where(function ($q) {
                $q->whereIn('transaction_type', ['RESEP TUNAI', 'KREDIT', 'RESEP KREDIT'])
                    ->orWhere(function ($jasa) {
                        $jasa->where('transaction_type', 'JASA')
                            ->whereRaw("UPPER(TRIM(COALESCE(service_invoice_type, ''))) IN ('RESEP TUNAI', 'UM')");
                    });
            });

        LiphTransactionScope::applySalesStatus($query);
        LiphTransactionScope::applyPeriod($query, $yearStart, $yearEnd);
        $transactions = $query->get();

        $categories = ['NARKOTIK', 'PSIKOTROPIKA', 'PREKURSOR', 'OOT', 'UMUM'];
        $matrix     = [];
        foreach ($categories as $cat) {
            $matrix[$cat] = array_fill(1, 12, 0);
        }

        foreach ($transactions as $trx) {
            $date  = Carbon::parse($trx->created_at ?? $trx->updated_at);
            $month = (int) $date->format('n');

            if ($month >= 1 && $month <= 12) {
                $isKredit = in_array($trx->transaction_type, ['KREDIT', 'RESEP KREDIT'], true);
                $rawItems = collect($trx->transactions);
                if (!$isKredit) {
                    $rawItems = $rawItems->filter(function ($item) {
                        $ct = strtoupper(trim((string) ($item->cart_type ?? '')));
                        return !in_array($ct, ['HV', 'UP', 'UPDS', 'OBAT BEBAS'], true);
                    });
                }

                if ($rawItems->isEmpty()) {
                    continue;
                }

                $trxReturs = $trx->returs ?? collect();
                $retursByMedicineQty = [];
                $retursByMedicineAmount = [];
                foreach ($trxReturs as $r) {
                    if ($r->medicine_id) {
                        $retursByMedicineQty[$r->medicine_id] = ($retursByMedicineQty[$r->medicine_id] ?? 0) + (float) ($r->qty_retur ?: 0);
                        $retursByMedicineAmount[$r->medicine_id] = ($retursByMedicineAmount[$r->medicine_id] ?? 0) + (int) round((float) ($r->total_retur ?? 0));
                    }
                }

                $activeItems = $rawItems->filter(function ($item) use (&$retursByMedicineQty, &$retursByMedicineAmount) {
                    $medId = $item->medicine_id;
                    $itemQty = (float) ($item->quantity ?? $item->qty ?? 1);
                    $price = (int) round((float) ($item->item_price ?? 0));
                    $disc = (int) round((float) ($item->discount ?? 0));
                    $itemPrice = (int) round((float) ($item->final_price ?? $item->total_price ?? ($price * $itemQty - $disc)));

                    // Prioritas cek nominal retur
                    if ($medId && isset($retursByMedicineAmount[$medId]) && $retursByMedicineAmount[$medId] > 0) {
                        if ($retursByMedicineAmount[$medId] >= $itemPrice) {
                            $retursByMedicineAmount[$medId] -= $itemPrice;
                            return false;
                        }
                        $retursByMedicineAmount[$medId] = 0;
                        return true;
                    }

                    // Fallback kuantitas retur
                    if ($medId && isset($retursByMedicineQty[$medId]) && $retursByMedicineQty[$medId] > 0) {
                        if ($retursByMedicineQty[$medId] >= $itemQty) {
                            $retursByMedicineQty[$medId] -= $itemQty;
                            return false;
                        }
                        $retursByMedicineQty[$medId] = 0;
                        return true;
                    }

                    return true;
                });

                if ($activeItems->isEmpty()) {
                    continue; // Seluruh lembar resep telah diretur
                }

                $cat = self::classifyPrescription($trx, $activeItems);
                $matrix[$cat][$month]++;
            }
        }

        $tableHeaders = ['No.', 'Golongan', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des', 'Total'];

        $body        = [$tableHeaders];
        $monthTotals = array_fill(1, 12, 0);
        $grandTotal  = 0;
        $no          = 1;

        foreach ($categories as $cat) {
            $row      = [$no++, $cat];
            $rowTotal = 0;

            for ($m = 1; $m <= 12; $m++) {
                $cnt = $matrix[$cat][$m];
                $row[] = $cnt;
                $rowTotal += $cnt;
                $monthTotals[$m] += $cnt;
            }

            $row[]      = $rowTotal;
            $grandTotal += $rowTotal;
            $body[]     = $row;
        }

        // Baris Total
        $totalRow = ['', 'TOTAL'];
        for ($m = 1; $m <= 12; $m++) {
            $totalRow[] = $monthTotals[$m];
        }
        $totalRow[] = $grandTotal;
        $body[]     = $totalRow;

        return array_merge($header, $body);
    }

    public function styles(Worksheet $sheet)
    {
        $lastCol      = 'O';
        $lastRow      = 13;
        $dataStartRow = 7;

        // Merge header rows
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->mergeCells("A4:{$lastCol}4");
        $sheet->mergeCells("A5:{$lastCol}5");

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A4')->getFont()->setBold(true);

        // Column header row bold & center
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$dataStartRow}")
            ->getFont()->setBold(true);
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$dataStartRow}")
            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Borders on entire data area
        $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$lastRow}")
            ->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        // Row height
        for ($i = $dataStartRow; $i <= $lastRow; $i++) {
            $sheet->getRowDimension($i)->setRowHeight(25);
        }

        // Center align No (Col A)
        $sheet->getStyle("A{$dataStartRow}:A{$lastRow}")
            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Left align Golongan (Col B)
        $sheet->getStyle("B8:B12")
            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        // Right align and format numbers (Col C to Col O)
        $sheet->getStyle("C8:{$lastCol}{$lastRow}")
            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("C8:{$lastCol}{$lastRow}")
            ->getNumberFormat()->setFormatCode('#,##0');

        // Total row bold
        $sheet->getStyle("A{$lastRow}:{$lastCol}{$lastRow}")
            ->getFont()->setBold(true);

        // Total column bold (Col O)
        $sheet->getStyle("O8:O{$lastRow}")
            ->getFont()->setBold(true);
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 18,
            'C' => 10,
            'D' => 10,
            'E' => 10,
            'F' => 10,
            'G' => 10,
            'H' => 10,
            'I' => 10,
            'J' => 10,
            'K' => 10,
            'L' => 10,
            'M' => 10,
            'N' => 10,
            'O' => 14,
        ];
    }
}

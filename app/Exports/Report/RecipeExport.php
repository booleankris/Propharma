<?php

namespace App\Exports\Report;

use App\Models\MedicineTransactions;
use App\Models\Pharmacies;
use App\Models\Shifts;
use App\Support\LiphTransactionScope;
use App\Support\SalesReturnResolver;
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

    /**
     * Build the base query including prescription sales and return headers.
     */
    public static function buildBaseQuery(
        int|string $pharmacyId,
        Carbon $startDate,
        Carbon $endDate,
        ?string $shiftType = 'semua',
        $shift = null,
        array $with = []
    ) {
        $query = MedicineTransactions::with($with)
            ->where('pharmacy_id', $pharmacyId)
            ->where(function ($q) {
                $q->whereIn('transaction_type', ['RESEP TUNAI', 'KREDIT', 'RESEP KREDIT', 'RETUR JUAL', 'RETUR KREDIT'])
                    ->orWhere('transaction_code', 'RT')
                    ->orWhere(function ($jasa) {
                        $jasa->where('transaction_type', 'JASA')
                            ->whereRaw("UPPER(TRIM(COALESCE(service_invoice_type, ''))) IN ('RESEP TUNAI', 'UM', 'KREDIT', 'UK', 'RESEP KREDIT')");
                    });
            });

        LiphTransactionScope::applySalesStatus($query);
        LiphTransactionScope::applyPeriod($query, $startDate, $endDate, $shiftType, $shift);

        return $query;
    }

    /**
     * Keep only resolved returns belonging to prescription sales / recipe items.
     *
     * @param  array<int, array<string, mixed>>  $resolved
     * @return array<int, array<string, mixed>>
     */
    public static function filterRecipeReturns(array $resolved): array
    {
        return array_values(array_filter($resolved, function (array $ret) {
            $origin = $ret['origin'];
            if (!$origin) {
                $rtType = strtoupper(trim((string) ($ret['header']->transaction_type ?? '')));
                return $rtType === 'RETUR KREDIT' || !empty($ret['header']->doctor_id);
            }

            $effectiveType = LiphTransactionScope::resolveEffectiveTransactionType($origin);
            if (!in_array($effectiveType, ['RESEP TUNAI', 'KREDIT', 'RESEP KREDIT'], true)) {
                return false;
            }

            if (LiphTransactionScope::isServiceTransactionWithoutItems($origin)) {
                return false;
            }

            if (in_array($effectiveType, ['KREDIT', 'RESEP KREDIT'], true)) {
                return true;
            }

            $originItems = collect($origin->transactions ?? []);
            $rawMedId = $ret['raw_medicine_id'] ?? null;
            if ($rawMedId !== null) {
                $matchingItems = $originItems->where('medicine_id', $rawMedId);
                if ($matchingItems->isNotEmpty()) {
                    return $matchingItems->contains(fn ($item) => !in_array(
                        strtoupper(trim((string) ($item->cart_type ?? ''))),
                        ['HV', 'UP', 'UPDS', 'OBAT BEBAS'],
                        true
                    ));
                }
            }

            return self::extractRecipeItems($origin)->isNotEmpty();
        }));
    }

    /**
     * Extract prescription cart items for a transaction (`UK` all items; `UM` excludes `HV`/`UP`).
     */
    public static function extractRecipeItems(object $trx): \Illuminate\Support\Collection
    {
        $effectiveType = LiphTransactionScope::resolveEffectiveTransactionType($trx);
        $isKredit = in_array($effectiveType, ['KREDIT', 'RESEP KREDIT'], true);
        $items = collect($trx->transactions ?? []);

        if ($isKredit) {
            return $items;
        }

        return $items->filter(function ($item) {
            $ct = strtoupper(trim((string) ($item->cart_type ?? '')));
            return !in_array($ct, ['HV', 'UP', 'UPDS', 'OBAT BEBAS'], true);
        });
    }

    /**
     * Deduct returns from a transaction's recipe items and return active items + remaining netto.
     *
     * @return array{active_items: \Illuminate\Support\Collection, netto: int}
     */
    public static function evaluateRecipeItemsAfterReturns(
        \Illuminate\Support\Collection $resepItems,
        \Illuminate\Support\Collection $trxReturs
    ): array {
        $retursByMedicineQty = [];
        $retursByMedicineAmount = [];

        foreach ($trxReturs as $r) {
            if (isset($r->status) && (int) $r->status !== 1) {
                continue;
            }
            $medId = $r->medicine_id ?? null;
            if ($medId) {
                $retursByMedicineQty[$medId] = ($retursByMedicineQty[$medId] ?? 0) + (float) ($r->qty_retur ?: 0);
                $retursByMedicineAmount[$medId] = ($retursByMedicineAmount[$medId] ?? 0) + (int) round((float) ($r->total_retur ?? 0));
            }
        }

        $totalReturTrx = (int) round((float) $trxReturs
            ->filter(fn ($r) => !isset($r->status) || (int) $r->status === 1)
            ->sum('total_retur'));

        $activeItems = collect();
        $activeResepNetto = 0;

        foreach ($resepItems as $item) {
            $medId = $item->medicine_id ?? null;
            $origQty = (float) ($item->quantity ?? $item->qty ?? 0);
            $qty = $origQty;
            $price = (int) round((float) ($item->item_price ?? 0));
            $disc = (int) round((float) ($item->discount ?? 0));
            $itemPrice = (int) round((float) ($item->final_price ?? $item->total_price ?? ($price * $qty - $disc)));

            if ($qty <= 0 && $itemPrice <= 0) {
                continue;
            }

            if ($medId && isset($retursByMedicineAmount[$medId]) && $retursByMedicineAmount[$medId] > 0) {
                if ($retursByMedicineAmount[$medId] >= $itemPrice) {
                    $retursByMedicineAmount[$medId] -= $itemPrice;
                    continue;
                }
                $itemPrice -= $retursByMedicineAmount[$medId];
                $retursByMedicineAmount[$medId] = 0;
            } elseif ($medId && isset($retursByMedicineQty[$medId]) && $retursByMedicineQty[$medId] > 0) {
                if ($retursByMedicineQty[$medId] >= $qty) {
                    $retursByMedicineQty[$medId] -= $qty;
                    continue;
                }
                $qty -= $retursByMedicineQty[$medId];
                $retursByMedicineQty[$medId] = 0;
                $itemPrice = max(0, (int) round(($itemPrice / max(1, $origQty)) * $qty));
            }

            if ($itemPrice > 0) {
                $activeItems->push($item);
                $activeResepNetto += $itemPrice;
            }
        }

        if ($activeItems->isNotEmpty() && $totalReturTrx > 0 && empty($retursByMedicineQty) && empty($retursByMedicineAmount)) {
            $activeResepNetto = max(0, $activeResepNetto - $totalReturTrx);
            if ($activeResepNetto <= 0) {
                $activeItems = collect();
            }
        }

        return [
            'active_items' => $activeItems,
            'netto'        => (int) $activeResepNetto,
        ];
    }

    /**
     * Map timestamp to operational month (1..12) respecting the 07:30 pharmacy day cutoff.
     */
    public static function resolveOperationalMonth($timestamp): int
    {
        return (int) Carbon::parse($timestamp)->copy()->subHours(7)->subMinutes(30)->format('n');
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
        $query = RecipeExport::buildBaseQuery(
            $this->pharmacyId,
            $this->startDate,
            $this->endDate,
            $this->shiftType,
            $this->shift,
            [
                'transactions' => fn ($q) => $q->where('status', 1),
                'doctors',
                'patients',
                'shift_logs.shift',
            ]
        );

        $transactions = $query->get();
        $resolved     = SalesReturnResolver::resolveReturns(
            $transactions,
            $this->pharmacyId,
            [
                'transactions' => fn ($q) => $q->where('status', 1),
                'doctors',
                'patients',
                'shift_logs.shift',
            ]
        );
        $returns = RecipeExport::filterRecipeReturns($resolved);

        return $this->buildRows($transactions, $returns);
    }

    public function buildRows($transactions, ?array $returns = null): array
    {
        $rows   = [];
        $rows[] = ['No.', 'Tanggal', 'No. Resep', 'Layanan', 'Dokter', 'Pasien', 'Netto', 'Shift'];

        $returnsByOrigin = [];
        $consumedHeaderIds = [];
        if ($returns !== null) {
            foreach ($returns as $ret) {
                if (!empty($ret['origin']?->id)) {
                    $returnsByOrigin[$ret['origin']->id][] = $ret;
                }
            }
        }

        $no          = 1;
        $grandTotal  = 0;
        $potonganTrx = 0;

        foreach ($transactions as $trx) {
            if (SalesReturnResolver::isReturnTransaction($trx)) {
                continue;
            }

            $effectiveType = LiphTransactionScope::resolveEffectiveTransactionType($trx);
            $isKredit      = in_array($effectiveType, ['KREDIT', 'RESEP KREDIT'], true);
            $layanan       = $isKredit ? 'UK' : 'UM';
            $resepItems    = RecipeExport::extractRecipeItems($trx);

            // Harga jasa tidak masuk LIPH / Daftar Resep; hanya item obatnya saja (jika ada).
            if ($resepItems->isEmpty()) {
                continue;
            }

            if ($returns !== null) {
                $originReturns = $returnsByOrigin[$trx->id] ?? [];
                foreach ($originReturns as $ret) {
                    $consumedHeaderIds[$ret['header']->id] = true;
                }
                $trxReturs = collect(array_map(
                    fn (array $ret) => $ret['retur'] ?? (object) [
                        'medicine_id' => null,
                        'qty_retur'   => 0,
                        'total_retur' => $ret['total'],
                        'status'      => 1,
                    ],
                    $originReturns
                ));
            } else {
                $trxReturs = collect($trx->returs ?? []);
            }

            $evaluated        = RecipeExport::evaluateRecipeItemsAfterReturns($resepItems, $trxReturs);
            $activeItems      = $evaluated['active_items'];
            $activeResepNetto = $evaluated['netto'];

            // Jika seluruh lembar resep telah diretur (tidak ada item aktif tersisa atau netto 0)
            if ($activeItems->isEmpty() || $activeResepNetto <= 0) {
                continue;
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

        // Cross-day / cross-shift returns whose origin sale happened outside this period
        if ($returns !== null) {
            foreach ($returns as $ret) {
                $headerId = $ret['header']->id ?? null;
                if ($headerId !== null && isset($consumedHeaderIds[$headerId])) {
                    continue;
                }

                $origin = $ret['origin'];
                $effectiveOriginType = $origin ? LiphTransactionScope::resolveEffectiveTransactionType($origin) : '';
                $isKreditRet = in_array($effectiveOriginType, ['KREDIT', 'RESEP KREDIT'], true)
                    || strtoupper(trim((string) ($ret['header']->transaction_type ?? ''))) === 'RETUR KREDIT';

                $netto     = -(int) $ret['total'];
                $shiftName = $ret['header']->shift_logs?->shift?->name
                    ?? ($origin?->shift_logs?->shift?->name ?? '-');
                $dokter    = $origin?->doctors?->name ?? ($ret['header']->doctors?->name ?? '-');
                $pasien    = $origin?->patients?->name ?? ($ret['header']->patients?->name ?? '-');

                $rows[] = [
                    $no++,
                    $ret['date']->format('d/m/Y'),
                    $ret['nomor'],
                    $isKreditRet ? 'RT-UK' : 'RT-UM',
                    $dokter,
                    $pasien,
                    $netto,
                    $shiftName,
                ];

                $grandTotal += $netto;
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

        // Highlight cross-period return rows in the table
        for ($r = $dataStartRow + 1; $r <= $lastRow; $r++) {
            $cellD = trim((string) $sheet->getCell("D{$r}")->getValue());
            if (str_starts_with($cellD, 'RT')) {
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->getColor()->setRGB('B91C1C');
            }
        }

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

        $query = RecipeExport::buildBaseQuery(
            $this->pharmacyId,
            $yearStart,
            $yearEnd,
            'semua',
            null,
            [
                'transactions' => fn ($q) => $q->where('status', 1),
                'transactions.medicine.category',
            ]
        );
        $transactions = $query->get();

        $resolved = SalesReturnResolver::resolveReturns(
            $transactions,
            $this->pharmacyId,
            [
                'transactions' => fn ($q) => $q->where('status', 1),
                'transactions.medicine.category',
            ]
        );
        $returns = RecipeExport::filterRecipeReturns($resolved);

        $returnsByOrigin = [];
        $consumedHeaderIds = [];
        foreach ($returns as $ret) {
            if (!empty($ret['origin']?->id)) {
                $returnsByOrigin[$ret['origin']->id][] = $ret;
            }
        }

        $categories = ['NARKOTIK', 'PSIKOTROPIKA', 'PREKURSOR', 'OOT', 'UMUM'];
        $matrix     = [];
        foreach ($categories as $cat) {
            $matrix[$cat] = array_fill(1, 12, 0);
        }

        foreach ($transactions as $trx) {
            if (SalesReturnResolver::isReturnTransaction($trx)) {
                continue;
            }

            $saleMonth = RecipeExport::resolveOperationalMonth($trx->created_at ?? $trx->updated_at);
            if ($saleMonth < 1 || $saleMonth > 12) {
                continue;
            }

            $rawItems = RecipeExport::extractRecipeItems($trx);
            if ($rawItems->isEmpty()) {
                continue;
            }

            // Deduct only same-month returns so historical closed months never mutate retroactively.
            $sameMonthReturs = collect();
            foreach ($returnsByOrigin[$trx->id] ?? [] as $ret) {
                $retMonth = RecipeExport::resolveOperationalMonth($ret['date']);
                if ($retMonth === $saleMonth) {
                    $consumedHeaderIds[$ret['header']->id] = true;
                    $sameMonthReturs->push($ret['retur'] ?? (object) [
                        'medicine_id' => null,
                        'qty_retur'   => 0,
                        'total_retur' => $ret['total'],
                        'status'      => 1,
                    ]);
                }
            }

            $evaluated   = RecipeExport::evaluateRecipeItemsAfterReturns($rawItems, $sameMonthReturs);
            $activeItems = $evaluated['active_items'];

            if ($activeItems->isEmpty()) {
                continue; // Seluruh lembar resep telah diretur pada bulan yang sama
            }

            $cat = self::classifyPrescription($trx, $activeItems);
            $matrix[$cat][$saleMonth]++;
        }

        // Cross-month returns: attribute cancellation (-1 sheet) to the return month on full return.
        $unconsumedByOrigin = [];
        foreach ($returns as $ret) {
            $headerId = $ret['header']->id ?? null;
            if ($headerId !== null && isset($consumedHeaderIds[$headerId])) {
                continue;
            }
            if (!$ret['origin']) {
                continue;
            }
            $unconsumedByOrigin[$ret['origin']->id][] = $ret;
        }

        foreach ($unconsumedByOrigin as $originId => $originReturns) {
            $origin = $originReturns[0]['origin'];
            $rawItems = RecipeExport::extractRecipeItems($origin);
            if ($rawItems->isEmpty()) {
                continue;
            }

            $allRetursForOrigin = $returnsByOrigin[$originId] ?? [];
            $originMonth = RecipeExport::resolveOperationalMonth($origin->created_at ?? $origin->updated_at);
            $originYear  = (int) Carbon::parse($origin->created_at ?? $origin->updated_at)
                ->copy()->subHours(7)->subMinutes(30)->format('Y');

            usort($originReturns, fn ($a, $b) => $a['date']->timestamp <=> $b['date']->timestamp);

            // Start from items still active after same-month returns (if origin was in this year).
            $runningReturs = collect();
            if ($originYear === (int) $this->year) {
                foreach ($allRetursForOrigin as $r) {
                    if (RecipeExport::resolveOperationalMonth($r['date']) === $originMonth) {
                        $runningReturs->push($r['retur'] ?? (object) ['medicine_id' => null, 'qty_retur' => 0, 'total_retur' => $r['total'], 'status' => 1]);
                    }
                }
            }

            $beforeEval = RecipeExport::evaluateRecipeItemsAfterReturns($rawItems, $runningReturs);
            foreach ($originReturns as $ret) {
                $retMonth = RecipeExport::resolveOperationalMonth($ret['date']);
                $runningReturs->push($ret['retur'] ?? (object) ['medicine_id' => null, 'qty_retur' => 0, 'total_retur' => $ret['total'], 'status' => 1]);
                $afterEval = RecipeExport::evaluateRecipeItemsAfterReturns($rawItems, $runningReturs);

                if ($beforeEval['active_items']->isNotEmpty() && $afterEval['active_items']->isEmpty() && $retMonth >= 1 && $retMonth <= 12) {
                    $cat = self::classifyPrescription($origin, $beforeEval['active_items']);
                    $matrix[$cat][$retMonth]--;
                }

                $beforeEval = $afterEval;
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

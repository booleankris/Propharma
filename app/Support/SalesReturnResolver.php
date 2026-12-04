<?php

namespace App\Support;

use App\Models\Medicines;
use App\Models\MedicineTransactions;
use App\Models\Retur;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resolves sales return headers (RETUR JUAL / RETUR KREDIT / RT) to their
 * itemized `retur` records, origin sale transactions, and medicine masters.
 */
class SalesReturnResolver
{
    /**
     * Determine whether a transaction header represents a sales return.
     */
    public static function isReturnTransaction(object $trx): bool
    {
        $type = strtoupper(trim((string) ($trx->transaction_type ?? '')));
        $code = strtoupper(trim((string) ($trx->transaction_code ?? '')));

        return in_array($type, ['RETUR JUAL', 'RETUR KREDIT'], true)
            || $code === 'RT'
            || str_starts_with($code, 'RT/')
            || str_starts_with($code, 'RT#');
    }

    /**
     * Match return headers against `retur` records by save timestamp and nominal,
     * preserving pharmacy isolation and loading optional origin relations for
     * cross-day return attribution (e.g. doctor, recipe, or service type).
     *
     * @param  iterable  $transactions
     * @param  int|string  $pharmacyId
     * @param  array<int|string, mixed>  $originRelations
     * @return array<int, array<string, mixed>>
     */
    public static function resolveReturns(
        iterable $transactions,
        int|string $pharmacyId,
        array $originRelations = []
    ): array {
        $collection = $transactions instanceof Collection ? $transactions : collect($transactions);
        $headers = $collection->filter(fn (object $trx) => self::isReturnTransaction($trx))->values();

        if ($headers->isEmpty()) {
            return [];
        }

        $times = $headers->map(fn (object $h) => Carbon::parse($h->created_at ?? $h->updated_at));
        $candidates = Retur::whereBetween('created_at', [
            $times->min()->copy()->subSeconds(10),
            $times->max()->copy()->addSeconds(10),
        ])->get();

        $medicines = Medicines::with(['category', 'factory'])
            ->whereIn('id', $candidates->pluck('medicine_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        $originQuery = MedicineTransactions::query();
        if (!empty($originRelations)) {
            $originQuery->with($originRelations);
        }
        $origins = $originQuery
            ->whereIn('id', $candidates->pluck('transaction_id')->filter()->unique())
            ->where('pharmacy_id', $pharmacyId)
            ->get()
            ->keyBy('id');

        $used = [];
        $returns = [];

        foreach ($headers as $rt) {
            $match = self::matchCandidate($rt, $candidates, $origins, $used);
            $date = Carbon::parse($rt->created_at ?? $rt->updated_at ?? $rt->shift_logs?->clock_in);

            if ($match) {
                $used[$match->id] = true;
                $medicine = $medicines[$match->medicine_id] ?? null;
                $origin = $origins[$match->transaction_id] ?? null;
                $originCode = $origin?->transaction_code ?? '-';
                $rawMedId = $medicine?->id ?? ($match->medicine_id ?: null);

                $returns[] = [
                    'matched'         => true,
                    'header'          => $rt,
                    'retur'           => $match,
                    'origin'          => $origin,
                    'medicine'        => $medicine,
                    'key'             => $medicine ? $medicine->id : 'retur_' . $rt->id,
                    'detail_key'      => $rawMedId ? ('med_' . $rawMedId) : ('retur_' . $rt->id),
                    'medicine_id'     => $medicine?->id,
                    'raw_medicine_id' => $rawMedId,
                    'code'            => $medicine?->code ?? '-',
                    'name'            => $medicine?->name ?? 'Obat Retur (Tanpa Master)',
                    'unit'            => $medicine?->unit ?? '-',
                    'category_id'     => $medicine?->medicine_category_id,
                    'category'        => $medicine?->category?->name ?? 'LAINNYA',
                    'factory_id'      => $medicine?->factory_id,
                    'factory_name'    => $medicine?->factory?->name,
                    'factory'         => $medicine?->factory?->name ?? '-',
                    'factory_group'   => $medicine?->factory?->name ?? 'LAINNYA',
                    'qty'             => (float) $match->qty_retur,
                    'total'           => (int) round((float) ($rt->subtotal ?? ($match->total_retur ?? 0))),
                    'origin_code'     => $originCode,
                    'nomor'           => 'RT/' . $originCode,
                    'date'            => $date,
                ];
            } else {
                $returns[] = [
                    'matched'         => false,
                    'header'          => $rt,
                    'retur'           => null,
                    'origin'          => null,
                    'medicine'        => null,
                    'key'             => 'retur_' . $rt->id,
                    'detail_key'      => 'retur_' . $rt->id,
                    'medicine_id'     => null,
                    'raw_medicine_id' => null,
                    'code'            => '-',
                    'name'            => '[RETUR TANPA RINCIAN OBAT]',
                    'unit'            => '-',
                    'category_id'     => null,
                    'category'        => '[RETUR TANPA RINCIAN OBAT]',
                    'factory_id'      => null,
                    'factory_name'    => null,
                    'factory'         => '-',
                    'factory_group'   => '[RETUR TANPA RINCIAN OBAT]',
                    'qty'             => 0.0,
                    'total'           => (int) round((float) ($rt->subtotal ?? 0)),
                    'origin_code'     => '-',
                    'nomor'           => 'RT#' . $rt->id,
                    'date'            => $date,
                ];
            }
        }

        return $returns;
    }

    /**
     * Sum transaction-level receipt discounts across non-return, item-bearing sales.
     */
    public static function sumTransactionDiscounts(iterable $transactions): int
    {
        $collection = $transactions instanceof Collection ? $transactions : collect($transactions);

        return (int) $collection->reject(function (object $trx) {
            return self::isReturnTransaction($trx)
                || LiphTransactionScope::isServiceTransactionWithoutItems($trx);
        })->sum(fn (object $trx) => is_numeric($trx->discount ?? null) ? (int) round((float) $trx->discount) : 0);
    }

    private static function matchCandidate(
        object $rt,
        Collection $candidates,
        Collection $origins,
        array $used
    ): ?Retur {
        $rtTime = Carbon::parse($rt->created_at ?? $rt->updated_at);
        $rtAmount = (int) round((float) ($rt->subtotal ?? 0));

        $eligible = $candidates->filter(function (Retur $r) use ($rtTime, $rtAmount, $used, $origins) {
            return !isset($used[$r->id])
                && isset($origins[$r->transaction_id])
                && abs((float) $r->total_retur - (float) $rtAmount) < 1.0
                && abs(Carbon::parse($r->created_at)->diffInSeconds($rtTime, false)) <= 10;
        });

        if ($eligible->count() <= 1) {
            return $eligible->first();
        }

        // Tie-break multiple identical-amount returns by copied patient/doctor and closest timestamp.
        return $eligible->sortBy(function (Retur $r) use ($rt, $rtTime, $origins) {
            $origin = $origins[$r->transaction_id];
            $score = 0;

            if (!empty($rt->patient_id) && $origin->patient_id !== $rt->patient_id) {
                $score += 1000;
            }
            if (!empty($rt->doctor_id) && $origin->doctor_id !== $rt->doctor_id) {
                $score += 1000;
            }

            return $score + abs(Carbon::parse($r->created_at)->diffInSeconds($rtTime, false));
        })->first();
    }
}

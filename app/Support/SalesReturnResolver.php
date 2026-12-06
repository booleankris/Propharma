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
            $times->min()->copy()->subSeconds(60),
            $times->max()->copy()->addSeconds(60),
        ])->get();

        // Fallback candidates if an RT header timestamp was manually adjusted or backdated:
        // include same-amount retur rows for this pharmacy when any header lacks a +/-60s match.
        $headerAmounts = $headers->map(fn (object $h) => self::parseAmount($h->subtotal ?? 0))->filter(fn ($v) => $v > 0)->unique()->values();
        $hasUnmatchedHeader = $headers->contains(function (object $h) use ($candidates) {
            $amt = round(self::parseAmount($h->subtotal ?? 0));
            $t = Carbon::parse($h->created_at ?? $h->updated_at);
            return !$candidates->contains(fn (Retur $r) => abs(self::parseAmount($r->total_retur) - $amt) < 1.0
                && abs(Carbon::parse($r->created_at)->diffInSeconds($t, false)) <= 60);
        });

        if ($headerAmounts->isNotEmpty() && $hasUnmatchedHeader) {
            $extraCandidates = Retur::whereNotIn('id', $candidates->pluck('id')->all())
                ->whereHas('transaction', fn ($q) => $q->where('pharmacy_id', $pharmacyId))
                ->get()
                ->filter(function (Retur $r) use ($headerAmounts) {
                    $retAmt = self::parseAmount($r->total_retur ?? 0);
                    return $headerAmounts->contains(fn ($amt) => abs($retAmt - $amt) < 1.0);
                });
            $candidates = $candidates->concat($extraCandidates)->values();
        }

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

        $inPeriodOriginIds = $collection
            ->reject(fn (object $trx) => self::isReturnTransaction($trx))
            ->pluck('id')
            ->filter()
            ->flip()
            ->all();

        $used = [];
        $matchedByHeaderIdx = [];

        // Pass 1: claim strict (+/-60s + amount) matches first so a drifted/unmatched header
        // cannot steal another RT header's exact-timestamp Retur row of the same amount.
        foreach ($headers as $idx => $rt) {
            $match = self::matchCandidate($rt, $candidates, $origins, $used, false);
            if ($match) {
                $used[$match->id] = true;
                $matchedByHeaderIdx[$idx] = $match;
            }
        }

        // Pass 2: fallback without +/-60s window only for remaining unmatched headers.
        foreach ($headers as $idx => $rt) {
            if (isset($matchedByHeaderIdx[$idx])) {
                continue;
            }
            $match = self::matchCandidate($rt, $candidates, $origins, $used, true);
            if ($match) {
                $used[$match->id] = true;
                $matchedByHeaderIdx[$idx] = $match;
            }
        }

        $returns = [];

        foreach ($headers as $idx => $rt) {
            $match = $matchedByHeaderIdx[$idx] ?? null;
            $date = Carbon::parse($rt->created_at ?? $rt->updated_at ?? $rt->shift_logs?->clock_in);

            if ($match) {
                $medicine = $medicines[$match->medicine_id] ?? null;
                $origin = $origins[$match->transaction_id] ?? null;
                $originCode = $origin?->transaction_code ?? '-';
                $rawMedId = $medicine?->id ?? ($match->medicine_id ?: null);
                $originInPeriod = $origin !== null && isset($inPeriodOriginIds[$origin->id]);

                $returns[] = [
                    'matched'          => true,
                    'origin_in_period' => $originInPeriod,
                    'header'           => $rt,
                    'retur'            => $match,
                    'origin'           => $origin,
                    'medicine'         => $medicine,
                    'key'              => $medicine ? $medicine->id : 'retur_' . $rt->id,
                    'detail_key'       => $rawMedId ? ('med_' . $rawMedId) : ('retur_' . $rt->id),
                    'medicine_id'      => $medicine?->id,
                    'raw_medicine_id'  => $rawMedId,
                    'code'             => $medicine?->code ?? '-',
                    'name'             => $medicine?->name ?? 'Obat Retur (Tanpa Master)',
                    'unit'             => $medicine?->unit ?? '-',
                    'category_id'      => $medicine?->medicine_category_id,
                    'category'         => $medicine?->category?->name ?? 'LAINNYA',
                    'factory_id'       => $medicine?->factory_id,
                    'factory_name'     => $medicine?->factory?->name,
                    'factory'          => $medicine?->factory?->name ?? '-',
                    'factory_group'    => $medicine?->factory?->name ?? 'LAINNYA',
                    'qty'              => (float) $match->qty_retur,
                    'total'            => (int) round(self::parseAmount($rt->subtotal ?? ($match->total_retur ?? 0))),
                    'origin_code'      => $originCode,
                    'nomor'            => 'RT/' . $originCode,
                    'date'             => $date,
                ];
            } else {
                $returns[] = [
                    'matched'          => false,
                    'origin_in_period' => false,
                    'header'           => $rt,
                    'retur'            => null,
                    'origin'           => null,
                    'medicine'         => null,
                    'key'              => 'retur_' . $rt->id,
                    'detail_key'       => 'retur_' . $rt->id,
                    'medicine_id'      => null,
                    'raw_medicine_id'  => null,
                    'code'             => '-',
                    'name'             => '[RETUR TANPA RINCIAN OBAT]',
                    'unit'             => '-',
                    'category_id'      => null,
                    'category'         => '[RETUR TANPA RINCIAN OBAT]',
                    'factory_id'       => null,
                    'factory_name'     => null,
                    'factory'          => '-',
                    'factory_group'    => '[RETUR TANPA RINCIAN OBAT]',
                    'qty'              => 0.0,
                    'total'            => (int) round(self::parseAmount($rt->subtotal ?? 0)),
                    'origin_code'      => '-',
                    'nomor'            => 'RT#' . $rt->id,
                    'date'             => $date,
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

    private static function parseAmount($value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $str = trim((string) $value);
        if ($str === '' || $str === '-') {
            return 0.0;
        }
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $str)) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        } else {
            $str = str_replace(',', '', $str);
        }

        return is_numeric($str) ? (float) $str : 0.0;
    }

    private static function matchCandidate(
        object $rt,
        Collection $candidates,
        Collection $origins,
        array $used,
        bool $allowTimeDriftFallback = true
    ): ?Retur {
        $rtTime = Carbon::parse($rt->created_at ?? $rt->updated_at);
        $rtAmount = round(self::parseAmount($rt->subtotal ?? 0));

        $eligible = $candidates->filter(function (Retur $r) use ($rtTime, $rtAmount, $used, $origins) {
            return !isset($used[$r->id])
                && isset($origins[$r->transaction_id])
                && abs(self::parseAmount($r->total_retur) - $rtAmount) < 1.0
                && abs(Carbon::parse($r->created_at)->diffInSeconds($rtTime, false)) <= 60;
        });

        // Fallback when timestamp drifted (e.g. legacy backdated RT header or manual timestamp edit)
        if ($eligible->isEmpty() && $allowTimeDriftFallback) {
            $eligible = $candidates->filter(function (Retur $r) use ($rt, $rtAmount, $used, $origins) {
                if (isset($used[$r->id]) || !isset($origins[$r->transaction_id])) {
                    return false;
                }
                if (abs(self::parseAmount($r->total_retur) - $rtAmount) >= 1.0) {
                    return false;
                }
                $origin = $origins[$r->transaction_id];
                if (!empty($rt->patient_id) && (int) $origin->patient_id !== (int) $rt->patient_id) {
                    return false;
                }
                if (!empty($rt->doctor_id) && (int) $origin->doctor_id !== (int) $rt->doctor_id) {
                    return false;
                }
                return true;
            });
        }

        if ($eligible->count() <= 1) {
            return $eligible->first();
        }

        // Tie-break multiple identical-amount returns by copied patient/doctor and closest timestamp.
        return $eligible->sortBy(function (Retur $r) use ($rt, $rtTime, $origins) {
            $origin = $origins[$r->transaction_id];
            $score = 0;

            if (!empty($rt->patient_id) && (int) $origin->patient_id !== (int) $rt->patient_id) {
                $score += 100000;
            }
            if (!empty($rt->doctor_id) && (int) $origin->doctor_id !== (int) $rt->doctor_id) {
                $score += 100000;
            }

            return $score + abs(Carbon::parse($r->created_at)->diffInSeconds($rtTime, false));
        })->first();
    }
}

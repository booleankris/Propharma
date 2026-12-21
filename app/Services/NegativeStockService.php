<?php

namespace App\Services;

use App\Models\Medicines;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class NegativeStockService
{
    private const BATCH_SCALE = 1;
    private const ETALASE_SCALE = 1000;

    /**
     * Ambil ringkasan dan daftar grup (obat × cabang) yang memiliki minimal satu batch/baris bersaldo minus.
     *
     * @param array<int>|null $pharmacyIds null = semua cabang
     * @return array{summary: array<string, int|float>, groups: array<int, array<string, mixed>>}
     */
    public function getSummaryAndGroups(
        ?array $pharmacyIds = null,
        string $scope = 'all',
        string $status = 'all',
        string $search = ''
    ): array {
        $scope = in_array($scope, ['all', 'batches', 'etalase'], true) ? $scope : 'all';
        $status = in_array($status, ['all', 'safe', 'other_safe', 'deficit', 'return_wrong_batch', 'return_any'], true) ? $status : 'all';
        $searchLower = mb_strtolower(trim($search));

        $groups = [];
        if ($scope === 'all' || $scope === 'batches') {
            $groups = array_merge($groups, $this->loadNegativeGroupsForScope('batches', $pharmacyIds));
        }
        if ($scope === 'all' || $scope === 'etalase') {
            $groups = array_merge($groups, $this->loadNegativeGroupsForScope('etalase', $pharmacyIds));
        }

        // Tandai grup & batch negatif yang berasal dari pemotongan Retur Beli
        $this->attachPurchaseReturnMarkers($groups);
        $this->attachRebalancePreviews($groups);

        // Hitung summary global dari seluruh grup sesuai cakupan cabang & lokasi (sebelum filter status/search)
        $summary = [
            'total_groups' => count($groups),
            'safe_groups' => 0,
            'other_safe_groups' => 0,
            'deficit_groups' => 0,
            'warehouse_groups' => 0,
            'etalase_groups' => 0,
            'return_wrong_batch_groups' => 0,
            'return_any_groups' => 0,
            'total_negative_qty' => 0.0,
        ];
        foreach ($groups as $g) {
            if ($g['classification'] === 'safe') {
                $summary['safe_groups']++;
                if (empty($g['is_return_wrong_batch'])) {
                    $summary['other_safe_groups']++;
                }
            } else {
                $summary['deficit_groups']++;
            }
            if ($g['scope'] === 'batches') {
                $summary['warehouse_groups']++;
            } else {
                $summary['etalase_groups']++;
            }
            if (!empty($g['is_return_wrong_batch'])) {
                $summary['return_wrong_batch_groups']++;
            }
            if (!empty($g['has_return_deduction'])) {
                $summary['return_any_groups']++;
            }
            $summary['total_negative_qty'] += (float) $g['negative_total'];
        }
        $summary['total_negative_qty'] = round($summary['total_negative_qty'], 3);

        // Filter status & search
        $filtered = array_values(array_filter($groups, function (array $g) use ($status, $searchLower) {
            if ($status === 'return_wrong_batch') {
                if (empty($g['is_return_wrong_batch'])) {
                    return false;
                }
            } elseif ($status === 'other_safe') {
                if ($g['classification'] !== 'safe' || !empty($g['is_return_wrong_batch'])) {
                    return false;
                }
            } elseif ($status === 'return_any') {
                if (empty($g['has_return_deduction'])) {
                    return false;
                }
            } elseif ($status !== 'all' && $g['classification'] !== $status) {
                return false;
            }
            if ($searchLower !== '') {
                $batchLabels = implode(' ', array_map(fn ($b) => $b['batch_name'] ?? '', $g['batches'] ?? []));
                $returnLabels = implode(' ', array_map(
                    fn ($r) => ($r['return_no'] ?? '') . ' ' . ($r['invoice_number'] ?? ''),
                    $g['return_refs'] ?? []
                ));
                $haystack = mb_strtolower(
                    ($g['medicine_code'] ?? '') . ' ' .
                    ($g['medicine_name'] ?? '') . ' ' .
                    ($g['pharmacy_name'] ?? '') . ' ' .
                    $batchLabels . ' ' .
                    $returnLabels
                );
                if (!str_contains($haystack, $searchLower)) {
                    return false;
                }
            }
            return true;
        }));

        // Urutkan: yang Kurang Stok (total < 0) paling atas, lalu Retur Salah Batch, lalu Siap Rebalance lainnya
        usort($filtered, function (array $a, array $b) {
            $prioA = $a['classification'] === 'deficit' ? 0 : (!empty($a['is_return_wrong_batch']) ? 1 : 2);
            $prioB = $b['classification'] === 'deficit' ? 0 : (!empty($b['is_return_wrong_batch']) ? 1 : 2);
            if ($prioA !== $prioB) {
                return $prioA <=> $prioB;
            }
            if ($a['total_stock'] !== $b['total_stock']) {
                return $a['total_stock'] <=> $b['total_stock'];
            }
            $branchCmp = strcasecmp((string) $a['pharmacy_name'], (string) $b['pharmacy_name']);
            if ($branchCmp !== 0) {
                return $branchCmp;
            }
            return strcasecmp((string) $a['medicine_name'], (string) $b['medicine_name']);
        });

        return [
            'summary' => $summary,
            'groups' => $filtered,
        ];
    }

    /**
     * Rebalance satu grup (obat × cabang) secara zero-sum (total sebelum === sesudah).
     *
     * @return array{updated_rows: int, total_stock: float, changes: array<int, array<string, mixed>>}
     */
    public function rebalanceGroup(string $scope, int $pharmacyId, int $medicineId): array
    {
        if (!in_array($scope, ['batches', 'etalase'], true)) {
            throw new RuntimeException("Scope rebalance tidak valid: {$scope}");
        }

        $scale = $scope === 'batches' ? self::BATCH_SCALE : self::ETALASE_SCALE;
        $preferSameEtalase = ($scope === 'etalase');
        $table = $scope === 'batches' ? 'batches' : 'medicine_transfer_items';

        return DB::transaction(function () use ($scope, $table, $scale, $preferSameEtalase, $pharmacyId, $medicineId) {
            // Kunci medicines terlebih dahulu sesuai hirarki lock POS checkout
            if (Schema::hasTable('medicines')) {
                Medicines::whereKey($medicineId)->lockForUpdate()->first();
            }

            $rows = $this->loadGroupRows($scope, $pharmacyId, $medicineId, $scale, true);
            $plan = $this->computeRebalancePlan($rows, $preferSameEtalase);

            if ($plan === null || empty($plan['updates'])) {
                throw new RuntimeException('Grup ini tidak dapat di-rebalance otomatis (total stok < 0 atau sudah tidak ada batch minus).');
            }

            $now = now();
            $col = $table === 'batches' ? 'stock' : 'qty';
            foreach ($plan['updates'] as $upd) {
                $value = $scale === 1
                    ? (int) $upd['new_units']
                    : round($upd['new_units'] / $scale, 3);

                DB::table($table)
                    ->where('id', $upd['id'])
                    ->update([
                        $col => $value,
                        'updated_at' => $now,
                    ]);
            }

            $verifyRows = $this->loadGroupRows($scope, $pharmacyId, $medicineId, $scale, false);
            $verifyTotalUnits = array_sum(array_column($verifyRows, 'stock_units'));
            if ($verifyTotalUnits !== $plan['total_before_units']) {
                throw new RuntimeException(
                    "Mismatch total stok setelah rebalance ({$plan['total_before_units']} vs {$verifyTotalUnits}). Perubahan dibatalkan."
                );
            }

            return [
                'updated_rows' => count($plan['updates']),
                'total_stock' => round($plan['total_before_units'] / $scale, 3),
                'changes' => array_map(fn ($u) => [
                    'id' => $u['id'],
                    'label' => $u['label'],
                    'old' => round($u['old_units'] / $scale, 3),
                    'new' => round($u['new_units'] / $scale, 3),
                ], $plan['updates']),
            ];
        });
    }

    /**
     * Rebalance seluruh grup yang AMAN (total_stock >= 0) sesuai filter cabang & lokasi.
     *
     * @param array<int>|null $pharmacyIds
     * @return array{processed_groups: int, updated_rows: int, skipped_groups: int}
     */
    public function rebalanceAllSafe(?array $pharmacyIds = null, string $scope = 'all'): array
    {
        $data = $this->getSummaryAndGroups($pharmacyIds, $scope, 'safe', '');
        $processedGroups = 0;
        $updatedRows = 0;
        $skippedGroups = 0;

        foreach ($data['groups'] as $group) {
            try {
                $res = $this->rebalanceGroup(
                    (string) $group['scope'],
                    (int) $group['pharmacy_id'],
                    (int) $group['medicine_id']
                );
                $processedGroups++;
                $updatedRows += $res['updated_rows'];
            } catch (RuntimeException $e) {
                $skippedGroups++;
            }
        }

        return [
            'processed_groups' => $processedGroups,
            'updated_rows' => $updatedRows,
            'skipped_groups' => $skippedGroups,
        ];
    }

    /**
     * @param array<int>|null $pharmacyIds
     * @return array<int, array<string, mixed>>
     */
    private function loadNegativeGroupsForScope(string $scope, ?array $pharmacyIds): array
    {
        $isBatches = ($scope === 'batches');
        if ($isBatches && !Schema::hasTable('batches')) {
            return [];
        }
        if (!$isBatches && (!Schema::hasTable('medicine_transfer_items') || !Schema::hasTable('batches'))) {
            return [];
        }

        if ($pharmacyIds !== null && empty($pharmacyIds)) {
            return [];
        }

        if ($isBatches) {
            $rawCandidates = DB::table('batches as b')
                ->whereNotNull('b.medicine_id')
                ->whereNotNull('b.pharmacy_id')
                ->when($pharmacyIds !== null, fn ($q) => $q->whereIn('b.pharmacy_id', $pharmacyIds))
                ->select(['b.medicine_id', 'b.pharmacy_id', 'b.stock'])
                ->get();

            $keysWithNeg = [];
            foreach ($rawCandidates as $r) {
                $val = $this->parseSignedDecimal($r->stock);
                if ($val < -0.0001) {
                    $keysWithNeg[(int) $r->pharmacy_id . '|' . (int) $r->medicine_id] = [
                        'pharmacy_id' => (int) $r->pharmacy_id,
                        'medicine_id' => (int) $r->medicine_id,
                    ];
                }
            }
            if (empty($keysWithNeg)) {
                return [];
            }

            $medIds = array_values(array_unique(array_column($keysWithNeg, 'medicine_id')));
            $pharmIds = array_values(array_unique(array_column($keysWithNeg, 'pharmacy_id')));

            $rows = DB::table('batches as b')
                ->join('medicines as m', 'm.id', '=', 'b.medicine_id')
                ->leftJoin('pharmacies as p', 'p.id', '=', 'b.pharmacy_id')
                ->whereIn('b.medicine_id', $medIds)
                ->whereIn('b.pharmacy_id', $pharmIds)
                ->orderByRaw("CASE WHEN b.expired_date IS NULL OR b.expired_date = '' THEN 1 ELSE 0 END ASC")
                ->orderBy('b.expired_date', 'asc')
                ->orderBy('b.id', 'asc')
                ->select([
                    'b.id',
                    'b.id as batch_id',
                    'b.pharmacy_id',
                    'p.name as pharmacy_name',
                    'b.medicine_id',
                    'm.code as medicine_code',
                    'm.name as medicine_name',
                    'm.unit as medicine_unit',
                    'b.name as batch_name',
                    'b.expired_date',
                    'b.stock as qty',
                ])
                ->get();
        } else {
            $hasStatus = Schema::hasColumn('medicine_transfer_items', 'status');
            $hasSourceType = Schema::hasColumn('medicine_transfer_items', 'source_type');

            $negKeysRows = DB::table('medicine_transfer_items as mti')
                ->join('batches as b', 'b.id', '=', 'mti.batches_id')
                ->whereNotNull('b.medicine_id')
                ->whereNotNull('b.pharmacy_id')
                ->when($hasStatus, fn ($q) => $q->where('mti.status', 1))
                ->when($hasSourceType, fn ($q) => $q->where(function ($sub) {
                    $sub->whereNull('mti.source_type')->orWhere('mti.source_type', '!=', 'retur_gudang');
                }))
                ->when($pharmacyIds !== null, fn ($q) => $q->whereIn('b.pharmacy_id', $pharmacyIds))
                ->where('mti.qty', '<', -0.0001)
                ->select(['b.pharmacy_id', 'b.medicine_id'])
                ->distinct()
                ->get();

            $keysWithNeg = [];
            foreach ($negKeysRows as $r) {
                $keysWithNeg[(int) $r->pharmacy_id . '|' . (int) $r->medicine_id] = [
                    'pharmacy_id' => (int) $r->pharmacy_id,
                    'medicine_id' => (int) $r->medicine_id,
                ];
            }
            if (empty($keysWithNeg)) {
                return [];
            }

            $medIds = array_values(array_unique(array_column($keysWithNeg, 'medicine_id')));
            $pharmIds = array_values(array_unique(array_column($keysWithNeg, 'pharmacy_id')));
            $hasEtalases = Schema::hasTable('etalases');

            $query = DB::table('medicine_transfer_items as mti')
                ->join('batches as b', 'b.id', '=', 'mti.batches_id')
                ->join('medicines as m', 'm.id', '=', 'b.medicine_id')
                ->leftJoin('pharmacies as p', 'p.id', '=', 'b.pharmacy_id')
                ->when($hasEtalases, fn ($q) => $q->leftJoin('etalases as e', 'e.id', '=', 'mti.etalases_id'))
                ->when($hasStatus, fn ($q) => $q->where('mti.status', 1))
                ->when($hasSourceType, fn ($q) => $q->where(function ($sub) {
                    $sub->whereNull('mti.source_type')->orWhere('mti.source_type', '!=', 'retur_gudang');
                }))
                ->whereIn('b.medicine_id', $medIds)
                ->whereIn('b.pharmacy_id', $pharmIds)
                ->orderByRaw("CASE WHEN b.expired_date IS NULL OR b.expired_date = '' THEN 1 ELSE 0 END ASC")
                ->orderBy('b.expired_date', 'asc')
                ->orderBy('mti.id', 'asc');

            $select = [
                'mti.id',
                'b.id as batch_id',
                'b.pharmacy_id',
                'p.name as pharmacy_name',
                'b.medicine_id',
                'm.code as medicine_code',
                'm.name as medicine_name',
                'm.unit as medicine_unit',
                'b.name as batch_name',
                'b.expired_date',
                'mti.qty',
                'mti.etalases_id',
                $hasEtalases ? 'e.name as etalase_name' : DB::raw('NULL as etalase_name'),
            ];

            $rows = $query->select($select)->get();
        }

        $grouped = [];
        foreach ($rows as $row) {
            $key = (int) $row->pharmacy_id . '|' . (int) $row->medicine_id;
            if (!isset($keysWithNeg[$key])) {
                continue;
            }
            $qty = round($this->parseSignedDecimal($row->qty), 3);
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'scope' => $scope,
                    'scope_label' => $isBatches ? 'Gudang' : 'Etalase / Pelayanan',
                    'pharmacy_id' => (int) $row->pharmacy_id,
                    'pharmacy_name' => (string) ($row->pharmacy_name ?: ('Cabang #' . $row->pharmacy_id)),
                    'medicine_id' => (int) $row->medicine_id,
                    'medicine_code' => (string) ($row->medicine_code ?: '-'),
                    'medicine_name' => (string) ($row->medicine_name ?: '-'),
                    'unit' => (string) ($row->medicine_unit ?: 'PCS'),
                    'total_stock' => 0.0,
                    'positive_total' => 0.0,
                    'negative_total' => 0.0,
                    'batches' => [],
                ];
            }

            $grouped[$key]['total_stock'] += $qty;
            if ($qty > 0) {
                $grouped[$key]['positive_total'] += $qty;
            } elseif ($qty < 0) {
                $grouped[$key]['negative_total'] += $qty;
            }

            if (abs($qty) > 0.0001) {
                $batchName = trim((string) ($row->batch_name ?? '')) !== '' ? (string) $row->batch_name : '-';
                $grouped[$key]['batches'][] = [
                    'id' => (int) $row->id,
                    'batch_id' => isset($row->batch_id) ? (int) $row->batch_id : (int) $row->id,
                    'batch_name' => $batchName,
                    'expired_date' => $row->expired_date ? substr((string) $row->expired_date, 0, 10) : null,
                    'etalases_id' => !$isBatches && isset($row->etalases_id) && $row->etalases_id !== null ? (int) $row->etalases_id : null,
                    'etalase_name' => $isBatches ? null : ($row->etalase_name ?: (isset($row->etalases_id) && $row->etalases_id ? ('Etalase#' . $row->etalases_id) : null)),
                    'qty' => $qty,
                    'is_minus_auto' => strcasecmp($batchName, 'MINUS-AUTO') === 0,
                ];
            }
        }

        $result = [];
        foreach ($grouped as $g) {
            $g['total_stock'] = round($g['total_stock'], 3);
            $g['positive_total'] = round($g['positive_total'], 3);
            $g['negative_total'] = round($g['negative_total'], 3);
            $g['classification'] = $g['total_stock'] >= -0.0001 ? 'safe' : 'deficit';
            $result[] = $g;
        }

        return $result;
    }

    /**
     * Deteksi batch negatif yang terpotong oleh Retur Beli aktif (stock_deducted = 1, tidak dibatalkan / tidak kembali PMI).
     * Jika grup memiliki total_stock >= 0 (masih ada stok di batch lain) => is_return_wrong_batch = true.
     *
     * @param array<int, array<string, mixed>> $groups
     */
    private function attachPurchaseReturnMarkers(array &$groups): void
    {
        foreach ($groups as &$g) {
            $g['has_return_deduction'] = false;
            $g['is_return_wrong_batch'] = false;
            $g['return_refs'] = [];
            foreach ($g['batches'] as &$b) {
                $b['return_refs'] = [];
            }
            unset($b);
        }
        unset($g);

        if (
            empty($groups)
            || !Schema::hasTable('purchase_return_items')
            || !Schema::hasTable('purchase_returns')
            || !Schema::hasColumn('purchase_return_items', 'batch_id')
        ) {
            return;
        }

        $negBatchIds = [];
        foreach ($groups as $g) {
            foreach ($g['batches'] as $b) {
                if ((float) ($b['qty'] ?? 0) < -0.0001 && !empty($b['batch_id'])) {
                    $negBatchIds[(int) $b['batch_id']] = (int) $b['batch_id'];
                }
            }
        }

        if (empty($negBatchIds)) {
            return;
        }

        $hasPriStatus = Schema::hasColumn('purchase_return_items', 'status');
        $hasPriDeducted = Schema::hasColumn('purchase_return_items', 'stock_deducted');
        $hasPriUnit = Schema::hasColumn('purchase_return_items', 'unit');
        $hasPriQty = Schema::hasColumn('purchase_return_items', 'qty');
        $hasPrStatus = Schema::hasColumn('purchase_returns', 'status');
        $hasPrReturnNo = Schema::hasColumn('purchase_returns', 'return_no');
        $hasPrInvoiceNo = Schema::hasColumn('purchase_returns', 'invoice_number');

        $returnsByBatchId = [];
        foreach (array_chunk(array_values($negBatchIds), 500) as $chunk) {
            $query = DB::table('purchase_return_items as pri')
                ->join('purchase_returns as pr', 'pr.id', '=', 'pri.purchase_return_id')
                ->whereIn('pri.batch_id', $chunk);

            if ($hasPrStatus) {
                $query->where(function ($q) {
                    $q->whereNull('pr.status')->orWhere('pr.status', '!=', 'dibatalkan');
                });
            }
            if ($hasPriStatus) {
                $query->where(function ($q) {
                    $q->whereNull('pri.status')->orWhere('pri.status', '!=', 'barang_kembali_pmi');
                });
            }
            if ($hasPriDeducted) {
                $query->where('pri.stock_deducted', 1);
            }

            $rows = $query
                ->orderByDesc('pri.id')
                ->get([
                    'pri.id as item_id',
                    'pri.batch_id',
                    $hasPriQty ? 'pri.qty' : DB::raw('NULL as qty'),
                    $hasPriUnit ? 'pri.unit' : DB::raw('NULL as unit'),
                    $hasPrReturnNo ? 'pr.return_no' : DB::raw('NULL as return_no'),
                    $hasPrInvoiceNo ? 'pr.invoice_number' : DB::raw('NULL as invoice_number'),
                ]);

            foreach ($rows as $row) {
                $bid = (int) $row->batch_id;
                $returnsByBatchId[$bid][] = [
                    'item_id' => (int) $row->item_id,
                    'return_no' => trim((string) ($row->return_no ?? '')) !== '' ? (string) $row->return_no : ('RET#' . $row->item_id),
                    'invoice_number' => trim((string) ($row->invoice_number ?? '')),
                    'qty' => $row->qty !== null ? (float) $row->qty : null,
                    'unit' => trim((string) ($row->unit ?? '')),
                ];
            }
        }

        if (empty($returnsByBatchId)) {
            return;
        }

        foreach ($groups as &$g) {
            $groupRefs = [];
            foreach ($g['batches'] as &$b) {
                if ((float) ($b['qty'] ?? 0) >= -0.0001) {
                    continue;
                }
                $bid = (int) ($b['batch_id'] ?? 0);
                if (!isset($returnsByBatchId[$bid])) {
                    continue;
                }
                $b['return_refs'] = $returnsByBatchId[$bid];
                foreach ($returnsByBatchId[$bid] as $ref) {
                    $groupRefs[$ref['return_no'] . '|' . $ref['item_id']] = $ref;
                }
            }
            unset($b);

            if (!empty($groupRefs)) {
                $g['has_return_deduction'] = true;
                $g['is_return_wrong_batch'] = ($g['classification'] === 'safe');
                $g['return_refs'] = array_values($groupRefs);
            }
        }
        unset($g);
    }

    /**
     * Lampirkan pratinjau hasil perapihan (sebelum -> sesudah) untuk setiap grup bersaldo aman (>= 0)
     * menggunakan logika computeRebalancePlan yang persis sama dengan eksekusi transaksi.
     *
     * @param array<int, array<string, mixed>> $groups
     */
    private function attachRebalancePreviews(array &$groups): void
    {
        foreach ($groups as &$g) {
            $g['rebalance_preview'] = [];
            if (($g['classification'] ?? '') !== 'safe' || empty($g['batches'])) {
                continue;
            }

            $scale = ($g['scope'] ?? '') === 'batches' ? self::BATCH_SCALE : self::ETALASE_SCALE;
            $preferSameEtalase = (($g['scope'] ?? '') === 'etalase');

            $rows = array_map(fn (array $b) => [
                'id' => (int) $b['id'],
                'stock_units' => (int) round(((float) $b['qty']) * $scale),
                'etalases_id' => $b['etalases_id'] ?? null,
                'label' => (string) ($b['batch_name'] ?: '-'),
            ], $g['batches']);

            $plan = $this->computeRebalancePlan($rows, $preferSameEtalase);
            if ($plan === null || empty($plan['updates'])) {
                continue;
            }

            $metaById = [];
            foreach ($g['batches'] as $b) {
                $metaById[(int) $b['id']] = $b;
            }

            $preview = [];
            foreach ($plan['updates'] as $upd) {
                $orig = $metaById[(int) $upd['id']] ?? [];
                $preview[] = [
                    'batch_name' => (string) ($orig['batch_name'] ?? $upd['label']),
                    'expired_date' => $orig['expired_date'] ?? null,
                    'etalase_name' => $orig['etalase_name'] ?? null,
                    'old' => round($upd['old_units'] / $scale, 3),
                    'new' => round($upd['new_units'] / $scale, 3),
                ];
            }
            $g['rebalance_preview'] = $preview;
        }
        unset($g);
    }

    private function loadGroupRows(string $scope, int $pharmacyId, int $medicineId, int $scale, bool $lockForUpdate): array
    {
        if ($scope === 'batches') {
            $q = DB::table('batches as b')
                ->where('b.medicine_id', $medicineId)
                ->where('b.pharmacy_id', $pharmacyId)
                ->orderByRaw("CASE WHEN b.expired_date IS NULL OR b.expired_date = '' THEN 1 ELSE 0 END ASC")
                ->orderBy('b.expired_date', 'asc')
                ->orderBy('b.id', 'asc')
                ->select(['b.id', 'b.stock', 'b.name', 'b.expired_date']);

            if ($lockForUpdate) {
                $q->lockForUpdate();
            }

            return $q->get()->map(fn ($r) => [
                'id' => (int) $r->id,
                'stock_units' => (int) round($this->parseSignedDecimal($r->stock) * $scale),
                'etalases_id' => null,
                'label' => ($r->name ?: '-') . ' | ED:' . ($r->expired_date ? substr((string) $r->expired_date, 0, 10) : '-'),
            ])->all();
        }

        $hasStatus = Schema::hasColumn('medicine_transfer_items', 'status');
        $hasSourceType = Schema::hasColumn('medicine_transfer_items', 'source_type');

        $q = DB::table('medicine_transfer_items as mti')
            ->join('batches as b', 'b.id', '=', 'mti.batches_id')
            ->when($hasStatus, fn ($sub) => $sub->where('mti.status', 1))
            ->when($hasSourceType, fn ($sub) => $sub->where(function ($inner) {
                $inner->whereNull('mti.source_type')->orWhere('mti.source_type', '!=', 'retur_gudang');
            }))
            ->where('b.medicine_id', $medicineId)
            ->where('b.pharmacy_id', $pharmacyId)
            ->orderByRaw("CASE WHEN b.expired_date IS NULL OR b.expired_date = '' THEN 1 ELSE 0 END ASC")
            ->orderBy('b.expired_date', 'asc')
            ->orderBy('mti.id', 'asc')
            ->select(['mti.id', 'mti.qty', 'mti.etalases_id', 'b.name as batch_name', 'b.expired_date']);

        if ($lockForUpdate) {
            $q->lockForUpdate();
        }

        return $q->get()->map(fn ($r) => [
            'id' => (int) $r->id,
            'stock_units' => (int) round($this->parseSignedDecimal($r->qty) * $scale),
            'etalases_id' => $r->etalases_id !== null ? (int) $r->etalases_id : null,
            'label' => ($r->batch_name ?: '-') . ' | ED:' . ($r->expired_date ? substr((string) $r->expired_date, 0, 10) : '-'),
        ])->all();
    }

    private function computeRebalancePlan(array $rows, bool $preferSameEtalase): ?array
    {
        if (empty($rows)) {
            return null;
        }

        $totalBeforeUnits = 0;
        $hasNegative = false;
        $balances = [];
        $meta = [];

        foreach ($rows as $row) {
            $id = $row['id'];
            $units = $row['stock_units'];
            $balances[$id] = $units;
            $meta[$id] = $row;
            $totalBeforeUnits += $units;
            if ($units < 0) {
                $hasNegative = true;
            }
        }

        if (!$hasNegative || $totalBeforeUnits < 0) {
            return null;
        }

        $negRows = array_values(array_filter($rows, fn ($r) => $r['stock_units'] < 0));
        $posRows = array_values(array_filter($rows, fn ($r) => $r['stock_units'] > 0));

        foreach ($negRows as $neg) {
            $negId = $neg['id'];
            $need = -$balances[$negId];
            if ($need <= 0) {
                continue;
            }

            if ($preferSameEtalase && $neg['etalases_id'] !== null) {
                foreach ($posRows as $pos) {
                    if ($need <= 0) {
                        break;
                    }
                    if ($pos['etalases_id'] !== $neg['etalases_id']) {
                        continue;
                    }
                    $posId = $pos['id'];
                    if ($balances[$posId] <= 0) {
                        continue;
                    }
                    $take = min($need, $balances[$posId]);
                    $balances[$posId] -= $take;
                    $balances[$negId] += $take;
                    $need -= $take;
                }
            }

            foreach ($posRows as $pos) {
                if ($need <= 0) {
                    break;
                }
                $posId = $pos['id'];
                if ($balances[$posId] <= 0) {
                    continue;
                }
                $take = min($need, $balances[$posId]);
                $balances[$posId] -= $take;
                $balances[$negId] += $take;
                $need -= $take;
            }

            if ($need !== 0) {
                return null;
            }
        }

        $totalAfterUnits = array_sum($balances);
        if ($totalAfterUnits !== $totalBeforeUnits) {
            throw new RuntimeException("Gagal menjaga zero-sum invariant: {$totalBeforeUnits} !== {$totalAfterUnits}");
        }

        $updates = [];
        foreach ($rows as $row) {
            $id = $row['id'];
            if ($balances[$id] !== $row['stock_units']) {
                $updates[] = [
                    'id' => $id,
                    'label' => $meta[$id]['label'],
                    'old_units' => $row['stock_units'],
                    'new_units' => $balances[$id],
                ];
            }
        }

        return [
            'total_before_units' => $totalBeforeUnits,
            'total_after_units' => $totalAfterUnits,
            'updates' => $updates,
        ];
    }

    private function parseSignedDecimal($value): float
    {
        $normalized = str_replace(',', '.', trim((string) ($value ?? '0')));
        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }
}

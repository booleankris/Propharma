<?php

namespace App\Services;

use App\Models\Batches;
use App\Models\MedicineTransferItems;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StockDataReportService
{
    /**
     * Compute consolidated stock ledger metrics for a set of medicine IDs.
     * Guarantees: qty_start + qty_masuk - qty_sales - qty_transferred_branch + qty_adjustments == qty_now
     * whenever items_log and stock balances are in sync (and reconciles branch vs internal transfers cleanly).
     */
    public function computeMetrics(
        array $medicineIds,
        int $pharmacyId,
        ?string $startDate = null,
        ?string $endDate = null,
        bool $allMedicines = false
    ): array {
        if (empty($medicineIds) && !$allMedicines) {
            return [];
        }

        $warehouseId = (int) getWarehousePharmacyId(); // 9 (Gudang PMI)
        $pmiPharmacyId = 1; // SAHABAT PMI
        $canSeeWarehouse = (bool) canAccessWarehouseStock($pharmacyId);

        $ordersPharmacyId = $canSeeWarehouse ? $warehouseId : $pharmacyId;
        $salesPharmacyId = $canSeeWarehouse ? $pmiPharmacyId : $pharmacyId;
        $startPharmacyIds = $canSeeWarehouse ? [$warehouseId, $pmiPharmacyId] : [$pharmacyId];
        $counterPharmacyId = $canSeeWarehouse ? $pmiPharmacyId : $pharmacyId;
        $allPharmacyIds = array_values(array_unique(array_merge([$ordersPharmacyId, $salesPharmacyId], $startPharmacyIds)));
        $transferSourcePharmacyIds = $canSeeWarehouse ? [$warehouseId, $pmiPharmacyId] : [$pharmacyId];
        $hasDateFilter = ($startDate !== null || $endDate !== null);

        // 1 & 2. Split Positive-Only Stocks (Gudang PMI storage vs Pelayanan PMI / Etalase Cabang)
        $splitStocks = $this->getSplitPositiveStockMaps($medicineIds, $pharmacyId, $allMedicines, $canSeeWarehouse);
        $storageStockMap = $splitStocks['storage'];
        $counterStockMap = $splitStocks['counter'];

        // 3. Latest Opening Balances (SO-SALDO-AWAL) per (medicine_id, pharmacy_id)
        $openingByMed = [];
        $openingSub = DB::table('items_log as il2')
            ->join('batches as b2', 'b2.id', '=', 'il2.batches_id')
            ->where('il2.type', 'SO-SALDO-AWAL')
            ->whereIn('b2.pharmacy_id', $startPharmacyIds)
            ->when(!$allMedicines, fn($q) => $q->whereIn('il2.medicine_id', $medicineIds))
            ->groupBy('il2.medicine_id', 'b2.pharmacy_id')
            ->select(
                'il2.medicine_id',
                'b2.pharmacy_id',
                DB::raw('MAX(il2.id) as max_id')
            );

        $openingRows = DB::table('items_log as il')
            ->join('batches as b', 'b.id', '=', 'il.batches_id')
            ->joinSub($openingSub, 'latest', 'latest.max_id', '=', 'il.id')
            ->select(
                'il.medicine_id',
                'b.pharmacy_id',
                'il.qty_before',
                DB::raw('DATE(il.date) as op_date')
            )
            ->get();

        foreach ($openingRows as $row) {
            $mId = (int) $row->medicine_id;
            $pId = (int) $row->pharmacy_id;
            $openingByMed[$mId]['by_pharmacy'][$pId] = [
                'qty_before' => (int) $row->qty_before,
                'op_date' => $row->op_date,
            ];
            if (!isset($openingByMed[$mId]['anchor_op_date']) || $row->op_date > $openingByMed[$mId]['anchor_op_date']) {
                $openingByMed[$mId]['anchor_op_date'] = $row->op_date;
            }
        }

        // 4. Movements from items_log (statuses 1..9), diagregasi langsung di SQL (SUM + GROUP BY) agar hemat RAM
        $hasLogUserId = Schema::hasColumn('items_log', 'user_id') && Schema::hasColumn('users', 'pharmacy_id');
        $hasLogTxCode = Schema::hasColumn('items_log', 'transaction_code');
        $hasAnchor = (!$hasDateFilter && !empty($openingByMed));

        $anchorSub = null;
        if ($hasAnchor) {
            $anchorSub = DB::table('items_log as il2')
                ->join('batches as b2', 'b2.id', '=', 'il2.batches_id')
                ->where('il2.type', 'SO-SALDO-AWAL')
                ->whereIn('b2.pharmacy_id', $startPharmacyIds)
                ->when(!$allMedicines, fn($q) => $q->whereIn('il2.medicine_id', $medicineIds))
                ->groupBy('il2.medicine_id')
                ->select('il2.medicine_id', DB::raw('MAX(DATE(il2.date)) as anchor_op_date'));
        }

        $aggOrdersGross = [];
        $aggOrdersNet = [];
        $aggReturnBuy = [];
        $aggSalesGross = [];
        $aggSalesNet = [];
        $aggReturnSell = [];
        $aggAdjustments = [];
        $logDeltaByMedPharmacy = [];

        $accumulateLogRow = function (int $mId, int $pId, int $st, int $absQty, int $rawQty, int $signedDelta) use (
            $ordersPharmacyId,
            $salesPharmacyId,
            $startPharmacyIds,
            &$aggOrdersGross,
            &$aggOrdersNet,
            &$aggReturnBuy,
            &$aggSalesGross,
            &$aggSalesNet,
            &$aggReturnSell,
            &$aggAdjustments,
            &$logDeltaByMedPharmacy
        ): void {
            $logDeltaByMedPharmacy[$mId][$pId] = ($logDeltaByMedPharmacy[$mId][$pId] ?? 0) + $signedDelta;

            if ($pId === $ordersPharmacyId) {
                if ($st === 2) {
                    $aggOrdersGross[$mId] = ($aggOrdersGross[$mId] ?? 0) + $absQty;
                    $aggOrdersNet[$mId] = ($aggOrdersNet[$mId] ?? 0) + $absQty;
                } elseif ($st === 8) {
                    $aggOrdersGross[$mId] = ($aggOrdersGross[$mId] ?? 0) + $rawQty;
                    $aggOrdersNet[$mId] = ($aggOrdersNet[$mId] ?? 0) + $rawQty;
                } elseif ($st === 9) {
                    $aggOrdersGross[$mId] = ($aggOrdersGross[$mId] ?? 0) - $absQty;
                    $aggOrdersNet[$mId] = ($aggOrdersNet[$mId] ?? 0) - $absQty;
                }
            }
            if ($st === 4 && in_array($pId, $startPharmacyIds, true)) {
                $aggReturnBuy[$mId] = ($aggReturnBuy[$mId] ?? 0) + $absQty;
                $aggOrdersNet[$mId] = ($aggOrdersNet[$mId] ?? 0) - $absQty;
            }

            if ($pId === $salesPharmacyId && $st === 1) {
                $aggSalesGross[$mId] = ($aggSalesGross[$mId] ?? 0) + $absQty;
                $aggSalesNet[$mId] = ($aggSalesNet[$mId] ?? 0) + $absQty;
            }
            if ($st === 3 && in_array($pId, $startPharmacyIds, true)) {
                $aggReturnSell[$mId] = ($aggReturnSell[$mId] ?? 0) + $absQty;
                $aggSalesNet[$mId] = ($aggSalesNet[$mId] ?? 0) - $absQty;
            }

            if (in_array($st, [5, 6], true) && in_array($pId, $startPharmacyIds, true)) {
                $aggAdjustments[$mId] = ($aggAdjustments[$mId] ?? 0) + $signedDelta;
            }
        };

        // 4a. Log ber-batch (status 1,2,3,4,6,7,8,9): mayoritas mutlak data, agregasi 100% di SQL
        $medChunks = (!$allMedicines && count($medicineIds) > 500) ? array_chunk($medicineIds, 500) : [$allMedicines ? null : $medicineIds];
        foreach ($medChunks as $chunkMedIds) {
            $batchedAggQuery = DB::table('items_log')
                ->join('batches', 'batches.id', '=', 'items_log.batches_id')
                ->whereIn('batches.pharmacy_id', $allPharmacyIds)
                ->whereIn('items_log.status', [1, 2, 3, 4, 6, 7, 8, 9])
                ->when($chunkMedIds !== null, fn($q) => $q->whereIn('items_log.medicine_id', $chunkMedIds))
                ->when($startDate, fn($q) => $q->whereDate('items_log.date', '>=', $startDate))
                ->when($endDate, fn($q) => $q->whereDate('items_log.date', '<=', $endDate))
                ->when($hasAnchor, function ($q) use ($anchorSub) {
                    $q->leftJoinSub($anchorSub, 'anchor', 'anchor.medicine_id', '=', 'items_log.medicine_id')
                      ->whereRaw("DATE(items_log.date) > COALESCE(anchor.anchor_op_date, '1000-01-01')");
                })
                ->groupBy('items_log.medicine_id', 'batches.pharmacy_id', 'items_log.status')
                ->select([
                    'items_log.medicine_id',
                    'batches.pharmacy_id as pharmacy_id',
                    'items_log.status',
                    DB::raw('SUM(ABS(items_log.qty)) as sum_abs_qty'),
                    DB::raw('SUM(items_log.qty) as sum_qty'),
                    DB::raw('SUM(items_log.qty_after - items_log.qty_before) as sum_diff_qty'),
                ]);

            $batchedAggRows = $batchedAggQuery->get();
            foreach ($batchedAggRows as $row) {
                $mId = (int) $row->medicine_id;
                $pId = (int) $row->pharmacy_id;
                $st = (int) $row->status;
                $sumAbs = (int) round((float) ($row->sum_abs_qty ?? 0));
                $sumQty = (int) round((float) ($row->sum_qty ?? 0));
                $sumDiff = (int) round((float) ($row->sum_diff_qty ?? 0));

                $signedDelta = match ($st) {
                    1, 4, 9 => -$sumAbs,
                    2, 3 => $sumAbs,
                    8 => $sumQty,
                    default => $sumDiff,
                };

                $accumulateLogRow($mId, $pId, $st, $sumAbs, $sumQty, $signedDelta);
            }
            unset($batchedAggRows);
        }

        // 4b. Log khusus tanpa batches_id atau status = 5 (Stock Opname non-SO-SALDO-AWAL) via cursor hemat memori
        $extraLogsQuery = DB::table('items_log')
            ->leftJoin('batches', 'batches.id', '=', 'items_log.batches_id')
            ->when($hasLogUserId, fn($q) => $q->leftJoin('users', 'users.id', '=', 'items_log.user_id'))
            ->when(!$allMedicines, fn($q) => $q->whereIn('items_log.medicine_id', $medicineIds))
            ->where(function ($q) use ($allPharmacyIds, $hasLogUserId) {
                // Status 5 (Stock Opname non-SO-SALDO-AWAL) ber-batch
                $q->where(function ($op) use ($allPharmacyIds) {
                    $op->whereNotNull('items_log.batches_id')
                       ->whereIn('batches.pharmacy_id', $allPharmacyIds)
                       ->where('items_log.status', 5)
                       ->where(function ($t) {
                           $t->whereNull('items_log.type')->orWhere('items_log.type', '!=', 'SO-SALDO-AWAL');
                       });
                })
                // Log tanpa batches_id
                ->orWhere(function ($noBatch) use ($allPharmacyIds, $hasLogUserId) {
                    $noBatch->whereNull('items_log.batches_id')
                            ->whereIn('items_log.status', [1, 2, 3, 4, 5, 6, 7, 8, 9])
                            ->where(function ($nb) use ($allPharmacyIds, $hasLogUserId) {
                                if ($hasLogUserId) {
                                    $nb->whereIn('users.pharmacy_id', $allPharmacyIds)
                                       ->orWhereIn('items_log.status', [3, 4]);
                                } else {
                                    $nb->whereIn('items_log.status', [3, 4]);
                                }
                            });
                });
            })
            ->when($startDate, fn($q) => $q->whereDate('items_log.date', '>=', $startDate))
            ->when($endDate, fn($q) => $q->whereDate('items_log.date', '<=', $endDate))
            ->when($hasAnchor, function ($q) use ($anchorSub) {
                $q->leftJoinSub($anchorSub, 'anchor', 'anchor.medicine_id', '=', 'items_log.medicine_id')
                  ->whereRaw("DATE(items_log.date) > COALESCE(anchor.anchor_op_date, '1000-01-01')");
            })
            ->select([
                'items_log.medicine_id',
                'items_log.batches_id',
                $hasLogTxCode ? 'items_log.transaction_code' : DB::raw("NULL as transaction_code"),
                $hasLogUserId ? DB::raw('COALESCE(batches.pharmacy_id, users.pharmacy_id) as pharmacy_id') : 'batches.pharmacy_id',
                'items_log.status',
                'items_log.type',
                'items_log.qty',
                'items_log.qty_before',
                'items_log.qty_after',
                'items_log.total',
            ]);

        $unbatchedReturns = [];
        $unbatchedReturnBuyCodes = [];
        $unbatchedReturnSellCodes = [];

        foreach ($extraLogsQuery->cursor() as $log) {
            $st = (int) $log->status;
            if ($st === 5 && ($log->type ?? null) === 'SO-SALDO-AWAL') {
                continue;
            }
            if ($log->batches_id === null && in_array($st, [3, 4], true)) {
                $code = trim((string) ($log->transaction_code ?? ''));
                if ($code !== '') {
                    if ($st === 4) {
                        $unbatchedReturnBuyCodes[$code] = true;
                    } else {
                        $unbatchedReturnSellCodes[$code] = true;
                    }
                }
                $unbatchedReturns[] = $log;
                continue;
            }

            $pId = (int) $log->pharmacy_id;
            if (!in_array($pId, $allPharmacyIds, true)) {
                continue;
            }
            $qty = (int) $log->qty;
            $accumulateLogRow((int) $log->medicine_id, $pId, $st, abs($qty), $qty, $this->computeSignedLogDelta($log));
        }

        if (!empty($unbatchedReturns)) {
            $returnBuyPharmacyByCode = [];
            if (!empty($unbatchedReturnBuyCodes)) {
                $codes = array_keys($unbatchedReturnBuyCodes);
                if (Schema::hasTable('purchase_returns')) {
                    foreach (array_chunk($codes, 500) as $codeChunk) {
                        $prMap = DB::table('purchase_returns')
                            ->whereIn('return_no', $codeChunk)
                            ->whereNotNull('pharmacy_id')
                            ->pluck('pharmacy_id', 'return_no')
                            ->all();
                        foreach ($prMap as $k => $v) {
                            $returnBuyPharmacyByCode[$k] = (int) $v;
                        }
                    }
                }
                if (Schema::hasTable('receiving')) {
                    foreach (array_chunk($codes, 500) as $codeChunk) {
                        $recMap = DB::table('receiving')
                            ->whereIn('code', $codeChunk)
                            ->whereNotNull('pharmacy_id')
                            ->pluck('pharmacy_id', 'code')
                            ->all();
                        foreach ($recMap as $k => $v) {
                            $returnBuyPharmacyByCode[$k] ??= (int) $v;
                        }
                    }
                }
            }

            $returnSellPharmacyByCode = [];
            if (!empty($unbatchedReturnSellCodes) && Schema::hasTable('medicine_transactions')) {
                foreach (array_chunk(array_keys($unbatchedReturnSellCodes), 500) as $codeChunk) {
                    $mtMap = DB::table('medicine_transactions')
                        ->whereIn('transaction_code', $codeChunk)
                        ->whereNotNull('pharmacy_id')
                        ->pluck('pharmacy_id', 'transaction_code')
                        ->all();
                    foreach ($mtMap as $k => $v) {
                        $returnSellPharmacyByCode[$k] = (int) $v;
                    }
                }
            }

            foreach ($unbatchedReturns as $log) {
                $st = (int) $log->status;
                $pId = (int) $log->pharmacy_id;
                $txCode = trim((string) ($log->transaction_code ?? ''));
                if ($st === 4 && isset($returnBuyPharmacyByCode[$txCode])) {
                    $pId = $returnBuyPharmacyByCode[$txCode];
                } elseif ($st === 3 && isset($returnSellPharmacyByCode[$txCode])) {
                    $pId = $returnSellPharmacyByCode[$txCode];
                }
                if (!in_array($pId, $allPharmacyIds, true)) {
                    continue;
                }
                $qty = (int) $log->qty;
                $accumulateLogRow((int) $log->medicine_id, $pId, $st, abs($qty), $qty, $this->computeSignedLogDelta($log));
            }
            unset($unbatchedReturns, $unbatchedReturnBuyCodes, $unbatchedReturnSellCodes, $returnBuyPharmacyByCode, $returnSellPharmacyByCode);
        }

        // 5. Outbound Transfers / Mutations diagregasi di SQL (SUM + GROUP BY)
        $batchIds = (!$allMedicines && count($medicineIds) <= 500)
            ? Batches::whereIn('medicine_id', $medicineIds)->pluck('id')->all()
            : [];

        $transferQuery = DB::table('medicine_transfer_items as mti')
            ->join('medicine_transfers as mt', 'mt.id', '=', 'mti.medicine_transfer_id')
            ->leftJoin('batches as src_batches', 'src_batches.id', '=', 'mti.source_batches_id')
            ->leftJoin('batches as dst_batches', 'dst_batches.id', '=', 'mti.batches_id')
            ->when(!$allMedicines && !empty($batchIds), function ($q) use ($medicineIds, $batchIds) {
                $q->where(function ($sub) use ($medicineIds, $batchIds) {
                    $sub->whereIn('mti.source_batches_id', $batchIds)
                        ->orWhereIn('mti.batches_id', $batchIds)
                        ->orWhereIn('mti.requested_medicine_id', $medicineIds);
                });
            })
            ->where(function ($sq) use ($transferSourcePharmacyIds) {
                $sq->whereIn('mt.source_pharmacy_id', $transferSourcePharmacyIds)
                   ->orWhere(function ($sq2) use ($transferSourcePharmacyIds) {
                       $sq2->whereNull('mt.source_pharmacy_id')
                           ->whereIn('src_batches.pharmacy_id', $transferSourcePharmacyIds);
                   });
            })
            ->where('mt.status', '!=', 2)
            ->where(function ($q) {
                $q->whereNull('mt.is_request')
                  ->orWhere('mt.is_request', 0)
                  ->orWhere('mt.request_status', 1);
            })
            ->where('mt.code', 'not like', 'TRF-INIT%')
            ->where(function ($q) {
                $q->whereNull('mti.source_type')
                  ->orWhere('mti.source_type', '!=', 'retur_gudang');
            })
            ->whereRaw(
                'COALESCE(mt.destination_pharmacy_id, dst_batches.pharmacy_id, 0) != 0 AND COALESCE(mt.source_pharmacy_id, src_batches.pharmacy_id, 0) != COALESCE(mt.destination_pharmacy_id, dst_batches.pharmacy_id, 0)'
            )
            ->where(DB::raw('COALESCE(mti.original_qty, mti.qty)'), '>', 0);

        if ($canSeeWarehouse) {
            $transferQuery->whereRaw('COALESCE(mt.destination_pharmacy_id, dst_batches.pharmacy_id, 0) != ?', [$warehouseId]);
        }
        if ($startDate) {
            $transferQuery->whereDate('mt.created_at', '>=', $startDate);
        }
        if ($endDate) {
            $transferQuery->whereDate('mt.created_at', '<=', $endDate);
        }
        if ($hasAnchor) {
            $transferQuery
                ->leftJoinSub($anchorSub, 'anchor', 'anchor.medicine_id', '=', DB::raw('COALESCE(src_batches.medicine_id, dst_batches.medicine_id, mti.requested_medicine_id)'))
                ->whereRaw("DATE(mt.created_at) > COALESCE(anchor.anchor_op_date, '1000-01-01')");
        }

        $transfers = $transferQuery
            ->groupBy(
                DB::raw('COALESCE(src_batches.medicine_id, dst_batches.medicine_id, mti.requested_medicine_id)'),
                DB::raw('COALESCE(mt.destination_pharmacy_id, dst_batches.pharmacy_id)')
            )
            ->select([
                DB::raw('COALESCE(src_batches.medicine_id, dst_batches.medicine_id, mti.requested_medicine_id) as medicine_id'),
                DB::raw('COALESCE(mt.destination_pharmacy_id, dst_batches.pharmacy_id) as destination_pharmacy_id'),
                DB::raw('SUM(COALESCE(mti.original_qty, mti.qty)) as total_qty'),
            ])
            ->get();

        $aggTransfersPmi = [];
        $aggTransfersBranch = [];

        foreach ($transfers as $tr) {
            $mId = (int) ($tr->medicine_id ?? 0);
            if (!$mId) {
                continue;
            }
            $trQty = (int) round((float) $tr->total_qty);
            if ($canSeeWarehouse && (int) $tr->destination_pharmacy_id === $pmiPharmacyId) {
                $aggTransfersPmi[$mId] = ($aggTransfersPmi[$mId] ?? 0) + $trQty;
            } else {
                $aggTransfersBranch[$mId] = ($aggTransfersBranch[$mId] ?? 0) + $trQty;
            }
        }
        unset($transfers);

        // 5b. Inbound Transfers for Branch Mode diagregasi di SQL (SUM + GROUP BY)
        $aggTransfersIn = [];
        if (!$canSeeWarehouse) {
            $inboundQuery = DB::table('medicine_transfer_items as mti')
                ->join('medicine_transfers as mt', 'mt.id', '=', 'mti.medicine_transfer_id')
                ->leftJoin('batches as src_batches', 'src_batches.id', '=', 'mti.source_batches_id')
                ->leftJoin('batches as dst_batches', 'dst_batches.id', '=', 'mti.batches_id')
                ->when(!$allMedicines && !empty($batchIds), function ($q) use ($medicineIds, $batchIds) {
                    $q->where(function ($sub) use ($medicineIds, $batchIds) {
                        $sub->whereIn('mti.batches_id', $batchIds)
                            ->orWhereIn('mti.source_batches_id', $batchIds)
                            ->orWhereIn('mti.requested_medicine_id', $medicineIds);
                    });
                })
                ->where('mt.destination_pharmacy_id', $pharmacyId)
                ->where('mt.status', 1)
                ->where('mti.status', 1)
                ->where('mt.code', 'not like', 'TRF-INIT%')
                ->where(function ($q) {
                    $q->whereNull('mti.source_type')
                      ->orWhere('mti.source_type', '!=', 'retur_gudang');
                })
                ->whereRaw('COALESCE(mt.source_pharmacy_id, src_batches.pharmacy_id, 0) != 0')
                ->whereRaw('COALESCE(mt.source_pharmacy_id, src_batches.pharmacy_id, 0) != ?', [$pharmacyId])
                ->where(DB::raw('COALESCE(mti.original_qty, mti.qty)'), '>', 0);

            if ($startDate) {
                $inboundQuery->whereDate('mt.created_at', '>=', $startDate);
            }
            if ($endDate) {
                $inboundQuery->whereDate('mt.created_at', '<=', $endDate);
            }
            if ($hasAnchor) {
                $inboundQuery
                    ->leftJoinSub($anchorSub, 'anchor', 'anchor.medicine_id', '=', DB::raw('COALESCE(dst_batches.medicine_id, src_batches.medicine_id, mti.requested_medicine_id)'))
                    ->whereRaw("DATE(mt.created_at) > COALESCE(anchor.anchor_op_date, '1000-01-01')");
            }

            $inboundRows = $inboundQuery
                ->groupBy(DB::raw('COALESCE(dst_batches.medicine_id, src_batches.medicine_id, mti.requested_medicine_id)'))
                ->select([
                    DB::raw('COALESCE(dst_batches.medicine_id, src_batches.medicine_id, mti.requested_medicine_id) as medicine_id'),
                    DB::raw('SUM(COALESCE(mti.original_qty, mti.qty)) as total_qty'),
                ])
                ->get();

            foreach ($inboundRows as $tr) {
                $mId = (int) ($tr->medicine_id ?? 0);
                if (!$mId) {
                    continue;
                }
                $aggTransfersIn[$mId] = ($aggTransfersIn[$mId] ?? 0) + (int) round((float) $tr->total_qty);
            }
            unset($inboundRows);
        }

        // 6. Payment Methods (Keterangan) via cursor + early exit tanpa menampung seluruh riwayat di RAM
        $medicineIdSet = !$allMedicines ? array_flip(array_map('intval', $medicineIds)) : [];
        $targetCount = count($medicineIdSet);
        $paymentMethods = [];

        $paymentCursor = DB::table('receiving_items as ri')
            ->join('receiving_details as rd', 'rd.id', '=', 'ri.receiving_details_id')
            ->join('receiving as r', 'r.id', '=', 'rd.receiving_id')
            ->leftJoin('batches as b', 'b.id', '=', 'ri.batches_id')
            ->leftJoin('order_items as oi', 'oi.id', '=', 'ri.order_items_id')
            ->when(!$allMedicines && !empty($batchIds), function ($q) use ($medicineIds, $batchIds) {
                $q->where(function ($sub) use ($medicineIds, $batchIds) {
                    $sub->whereIn('ri.batches_id', $batchIds)
                        ->orWhereIn('oi.medicine_id', $medicineIds);
                });
            })
            ->where('r.pharmacy_id', $ordersPharmacyId)
            ->whereNotNull('rd.invoice_payment')
            ->when($endDate, fn($q) => $q->whereDate('rd.invoice_date', '<=', $endDate))
            ->select(
                DB::raw('COALESCE(b.medicine_id, oi.medicine_id) as medicine_id'),
                'rd.invoice_payment'
            )
            ->orderBy('rd.invoice_date', 'desc')
            ->orderBy('rd.id', 'desc')
            ->cursor();

        foreach ($paymentCursor as $pmRow) {
            $pmMedId = (int) ($pmRow->medicine_id ?? 0);
            if ($pmMedId <= 0 || isset($paymentMethods[$pmMedId])) {
                continue;
            }
            if (!$allMedicines && !isset($medicineIdSet[$pmMedId])) {
                continue;
            }
            $paymentMethods[$pmMedId] = $pmRow->invoice_payment;
            if (!$allMedicines && count($paymentMethods) >= $targetCount) {
                break;
            }
        }
        unset($batchIds, $medicineIdSet, $anchorSub);

        // 7. Assemble Metrics per Medicine
        $result = [];
        foreach ($medicineIds as $rawId) {
            $mId = (int) $rawId;
            $qtyStorage = $canSeeWarehouse ? (int) ($storageStockMap[$mId] ?? 0) : 0;
            $qtyCounter = (int) ($counterStockMap[$mId] ?? 0);
            $totalStok = $qtyStorage + $qtyCounter;

            $qtyOrdersGross = (int) ($aggOrdersGross[$mId] ?? 0);
            $qtyOrdersNet = (int) ($aggOrdersNet[$mId] ?? 0);
            $qtyReturnBuy = (int) ($aggReturnBuy[$mId] ?? 0);
            $qtyTransfersIn = (int) ($aggTransfersIn[$mId] ?? 0);
            $qtyMasuk = $canSeeWarehouse ? $qtyOrdersNet : ($qtyOrdersNet + $qtyTransfersIn);
            $qtyMasukGross = $canSeeWarehouse ? $qtyOrdersGross : ($qtyOrdersGross + $qtyTransfersIn);

            $qtySalesGross = (int) ($aggSalesGross[$mId] ?? 0);
            $qtySalesNet = (int) ($aggSalesNet[$mId] ?? 0);
            $qtyReturnSell = (int) ($aggReturnSell[$mId] ?? 0);
            $qtyTransfersPmi = (int) ($aggTransfersPmi[$mId] ?? 0);
            $qtyTransfersBranch = (int) ($aggTransfersBranch[$mId] ?? 0);
            $qtyTransferredTotal = $qtyTransfersPmi + $qtyTransfersBranch;

            $adjustments = (int) ($aggAdjustments[$mId] ?? 0);
            $qtyKeluar = $qtySalesNet + $qtyTransfersBranch;

            $medOpenings = $openingByMed[$mId] ?? null;
            if (!$hasDateFilter && $medOpenings !== null) {
                $anchorDate = $medOpenings['anchor_op_date'];
                $byPharm = $medOpenings['by_pharmacy'] ?? [];

                if ($canSeeWarehouse) {
                    $openGudang = (isset($byPharm[$warehouseId]) && $byPharm[$warehouseId]['op_date'] === $anchorDate)
                        ? $byPharm[$warehouseId]['qty_before']
                        : ($qtyStorage - (int) ($logDeltaByMedPharmacy[$mId][$warehouseId] ?? 0));

                    $openPmi = (isset($byPharm[$pmiPharmacyId]) && $byPharm[$pmiPharmacyId]['op_date'] === $anchorDate)
                        ? $byPharm[$pmiPharmacyId]['qty_before']
                        : ($qtyCounter - (int) ($logDeltaByMedPharmacy[$mId][$pmiPharmacyId] ?? 0));

                    $qtyStart = $openGudang + $openPmi;
                } else {
                    $qtyStart = isset($byPharm[$pharmacyId])
                        ? $byPharm[$pharmacyId]['qty_before']
                        : ($totalStok - $qtyMasuk + $qtyKeluar - $adjustments);
                }
            } else {
                $qtyStart = $totalStok - $qtyMasuk + $qtyKeluar - $adjustments;
            }

            $rawPayment = $paymentMethods[$mId] ?? null;
            $p = $rawPayment ? strtoupper(trim($rawPayment)) : null;
            $keterangan = ($p === 'TUNAI' || $p === 'CASH')
                ? 'Cash'
                : (($p === 'KREDIT') ? 'Kredit' : (($p === 'KONSINYASI') ? 'Konsinyasi' : ($p ? ucfirst(strtolower($p)) : '-')));

            $result[$mId] = [
                'qty_start' => $qtyStart,
                'qty_orders' => $qtyMasuk,
                'qty_orders_gross' => $qtyMasukGross,
                'qty_return_buy' => $qtyReturnBuy,
                'qty_sales' => $qtySalesNet,
                'qty_sales_gross' => $qtySalesGross,
                'qty_return_sell' => $qtyReturnSell,
                'qty_transferred_pmi' => $qtyTransfersPmi,
                'qty_transferred_branch' => $qtyTransfersBranch,
                'qty_transferred' => $qtyTransferredTotal,
                'qty_adjustments' => $adjustments,
                'qty_storage' => $qtyStorage,
                'qty_counter' => $qtyCounter,
                'qty_now' => $totalStok,
                'keterangan' => $keterangan,
            ];
        }

        return $result;
    }

    /**
     * Hitung peta stok positif terpisah (Gudang PMI vs Pelayanan PMI / Etalase Cabang)
     * menggunakan aturan Data Stok (abaikan baris/batch bersaldo minus).
     *
     * @param array<int|string> $medicineIds
     * @return array{is_warehouse: bool, warehouse_pharmacy_id: int, counter_pharmacy_id: int, storage: array<int, float|int>, counter: array<int, float|int>}
     */
    public function getSplitPositiveStockMaps(
        array $medicineIds,
        int $pharmacyId,
        bool $allMedicines = false,
        ?bool $isWarehouseOverride = null
    ): array {
        $warehouseId = (int) getWarehousePharmacyId();
        $pmiPharmacyId = 1;
        $canSeeWarehouse = $isWarehouseOverride !== null
            ? $isWarehouseOverride
            : (bool) canAccessWarehouseStock($pharmacyId);
        $counterPharmacyId = $canSeeWarehouse ? $pmiPharmacyId : $pharmacyId;
        $ids = array_values(array_unique(array_filter(array_map('intval', $medicineIds))));

        if (empty($ids) && !$allMedicines) {
            return [
                'is_warehouse' => $canSeeWarehouse,
                'warehouse_pharmacy_id' => $warehouseId,
                'counter_pharmacy_id' => $counterPharmacyId,
                'storage' => [],
                'counter' => [],
            ];
        }

        $storageStockMap = [];
        if ($canSeeWarehouse) {
            $storageStockMap = Batches::query()
                ->when(!$allMedicines, fn($q) => $q->whereIn('medicine_id', $ids))
                ->where('pharmacy_id', $warehouseId)
                ->whereRaw("CAST(REPLACE(COALESCE(NULLIF(stock, ''), '0'), ',', '.') AS DECIMAL(15, 2)) > 0")
                ->selectRaw("medicine_id, COALESCE(SUM(CAST(REPLACE(COALESCE(NULLIF(stock, ''), '0'), ',', '.') AS DECIMAL(15, 2))), 0) as total")
                ->groupBy('medicine_id')
                ->pluck('total', 'medicine_id')
                ->all();
        }

        $counterStockMap = MedicineTransferItems::join('batches', 'batches.id', '=', 'medicine_transfer_items.batches_id')
            ->when(!$allMedicines, fn($q) => $q->whereIn('batches.medicine_id', $ids))
            ->where('batches.pharmacy_id', $counterPharmacyId)
            ->where('medicine_transfer_items.status', 1)
            ->where('medicine_transfer_items.qty', '>', 0)
            ->where(function ($q) {
                $q->whereNull('medicine_transfer_items.source_type')
                    ->orWhere('medicine_transfer_items.source_type', '!=', 'retur_gudang');
            })
            ->selectRaw('batches.medicine_id, SUM(medicine_transfer_items.qty) as total')
            ->groupBy('batches.medicine_id')
            ->pluck('total', 'batches.medicine_id')
            ->all();

        return [
            'is_warehouse' => $canSeeWarehouse,
            'warehouse_pharmacy_id' => $warehouseId,
            'counter_pharmacy_id' => $counterPharmacyId,
            'storage' => $storageStockMap,
            'counter' => $counterStockMap,
        ];
    }

    private function computeSignedLogDelta(object $log): int
    {
        $st = (int) $log->status;
        $qty = (int) $log->qty;

        if ($st === 1 || $st === 4 || $st === 9) {
            return -abs($qty);
        }
        if ($st === 2 || $st === 3) {
            return abs($qty);
        }
        if ($st === 8) {
            return $qty;
        }
        if ($st === 5) {
            if ($log->total !== null && preg_match('/^[+-]?[0-9]+([.][0-9]+)?([eE][+-]?[0-9]+)?$/', trim((string) $log->total))) {
                return (int) $log->total;
            }
        }

        return (int) $log->qty_after - (int) $log->qty_before;
    }

    /**
     * Ambil daftar batch beserta stok akurat per obat untuk export Data Stok per batch.
     * - Mode 'batch_available': hanya batch berstok > 0 (dijamin penjumlahan sama dengan Data Stok).
     * - Mode 'batch_all': seluruh batch milik unit aktif (termasuk stok 0 & minus).
     *
     * @param array<int|string> $medicineIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function getBatchStockRows(
        array $medicineIds,
        int $pharmacyId,
        string $mode = 'batch_available',
        bool $allMedicines = false
    ): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $medicineIds))));
        if (empty($ids) && !$allMedicines) {
            return [];
        }

        $warehouseId = (int) getWarehousePharmacyId();
        $pmiPharmacyId = 1;
        $canSeeWarehouse = (bool) canAccessWarehouseStock($pharmacyId);
        $counterPharmacyId = $canSeeWarehouse ? $pmiPharmacyId : $pharmacyId;
        $onlyAvailable = ($mode === 'batch_available');
        $hasEtalasesTable = Schema::hasTable('etalases');
        $discountSchema = $this->getBatchDiscountSchemaFlags();

        $batchesByMed = [];

        $chunks = !empty($ids) ? array_chunk($ids, 500) : [null];
        foreach ($chunks as $chunkIds) {
            $chunkBatchesByMed = [];
            $chunkBatchIds = [];

            // 1. Gudang PMI (batches.stock, pharmacy_id = 9)
            if ($canSeeWarehouse) {
                $whRows = DB::table('batches as b')
                    ->where('b.pharmacy_id', $warehouseId)
                    ->when($chunkIds !== null, fn($q) => $q->whereIn('b.medicine_id', $chunkIds))
                    ->when($onlyAvailable, fn($q) => $q->whereRaw("CAST(REPLACE(COALESCE(NULLIF(b.stock, ''), '0'), ',', '.') AS DECIMAL(15, 3)) > 0"))
                    ->select(['b.id', 'b.medicine_id', 'b.name', 'b.expired_date', 'b.stock'])
                    ->get();

                foreach ($whRows as $row) {
                    $mId = (int) ($row->medicine_id ?? 0);
                    if ($mId <= 0) {
                        continue;
                    }
                    $normalized = str_replace(',', '.', trim((string) ($row->stock ?? '0')));
                    $qty = is_numeric($normalized) ? round((float) $normalized, 3) : 0.0;
                    if ($onlyAvailable && $qty <= 0) {
                        continue;
                    }

                    $bId = (int) $row->id;
                    $parsedEd = StockOpnameImportService::parseSmartExpiredDate($row->expired_date);
                    $edDisplay = $parsedEd
                        ? \Carbon\Carbon::parse($parsedEd)->format('d/m/Y')
                        : (trim((string) ($row->expired_date ?? '')) ?: '-');

                    $chunkBatchesByMed[$mId][] = [
                        'batch_id' => $bId,
                        'location' => 'Gudang PMI',
                        'location_order' => 1,
                        'etalase' => '-',
                        'batch_name' => trim((string) ($row->name ?? '')) !== '' ? (string) $row->name : '-',
                        'expired_date' => $edDisplay,
                        'sort_ed' => $parsedEd ?: '9999-12-31',
                        'qty' => $qty,
                    ];
                    if ($bId > 0) {
                        $chunkBatchIds[$bId] = $bId;
                    }
                }
                unset($whRows);
            }

            // 2. Pelayanan PMI (pharmacy_id = 1) atau Etalase Cabang (pharmacy_id = $pharmacyId) diagregasi di SQL
            $mtiQuery = DB::table('medicine_transfer_items as mti')
                ->join('batches as b', 'b.id', '=', 'mti.batches_id')
                ->where('b.pharmacy_id', $counterPharmacyId)
                ->when($chunkIds !== null, fn($q) => $q->whereIn('b.medicine_id', $chunkIds))
                ->where('mti.status', 1)
                ->where(function ($q) {
                    $q->whereNull('mti.source_type')
                        ->orWhere('mti.source_type', '!=', 'retur_gudang');
                });

            if ($onlyAvailable) {
                $mtiQuery->where('mti.qty', '>', 0);
            }

            if ($hasEtalasesTable) {
                $mtiQuery->leftJoin('etalases as e', 'e.id', '=', 'mti.etalases_id');
            }

            $mtiGroupCols = ['b.id', 'b.medicine_id', 'b.name', 'b.expired_date'];
            $mtiSelect = [
                'b.id as batch_id',
                'b.medicine_id',
                'b.name as batch_name',
                'b.expired_date',
                DB::raw('SUM(mti.qty) as sum_qty'),
            ];
            if ($hasEtalasesTable) {
                $mtiGroupCols[] = 'e.name';
                $mtiSelect[] = 'e.name as etalase_name';
            } else {
                $mtiSelect[] = DB::raw('NULL as etalase_name');
            }

            $mtiRows = $mtiQuery
                ->groupBy($mtiGroupCols)
                ->select($mtiSelect)
                ->get();

            $counterAgg = [];
            foreach ($mtiRows as $row) {
                $bId = (int) $row->batch_id;
                if (!isset($counterAgg[$bId])) {
                    $counterAgg[$bId] = [
                        'batch_id' => $bId,
                        'medicine_id' => (int) $row->medicine_id,
                        'batch_name' => $row->batch_name,
                        'expired_date' => $row->expired_date,
                        'qty' => 0.0,
                        'etalases' => [],
                    ];
                }
                $counterAgg[$bId]['qty'] += (float) ($row->sum_qty ?? 0);
                $etName = trim((string) ($row->etalase_name ?? ''));
                if ($etName !== '') {
                    $counterAgg[$bId]['etalases'][$etName] = true;
                }
            }
            unset($mtiRows);

            if (!$onlyAvailable) {
                $allCounterBatches = DB::table('batches as b')
                    ->where('b.pharmacy_id', $counterPharmacyId)
                    ->when($chunkIds !== null, fn($q) => $q->whereIn('b.medicine_id', $chunkIds))
                    ->select(['b.id as batch_id', 'b.medicine_id', 'b.name as batch_name', 'b.expired_date'])
                    ->get();

                foreach ($allCounterBatches as $cb) {
                    $bId = (int) $cb->batch_id;
                    if (!isset($counterAgg[$bId])) {
                        $counterAgg[$bId] = [
                            'batch_id' => $bId,
                            'medicine_id' => (int) $cb->medicine_id,
                            'batch_name' => $cb->batch_name,
                            'expired_date' => $cb->expired_date,
                            'qty' => 0.0,
                            'etalases' => [],
                        ];
                    }
                }
                unset($allCounterBatches);
            }

            $counterLocationLabel = $canSeeWarehouse ? 'Pelayanan PMI' : 'Etalase';
            foreach ($counterAgg as $agg) {
                $qty = round((float) $agg['qty'], 3);
                if ($onlyAvailable && $qty <= 0) {
                    continue;
                }
                $mId = (int) $agg['medicine_id'];
                if ($mId <= 0) {
                    continue;
                }

                $parsedEd = StockOpnameImportService::parseSmartExpiredDate($agg['expired_date']);
                $edDisplay = $parsedEd
                    ? \Carbon\Carbon::parse($parsedEd)->format('d/m/Y')
                    : (trim((string) ($agg['expired_date'] ?? '')) ?: '-');

                $bId = (int) $agg['batch_id'];
                $etalaseNames = array_keys($agg['etalases']);
                $chunkBatchesByMed[$mId][] = [
                    'batch_id' => $bId,
                    'location' => $counterLocationLabel,
                    'location_order' => 2,
                    'etalase' => !empty($etalaseNames) ? implode(', ', $etalaseNames) : '-',
                    'batch_name' => trim((string) ($agg['batch_name'] ?? '')) !== '' ? (string) $agg['batch_name'] : '-',
                    'expired_date' => $edDisplay,
                    'sort_ed' => $parsedEd ?: '9999-12-31',
                    'qty' => $qty,
                ];
                if ($bId > 0) {
                    $chunkBatchIds[$bId] = $bId;
                }
            }
            unset($counterAgg);

            $discByBatch = !empty($chunkBatchIds)
                ? $this->resolveBatchBuyDiscounts(array_values($chunkBatchIds), $discountSchema)
                : [];
            foreach ($chunkBatchesByMed as $mId => $chunkMedBatches) {
                foreach ($chunkMedBatches as $entry) {
                    $entryBatchId = (int) ($entry['batch_id'] ?? 0);
                    $entry['buy_discount_percent'] = ($entryBatchId > 0 && array_key_exists($entryBatchId, $discByBatch))
                        ? $discByBatch[$entryBatchId]
                        : null;
                    $batchesByMed[$mId][] = $entry;
                }
            }
            unset($chunkBatchesByMed, $chunkBatchIds, $discByBatch);
        }

        foreach ($batchesByMed as $mId => &$rows) {
            usort($rows, function (array $a, array $b) {
                return [
                    $a['location_order'],
                    $a['sort_ed'],
                    mb_strtolower($a['batch_name']),
                    $a['batch_id'],
                ] <=> [
                    $b['location_order'],
                    $b['sort_ed'],
                    mb_strtolower($b['batch_name']),
                    $b['batch_id'],
                ];
            });
        }
        unset($rows);

        return $batchesByMed;
    }

    /**
     * Periksa ketersediaan tabel/kolom receiving_items dan relasi mutasi untuk kalkulasi diskon beli per batch.
     *
     * @return array<string, bool>
     */
    private function getBatchDiscountSchemaFlags(): array
    {
        if (!Schema::hasTable('receiving_items')) {
            return ['enabled' => false];
        }

        $hasDiscount = Schema::hasColumn('receiving_items', 'discount');
        $hasExtraDiscount = Schema::hasColumn('receiving_items', 'extra_discount');
        if (!$hasDiscount && !$hasExtraDiscount) {
            return ['enabled' => false];
        }

        $hasOrderItems = Schema::hasTable('order_items');

        return [
            'enabled' => true,
            'ri_batches_id' => Schema::hasColumn('receiving_items', 'batches_id'),
            'ri_discount' => $hasDiscount,
            'ri_extra_discount' => $hasExtraDiscount,
            'ri_qty_received' => Schema::hasColumn('receiving_items', 'qty_received'),
            'ri_qty' => Schema::hasColumn('receiving_items', 'qty'),
            'ri_raw_price' => Schema::hasColumn('receiving_items', 'raw_price'),
            'ri_order_items_id' => Schema::hasColumn('receiving_items', 'order_items_id'),
            'oi_price' => $hasOrderItems && Schema::hasColumn('order_items', 'price'),
            'mti_receiving_items_id' => Schema::hasColumn('medicine_transfer_items', 'receiving_items_id'),
            'mti_source_batches_id' => Schema::hasColumn('medicine_transfer_items', 'source_batches_id'),
        ];
    }

    /**
     * Resolve persentase diskon beli (`discount` + `extra_discount`) per batch ID dalam satu chunk.
     * Mendukung pembelian langsung (`receiving_items.batches_id`), pembelian cabang/pelayanan (`mti.receiving_items_id`),
     * dan mutasi antar unit (`mti.source_batches_id` hingga 4 hop) tanpa query N+1.
     *
     * @param array<int> $batchIds
     * @param array<string, bool> $schema
     * @return array<int, float>
     */
    private function resolveBatchBuyDiscounts(array $batchIds, array $schema): array
    {
        if (empty($schema['enabled']) || empty($batchIds)) {
            return [];
        }

        $targetIds = array_values(array_unique(array_filter(array_map('intval', $batchIds), fn($id) => $id > 0)));
        if (empty($targetIds)) {
            return [];
        }

        $riSelect = ['ri.id'];
        if ($schema['ri_batches_id']) {
            $riSelect[] = 'ri.batches_id';
        }
        $riSelect[] = $schema['ri_discount'] ? 'ri.discount' : DB::raw('0 as discount');
        $riSelect[] = $schema['ri_extra_discount'] ? 'ri.extra_discount' : DB::raw('0 as extra_discount');
        $riSelect[] = $schema['ri_qty_received'] ? 'ri.qty_received' : DB::raw('0 as qty_received');
        $riSelect[] = $schema['ri_qty'] ? 'ri.qty' : DB::raw('0 as qty');
        $riSelect[] = $schema['ri_raw_price'] ? 'ri.raw_price' : DB::raw('NULL as raw_price');
        $useOiJoin = $schema['ri_order_items_id'] && $schema['oi_price'];
        $riSelect[] = $useOiJoin ? 'oi.price as order_item_price' : DB::raw('NULL as order_item_price');

        $buildRiQuery = function () use ($useOiJoin) {
            $q = DB::table('receiving_items as ri');
            if ($useOiJoin) {
                $q->leftJoin('order_items as oi', 'oi.id', '=', 'ri.order_items_id');
            }
            return $q;
        };

        $resolvedByNode = [];
        $visitedNodes = [];
        $parentOf = [];
        $frontier = $targetIds;

        for ($hop = 0; $hop < 4 && !empty($frontier); $hop++) {
            $currentFrontier = [];
            foreach ($frontier as $id) {
                if (!isset($visitedNodes[$id])) {
                    $visitedNodes[$id] = true;
                    $currentFrontier[] = $id;
                }
            }
            if (empty($currentFrontier)) {
                break;
            }

            // 1. Cek receiving_items.batches_id secara langsung
            if ($schema['ri_batches_id']) {
                foreach (array_chunk($currentFrontier, 500) as $subIds) {
                    $riRows = $buildRiQuery()
                        ->whereIn('ri.batches_id', $subIds)
                        ->orderByDesc('ri.id')
                        ->select($riSelect)
                        ->get();

                    foreach ($riRows as $riRow) {
                        $bId = (int) ($riRow->batches_id ?? 0);
                        if ($bId > 0 && !array_key_exists($bId, $resolvedByNode)) {
                            $resolvedByNode[$bId] = $this->calculateReceivingDiscountPercent($riRow);
                        }
                    }
                    unset($riRows);
                }
            }

            $unresolved = array_values(array_filter(
                $currentFrontier,
                fn($id) => !array_key_exists($id, $resolvedByNode)
            ));

            if (empty($unresolved) || (!$schema['mti_receiving_items_id'] && !$schema['mti_source_batches_id'])) {
                break;
            }

            // 2. Telusuri provenance via medicine_transfer_items (`receiving_items_id` atau `source_batches_id`)
            $directRiByBatch = [];
            $mtiSelect = ['mti.id', 'mti.batches_id'];
            if ($schema['mti_receiving_items_id']) {
                $mtiSelect[] = 'mti.receiving_items_id';
            }
            if ($schema['mti_source_batches_id']) {
                $mtiSelect[] = 'mti.source_batches_id';
            }

            foreach (array_chunk($unresolved, 500) as $subIds) {
                $mtiRows = DB::table('medicine_transfer_items as mti')
                    ->whereIn('mti.batches_id', $subIds)
                    ->where('mti.status', 1)
                    ->where(function ($q) {
                        $q->whereNull('mti.source_type')
                            ->orWhere('mti.source_type', '!=', 'retur_gudang');
                    })
                    ->where(function ($q) use ($schema) {
                        if ($schema['mti_receiving_items_id']) {
                            $q->orWhereNotNull('mti.receiving_items_id');
                        }
                        if ($schema['mti_source_batches_id']) {
                            $q->orWhere(function ($src) {
                                $src->whereNotNull('mti.source_batches_id')
                                    ->whereColumn('mti.source_batches_id', '!=', 'mti.batches_id');
                            });
                        }
                    })
                    ->orderByDesc('mti.id')
                    ->select($mtiSelect)
                    ->get();

                foreach ($mtiRows as $mtiRow) {
                    $bId = (int) ($mtiRow->batches_id ?? 0);
                    if ($bId <= 0 || isset($directRiByBatch[$bId]) || isset($parentOf[$bId])) {
                        continue;
                    }

                    $riId = $schema['mti_receiving_items_id'] ? (int) ($mtiRow->receiving_items_id ?? 0) : 0;
                    if ($riId > 0) {
                        $directRiByBatch[$bId] = $riId;
                        continue;
                    }

                    $srcId = $schema['mti_source_batches_id'] ? (int) ($mtiRow->source_batches_id ?? 0) : 0;
                    if ($srcId > 0 && $srcId !== $bId) {
                        $parentOf[$bId] = $srcId;
                    }
                }
                unset($mtiRows);
            }

            // 3. Ambil receiving_items untuk mti.receiving_items_id
            if (!empty($directRiByBatch)) {
                $riIdsToFetch = array_values(array_unique(array_values($directRiByBatch)));
                $riPercentById = [];
                foreach (array_chunk($riIdsToFetch, 500) as $subRiIds) {
                    $riRows = $buildRiQuery()
                        ->whereIn('ri.id', $subRiIds)
                        ->select($riSelect)
                        ->get();
                    foreach ($riRows as $riRow) {
                        $riPercentById[(int) $riRow->id] = $this->calculateReceivingDiscountPercent($riRow);
                    }
                    unset($riRows);
                }

                foreach ($directRiByBatch as $bId => $riId) {
                    if (array_key_exists($riId, $riPercentById)) {
                        $resolvedByNode[$bId] = $riPercentById[$riId];
                    }
                }
                unset($riIdsToFetch, $riPercentById);
            }

            $nextFrontier = [];
            foreach ($unresolved as $uId) {
                if (isset($parentOf[$uId])) {
                    $pId = $parentOf[$uId];
                    if (array_key_exists($pId, $resolvedByNode)) {
                        $resolvedByNode[$uId] = $resolvedByNode[$pId];
                    } elseif (!isset($visitedNodes[$pId])) {
                        $nextFrontier[] = $pId;
                    }
                }
            }

            $frontier = array_values(array_unique($nextFrontier));
            unset($directRiByBatch, $nextFrontier, $unresolved);
        }

        if (!empty($parentOf)) {
            for ($pass = 0; $pass < 4; $pass++) {
                $changed = false;
                foreach ($parentOf as $childId => $parentId) {
                    if (!array_key_exists($childId, $resolvedByNode) && array_key_exists($parentId, $resolvedByNode)) {
                        $resolvedByNode[$childId] = $resolvedByNode[$parentId];
                        $changed = true;
                    }
                }
                if (!$changed) {
                    break;
                }
            }
        }

        $result = [];
        foreach ($targetIds as $tId) {
            if (array_key_exists($tId, $resolvedByNode)) {
                $result[$tId] = $resolvedByNode[$tId];
            }
        }
        unset($resolvedByNode, $parentOf, $visitedNodes);

        return $result;
    }

    /**
     * Hitung persentase efektif diskon beli (`discount` + `extra_discount`), mendukung persentase (<= 100) maupun nominal (> 100).
     */
    private function calculateReceivingDiscountPercent(object $riRow): float
    {
        $toNum = static function ($val): float {
            if ($val === null || $val === '') {
                return 0.0;
            }
            $cleaned = str_replace([',', '%'], ['.', ''], trim((string) $val));
            return is_numeric($cleaned) ? (float) $cleaned : 0.0;
        };

        $qtyReceived = $toNum($riRow->qty_received ?? null);
        $qty = $qtyReceived > 0 ? $qtyReceived : $toNum($riRow->qty ?? null);
        $rawPrice = $toNum($riRow->raw_price ?? null);
        if ($rawPrice <= 0) {
            $rawPrice = $toNum($riRow->order_item_price ?? null);
        }

        $gross = $qty * $rawPrice;
        $disc = $toNum($riRow->discount ?? null);
        $extraDisc = $toNum($riRow->extra_discount ?? null);

        if ($gross > 0) {
            $nomDisc = ($disc > 0 && $disc <= 100) ? ($gross * $disc / 100) : max(0.0, $disc);
            $nomExtraDisc = ($extraDisc > 0 && $extraDisc <= 100) ? ($gross * $extraDisc / 100) : max(0.0, $extraDisc);
            $nominal = round($nomDisc + $nomExtraDisc, 2);
            return round(($nominal / $gross) * 100, 2);
        }

        $pctOnly = (($disc > 0 && $disc <= 100) ? $disc : 0.0)
            + (($extraDisc > 0 && $extraDisc <= 100) ? $extraDisc : 0.0);

        return round($pctOnly, 2);
    }
}


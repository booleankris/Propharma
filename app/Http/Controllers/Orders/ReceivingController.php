<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Models\Batches;
use App\Models\Creditor;
use App\Models\ItemsLog;
use App\Models\MedicinePriceHistory;
use App\Models\Medicines;
use App\Models\MedicineTransferItems;
use App\Models\MedicineTransfers;
use App\Models\Order;
use App\Models\OrderItems;
use App\Models\PurchaseReturn;
use App\Models\Receiving;
use App\Models\ReceivingDetails;
use App\Models\ReceivingInvoiceRevision;
use App\Models\ReceivingItems;
use App\Models\Transfers;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Support\ReceivingInvoiceTotals;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use DataTables;
use Form;
use App\Exports\Orders\BuyPriceHistoryExport;
use App\Exports\Orders\PriceHistoryExport;
use App\Jobs\ProcessBuyPriceHistoryExport;
use App\Models\ExportJob;
use App\Services\StockLedgerService;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ReceivingController extends Controller
{
    public function createReceiving(Request $request)
    {
        $now = Carbon::now()->format('d/m/Y');

        $transaction = Receiving::where('pharmacy_id', getPurchasingPharmacyId())
            ->where('status', 0)
            ->first();

        if ($transaction) {
            $receiving_id = $transaction->id;
            $receiving_code = $transaction->code;
            $order_code = $transaction->code;
            $order_id = null;
            $d_price = 0;
            $d_ppn = 0;
            $d_total = 0;
            $datenow = Carbon::now()->format('Y-m-d');
            $creditorOption = collect();
            $allFakturs = collect();

            /*
             * Check if this in-progress receiving already has items
             * linked to a purchase order, traversing:
             * receiving → receiving_details → receiving_items → order_items → orders
             */
            $order_exist = Order::whereHas('order_items.receivingItems.receiving_details.receiving', function ($q) use ($transaction) {
                $q->where('id', $transaction->id);
            })
                ->where('status', '!=', 2)  // not yet completed order
                ->first();

            $hasSavedBatches = \App\Models\ReceivingItems::whereHas('receiving_details', fn($q) => $q->where('receiving_id', $transaction->id))
                ->whereNotNull('batches_id')
                ->exists();
            $draftFakturSummaries = [];

            return view('orders.receiving', compact('order_code', 'transaction', 'now', 'order_exist', 'receiving_id', 'receiving_code', 'order_id', 'd_price', 'd_ppn', 'd_total', 'datenow', 'creditorOption', 'allFakturs', 'hasSavedBatches', 'draftFakturSummaries'));
        } else {
            $receiving_code = $this->generateReceivingCode();

            try {
                DB::beginTransaction();

                $transaction = Receiving::create([
                    'pharmacy_id' => getActivePharmacyId(),
                    'code' => $receiving_code,
                    'date' => $now,
                    'status' => 0,
                ]);

                DB::commit();
                return redirect()->route('receiving.create');
            } catch (\Exception $e) {
                DB::rollBack();
                return redirect()->back()->with('message', 'Gagal Menyimpan! ' . $e->getMessage());
            }
        }
    }

    public function generateItemsLogCode()
    {
        $now = Carbon::now();
        $prefix = $now->format('ym') . 'LOG-';

        $codes = ItemsLog::where('code', 'like', "{$prefix}%")->pluck('code');

        $maxNumber = 0;
        foreach ($codes as $c) {
            $parts = explode('LOG-', (string)$c);
            $val = (int) ($parts[1] ?? substr($c, -4));
            if ($val > $maxNumber) {
                $maxNumber = $val;
            }
        }

        $nextNumber = $maxNumber + 1;
        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    public function searchBPBA(Request $request)
    {
        $search = $request->search;

        $data = Order::with([
            'order_items.medicines.factory'
        ])
            ->where(function ($q) use ($search) {
                $q
                    ->where('id', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
                $q->where('status', '!=', 2);
            })
            ->paginate(10);

        $data->getCollection()->transform(function ($order) {
            return [
                'id' => $order->id,
                'code' => $order->code,
                'items' => $order->order_items,
            ];
        });

        return response()->json($data);
    }

    public function searchReceiving(Request $request)
    {
        $search = $request->search;

        $order = Order::with('receiving')->where('code', $search)->first();
        if (!$order) {
            return response()->json(null);
        }

        return response()->json($order->receiving);
    }

    public function getOrderItems(Request $request)
    {
        $ordersid = $request->order_id;
        $creditorCode = $request->creditor_code;
        $searchMedicine = $request->search_medicine ?? $request->input('search.value');

        if (!$ordersid || !$creditorCode) {
            return DataTables::of(collect())->make(true);
        }

        $orderItems = OrderItems::query()
            ->with([
                'medicines.creditors',
                'creditors',
                'receivingItems.locations',
                'receivingItems.etalases',
                'receivingItems.receiving_details'
            ])
            ->withSum('receivingItems as qty_received_total', 'qty_received')
            ->whereHas('orders', fn($q) => $q->where('id', $ordersid))
            ->where('creditor_code', $creditorCode)
            ->when($searchMedicine, function ($q) use ($searchMedicine) {
                $q->whereHas('medicines', function ($mq) use ($searchMedicine) {
                    $mq
                        ->where('name', 'like', '%' . $searchMedicine . '%')
                        ->orWhere('code', 'like', '%' . $searchMedicine . '%');
                });
            })
            ->get();

        $rows = collect();

        foreach ($orderItems as $orderItem) {
            $qtyReceived = $orderItem->qty_received_total ?? 0;
            $qtyRemaining = max(0, $orderItem->quantity - $qtyReceived);
            if ((float) $orderItem->quantity <= 0 && $orderItem->original_quantity !== null && $orderItem->receivingItems->isEmpty()) {
                continue;
            }
            $creditorPpn = $orderItem->creditors?->ppn_type ?? 'TANPA';

            $medCred = $orderItem->medicines?->creditors?->firstWhere('code', $creditorCode) ?? $orderItem->medicines?->creditors?->first();
            $pbfDiscRaw = floatval($medCred?->pivot?->discount ?? 0);
            $pbfDiscStr = ($pbfDiscRaw > 0) ? (($pbfDiscRaw == (int) $pbfDiscRaw ? (int) $pbfDiscRaw : $pbfDiscRaw) . '%') : '0%';

            if ($orderItem->receivingItems->isEmpty()) {
                $rawPrice = floatval($orderItem->price ?? 0);
                $line = self::computeReceivingLineAmounts(
                    floatval($orderItem->quantity ?? 0),
                    $rawPrice,
                    floatval($orderItem->discount ?? 0),
                    floatval($orderItem->extra_discount ?? 0),
                    $creditorPpn
                );

                $rows->push([
                    'id' => $orderItem->id,
                    'order_id' => $orderItem->order_id,
                    'medicine_id' => $orderItem->medicine_id,
                    'medicines' => $orderItem->medicines,
                    'het_price' => floatval($orderItem->medicines?->het_price ?? 0),
                    'het_price_formatted' => floatval($orderItem->medicines?->het_price ?? 0) > 0 ? ('Rp ' . number_format($orderItem->medicines->het_price, 0, ',', '.')) : '-',
                    'quantity' => $orderItem->quantity,
                    'qty_received' => 0,
                    'qty_remaining' => $orderItem->quantity,
                    'raw_price' => $rawPrice,
                    'pack' => $orderItem->pack,
                    'price' => 'Rp ' . number_format($line['hna'], 0, ',', '.'),
                    'price_ppn' => 'Rp ' . number_format($line['harga_ppn'], 0, ',', '.'),
                    'creditor_discount' => $pbfDiscStr,
                    'pbf_discount_raw' => $pbfDiscRaw,
                    'total' => 'Rp ' . number_format($line['total'], 0, ',', '.'),
                    'receiving_items' => null,
                    'creditor_code' => $creditorCode,
                ]);
            } else {
                foreach ($orderItem->receivingItems as $batch) {
                    $ppnType = strtoupper(trim($batch->receiving_details?->invoice_ppn ?? $creditorPpn));
                    $activePrice = floatval($batch->raw_price ?? $orderItem->price ?? 0);
                    $line = self::computeReceivingLineAmounts(
                        floatval($batch->qty_received ?? 0),
                        $activePrice,
                        floatval($batch->discount ?? 0),
                        floatval($batch->extra_discount ?? 0),
                        $ppnType
                    );

                    $rows->push([
                        'id' => $orderItem->id,
                        'order_id' => $orderItem->order_id,
                        'medicine_id' => $orderItem->medicine_id,
                        'medicines' => $orderItem->medicines,
                        'het_price' => floatval($orderItem->medicines?->het_price ?? 0),
                        'het_price_formatted' => floatval($orderItem->medicines?->het_price ?? 0) > 0 ? ('Rp ' . number_format($orderItem->medicines->het_price, 0, ',', '.')) : '-',
                        'quantity' => $orderItem->quantity,
                        'qty_received' => $batch->qty_received,
                        'qty_remaining' => $qtyRemaining,
                        'raw_price' => $activePrice,
                        'pack' => $orderItem->pack,
                        'price' => 'Rp ' . number_format($line['hna'], 0, ',', '.'),
                        'price_ppn' => 'Rp ' . number_format($line['harga_ppn'], 0, ',', '.'),
                        'creditor_discount' => $pbfDiscStr,
                        'pbf_discount_raw' => $pbfDiscRaw,
                        'total' => 'Rp ' . number_format($line['total'], 0, ',', '.'),
                        'receiving_items' => $batch,
                        'creditor_code' => $creditorCode,
                    ]);
                }
            }
        }

        return DataTables::of($rows)
            ->addIndexColumn()
            ->make(true);
    }

    public function searchReceivingDetails(Request $request)
    {
        $query = ReceivingDetails::where('id', $request->detail_id)->first();
        $creditor_code = $query->creditor_code;

        // $query = ReceivingDetails::whereHas('receiving_items.order_items', function ($query) use ($orderid) {
        //     $query->where('order_id', $orderid);
        // })->where('creditor_code', $creditor_code)->first();
        $creditor = Creditor::where('code', $creditor_code)->first();
        return response()->json([
            'query' => $query,
            'creditor' => $creditor
        ]);
    }

    public function selectCreditors(Request $request)
    {
        $orderid = $request->orderid;
        $creditor_code = $request->creditor_code;

        $query = ReceivingDetails::whereHas('receiving_items.order_items', function ($query) use ($orderid) {
            $query->where('order_id', $orderid);
        })->where('creditor_code', $creditor_code)->first();
        $creditor = Creditor::where('code', $creditor_code)->first();
        return response()->json([
            'query' => $query,
            'creditor' => $creditor
        ]);
    }

    public function history(Request $request)
    {
        $canSwitchBranch = hasFeatureAccess('branch.switch_and_filter', ['HO', 'administrator', 'General Manager', 'Koordinator', 'koordinator']);
        $activePharmacyId = (int) (getActivePharmacyId() ?: (auth()->user()?->pharmacy_id ?: 1));
        $pharmacies = $this->getSelectablePharmacies($activePharmacyId);
        $defaultPharmacyFilter = ($canSwitchBranch && !session()->has('ho_pharmacy_id'))
            ? 'all'
            : (string) $activePharmacyId;

        return view('orders.history', compact('pharmacies', 'canSwitchBranch', 'activePharmacyId', 'defaultPharmacyFilter'));
    }

    public function buyPriceHistory(Request $request)
    {
        $canUpdateMaster = auth()->user() && hasFeatureAccess('receiving.update_master_price', ['General Manager', 'operator', 'Operator', 'administrator', 'HO']);
        $canSwitchBranch = hasFeatureAccess('branch.switch_and_filter', ['HO', 'administrator', 'General Manager', 'Koordinator', 'koordinator']);
        $activePharmacyId = (int) (getActivePharmacyId() ?: (auth()->user()?->pharmacy_id ?: 1));
        $pharmacies = $this->getSelectablePharmacies($activePharmacyId);
        $defaultPharmacyFilter = ($canSwitchBranch && !session()->has('ho_pharmacy_id'))
            ? 'all'
            : (string) $activePharmacyId;

        return view('orders.buy_price_history', compact('canUpdateMaster', 'pharmacies', 'canSwitchBranch', 'activePharmacyId', 'defaultPharmacyFilter'));
    }

    private function getSelectablePharmacies(int $activePharmacyId)
    {
        return \App\Models\Pharmacies::query()
            ->where(function ($q) use ($activePharmacyId) {
                $q->whereIn('id', [1, 9, 2, 3, 4, 5])
                    ->orWhere('id', $activePharmacyId);
            })
            ->orderByRaw('CASE id WHEN 1 THEN 1 WHEN 9 THEN 2 WHEN 2 THEN 3 WHEN 3 THEN 4 WHEN 4 THEN 5 WHEN 5 THEN 6 ELSE 7 END')
            ->orderBy('id')
            ->get(['id', 'name']);
    }

    public function orderhistory(Request $request)
    {
        return view('orders.orderhistory');
    }

    public function printSPBFinal($orderId)
    {
        set_time_limit(0);
        ini_set('memory_limit', '-1');

        // Release session lock early — prevents blocking other requests from same user
        if (session()->isStarted()) {
            session()->save();
        }
        $date = Carbon::now()->translatedFormat('d F Y');
        $order = Order::with([
            'pharmacy',
            'order_items.receivingItems',
            'order_items.receivingItems.receiving_details',
            'order_items.medicines',
            'order_items.medicines.creditors',
            'order_items.creditors',
            'order_items.medicines.factory',
            'order_items.medicines.category',
            'order_items.medicines.composition',
        ])->findOrFail($orderId);

        $activePharmacyId = getActivePharmacyId();
        $targetPharmacyId = (isWarehousePharmacy($activePharmacyId) || isWarehousePharmacy($order->pharmacy_id)) ? 1 : ($activePharmacyId ?? $order->pharmacy_id);
        $pharmacy = \App\Models\Pharmacies::find($targetPharmacyId) ?? $order->pharmacy;

        $grouped = $order->order_items->groupBy(function ($item) {
            $rawType = strtoupper(trim($item->medicines->type ?? 'REGULER'));
            if ($rawType === 'NARKOTIKA') {
                return 'NARKOTIKA_' . $item->id;
            }
            if ($rawType === 'PREKURSOR') {
                return 'PREKURSOR';
            }
            if ($rawType === 'PSIKOTROPIKA') {
                return 'PSIKOTROPIKA';
            }
            if ($rawType === 'OBAT-OBAT TERTENTU (OOT)' || $rawType === 'OBAT TERTENTU' || $rawType === 'OOT') {
                return 'OBAT-OBAT TERTENTU (OOT)';
            }
            return 'REGULER';
        })->map(function ($perCreditor) {
            return $perCreditor->groupBy('creditor_code')->sortBy(function ($items) {
                return $items->first()->order_items_code ?? '';
            });
        });

        $logoPath = $pharmacy->logo && file_exists(public_path('img/' . $pharmacy->logo))
            ? public_path('img/' . $pharmacy->logo)
            : public_path('img/logo-shb.png');
        $logoBase64 = imageToBase64($logoPath, 80);

        $sigPath = $pharmacy->signature && file_exists(public_path('img/' . $pharmacy->signature))
            ? public_path('img/' . $pharmacy->signature)
            : null;
        $signatureBase64 = $sigPath ? imageToBase64($sigPath, 70) : null;

        $pdf = Pdf::loadView('orders.printSPBFinal', compact('order', 'date', 'grouped', 'pharmacy', 'logoBase64', 'signatureBase64'))
            ->setPaper([0, 0, 396, 612])
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'isFontSubsettingEnabled' => true,
                'dpi' => 96,
                'defaultFont' => 'sans-serif'
            ]);

        $pdfContent = $pdf->output();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'spbf_') . '.pdf';
        file_put_contents($tmpFile, $pdfContent);

        return response()->file($tmpFile, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"SPBFINAL-{$order->code}.pdf\"",
        ])->deleteFileAfterSend(true);
    }

    public function printSPBFinalByCreditor($orderId, $creditorCode)
    {
        set_time_limit(0);
        ini_set('memory_limit', '-1');

        // Release session lock early — prevents blocking other requests from same user
        if (session()->isStarted()) {
            session()->save();
        }
        $date = Carbon::now()->translatedFormat('d F Y');
        $order = Order::with([
            'pharmacy',
            'order_items' => function ($q) use ($creditorCode) {
                $q->where('creditor_code', $creditorCode);
            },
            'order_items.receivingItems',
            'order_items.receivingItems.receiving_details',
            'order_items.medicines',
            'order_items.medicines.creditors',
            'order_items.creditors',
            'order_items.medicines.factory',
            'order_items.medicines.category',
            'order_items.medicines.composition',
        ])->findOrFail($orderId);

        $activePharmacyId = getActivePharmacyId();
        $targetPharmacyId = (isWarehousePharmacy($activePharmacyId) || isWarehousePharmacy($order->pharmacy_id)) ? 1 : ($activePharmacyId ?? $order->pharmacy_id);
        $pharmacy = \App\Models\Pharmacies::find($targetPharmacyId) ?? $order->pharmacy;

        $grouped = $order->order_items->groupBy(function ($item) {
            $rawType = strtoupper(trim($item->medicines->type ?? 'REGULER'));
            if ($rawType === 'NARKOTIKA') {
                return 'NARKOTIKA_' . $item->id;
            }
            if ($rawType === 'PREKURSOR') {
                return 'PREKURSOR';
            }
            if ($rawType === 'PSIKOTROPIKA') {
                return 'PSIKOTROPIKA';
            }
            if ($rawType === 'OBAT-OBAT TERTENTU (OOT)' || $rawType === 'OBAT TERTENTU' || $rawType === 'OOT') {
                return 'OBAT-OBAT TERTENTU (OOT)';
            }
            return 'REGULER';
        })->map(function ($perCreditor) {
            return $perCreditor->groupBy('creditor_code')->sortBy(function ($items) {
                return $items->first()->order_items_code ?? '';
            });
        });

        $receivingDetail = \App\Models\ReceivingDetails::where('sp_code', $order->order_items->first()->order_items_code)
            ->first();

        $logoPath = $pharmacy->logo && file_exists(public_path('img/' . $pharmacy->logo))
            ? public_path('img/' . $pharmacy->logo)
            : public_path('img/logo-shb.png');
        $logoBase64 = imageToBase64($logoPath, 80);

        $sigPath = $pharmacy->signature && file_exists(public_path('img/' . $pharmacy->signature))
            ? public_path('img/' . $pharmacy->signature)
            : null;
        $signatureBase64 = $sigPath ? imageToBase64($sigPath, 70) : null;

        $pdf = Pdf::loadView('orders.printSPBFinal', compact('order', 'date', 'grouped', 'pharmacy', 'receivingDetail', 'logoBase64', 'signatureBase64'))
            ->setPaper([0, 0, 396, 612])
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'isFontSubsettingEnabled' => true,
                'dpi' => 96,
                'defaultFont' => 'sans-serif'
            ]);

        $pdfContent = $pdf->output();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'spbfc_') . '.pdf';
        file_put_contents($tmpFile, $pdfContent);

        return response()->file($tmpFile, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"SPBFINAL-{$order->code}-{$creditorCode}.pdf\"",
        ])->deleteFileAfterSend(true);
    }

    public function printSPBFinalByFaktur($orderId, $receivingDetailsId)
    {
        set_time_limit(0);
        ini_set('memory_limit', '-1');

        // Release session lock early — prevents blocking other requests from same user
        if (session()->isStarted()) {
            session()->save();
        }
        $date = Carbon::now()->translatedFormat('d F Y');

        $receivingDetail = \App\Models\ReceivingDetails::findOrFail($receivingDetailsId);
        $creditorCode = $receivingDetail->creditor_code;

        $order = Order::with([
            'pharmacy',
            'order_items' => function ($q) use ($creditorCode, $receivingDetailsId) {
                $q
                    ->where('creditor_code', $creditorCode)
                    ->whereHas('receivingItems', function ($q2) use ($receivingDetailsId) {
                        $q2->where('receiving_details_id', $receivingDetailsId);
                    });
            },
            'order_items.receivingItems' => function ($q) use ($receivingDetailsId) {
                $q->where('receiving_details_id', $receivingDetailsId);
            },
            'order_items.receivingItems.receiving_details',
            'order_items.medicines',
            'order_items.medicines.creditors',
            'order_items.creditors',
            'order_items.medicines.factory',
            'order_items.medicines.category',
            'order_items.medicines.composition',
        ])->findOrFail($orderId);

        $activePharmacyId = getActivePharmacyId();
        $targetPharmacyId = (isWarehousePharmacy($activePharmacyId) || isWarehousePharmacy($order->pharmacy_id)) ? 1 : ($activePharmacyId ?? $order->pharmacy_id);
        $pharmacy = \App\Models\Pharmacies::find($targetPharmacyId) ?? $order->pharmacy;

        $grouped = $order->order_items->groupBy(function ($item) {
            $rawType = strtoupper(trim($item->medicines->type ?? 'REGULER'));
            if ($rawType === 'NARKOTIKA') {
                return 'NARKOTIKA_' . $item->id;
            }
            if ($rawType === 'PREKURSOR') {
                return 'PREKURSOR';
            }
            if ($rawType === 'PSIKOTROPIKA') {
                return 'PSIKOTROPIKA';
            }
            if ($rawType === 'OBAT-OBAT TERTENTU (OOT)' || $rawType === 'OBAT TERTENTU' || $rawType === 'OOT') {
                return 'OBAT-OBAT TERTENTU (OOT)';
            }
            return 'REGULER';
        })->map(function ($perCreditor) {
            return $perCreditor->groupBy('creditor_code')->sortBy(function ($items) {
                return $items->first()->order_items_code ?? '';
            });
        });

        $logoPath = $pharmacy->logo && file_exists(public_path('img/' . $pharmacy->logo))
            ? public_path('img/' . $pharmacy->logo)
            : public_path('img/logo-shb.png');
        $logoBase64 = imageToBase64($logoPath, 80);

        $sigPath = $pharmacy->signature && file_exists(public_path('img/' . $pharmacy->signature))
            ? public_path('img/' . $pharmacy->signature)
            : null;
        $signatureBase64 = $sigPath ? imageToBase64($sigPath, 70) : null;

        $pdf = Pdf::loadView('orders.printSPBFinal', compact('order', 'date', 'grouped', 'pharmacy', 'receivingDetail', 'logoBase64', 'signatureBase64'))
            ->setPaper([0, 0, 396, 612])
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'isFontSubsettingEnabled' => true,
                'dpi' => 96,
                'defaultFont' => 'sans-serif'
            ]);

        $pdfContent = $pdf->output();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'spbff_') . '.pdf';
        file_put_contents($tmpFile, $pdfContent);

        return response()->file($tmpFile, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"SPBFINAL-{$order->code}-{$creditorCode}-FAKTUR.pdf\"",
        ])->deleteFileAfterSend(true);
    }

    public function printSPBFinalByItem($orderId, $orderItemId)
    {
        set_time_limit(0);
        ini_set('memory_limit', '-1');

        // Release session lock early — prevents blocking other requests from same user
        if (session()->isStarted()) {
            session()->save();
        }
        $date = Carbon::now()->translatedFormat('d F Y');
        $order = Order::with([
            'pharmacy',
            'order_items' => function ($q) use ($orderItemId) {
                $q->where('id', $orderItemId);
            },
            'order_items.receivingItems',
            'order_items.receivingItems.receiving_details',
            'order_items.medicines',
            'order_items.medicines.creditors',
            'order_items.creditors',
            'order_items.medicines.factory',
            'order_items.medicines.category',
            'order_items.medicines.composition',
        ])->findOrFail($orderId);

        $activePharmacyId = getActivePharmacyId();
        $targetPharmacyId = (isWarehousePharmacy($activePharmacyId) || isWarehousePharmacy($order->pharmacy_id)) ? 1 : ($activePharmacyId ?? $order->pharmacy_id);
        $pharmacy = \App\Models\Pharmacies::find($targetPharmacyId) ?? $order->pharmacy;

        $grouped = $order->order_items->groupBy(function ($item) {
            $rawType = strtoupper(trim($item->medicines->type ?? 'REGULER'));
            if ($rawType === 'NARKOTIKA') {
                return 'NARKOTIKA_' . $item->id;
            }
            if ($rawType === 'PREKURSOR') {
                return 'PREKURSOR';
            }
            if ($rawType === 'PSIKOTROPIKA') {
                return 'PSIKOTROPIKA';
            }
            if ($rawType === 'OBAT-OBAT TERTENTU (OOT)' || $rawType === 'OBAT TERTENTU' || $rawType === 'OOT') {
                return 'OBAT-OBAT TERTENTU (OOT)';
            }
            return 'REGULER';
        })->map(function ($perCreditor) {
            return $perCreditor->groupBy('creditor_code')->sortBy(function ($items) {
                return $items->first()->order_items_code ?? '';
            });
        });

        $logoPath = $pharmacy->logo && file_exists(public_path('img/' . $pharmacy->logo))
            ? public_path('img/' . $pharmacy->logo)
            : public_path('img/logo-shb.png');
        $logoBase64 = imageToBase64($logoPath, 80);

        $sigPath = $pharmacy->signature && file_exists(public_path('img/' . $pharmacy->signature))
            ? public_path('img/' . $pharmacy->signature)
            : null;
        $signatureBase64 = $sigPath ? imageToBase64($sigPath, 70) : null;

        $pdf = Pdf::loadView('orders.printSPBFinal', compact('order', 'date', 'grouped', 'pharmacy', 'logoBase64', 'signatureBase64'))
            ->setPaper([0, 0, 396, 612])
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'isFontSubsettingEnabled' => true,
                'dpi' => 96,
                'defaultFont' => 'sans-serif'
            ]);

        $pdfContent = $pdf->output();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'spbi_') . '.pdf';
        file_put_contents($tmpFile, $pdfContent);

        return response()->file($tmpFile, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"SPBFINAL-{$order->code}-item-{$orderItemId}.pdf\"",
        ])->deleteFileAfterSend(true);
    }

    public function printOrders($orderId)
    {
        $order = Order::findOrFail($orderId);

        $receivingItem = ReceivingItems::whereHas('order_items', function ($q) use ($orderId) {
            $q->where('order_id', $orderId);
        })
            ->with('receiving_details.receiving')
            ->first();

        abort_if(!$receivingItem, 404, 'Data receiving tidak ditemukan untuk order ini.');

        $receivingId = $receivingItem->receiving_details->receiving_id;

        $receiving = Receiving::with([
            'pharmacy',
            'receiving_details' => function ($q) use ($orderId) {
                $q->whereHas('receiving_items.order_items', function ($sub) use ($orderId) {
                    $sub->where('order_id', $orderId);
                });
            },
            'receiving_details.creditor',
            'receiving_details.receiving_items' => function ($q) use ($orderId) {
                $q->whereHas('order_items', function ($sub) use ($orderId) {
                    $sub->where('order_id', $orderId);
                });
            },
            'receiving_details.receiving_items.order_items.medicines',
        ])
            ->findOrFail($receivingId);

        $groupedByPBF = $receiving->receiving_details->groupBy(function ($detail) {
            return $detail->creditor ? $detail->creditor->name : 'Unknown PBF';
        });

        return \PDF::loadView('orders.printOrders', compact('receiving', 'order', 'groupedByPBF'))
            ->setPaper('a4', 'landscape')
            ->stream('tanda-penerimaan-barang-' . $receiving->code . '.pdf');
    }

    public function gethistory(Request $request)
    {
        $query = $this->buildPriceHistoryQuery($request);

        $purchaseCache = [];
        $hasMedicineCreditorsTable = Schema::hasTable('medicine_creditors');

        return DataTables::of($query)
            ->order(function ($q) use ($request) {
                $this->applyPriceHistoryOrder($q, $request);
            })
            ->filter(function ($q) use ($request, $hasMedicineCreditorsTable) {
                $search = trim((string) $request->input('search.value', ''));
                $this->applyPriceHistorySearchFilter($q, $search, $hasMedicineCreditorsTable);
            })
            ->addIndexColumn()
            ->addColumn('medicine_code', fn($row) => $row->medicines?->code ?? '-')
            ->addColumn('medicine_name', fn($row) => $row->medicines?->name ?? '-')
            ->addColumn('medicine_unit', fn($row) => $row->medicines?->unit ?? '-')
            ->addColumn('old_price_fmt', function ($row) {
                if ($row->old_price === null || $row->old_price === '' || (float) $row->old_price <= 0) {
                    return '-';
                }
                return 'Rp ' . number_format((float) $row->old_price, 0, ',', '.');
            })
            ->addColumn('new_price_fmt', function ($row) {
                if ($row->new_price === null || $row->new_price === '') {
                    return '-';
                }
                return 'Rp ' . number_format((float) $row->new_price, 0, ',', '.');
            })
            ->addColumn('old_het_price_fmt', function ($row) {
                if ($row->old_het_price === null || $row->old_het_price === '' || (float) $row->old_het_price <= 0) {
                    return '-';
                }
                return 'Rp ' . number_format((float) $row->old_het_price, 0, ',', '.');
            })
            ->addColumn('new_het_price_fmt', function ($row) {
                if ($row->new_het_price === null || $row->new_het_price === '') {
                    return '-';
                }
                return 'Rp ' . number_format((float) $row->new_het_price, 0, ',', '.');
            })
            ->addColumn('changed_by', fn($row) => $row->user?->name ?? '-')
            ->addColumn('source_pharmacy', function ($row) {
                $item = $row->sourceReceivingItem;
                if (!$item) {
                    $userPharmacy = $row->user?->pharmacy?->name;
                    if ($userPharmacy) {
                        return '<div class="font-semibold">' . e($userPharmacy) . '</div><div class="text-xs text-slate-500">Update Master Obat</div>';
                    }
                    return 'Tidak tercatat';
                }

                $receiving = $item->receiving_details?->receiving;
                $pharmacy = $receiving?->pharmacy?->name ?? '-';
                $receipt = $receiving?->code ?? '-';
                $invoice = $item->receiving_details?->invoice_number ?? '-';
                return '<div class="font-semibold">' . e($pharmacy) . '</div><div class="text-xs text-slate-500">Terima ' . e($receipt) . ' · Faktur ' . e($invoice) . '</div>';
            })
            ->addColumn('purchase_pbf', function ($row) use (&$purchaseCache) {
                return $this->resolvePriceHistoryPurchasePbf($row, $purchaseCache);
            })
            ->addColumn('changed_at', fn($row) => $row->created_at?->format('d/m/Y H:i') ?? '-')
            ->addColumn('direction', fn($row) => $this->priceDirectionBadge($row->old_price, $row->new_price))
            ->addColumn('het_direction', fn($row) => $this->priceDirectionBadge($row->old_het_price, $row->new_het_price))
            ->addColumn('het_changed', fn($row) => $this->pricesDiffer($row->old_het_price, $row->new_het_price))
            ->rawColumns(['direction', 'het_direction', 'source_pharmacy', 'purchase_pbf'])
            ->make(true);
    }

    public function exportHistory(Request $request)
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $query = $this->buildPriceHistoryQuery($request);
        $search = trim((string) ($request->input('search.value') ?? $request->input('search') ?? ''));
        $this->applyPriceHistorySearchFilter($query, $search, Schema::hasTable('medicine_creditors'));
        $this->applyPriceHistoryOrder($query, $request);

        $items = $query->get();
        $targetPharmacyIds = $this->resolvePriceHistoryPharmacyIds($request);
        $filters = [
            'medicine_id'         => $request->input('medicine_id'),
            'search_medicine'     => $request->input('search_medicine'),
            'start_date'          => $request->input('start_date'),
            'end_date'            => $request->input('end_date'),
            'change_type'         => $request->input('change_type'),
            'search'              => $search,
            'pharmacy_id'         => $request->input('pharmacy_id'),
            'target_pharmacy_ids' => $targetPharmacyIds,
        ];

        $filename = 'history_perubahan_harga_' . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(new PriceHistoryExport($items, $filters), $filename);
    }

    private function buildPriceHistoryQuery(Request $request)
    {
        $query = MedicinePriceHistory::with([
            'medicines.creditor',
            'user.pharmacy',
            'sourceReceivingItem.receiving_details.receiving.pharmacy',
            'sourceReceivingItem.receiving_details.creditor',
            'sourceReceivingItem.order_items.creditors',
        ])
            ->select('medicine_price_history.*');

        if ($request->filled('medicine_id')) {
            $query->where('medicine_price_history.medicine_id', $request->integer('medicine_id'));
        }

        if ($request->filled('search_medicine')) {
            $kw = trim((string) $request->search_medicine);
            $query->whereHas('medicines', function ($q) use ($kw) {
                $q->where('name', 'like', "%{$kw}%")
                    ->orWhere('code', 'like', "%{$kw}%");
            });
        }

        if ($request->filled('start_date')) {
            $query->whereDate('medicine_price_history.created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('medicine_price_history.created_at', '<=', $request->end_date);
        }

        $targetPharmacyIds = $this->resolvePriceHistoryPharmacyIds($request);
        if (!empty($targetPharmacyIds)) {
            $query->where(function ($outer) use ($targetPharmacyIds) {
                $outer->whereHas('sourceReceivingItem.receiving_details.receiving', function ($rq) use ($targetPharmacyIds) {
                    $rq->whereIn('pharmacy_id', $targetPharmacyIds);
                })->orWhere(function ($fallback) use ($targetPharmacyIds) {
                    $fallback->whereNull('medicine_price_history.source_receiving_item_id')
                        ->whereHas('user', function ($uq) use ($targetPharmacyIds) {
                            $uq->whereIn('pharmacy_id', $targetPharmacyIds);
                        });
                });
            });
        }

        if ($request->filled('change_type')) {
            $this->applyPriceChangeTypeFilter($query, (string) $request->input('change_type'));
        }

        return $query;
    }

    private function applyPriceHistorySearchFilter($query, string $search, bool $hasMedicineCreditorsTable): void
    {
        if ($search === '') {
            return;
        }

        $query->where(function ($searchQ) use ($search, $hasMedicineCreditorsTable) {
            $searchQ->whereHas('medicines', function ($mq) use ($search, $hasMedicineCreditorsTable) {
                $mq->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhereHas('creditor', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('order_items.creditors', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));

                if ($hasMedicineCreditorsTable) {
                    $mq->orWhereHas('creditors', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                }
            })->orWhereHas('user', function ($uq) use ($search) {
                $uq->where('name', 'like', "%{$search}%")
                    ->orWhereHas('pharmacy', fn ($pq) => $pq->where('name', 'like', "%{$search}%"));
            })->orWhereHas('sourceReceivingItem', function ($riq) use ($search) {
                $riq->whereHas('receiving_details', function ($rdq) use ($search) {
                    $rdq->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('creditor', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('receiving', function ($rq) use ($search) {
                            $rq->where('code', 'like', "%{$search}%")
                                ->orWhereHas('pharmacy', fn ($pq) => $pq->where('name', 'like', "%{$search}%"));
                        });
                })->orWhereHas('order_items.creditors', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        });
    }

    private function applyPriceHistoryOrder($query, Request $request): void
    {
        if ($request->filled('order_dir')) {
            $orderDir = strtolower((string) $request->input('order_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            $query->orderBy('medicine_price_history.created_at', $orderDir)
                ->orderBy('medicine_price_history.id', $orderDir);
            return;
        }

        if ($request->has('order')) {
            $orderColIdx = (int) $request->input('order.0.column');
            $orderDir = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            if ($orderColIdx === 1) {
                $query->orderBy('medicine_price_history.created_at', $orderDir)
                    ->orderBy('medicine_price_history.id', $orderDir);
                return;
            }
        }

        $query->orderByDesc('medicine_price_history.created_at')
            ->orderByDesc('medicine_price_history.id');
    }

    /**
     * Parse tanggal dari berbagai format DB/input (Y-m-d, d/m/Y, d-m-Y, dll.) tanpa melempar exception.
     */
    public static function parseFlexibleDate($value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        $raw = trim((string) ($value ?? ''));
        if ($raw === '' || $raw === '-' || str_starts_with($raw, '0000-00-00')) {
            return null;
        }

        foreach (['Y-m-d', 'Y-m-d H:i:s', 'Y-m-d H:i', 'd/m/Y', 'd/m/Y H:i:s', 'd/m/Y H:i', 'j/n/Y', 'd-m-Y', 'd-m-Y H:i:s', 'j-n-Y', 'Y/m/d', 'd/m/y', 'd-m-y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat('!' . $format, $raw);
                if ($parsed !== false && $parsed->format($format) === $raw) {
                    return $parsed;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Format tanggal fleksibel; mengembalikan string mentah jika tidak ter-parse dan $fallbackRaw = true.
     */
    public static function formatFlexibleDate($value, string $outputFormat = 'd/m/Y', bool $fallbackRaw = false): ?string
    {
        $raw = $value instanceof \DateTimeInterface ? $value->format($outputFormat) : trim((string) ($value ?? ''));
        if ($raw === '' || $raw === '-' || str_starts_with($raw, '0000-00-00')) {
            return null;
        }

        $parsed = self::parseFlexibleDate($value);
        if ($parsed !== null) {
            return $parsed->format($outputFormat);
        }

        return $fallbackRaw ? $raw : null;
    }

    private static function isPriceIncrease($oldPrice, $newPrice): bool
    {
        if ($oldPrice === null || $oldPrice === '' || (float) $oldPrice <= 0) {
            return false;
        }

        return (float) $newPrice > (float) $oldPrice;
    }

    private function resolvePriceHistoryPurchasePbf(MedicinePriceHistory $row, array &$purchaseCache): string
    {
        $data = self::resolvePriceHistoryPurchasePbfData($row, $purchaseCache);
        if (empty($data['pbf_name'])) {
            $empty = $data['empty_label'] ?? '—';
            if ($empty === '—') {
                return '<span class="text-slate-400">—</span>';
            }

            return '<span class="text-xs text-slate-400">' . e($empty) . '</span>';
        }

        $nameClass = !empty($data['is_highlight'])
            ? 'inline-block px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 font-semibold text-amber-800'
            : 'font-semibold text-slate-700';
        $metaClass = !empty($data['is_master_fallback'])
            ? 'text-xs text-slate-400'
            : 'text-xs text-slate-500 mt-0.5';
        $metaHtml = !empty($data['source_label'])
            ? '<div class="' . $metaClass . '">' . e($data['source_label']) . '</div>'
            : '';

        return '<div class="' . $nameClass . '">' . e($data['pbf_name']) . '</div>' . $metaHtml;
    }

    /**
     * Resolve metadata PBF pembelian terstruktur untuk tampilan tabel maupun export Excel.
     *
     * @return array{pbf_name: ?string, source_label: string, empty_label: string, is_highlight: bool, is_master_fallback: bool}
     */
    public static function resolvePriceHistoryPurchasePbfData(MedicinePriceHistory $row, array &$purchaseCache): array
    {
        $isPriceUp = self::isPriceIncrease($row->old_price, $row->new_price)
            || self::isPriceIncrease($row->old_het_price, $row->new_het_price);

        $item = $row->sourceReceivingItem;
        if ($item) {
            $detail = $item->receiving_details;
            $pbfName = $detail?->creditor?->name ?? $item->order_items?->creditors?->name;
            $invoice = $detail?->invoice_number;
            $invDateRaw = $detail?->invoice_date ?: $item->created_at;
            $invDate = self::formatFlexibleDate($invDateRaw, 'd/m/Y', true);

            if ($pbfName) {
                $meta = array_values(array_filter([
                    $invoice ? 'Faktur ' . $invoice : null,
                    $invDate ?: null,
                ]));

                return [
                    'pbf_name' => $pbfName,
                    'source_label' => implode(' · ', $meta),
                    'empty_label' => '',
                    'is_highlight' => $isPriceUp,
                    'is_master_fallback' => false,
                ];
            }

            return [
                'pbf_name' => null,
                'source_label' => '',
                'empty_label' => $isPriceUp ? 'PBF tidak tercatat' : '—',
                'is_highlight' => false,
                'is_master_fallback' => false,
            ];
        }

        if (!$isPriceUp) {
            return [
                'pbf_name' => null,
                'source_label' => '',
                'empty_label' => '—',
                'is_highlight' => false,
                'is_master_fallback' => false,
            ];
        }

        $medId = (int) $row->medicine_id;
        if (!array_key_exists($medId, $purchaseCache)) {
            $purchaseCache[$medId] = DB::table('receiving_items as ri')
                ->join('order_items as oi', 'oi.id', '=', 'ri.order_items_id')
                ->join('receiving_details as rd', 'rd.id', '=', 'ri.receiving_details_id')
                ->join('receiving as r', 'r.id', '=', 'rd.receiving_id')
                ->leftJoin('pharmacies as ph', 'ph.id', '=', 'r.pharmacy_id')
                ->leftJoin('creditors as c_rd', 'c_rd.code', '=', 'rd.creditor_code')
                ->leftJoin('creditors as c_oi', 'c_oi.code', '=', 'oi.creditor_code')
                ->where('oi.medicine_id', $medId)
                ->whereNotNull('ri.batches_id')
                ->selectRaw('
                    COALESCE(c_rd.name, c_oi.name) as pbf_name,
                    rd.invoice_number,
                    rd.invoice_date,
                    ri.created_at as ri_created_at,
                    r.pharmacy_id,
                    ph.name as pharmacy_name,
                    ri.id as ri_id
                ')
                ->orderByDesc('ri.id')
                ->get()
                ->sort(function ($a, $b) {
                    $dateA = self::formatFlexibleDate($a->invoice_date ?: $a->ri_created_at, 'Y-m-d') ?? '';
                    $dateB = self::formatFlexibleDate($b->invoice_date ?: $b->ri_created_at, 'Y-m-d') ?? '';
                    if ($dateA !== $dateB) {
                        return strcmp($dateB, $dateA);
                    }

                    return (int) $b->ri_id <=> (int) $a->ri_id;
                })
                ->values();
        }

        $cutoffTs = $row->created_at ? $row->created_at->format('Y-m-d H:i:s') : null;
        $eligible = $purchaseCache[$medId]->filter(function ($cand) use ($cutoffTs) {
            if ($cutoffTs === null || empty($cand->ri_created_at)) {
                return true;
            }

            return (string) $cand->ri_created_at <= $cutoffTs;
        })->values();

        if ($eligible->isNotEmpty()) {
            $first = $eligible->first();
            $topDate = self::formatFlexibleDate($first->invoice_date ?: $first->ri_created_at, 'Y-m-d');
            $userPharmacyId = (int) ($row->user?->pharmacy_id ?? 0);
            $preferredIds = $userPharmacyId > 0
                ? (in_array($userPharmacyId, [1, 6, 9], true) ? [1, 9] : [$userPharmacyId])
                : [];

            $matched = $eligible->first(function ($cand) use ($topDate, $preferredIds) {
                $candDate = self::formatFlexibleDate($cand->invoice_date ?: $cand->ri_created_at, 'Y-m-d');

                return $topDate !== null
                    && $candDate === $topDate
                    && !empty($cand->pbf_name)
                    && in_array((int) $cand->pharmacy_id, $preferredIds, true);
            }) ?: $eligible->first(fn ($cand) => !empty($cand->pbf_name));

            if ($matched && !empty($matched->pbf_name)) {
                $dateRaw = $matched->invoice_date ?: $matched->ri_created_at;
                $dateFmt = self::formatFlexibleDate($dateRaw, 'd/m/Y', true);
                $meta = array_values(array_filter([
                    'Pembelian terakhir',
                    $matched->invoice_number ? 'Faktur ' . $matched->invoice_number : null,
                    $dateFmt ?: null,
                ]));
                $pharmacySuffix = !empty($matched->pharmacy_name) ? ' (' . $matched->pharmacy_name . ')' : '';

                return [
                    'pbf_name' => $matched->pbf_name,
                    'source_label' => implode(' · ', $meta) . $pharmacySuffix,
                    'empty_label' => '',
                    'is_highlight' => true,
                    'is_master_fallback' => false,
                ];
            }
        }

        // Fallback 2: order terakhir sebelum perubahan harga bila faktur penerimaan belum tercatat
        $orderKey = 'orders_' . $medId;
        if (!array_key_exists($orderKey, $purchaseCache)) {
            $purchaseCache[$orderKey] = DB::table('order_items as oi')
                ->join('orders as o', 'o.id', '=', 'oi.order_id')
                ->leftJoin('pharmacies as ph', 'ph.id', '=', 'o.pharmacy_id')
                ->leftJoin('creditors as c', 'c.code', '=', 'oi.creditor_code')
                ->where('oi.medicine_id', $medId)
                ->whereNotNull('oi.creditor_code')
                ->selectRaw('
                    c.name as pbf_name,
                    o.code as order_code,
                    o.date as order_date,
                    oi.created_at as oi_created_at,
                    ph.name as pharmacy_name
                ')
                ->orderByDesc('oi.id')
                ->get();
        }

        $orderEligible = $purchaseCache[$orderKey]->first(function ($cand) use ($cutoffTs) {
            if (empty($cand->pbf_name)) {
                return false;
            }
            if ($cutoffTs === null || empty($cand->oi_created_at)) {
                return true;
            }

            return (string) $cand->oi_created_at <= $cutoffTs;
        });

        if ($orderEligible) {
            $dateRaw = $orderEligible->order_date ?: $orderEligible->oi_created_at;
            $dateFmt = self::formatFlexibleDate($dateRaw, 'd/m/Y', true);
            $meta = array_values(array_filter([
                'Order terakhir',
                $orderEligible->order_code ?: null,
                $dateFmt ?: null,
            ]));
            $pharmacySuffix = !empty($orderEligible->pharmacy_name) ? ' (' . $orderEligible->pharmacy_name . ')' : '';

            return [
                'pbf_name' => $orderEligible->pbf_name,
                'source_label' => implode(' · ', $meta) . $pharmacySuffix,
                'empty_label' => '',
                'is_highlight' => true,
                'is_master_fallback' => false,
            ];
        }

        // Fallback 3: relasi PBF di Master Obat (medicines.creditors_id / medicine_creditors)
        $masterCreditor = $row->medicines?->creditor?->name;
        if (!$masterCreditor && Schema::hasTable('medicine_creditors')) {
            $mcKey = 'mc_' . $medId;
            if (!array_key_exists($mcKey, $purchaseCache)) {
                $purchaseCache[$mcKey] = DB::table('medicine_creditors as mc')
                    ->join('creditors as c', 'c.code', '=', 'mc.creditor_code')
                    ->where('mc.medicine_id', $medId)
                    ->orderBy('mc.id')
                    ->pluck('c.name')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
            }
            if (!empty($purchaseCache[$mcKey])) {
                $masterCreditor = implode(', ', $purchaseCache[$mcKey]);
            }
        }

        if ($masterCreditor) {
            return [
                'pbf_name' => $masterCreditor,
                'source_label' => 'PBF Master Obat',
                'empty_label' => '',
                'is_highlight' => false,
                'is_master_fallback' => true,
            ];
        }

        return [
            'pbf_name' => null,
            'source_label' => '',
            'empty_label' => 'Belum ada riwayat pembelian',
            'is_highlight' => false,
            'is_master_fallback' => false,
        ];
    }

    /**
     * Apakah dua nilai harga berbeda (dipakai untuk mendeteksi perubahan HET).
     */
    private function pricesDiffer($oldPrice, $newPrice): bool
    {
        return abs((float) ($oldPrice ?? 0) - (float) ($newPrice ?? 0)) > 0.001;
    }

    /**
     * Ringkasan arah & persentase perubahan harga untuk badge HTML maupun export Excel.
     *
     * @return array{direction: string, label: string}
     */
    public static function describePriceChange($oldPrice, $newPrice): array
    {
        if ($oldPrice === null || $oldPrice === '' || (float) $oldPrice <= 0) {
            return ['direction' => 'empty', 'label' => '—'];
        }

        $old = (float) $oldPrice;
        $new = (float) $newPrice;

        if ($new === $old) {
            return ['direction' => 'same', 'label' => 'Tetap'];
        }

        $pct = round(abs($new - $old) / $old * 100, 1);
        $pctFormatted = ($pct == (int) $pct) ? (int) $pct . '%' : number_format($pct, 1, ',', '.') . '%';

        if ($new > $old) {
            return ['direction' => 'up', 'label' => 'Naik ' . $pctFormatted];
        }

        return ['direction' => 'down', 'label' => 'Turun ' . $pctFormatted];
    }

    /**
     * Badge arah perubahan harga (HNA maupun HET).
     */
    private function priceDirectionBadge($oldPrice, $newPrice): string
    {
        $info = self::describePriceChange($oldPrice, $newPrice);

        return match ($info['direction']) {
            'up'    => '<span class="badge-up">▲ ' . $info['label'] . '</span>',
            'down'  => '<span class="badge-down">▼ ' . $info['label'] . '</span>',
            'same'  => '<span class="badge-same">— ' . $info['label'] . '</span>',
            default => '<span class="badge-same">—</span>',
        };
    }

    /**
     * Filter riwayat berdasarkan jenis harga yang berubah: hna, het, het_only, both, atau naik.
     */
    private function applyPriceChangeTypeFilter($query, string $type): void
    {
        // Harga disimpan sebagai string, jadi dibandingkan sebagai angka.
        $hnaChanged = "(COALESCE(medicine_price_history.old_price, '0') + 0) <> (COALESCE(medicine_price_history.new_price, '0') + 0)";
        $hetChanged = "(COALESCE(medicine_price_history.old_het_price, '0') + 0) <> (COALESCE(medicine_price_history.new_het_price, '0') + 0)";
        $hnaUp = "(COALESCE(medicine_price_history.old_price, '0') + 0) > 0 AND (COALESCE(medicine_price_history.new_price, '0') + 0) > (COALESCE(medicine_price_history.old_price, '0') + 0)";
        $hetUp = "(COALESCE(medicine_price_history.old_het_price, '0') + 0) > 0 AND (COALESCE(medicine_price_history.new_het_price, '0') + 0) > (COALESCE(medicine_price_history.old_het_price, '0') + 0)";

        match ($type) {
            'hna'      => $query->whereRaw($hnaChanged),
            'het'      => $query->whereRaw($hetChanged),
            'het_only' => $query->whereRaw($hetChanged)->whereRaw("NOT ({$hnaChanged})"),
            'both'     => $query->whereRaw($hnaChanged)->whereRaw($hetChanged),
            'naik'     => $query->whereRaw("(({$hnaUp}) OR ({$hetUp}))"),
            default    => null,
        };
    }

    private function buildBuyPriceHistoryQuery(Request $request)
    {
        $query = ReceivingItems::query()
            ->with([
                'receiving_details.receiving.pharmacy',
                'receiving_details.creditor',
                'order_items.medicines',
                'order_items.creditors',
                'batches',
            ])
            ->whereNotNull('batches_id')
            ->whereHas('order_items.medicines');

        // Filter by medicine
        if ($request->filled('search_medicine')) {
            $kw = trim($request->search_medicine);
            $query->whereHas('order_items.medicines', function ($q) use ($kw) {
                $q->where('name', 'like', "%{$kw}%")
                  ->orWhere('code', 'like', "%{$kw}%");
            });
        }

        // Filter by invoice or receiving code
        if ($request->filled('search_invoice')) {
            $inv = trim($request->search_invoice);
            $query->where(function ($q) use ($inv) {
                $q->whereHas('receiving_details', function ($q2) use ($inv) {
                    $q2->where('invoice_number', 'like', "%{$inv}%")
                      ->orWhere('receiving_details_code', 'like', "%{$inv}%");
                })->orWhereHas('receiving_details.receiving', function ($q2) use ($inv) {
                    $q2->where('code', 'like', "%{$inv}%");
                });
            });
        }

        // Filter by creditor / PBF
        if ($request->filled('creditor')) {
            $cred = trim($request->creditor);
            $query->where(function ($q) use ($cred) {
                $q->whereHas('receiving_details.creditor', function ($q2) use ($cred) {
                    $q2->where('name', 'like', "%{$cred}%")
                       ->orWhere('code', 'like', "%{$cred}%");
                })->orWhereHas('order_items.creditors', function ($q2) use ($cred) {
                    $q2->where('name', 'like', "%{$cred}%")
                       ->orWhere('code', 'like', "%{$cred}%");
                });
            });
        }

        // Filter by effective date (invoice_date if present, otherwise receiving_items.created_at)
        if ($request->filled('start_date')) {
            $sDate = $request->start_date;
            $query->where(function ($q) use ($sDate) {
                $q->whereHas('receiving_details', function ($rd) use ($sDate) {
                    $rd->whereNotNull('invoice_date')
                        ->whereDate('invoice_date', '>=', $sDate);
                })->orWhere(function ($fallback) use ($sDate) {
                    $fallback->whereDoesntHave('receiving_details', function ($rd) {
                        $rd->whereNotNull('invoice_date');
                    })->whereDate('receiving_items.created_at', '>=', $sDate);
                });
            });
        }
        if ($request->filled('end_date')) {
            $eDate = $request->end_date;
            $query->where(function ($q) use ($eDate) {
                $q->whereHas('receiving_details', function ($rd) use ($eDate) {
                    $rd->whereNotNull('invoice_date')
                        ->whereDate('invoice_date', '<=', $eDate);
                })->orWhere(function ($fallback) use ($eDate) {
                    $fallback->whereDoesntHave('receiving_details', function ($rd) {
                        $rd->whereNotNull('invoice_date');
                    })->whereDate('receiving_items.created_at', '<=', $eDate);
                });
            });
        }

        // Filter by pharmacy
        $targetPharmacyIds = $this->resolvePriceHistoryPharmacyIds($request);
        if (!empty($targetPharmacyIds)) {
            $query->whereHas('receiving_details.receiving', function ($q) use ($targetPharmacyIds) {
                $q->whereIn('pharmacy_id', $targetPharmacyIds);
            });
        }

        // Filter by price difference: 'naik', 'turun', 'beda', 'sama'
        if ($request->filled('price_diff')) {
            $diff = $request->price_diff;
            $unitPriceSql = "CASE WHEN order_items.pack = 1 AND CAST(medicines.content AS UNSIGNED) > 1 THEN (CAST(receiving_items.raw_price AS DECIMAL(15,4)) / CAST(medicines.content AS DECIMAL(15,4))) ELSE CAST(receiving_items.raw_price AS DECIMAL(15,4)) END";

            $query->join('order_items', 'receiving_items.order_items_id', '=', 'order_items.id')
                  ->join('medicines', 'order_items.medicine_id', '=', 'medicines.id')
                  ->select('receiving_items.*');

            if ($diff === 'naik') {
                $query->whereRaw("{$unitPriceSql} > (CAST(medicines.raw_price AS DECIMAL(15,4)) + 0.5)");
            } elseif ($diff === 'turun') {
                $query->whereRaw("{$unitPriceSql} < (CAST(medicines.raw_price AS DECIMAL(15,4)) - 0.5)");
            } elseif ($diff === 'beda') {
                $query->whereRaw("ABS({$unitPriceSql} - CAST(medicines.raw_price AS DECIMAL(15,4))) > 0.5");
            } elseif ($diff === 'sama') {
                $query->whereRaw("ABS({$unitPriceSql} - CAST(medicines.raw_price AS DECIMAL(15,4))) <= 0.5");
            }
        }

        return $query;
    }

    /**
     * Resolve pharmacy IDs to filter price history views by, respecting switcher permissions
     * and the user's active switched branch in session.
     */
    private function resolvePriceHistoryPharmacyIds(Request $request): ?array
    {
        $canSwitchBranch = hasFeatureAccess(
            'branch.switch_and_filter',
            ['HO', 'administrator', 'General Manager', 'Koordinator', 'koordinator']
        );

        if ($canSwitchBranch) {
            if ($request->has('pharmacy_id')) {
                $requested = trim((string) $request->input('pharmacy_id'));
                if ($requested === '' || $requested === 'all') {
                    return null;
                }
                return [(int) $requested];
            }

            if (session()->has('ho_pharmacy_id')) {
                return [(int) session('ho_pharmacy_id')];
            }

            return null;
        }

        $pId = getPurchasingPharmacyId() ?: getActivePharmacyId();
        if ($pId) {
            return in_array((int) $pId, [1, 6, 9], true) ? [9, 1] : [(int) $pId];
        }

        return null;
    }

    public function exportBuyPriceHistory(Request $request)
    {
        $canSwitchBranch = hasFeatureAccess(
            'branch.switch_and_filter',
            ['HO', 'administrator', 'General Manager', 'Koordinator', 'koordinator']
        );
        $targetPharmacyIds = $this->resolvePriceHistoryPharmacyIds($request);
        $requestedPharmacyId = ($canSwitchBranch && $request->filled('pharmacy_id') && $request->pharmacy_id !== 'all')
            ? (int) $request->pharmacy_id
            : (($canSwitchBranch && !$request->has('pharmacy_id') && session()->has('ho_pharmacy_id'))
                ? (int) session('ho_pharmacy_id')
                : null);

        $filters = [
            'search_medicine'     => $request->search_medicine,
            'search_invoice'      => $request->search_invoice,
            'creditor'            => $request->creditor,
            'price_diff'          => $request->price_diff,
            'start_date'          => $request->start_date,
            'end_date'            => $request->end_date,
            'pharmacy_id'         => $requestedPharmacyId,
            'target_pharmacy_ids' => $targetPharmacyIds,
        ];

        // If AJAX request or async flag, run as tracked background export job with progress polling
        if ($request->ajax() || $request->wantsJson() || $request->filled('async')) {
            $job = ExportJob::create([
                'type'     => 'buy_price_history',
                'status'   => 'pending',
                'progress' => 0,
            ]);

            dispatch(new ProcessBuyPriceHistoryExport(
                $job->id,
                $filters,
                auth()->id()
            ));

            return response()->json([
                'success' => true,
                'job_id'  => $job->id,
                'message' => 'Proses export data riwayat harga beli dimulai...',
            ]);
        }

        // Direct synchronous download fallback
        $query = $this->buildBuyPriceHistoryQuery($request);
        $items = $query->orderByDesc('receiving_items.id')->get();
        $filename = 'riwayat_harga_beli_' . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(
            new BuyPriceHistoryExport($items, $filters),
            $filename
        );
    }

    public function exportBuyPriceHistoryStatus($id)
    {
        $job = ExportJob::findOrFail($id);

        $downloadUrl = null;
        if (($job->status === 'completed' || $job->status === 'finished') && $job->file_path) {
            $downloadUrl = route('receiving.exportBuyPriceHistory.download', $job->id);
        }

        return response()->json([
            'status'   => $job->status,
            'progress' => (int) $job->progress,
            'file'     => $downloadUrl,
        ]);
    }

    public function exportBuyPriceHistoryDownload($id)
    {
        $job = ExportJob::findOrFail($id);

        if (!$job->file_path || !Storage::disk('public')->exists($job->file_path)) {
            abort(404, 'File export tidak ditemukan atau masih diproses.');
        }

        $filename = 'riwayat_harga_beli_' . now()->format('Ymd_His') . '.xlsx';
        return Storage::disk('public')->download($job->file_path, $filename);
    }

    public function getBuyPriceHistory(Request $request)
    {
        $canUpdateMaster = auth()->user() && hasFeatureAccess('receiving.update_master_price', ['General Manager', 'operator', 'Operator', 'administrator', 'HO']);

        $query = $this->buildBuyPriceHistoryQuery($request);

        $formatPrice = function ($val) {
            if ($val === null || $val === '') return 'Rp 0';
            $val = (float) $val;
            if (abs($val - round($val)) > 0.001) {
                return 'Rp ' . number_format($val, 2, ',', '.');
            }
            return 'Rp ' . number_format($val, 0, ',', '.');
        };

        $getRawReceived = function ($row, $isPack, $content) {
            $raw = (float) ($row->raw_price ?? 0);
            if ($raw <= 0) {
                if (!empty($row->total) && !empty($row->qty_received) && (float) $row->qty_received > 0) {
                    $raw = (float) $row->total / (float) $row->qty_received;
                } elseif (!empty($row->order_items?->price) && (float) $row->order_items->price > 0) {
                    $oiPrice = (float) $row->order_items->price;
                    $raw = ($isPack && $content > 1) ? ($oiPrice * $content) : $oiPrice;
                }
            }
            return $raw;
        };

        return DataTables::of($query)
            ->order(function ($q) use ($request) {
                if ($request->has('order')) {
                    $orderColIdx = (int) $request->input('order.0.column');
                    $orderDir = $request->input('order.0.dir', 'desc');
                    if ($orderColIdx === 1) {
                        $q->orderBy('receiving_items.id', $orderDir);
                        return;
                    }
                }
                $q->orderByDesc('receiving_items.id');
            })
            ->addIndexColumn()
            ->addColumn('date', function ($row) {
                $invDate = $row->receiving_details?->invoice_date;
                if ($invDate) {
                    return self::formatFlexibleDate($invDate, 'd/m/Y', true) ?? '-';
                }
                return $row->created_at ? $row->created_at->format('d/m/Y') : '-';
            })
            ->addColumn('no_terima', function ($row) {
                return $row->receiving_details?->receiving_details_code 
                    ?? $row->receiving_details?->receiving?->code 
                    ?? '-';
            })
            ->addColumn('invoice_number', function ($row) {
                return $row->receiving_details?->invoice_number ?? '-';
            })
            ->addColumn('medicine_name', function ($row) {
                return $row->order_items?->medicines?->name ?? '-';
            })
            ->addColumn('medicine_code', function ($row) {
                return $row->order_items?->medicines?->code ?? '-';
            })
            ->addColumn('is_pack', function ($row) {
                return (bool) ($row->order_items?->pack == 1);
            })
            ->addColumn('content', function ($row) {
                $c = (float) ($row->order_items?->medicines?->content ?? 1);
                return $c > 0 ? $c : 1;
            })
            ->addColumn('packaging', function ($row) {
                return trim((string) ($row->order_items?->medicines?->packaging ?: 'BOX'));
            })
            ->addColumn('unit', function ($row) {
                $isPack = ($row->order_items?->pack == 1);
                $med = $row->order_items?->medicines;
                $content = (float) ($med?->content ?? 1);
                $pkg = trim((string) ($med?->packaging ?: 'BOX'));
                $unit = trim((string) ($med?->unit ?: 'TAB'));
                if (strcasecmp($pkg, $unit) === 0 && $content > 1) {
                    $pkg = 'BOX';
                }

                if ($isPack && $content > 1) {
                    return '<span class="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-200" title="Diterima kemasan utuh (1 ' . $pkg . ' = ' . $content . ' ' . $unit . ')">
                        1 ' . $pkg . ' @' . $content . ' ' . $unit . '
                    </span>';
                }
                return '<span class="inline-flex items-center text-[11px] font-bold px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200">' . $unit . '</span>';
            })
            ->addColumn('creditor_name', function ($row) {
                return $row->receiving_details?->creditor?->name 
                    ?? $row->order_items?->creditors?->name 
                    ?? '-';
            })
            ->addColumn('pharmacy_name', function ($row) {
                return $row->receiving_details?->receiving?->pharmacy?->name ?? '-';
            })
            ->addColumn('raw_price_num', function ($row) use ($getRawReceived) {
                $isPack = ($row->order_items?->pack == 1);
                $content = (float) ($row->order_items?->medicines?->content ?? 1);
                if ($content <= 0) $content = 1;
                return $getRawReceived($row, $isPack, $content);
            })
            ->addColumn('unit_price_num', function ($row) use ($getRawReceived) {
                $isPack = ($row->order_items?->pack == 1);
                $content = (float) ($row->order_items?->medicines?->content ?? 1);
                if ($content <= 0) $content = 1;
                $raw = $getRawReceived($row, $isPack, $content);
                return ($isPack && $content > 1) ? round($raw / $content, 2) : $raw;
            })
            ->addColumn('raw_price_fmt', function ($row) use ($formatPrice, $getRawReceived) {
                $isPack = ($row->order_items?->pack == 1);
                $med = $row->order_items?->medicines;
                $content = (float) ($med?->content ?? 1);
                if ($content <= 0) $content = 1;

                $pkg = trim((string) ($med?->packaging ?: 'BOX'));
                $unit = trim((string) ($med?->unit ?: 'TAB'));
                if (strcasecmp($pkg, $unit) === 0 && $content > 1) {
                    $pkg = 'BOX';
                }
                $rawReceived = $getRawReceived($row, $isPack, $content);

                if ($isPack && $content > 1) {
                    $unitPrice = round($rawReceived / $content, 2);
                    return '<div>
                        <div class="price-invoice">' . $formatPrice($rawReceived) . ' <span class="text-xs font-semibold text-slate-500">/ ' . $pkg . '</span></div>
                        <div class="text-[11px] font-bold text-blue-700 mt-0.5">' . $formatPrice($unitPrice) . ' <span class="text-slate-500 font-normal">/ ' . $unit . '</span></div>
                    </div>';
                }

                return '<div>
                    <div class="price-invoice">' . $formatPrice($rawReceived) . ' <span class="text-xs font-semibold text-slate-500">/ ' . $unit . '</span></div>
                </div>';
            })
            ->addColumn('master_price_num', function ($row) {
                return (float) ($row->order_items?->medicines?->raw_price ?? 0);
            })
            ->addColumn('master_price_fmt', function ($row) use ($formatPrice) {
                $med = $row->order_items?->medicines;
                $content = (float) ($med?->content ?? 1);
                if ($content <= 0) $content = 1;

                $pkg = trim((string) ($med?->packaging ?: 'BOX'));
                $unit = trim((string) ($med?->unit ?: 'TAB'));
                if (strcasecmp($pkg, $unit) === 0 && $content > 1) {
                    $pkg = 'BOX';
                }
                $masterUnitHna = (float) ($med?->raw_price ?? 0);
                $masterBoxHna = round($masterUnitHna * $content, 2);

                if ($content > 1) {
                    return '<div>
                        <div class="price-master">' . $formatPrice($masterUnitHna) . ' <span class="text-xs font-normal text-slate-500">/ ' . $unit . '</span></div>
                        <div class="text-[11px] text-slate-500 font-medium">' . $formatPrice($masterBoxHna) . ' <span class="text-slate-400 font-normal">/ ' . $pkg . '</span></div>
                    </div>';
                }

                return '<div>
                    <div class="price-master">' . $formatPrice($masterUnitHna) . ' <span class="text-xs font-normal text-slate-500">/ ' . $unit . '</span></div>
                </div>';
            })
            ->addColumn('price_diff', function ($row) use ($getRawReceived) {
                $isPack = ($row->order_items?->pack == 1);
                $med = $row->order_items?->medicines;
                $content = (float) ($med?->content ?? 1);
                if ($content <= 0) $content = 1;

                $rawReceived = $getRawReceived($row, $isPack, $content);
                $unitHnaReceived = ($isPack && $content > 1) ? round($rawReceived / $content, 2) : $rawReceived;
                $masterUnitHna = (float) ($med?->raw_price ?? 0);

                if ($masterUnitHna <= 0 && $unitHnaReceived <= 0) {
                    return '<span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold rounded-full bg-gray-100 text-gray-500">—</span>';
                }
                if ($masterUnitHna <= 0) {
                    return '<span class="inline-flex items-center px-2.5 py-0.5 text-xs font-bold rounded-full bg-blue-100 text-blue-700 border border-blue-200">Baru</span>';
                }

                $diff = $unitHnaReceived - $masterUnitHna;
                if (abs($diff) < 0.01) {
                    return '<span class="inline-flex items-center px-2.5 py-0.5 text-xs font-semibold rounded-full bg-slate-100 text-slate-600 border border-slate-200">Sama</span>';
                }

                $pct = round(abs($diff) / $masterUnitHna * 100, 1);
                $pctFmt = ($pct == (int) $pct) ? (int) $pct . '%' : number_format($pct, 1, ',', '.') . '%';

                if ($diff > 0) {
                    return '<span class="inline-flex items-center gap-1 px-2.5 py-0.5 text-xs font-bold rounded-full bg-red-100 text-red-700 border border-red-200">
                        <svg class="w-3 h-3 text-red-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg>
                        Naik ' . $pctFmt . '
                    </span>';
                } else {
                    return '<span class="inline-flex items-center gap-1 px-2.5 py-0.5 text-xs font-bold rounded-full bg-emerald-100 text-emerald-700 border border-emerald-200">
                        <svg class="w-3 h-3 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        Turun ' . $pctFmt . '
                    </span>';
                }
            })
            ->addColumn('actions', function ($row) use ($canUpdateMaster, $getRawReceived) {
                $orderId = $row->order_items?->order_id;
                $rdId = $row->receiving_details_id;
                $rincianUrl = $orderId 
                    ? route('orders.rincian', ['orderId' => $orderId, 'rd_id' => $rdId])
                    : route('receiving.rincian', ['rd_id' => $rdId]);

                $medId = $row->order_items?->medicines?->id ?? 0;
                $medName = htmlspecialchars($row->order_items?->medicines?->name ?? 'Obat', ENT_QUOTES);

                $isPack = ($row->order_items?->pack == 1);
                $med = $row->order_items?->medicines;
                $content = (float) ($med?->content ?? 1);
                if ($content <= 0) $content = 1;

                $pkg = trim((string) ($med?->packaging ?: 'BOX'));
                $unit = trim((string) ($med?->unit ?: 'TAB'));
                $rawReceived = $getRawReceived($row, $isPack, $content);
                $unitHnaReceived = ($isPack && $content > 1) ? round($rawReceived / $content, 2) : $rawReceived;
                $masterUnitHna = (float) ($med?->raw_price ?? 0);

                $btnRincian = '<a href="' . $rincianUrl . '" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-600 hover:text-white border border-blue-200 font-bold text-xs transition duration-150 shadow-sm" title="Buka rincian penerimaan obat ini">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    BUKA RINCIAN
                </a>';

                $btnUpdate = '';
                if ($canUpdateMaster) {
                    $isSame = (abs($unitHnaReceived - $masterUnitHna) <= 0.5);
                    $btnClass = $isSame 
                        ? 'bg-slate-50 text-slate-600 hover:bg-emerald-600 hover:text-white border-slate-300' 
                        : 'bg-emerald-600 text-white hover:bg-emerald-700 border-emerald-600 shadow-sm shadow-emerald-200';

                    $btnUpdate = '<button type="button" onclick="confirmUpdateMaster(' . $medId . ', ' . $row->id . ', ' . $unitHnaReceived . ', ' . $masterUnitHna . ', \'' . $medName . '\', ' . ($isPack ? 1 : 0) . ', ' . $content . ', ' . $rawReceived . ', \'' . $pkg . '\', \'' . $unit . '\')" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg ' . $btnClass . ' border font-bold text-xs transition duration-150" title="Sinkronkan master harga ke harga faktur ini">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        UPDATE MASTER HARGA
                    </button>';
                }

                return '<div class="flex items-center gap-2 justify-end whitespace-nowrap">' . $btnRincian . $btnUpdate . '</div>';
            })
            ->rawColumns(['unit', 'raw_price_fmt', 'master_price_fmt', 'price_diff', 'actions'])
            ->make(true);
    }

    public function updateMasterPrice(Request $request)
    {
        $user = auth()->user();
        if (!$user || !hasFeatureAccess('receiving.update_master_price', ['General Manager', 'operator', 'Operator', 'administrator', 'HO'], $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Anda tidak memiliki izin untuk memperbarui master harga.',
            ], 403);
        }

        $request->validate([
            'medicine_id' => 'required|exists:medicines,id',
            'receiving_item_id' => 'required|exists:receiving_items,id',
            'new_raw_price' => 'required|numeric|min:0',
        ]);

        $medicine = Medicines::findOrFail($request->medicine_id);
        $sourceItem = ReceivingItems::with('order_items')->findOrFail($request->receiving_item_id);
        if ((int) $sourceItem->order_items?->medicine_id !== (int) $medicine->id) {
            return response()->json([
                'success' => false,
                'message' => 'Item penerimaan tidak sesuai dengan obat yang akan diperbarui.',
            ], 422);
        }
        $oldPrice = (float) ($medicine->raw_price ?? $medicine->pharmacy_net_price ?? 0);
        $currentHetPrice = $medicine->het_price;
        $newRawPrice = (float) $request->new_raw_price;

        $medicine->update([
            'raw_price' => $newRawPrice,
            'pharmacy_net_price' => $newRawPrice,
            'net_price' => round($newRawPrice * 1.11),
        ]);

        MedicinePriceHistory::create([
            'user_id' => $user->id,
            'medicine_id' => $medicine->id,
            'source_receiving_item_id' => $sourceItem->id,
            'old_price' => $oldPrice,
            'old_het_price' => $currentHetPrice,
            'new_price' => $newRawPrice,
            // Sinkronisasi dari penerimaan hanya mengubah HNA, HET tetap.
            'new_het_price' => $currentHetPrice,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Harga master obat '{$medicine->name}' berhasil diperbarui menjadi Rp " . number_format($newRawPrice, 0, ',', '.'),
            'old_price' => $oldPrice,
            'new_price' => $newRawPrice,
        ]);
    }

    public function getorderhistory(Request $request)
    {
        $pharmacyId = getPurchasingPharmacyId() ?: getActivePharmacyId();
        $targetPharmacyIds = in_array((int) $pharmacyId, [1, 6, 9]) ? [9, 1] : [(int) $pharmacyId];

        $items = ReceivingDetails::query()
            ->with([
                'receiving',
                'creditor',
            ])
            ->withSum('receiving_items as total_amount', 'total')
            ->whereHas('receiving', function ($q) use ($targetPharmacyIds) {
                $q->whereIn('pharmacy_id', $targetPharmacyIds);
            });

        // Search Field and Value filter
        $searchField = $request->get('search_field', 'all');
        $search = trim($request->get('search', ''));

        if ($search !== '') {
            // Flexible match for date like "14 9", "14/09", "14-09", "14 09"
            $dateQuery = null;
            if (preg_match('/^(\d{1,2})[\s\/\-](\d{1,2})(?:[\s\/\-](\d{2,4}))?$/', $search, $m)) {
                $day = str_pad($m[1], 2, '0', STR_PAD_LEFT);
                $month = str_pad($m[2], 2, '0', STR_PAD_LEFT);
                $year = !empty($m[3]) ? (strlen($m[3]) == 2 ? '20' . $m[3] : $m[3]) : null;
                $dateQuery = $year ? "{$year}-{$month}-{$day}" : "-{$month}-{$day}";
            }

            $items->where(function ($query) use ($searchField, $search, $dateQuery) {
                if ($searchField === 'invoice_date') {
                    if ($dateQuery) {
                        $query->where('invoice_date', 'like', "%{$dateQuery}%");
                    } else {
                        $query->where('invoice_date', 'like', "%{$search}%")
                            ->orWhereRaw("DATE_FORMAT(invoice_date, '%d/%m/%Y') like ?", ["%{$search}%"])
                            ->orWhereRaw("DATE_FORMAT(invoice_date, '%d %c') like ?", ["%{$search}%"]);
                    }
                } elseif ($searchField === 'invoice_number') {
                    $query->where('invoice_number', 'like', "%{$search}%");
                } elseif ($searchField === 'creditor') {
                    $query->whereHas('creditor', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
                } elseif ($searchField === 'receiving_code') {
                    $query->where('receiving_details_code', 'like', "%{$search}%")
                        ->orWhereHas('receiving', function ($q) use ($search) {
                            $q->where('code', 'like', "%{$search}%");
                        });
                } elseif ($searchField === 'receive_date') {
                    if ($dateQuery) {
                        $query->whereHas('receiving', function ($q) use ($dateQuery) {
                            $q->where('date', 'like', "%{$dateQuery}%")
                                ->orWhereDate('created_at', 'like', "%{$dateQuery}%");
                        });
                    } else {
                        $query->whereHas('receiving', function ($q) use ($search) {
                            $q->where('date', 'like', "%{$search}%")
                                ->orWhereRaw("DATE_FORMAT(created_at, '%d/%m/%Y') like ?", ["%{$search}%"]);
                        });
                    }
                } else {
                    // Search all columns
                    $query->where('invoice_number', 'like', "%{$search}%")
                        ->orWhere('receiving_details_code', 'like', "%{$search}%")
                        ->orWhereHas('creditor', function ($q) use ($search) {
                            $q->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        })
                        ->orWhereHas('receiving', function ($q) use ($search) {
                            $q->where('code', 'like', "%{$search}%")
                                ->orWhere('date', 'like', "%{$search}%");
                        });

                    if ($dateQuery) {
                        $query->orWhere('invoice_date', 'like', "%{$dateQuery}%");
                    } else {
                        $query->orWhere('invoice_date', 'like', "%{$search}%")
                            ->orWhereRaw("DATE_FORMAT(invoice_date, '%d/%m/%Y') like ?", ["%{$search}%"])
                            ->orWhereRaw("DATE_FORMAT(invoice_date, '%d %c') like ?", ["%{$search}%"]);
                    }
                }
            });
        }

        // Optional date range
        if ($request->filled('start_date')) {
            $items->whereDate('invoice_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $items->whereDate('invoice_date', '<=', $request->end_date);
        }

        $items->orderByDesc('invoice_date')->orderByDesc('id');

        return DataTables::of($items)
            ->addIndexColumn()
            ->addColumn('receive_date', function ($row) {
                if (!empty($row->receiving?->date)) {
                    return $row->receiving->date;
                }
                return $row->created_at ? Carbon::parse($row->created_at)->format('d/m/Y') : '-';
            })
            ->addColumn('receive_code', function ($row) {
                return $row->receiving_details_code ?: ($row->receiving?->code ?? '-');
            })
            ->addColumn('invoice_date', function ($row) {
                return self::formatFlexibleDate($row->invoice_date, 'd/m/Y', true) ?? '-';
            })
            ->addColumn('invoice_number', function ($row) {
                return $row->invoice_number ?? '-';
            })
            ->addColumn('creditor', function ($row) {
                return $row->creditor?->name ?? '-';
            })
            ->addColumn('total_raw', function ($row) {
                return (float) ($row->total_amount ?? 0);
            })
            ->addColumn('total_formatted', function ($row) {
                return number_format((float) ($row->total_amount ?? 0), 0, ',', '.');
            })
            ->addColumn('rincian_url', function ($row) {
                return url('/receiving/rincian?rd_id=' . $row->id);
            })
            ->addColumn('action', function ($row) {
                $rincianUrl = url('/receiving/rincian?rd_id=' . $row->id);
                $printUrl = url('invoice/print/' . $row->id);

                return '<div class="inline-flex items-center gap-1.5">
                            <a href="' . $rincianUrl . '" 
                               class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-600 text-blue-700 hover:text-white border border-blue-200 text-xs font-semibold shadow-xs transition-all"
                               title="Lihat Rincian Item Faktur">
                                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                    <polyline points="14 2 14 8 20 8"></polyline>
                                    <line x1="16" y1="13" x2="8" y2="13"></line>
                                    <line x1="16" y1="17" x2="8" y2="17"></line>
                                    <polyline points="10 9 9 9 8 9"></polyline>
                                </svg>
                                <span>Rincian</span>
                            </a>
                            <a target="_blank" href="' . $printUrl . '" 
                               class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold shadow-xs transition-all"
                               title="Cetak Faktur">
                                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M6 9V3H18V9" />
                                    <rect x="6" y="14" width="12" height="7" rx="1" />
                                    <path d="M6 18H5A2 2 0 0 1 3 16V11A2 2 0 0 1 5 9H19A2 2 0 0 1 21 11V16A2 2 0 0 1 19 18H18" />
                                </svg>
                                <span>Cetak</span>
                            </a>
                        </div>';
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    public function orderList(Request $request)
    {
        $purchasingPharmacyId = getPurchasingPharmacyId();
        Order::syncStatusWithReceiving($purchasingPharmacyId ? [(int) $purchasingPharmacyId] : null);

        $items = Order::query()
            ->where('pharmacy_id', $purchasingPharmacyId)
            ->with(['order_items.receivingItems.receiving_details'])
            ->withCount('order_items')
            ->withCount(['order_items as active_items_count' => function ($q) {
                $q->where('quantity', '>', 0);
            }])
            ->withSum('order_items', 'total')
            ->orderByDesc('id');

        if ($request->filled('order_code')) {
            $searchTerm = $request->order_code;
            $items->where(function ($q) use ($searchTerm) {
                $q
                    ->where('code', 'like', '%' . $searchTerm . '%')
                    ->orWhereHas('order_items.receivingItems.receiving_details', function ($q2) use ($searchTerm) {
                        $q2->where('receiving_details_code', 'like', '%' . $searchTerm . '%');
                    });
            });
        }
        if ($request->filled('start_date')) {
            $items->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $items->whereDate('created_at', '<=', $request->end_date);
        }

        // Helper tombol: satu template, warna & label beda-beda lewat parameter.
        // stroke-width 1.75 + w-3.5 h-3.5 dipakai di SEMUA tombol (termasuk Lanjutkan/Terima)
        // supaya ukuran icon konsisten di seluruh kolom aksi.
        $actionBtn = function (string $href, string $label, string $iconPath, string $colorClasses, bool $blank = false) {
            $target = $blank ? ' target="_blank"' : '';
            return '<a href="' . $href . '"' . $target . ' class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium border rounded-lg transition-colors ' . $colorClasses . '">'
                . '<svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">' . $iconPath . '</svg>'
                . '<span>' . $label . '</span>'
                . '</a>';
        };

        return DataTables::of($items)
            ->addIndexColumn()
            ->addColumn('date', fn($row) => $row->date ? date('d M Y', strtotime($row->updated_at)) : '-')
            // SPB code + badge NT, dibatasi 3 + "+N lainnya" (bagian yang kamu suka, tetap dipertahankan)
            ->addColumn('code', function ($row) {
                $code = e($row->code ?? '0');
                $html = '<span style="font-size:10px" class="inline-flex items-center px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 font-nunito-bold tracking-wide border border-slate-200">' . $code . '</span>';

                $isEmpty = (($row->order_items_count ?? 0) == 0) || (($row->active_items_count ?? 0) == 0);
                if ($isEmpty) {
                    $html .= ' <span style="font-size:10px" class="inline-flex items-center px-2 py-0.5 rounded font-nunito font-semibold bg-rose-50 text-rose-600 border border-rose-200">Kosong</span>';
                }

                $codes = collect();
                if ($row->relationLoaded('order_items')) {
                    $codes = $row->order_items->flatMap(function ($item) {
                        return $item->receivingItems->map(function ($ri) {
                            return $ri->receiving_details->receiving_details_code ?? null;
                        });
                    })->filter()->unique()->values();
                }

                if ($codes->isNotEmpty()) {
                    $visibleLimit = 3;
                    $visible = $codes->take($visibleLimit);
                    $hidden = $codes->slice($visibleLimit);

                    // font-size disamakan: 11px, level "sekunder" yang sama buat badge NT & "+N lainnya"
                    $badge = fn($c) => '<span style="font-size:10px" class="inline-flex items-center px-2 py-0.5 rounded font-nunito font-medium bg-blue-50 text-blue-700 border border-blue-200">' . e($c) . '</span>';

                    $html .= '<div class="mt-1 flex flex-wrap items-center gap-1">';
                    foreach ($visible as $c) {
                        $html .= $badge($c);
                    }

                    if ($hidden->isNotEmpty()) {
                        $html .= '<details class="inline-block align-middle">';
                        $html .= '<summary class="list-none [&::-webkit-details-marker]:hidden inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-500 border border-slate-200 cursor-pointer hover:bg-slate-200">+' . $hidden->count() . ' lainnya</summary>';
                        $html .= '<div class="mt-1 flex flex-wrap gap-1">';
                        foreach ($hidden as $c) {
                            $html .= $badge($c);
                        }
                        $html .= '</div></details>';
                    }
                    $html .= '</div>';
                }

                return $html;
            })
            ->addColumn('effective_status', function ($row) {
                $hasReceivingItems = $row->relationLoaded('order_items') && $row->order_items->contains(function ($oi) {
                    return $oi->receivingItems->isNotEmpty();
                });

                return ((int) $row->status === 0 && $hasReceivingItems) ? 2 : (int) $row->status;
            })
            // Status badge — pakai raw inline style, bukan class Tailwind, supaya warnanya
            // pasti render tanpa tergantung content-scanning/build Tailwind (ini yang bikin
            // titik statusnya sempat tidak muncul sebelumnya)
            ->addColumn('status_order', function ($row) {
                $variants = [
                    'diterima' => ['label' => 'DITERIMA', 'text' => '#047857', 'bg' => '#ecfdf5', 'border' => '#a7f3d0', 'dot' => '#10b981'],
                    'dipesan' => ['label' => 'DIPESAN', 'text' => '#b45309', 'bg' => '#fffbeb', 'border' => '#fde68a', 'dot' => '#f59e0b'],
                    'pending' => ['label' => 'PENDING', 'text' => '#be123c', 'bg' => '#fff1f2', 'border' => '#fecdd3', 'dot' => '#f43f5e'],
                ];

                $hasReceivingItems = $row->relationLoaded('order_items') && $row->order_items->contains(function ($oi) {
                    return $oi->receivingItems->isNotEmpty();
                });
                $effectiveStatus = ((int) $row->status === 0 && $hasReceivingItems) ? 2 : (int) $row->status;

                $key = $effectiveStatus == 3 ? 'diterima' : (in_array($effectiveStatus, [1, 2], true) ? 'dipesan' : 'pending');
                $v = $variants[$key];

                return '<span style="display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:9999px; font-size:12px; font-weight:600; color:' . $v['text'] . '; background-color:' . $v['bg'] . '; border:1px solid ' . $v['border'] . ';">'
                    . '<span style="display:inline-block; width:6px; height:6px; border-radius:9999px; background-color:' . $v['dot'] . ';"></span>'
                    . $v['label']
                    . '</span>';
            })
            // Action buttons — Split Button Group (Primary + ••• Dropdown)
            ->addColumn('action', function ($row) {
                $isEmpty = (($row->order_items_count ?? 0) == 0) || (($row->active_items_count ?? 0) == 0);
                $hasDraftItems = false;
                if ($row->relationLoaded('order_items')) {
                    $hasDraftItems = $row->order_items->contains(function ($oi) {
                        return $oi->receivingItems->isNotEmpty();
                    });
                }
                $effectiveStatus = ((int) $row->status === 0 && $hasDraftItems) ? 2 : (int) $row->status;

                // Helper untuk action item di dalam dropdown menu
                $menuItem = function (string $href, string $label, string $iconSvg, string $colorClass = 'text-slate-700 hover:bg-slate-50', bool $blank = false) {
                    $target = $blank ? ' target="_blank"' : '';
                    return '<a href="' . $href . '"' . $target . ' class="flex items-center gap-2.5 px-3.5 py-2 text-xs font-semibold ' . $colorClass . ' transition-colors">'
                        . '<svg class="w-4 h-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">' . $iconSvg . '</svg>'
                        . '<span>' . $label . '</span>'
                        . '</a>';
                };

                $deleteMenuItem = '<button type="button" onclick="deleteEmptyOrder(' . $row->id . ", '" . e($row->code) . '\')" class="w-full flex items-center gap-2.5 px-3.5 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition-colors text-left">'
                    . '<svg class="w-4 h-4 shrink-0 text-rose-500" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg>'
                    . '<span>Hapus BPBA Kosong</span>'
                    . '</button>';

                $compareItem = $menuItem(
                    route('orders.comparison', $row->id),
                    'Bandingkan',
                    '<path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4"/>'
                );

                // STATUS 0: PENDING (hanya jika belum ada penerimaan sama sekali)
                if ($effectiveStatus == 0) {
                    $dropdownItems = ($isEmpty ? $deleteMenuItem : $menuItem(route('orders.create', ['order_id' => $row->id]), 'Buka Pesanan', '<path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.964-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>'));

                    return '<div class="btn-split-group btn-split-blue inline-flex items-stretch rounded-lg shadow-xs overflow-hidden">'
                        . '<a href="' . route('orders.create', ['order_id' => $row->id]) . '" class="btn-split-main inline-flex items-center gap-2 px-3.5 py-1.5 text-xs font-bold text-white transition-colors">'
                        . '<svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>'
                        . '<span>Lanjutkan</span>'
                        . '</a>'
                        . '<div class="relative action-dropdown-container inline-flex">'
                        . '<button type="button" class="btn-split-toggle btn-action-dropdown inline-flex items-center justify-center px-2.5 transition-colors" title="Aksi Lainnya">'
                        . '<svg class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>'
                        . '</button>'
                        . '<div class="action-dropdown-menu hidden fixed bg-white rounded-xl shadow-xl border border-slate-200/90 py-1.5 min-w-[175px] z-[99999]">'
                        . $dropdownItems
                        . '</div>'
                        . '</div>'
                        . '</div>';
                }

                $rincianItem = $menuItem(
                    '/orders/' . $row->id . '/rincian',
                    'Rincian',
                    '<path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>'
                );

                // STATUS 1 & 2: DIPESAN / DALAM PENERIMAAN (Emerald Solid Split Button)
                if ($effectiveStatus == 1 || $effectiveStatus == 2) {
                    $dropdownItems = ($hasDraftItems ? $rincianItem : '') . $compareItem . ($isEmpty ? '<div class="my-1 border-t border-slate-100"></div>' . $deleteMenuItem : '');

                    return '<div class="btn-split-group btn-split-emerald inline-flex items-stretch rounded-lg shadow-xs overflow-hidden">'
                        . '<a href="/receive/' . $row->id . '" class="btn-split-main inline-flex items-center gap-2 px-3.5 py-1.5 text-xs font-bold text-white transition-colors">'
                        . '<svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m9 12 2 2 4-4"/></svg>'
                        . '<span>Terima</span>'
                        . '</a>'
                        . '<div class="relative action-dropdown-container inline-flex">'
                        . '<button type="button" class="btn-split-toggle btn-action-dropdown inline-flex items-center justify-center px-2.5 transition-colors" title="Aksi Lainnya">'
                        . '<svg class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>'
                        . '</button>'
                        . '<div class="action-dropdown-menu hidden fixed bg-white rounded-xl shadow-xl border border-slate-200/90 py-1.5 min-w-[175px] z-[99999]">'
                        . $dropdownItems
                        . '</div>'
                        . '</div>'
                        . '</div>';
                }

                // STATUS 3: DITERIMA (Crisp White/Slate Split Button - Sesuai Mockup Pengguna)
                $invoiceItem = $menuItem(
                    '/receiving/' . $row->id . '/printorders',
                    'Cetak Invoice',
                    '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m8.25-2.142V8.25"/>',
                    'text-slate-700 hover:bg-slate-50',
                    true
                );

                $revisionItem = $menuItem(
                    '/orders/' . $row->id . '/revision',
                    'Revisi Faktur',
                    '<path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"/>'
                );

                $dropdownItems = $rincianItem . $invoiceItem . $revisionItem . $compareItem . ($isEmpty ? '<div class="my-1 border-t border-slate-100"></div>' . $deleteMenuItem : '');

                return '<div class="btn-split-group btn-split-white inline-flex items-stretch rounded-lg shadow-xs overflow-hidden">'
                    . '<a href="/receiving/' . $row->id . '/printspbfinal" target="_blank" class="btn-split-main inline-flex items-center gap-2 px-3.5 py-1.5 text-xs font-bold text-slate-800 transition-colors">'
                    . '<svg class="w-4 h-4 shrink-0 text-slate-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 17h2a2 2 0 0 0 2 -2v-4a2 2 0 0 0 -2 -2h-14a2 2 0 0 0 -2 2v4a2 2 0 0 0 2 2h2"/><path d="M17 9v-4a2 2 0 0 0 -2 -2h-6a2 2 0 0 0 -2 2v4"/><path d="M7 13m0 2a2 2 0 1 1 2 -2h6a2 2 0 1 1 2 2v4a2 2 0 0 1 -2 2h-6a2 2 0 0 1 -2 -2z"/></svg>'
                    . '<span>Cetak SPB</span>'
                    . '</a>'
                    . '<div class="relative action-dropdown-container inline-flex">'
                    . '<button type="button" class="btn-split-toggle btn-action-dropdown inline-flex items-center justify-center px-2.5 transition-colors" title="Menu Aksi Lainnya">'
                    . '<svg class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>'
                    . '</button>'
                    . '<div class="action-dropdown-menu hidden fixed bg-white rounded-xl shadow-xl border border-slate-200/90 py-1.5 min-w-[175px] z-[99999]">'
                    . $dropdownItems
                    . '</div>'
                    . '</div>';
            })
            // Total & Total PPN — font-size 13px (sengaja sedikit lebih besar dari 12px karena ini
            // yang paling penting dilihat kasir), no-wrap biar angka gak patah baris
            ->addColumn('total', fn($row) => '<span class="text-[13px] font-semibold text-slate-700 whitespace-nowrap tabular-nums">Rp ' . number_format($row->order_items_sum_total ?? 0, 0, ',', '.') . '</span>')
            ->addColumn('total_ppn', fn($row) => '<span class="text-[13px] font-bold text-slate-900 whitespace-nowrap tabular-nums">Rp ' . number_format(floor(($row->order_items_sum_total ?? 0) * 1.11), 0, ',', '.') . '</span>')
            ->rawColumns(['code', 'status_order', 'action', 'total', 'total_ppn'])
            ->make(true);
    }

    public function generateReceivingCode()
    {
        $year = now()->format('y');
        $month = now()->format('m');
        $prefix = $year . $month . 'RE';

        $codes = Receiving::where('code', 'like', "{$prefix}%")->pluck('code');

        $maxNumber = 0;
        foreach ($codes as $c) {
            $numPart = substr((string)$c, strlen($prefix));
            $val = (int) preg_replace('/[^\d]/', '', $numPart);
            if ($val > $maxNumber) {
                $maxNumber = $val;
            }
        }

        $nextNumber = $maxNumber + 1;
        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    public function generateReceivingDetailsCode($pharmacy_id)
    {
        $now = Carbon::now();
        $year = $now->format('y');
        $month = $now->format('m');
        $prefix = "NT-{$year}-{$month}/";

        $codes = ReceivingDetails::whereHas('receiving', function ($q) use ($pharmacy_id) {
            $q->where('pharmacy_id', $pharmacy_id);
        })
            ->where('receiving_details_code', 'like', "{$prefix}%")
            ->pluck('receiving_details_code');

        $maxNumber = 0;
        foreach ($codes as $c) {
            $numPart = substr((string)$c, strlen($prefix));
            $val = (int) preg_replace('/[^\d]/', '', $numPart);
            if ($val > $maxNumber) {
                $maxNumber = $val;
            }
        }

        $nextNumber = $maxNumber + 1;
        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    public function updateReceivingItem(Request $request, $id)
    {
        $request->validate([
            'qty_received' => 'required|numeric|min:0.01',
            'raw_price' => 'required|numeric|min:0',
            'batch' => 'required|string|max:255',
            'expired_date' => 'required|date',
            'discount' => 'required|numeric|min:0',
            'extra_discount' => 'required|numeric|min:0',
            'status' => 'required|string|max:100',
            'receiving_details_id' => 'nullable|integer|exists:receiving_details,id',
        ]);

        try {
            DB::beginTransaction();

            $item = ReceivingItems::with(['order_items.medicines', 'batches', 'receiving_details.receiving'])
                ->whereKey($id)->lockForUpdate()->firstOrFail();
            $orderItem = OrderItems::whereKey($item->order_items_id)->lockForUpdate()->firstOrFail();
            $medicine = Medicines::whereKey($orderItem->medicine_id)->lockForUpdate()->firstOrFail();
            $order = Order::findOrFail($orderItem->order_id);

            $targetDetailId = $request->input('receiving_details_id', $item->receiving_details_id);
            $targetDetail = ReceivingDetails::whereKey($targetDetailId)->lockForUpdate()->firstOrFail();
            $targetDetailIsForOrder = $this->revisionDetailBelongsToOrder($order, $targetDetail)
                || (int) $targetDetail->id === (int) $item->receiving_details_id;
            if (!$targetDetailIsForOrder) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Nomor terima tujuan bukan milik faktur ini.'], 422);
            }

            if ($paidDetail = $this->findFirstPaidDetailLocked([$item->receiving_details_id, $targetDetail->id])) {
                DB::rollBack();
                return $this->paidReceivingDetailResponse($paidDetail, 'mengubah atau memindahkan item');
            }

            $qty = (float) $request->qty_received;
            $otherReceivedQty = (float) $orderItem->receivingItems()
                ->where('id', '!=', $item->id)
                ->sum('qty_received');
            if ($orderItem->note !== 'Item susulan/pengganti saat revisi faktur') {
                if ($otherReceivedQty + $qty > (float) $orderItem->quantity + 0.000001) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Jumlah penerimaan melampaui jumlah pesanan BPBA setelah revisi.',
                    ], 422);
                }
            }
            $computedStatus = ($otherReceivedQty + $qty >= (float) $orderItem->quantity - 0.000001)
                ? 'Diterima Lengkap'
                : 'Diterima Kurang';
            $rawPrice = (float) str_replace(',', '.', (string) $request->raw_price);
            $discount = (float) str_replace(',', '.', (string) ($request->discount ?? 0));
            $extraDiscount = (float) str_replace(',', '.', (string) ($request->extra_discount ?? 0));
            $ppnType = strtoupper(trim((string) ($targetDetail->invoice_ppn ?? $orderItem->creditors?->ppn_type ?? 'TANPA')));
            $lineAmounts = self::computeReceivingLineAmounts($qty, $rawPrice, $discount, $extraDiscount, $ppnType);
            $total = $lineAmounts['total'];

            $oldDetailId = $item->receiving_details_id;
            $oldBatchId = $item->batches_id;
            $isCommittedToStock = !is_null($oldBatchId);
            $receiptIsPack = $item->receipt_is_pack !== null ? (bool) $item->receipt_is_pack : (bool) $orderItem->pack;
            $stockUnitFactor = max(1, (int) ($item->stock_unit_factor
                ?? ($receiptIsPack ? ($medicine->content ?? 1) : 1)));
            $itemData = [
                'receiving_details_id' => $targetDetail->id,
                'qty_received' => $qty,
                'qty' => $qty,
                'raw_price' => $rawPrice,
                'discount' => $discount,
                'extra_discount' => $extraDiscount,
                'subtotal' => $total,
                'total' => $total,
                'receipt_is_pack' => $receiptIsPack,
                'stock_unit_factor' => $stockUnitFactor,
                'batch' => $request->batch,
                'expired_date' => $request->expired_date,
                'status' => $computedStatus,
            ];

            // Draft receipts have not increased inventory yet; editing them must not touch stock or stock cards.
            if (!$isCommittedToStock) {
                $item->update($itemData);
                if ($orderItem->note === 'Item susulan/pengganti saat revisi faktur') {
                    $orderItem->update([
                        'price' => $rawPrice,
                        'quantity' => $qty,
                        'total' => $total,
                    ]);
                }
            } else {
                $content = $stockUnitFactor;
                $oldActualQty = max(0, (float) $item->qty_received * $content);
                $newActualQty = $qty * $content;
                $pharmacyId = $item->batches?->pharmacy_id
                    ?? $item->receiving_details?->receiving?->pharmacy_id
                    ?? $order->pharmacy_id
                    ?? getPurchasingPharmacyId()
                    ?? getActivePharmacyId();
                $isWarehouse = isWarehousePharmacy($pharmacyId);
                $targetBatch = Batches::where('medicine_id', $medicine->id)
                    ->where('name', $request->batch)
                    ->whereDate('expired_date', $request->expired_date)
                    ->where('pharmacy_id', $pharmacyId)
                    ->lockForUpdate()->first();
                if (!$targetBatch) {
                    $targetBatch = Batches::create([
                        'medicine_id' => $medicine->id,
                        'name' => $request->batch,
                        'expired_date' => $request->expired_date,
                        'pharmacy_id' => $pharmacyId,
                        'status' => 0,
                        'stock' => 0,
                    ]);
                }

                $sourceBatch = Batches::whereKey($oldBatchId)->lockForUpdate()->first();
                if ($isWarehouse && !$sourceBatch) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Batch sumber tidak ditemukan; stok tidak diubah.'], 409);
                }
                $branchTransferItems = collect();
                $transferItem = null;
                if (!$isWarehouse) {
                    $branchTransferItems = MedicineTransferItems::where('batches_id', $oldBatchId)
                        ->lockForUpdate()
                        ->get();

                    if ($branchTransferItems->isEmpty()) {
                        DB::rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => 'Relasi stok cabang ke batch penerimaan tidak ditemukan. Revisi dibatalkan agar tidak mengurangi stok/kartu stok milik transaksi lain.',
                        ], 409);
                    }

                    $transferItem = $branchTransferItems->firstWhere('receiving_items_id', $item->id)
                        ?? $branchTransferItems->firstWhere('etalases_id', 99)
                        ?? $branchTransferItems->first();

                    if ($transferItem && !$transferItem->receiving_items_id) {
                        $transferItem->update(['receiving_items_id' => $item->id]);
                    }
                }
                $sameBatch = $sourceBatch && (int) $sourceBatch->id === (int) $targetBatch->id;
                $stockBefore = (float) $medicine->stock;
                $stockAdded = 0;
                $stockReversed = 0;
                $transferHeaderId = $transferItem?->medicine_transfer_id;

                if ($sameBatch) {
                    $delta = $newActualQty - $oldActualQty;
                    if ($delta > 0) {
                        $absorbed = $this->absorbUnreversedDeletedReceipts(
                            (int) $medicine->id,
                            (int) $pharmacyId,
                            (int) $targetBatch->id,
                            (float) $delta,
                            (bool) $isWarehouse,
                            (int) $order->id,
                            $targetDetail->creditor_code,
                            $targetDetail->invoice_number
                        );
                        $stockAdded = max(0, $delta - $absorbed);
                        if ($stockAdded > 0) {
                            $medicine->increment('stock', $stockAdded);
                        }
                        if ($isWarehouse) {
                            if ($stockAdded > 0) {
                                $targetBatch->increment('stock', $stockAdded);
                            }
                        } elseif ($transferItem) {
                            if ($stockAdded > 0) {
                                $transferItem->increment('qty', $stockAdded);
                            }
                            $transferItem->original_qty = max(0, (float) ($transferItem->original_qty ?? 0)) + $delta;
                            $transferItem->save();
                        }
                    } elseif ($delta < 0) {
                        // Batasi hanya oleh stok milik faktur ini (batch gudang / total stok batch di seluruh etalase cabang).
                        // medicines.stock global TIDAK dipakai sebagai batas: jika sudah minus/tidak sinkron,
                        // batch akan tersisa stok "hantu" (kasus EJF218: -490 dari 500).
                        $available = $isWarehouse
                            ? (float) $sourceBatch->stock
                            : (float) $branchTransferItems->sum(fn($r) => max(0, (float) $r->qty));
                        $stockReversed = min(abs($delta), max(0, $available));
                        if ($stockReversed > 0) {
                            $medicine->decrement('stock', $stockReversed);
                            if ($isWarehouse) {
                                $sourceBatch->decrement('stock', $stockReversed);
                            } else {
                                $sortedBranchItems = $branchTransferItems->sortBy(function ($row) use ($item) {
                                    if ((int) $row->receiving_items_id === (int) $item->id) return 1;
                                    if ((int) $row->etalases_id === 99) return 2;
                                    return 3;
                                });

                                $remainingDeduct = $stockReversed;
                                foreach ($sortedBranchItems as $row) {
                                    $rowQty = max(0, (float) $row->qty);
                                    if ($rowQty <= 0) continue;

                                    $deduct = min($remainingDeduct, $rowQty);
                                    $newQty = $rowQty - $deduct;
                                    $remainingDeduct -= $deduct;

                                    $row->qty = $newQty;
                                    $row->original_qty = max(0, (float) ($row->original_qty ?? 0) - $deduct);
                                    $row->save();

                                    if ($remainingDeduct <= 0) break;
                                }
                            }
                        }
                    }
                } else {
                    // Changing batch on an existing receipt:
                    // Avoid phantom stock by only moving the still-available inventory from the old batch,
                    // accounting for units that were already consumed or sold from this receipt line.
                    $available = $isWarehouse
                        ? (float) ($sourceBatch?->stock ?? 0)
                        : (float) $branchTransferItems->sum(fn($r) => max(0, (float) $r->qty));
                    $available = max(0, min($oldActualQty, $available));
                    $alreadyConsumed = max(0, $oldActualQty - $available);
                    $stockReversed = $available;

                    if ($stockReversed > 0) {
                        $medicine->decrement('stock', $stockReversed);
                        if ($isWarehouse && $sourceBatch) {
                            $sourceBatch->decrement('stock', $stockReversed);
                        } elseif (!$isWarehouse) {
                            $sortedBranchItems = $branchTransferItems->sortBy(function ($row) use ($item) {
                                if ((int) $row->receiving_items_id === (int) $item->id) return 1;
                                if ((int) $row->etalases_id === 99) return 2;
                                return 3;
                            });

                            $remainingDeduct = $stockReversed;
                            foreach ($sortedBranchItems as $row) {
                                $rowQty = max(0, (float) $row->qty);
                                if ($rowQty <= 0) continue;

                                $deduct = min($remainingDeduct, $rowQty);
                                $newQty = $rowQty - $deduct;
                                $remainingDeduct -= $deduct;

                                $row->qty = $newQty;
                                $row->original_qty = max(0, (float) ($row->original_qty ?? 0) - $deduct);
                                $row->save();

                                if ($remainingDeduct <= 0) break;
                            }
                        }
                    }

                    if ($transferItem) {
                        $transferItem->delete();
                    }

                    $extraIncrease = max(0, $newActualQty - $oldActualQty);
                    $absorbedFromDeleted = $extraIncrease > 0
                        ? $this->absorbUnreversedDeletedReceipts(
                            (int) $medicine->id,
                            (int) $pharmacyId,
                            (int) $targetBatch->id,
                            (float) $extraIncrease,
                            (bool) $isWarehouse,
                            (int) $order->id,
                            $targetDetail->creditor_code,
                            $targetDetail->invoice_number
                        )
                        : 0.0;

                    if ($oldBatchId && (int) $oldBatchId !== (int) $targetBatch->id) {
                        MedicineTransferItems::where('status', 0)
                            ->where('source_batches_id', $oldBatchId)
                            ->update(['source_batches_id' => $targetBatch->id]);
                    }

                    $targetStockToAdd = max(0, $newActualQty - $alreadyConsumed - $absorbedFromDeleted);
                    $stockAdded = $targetStockToAdd;

                    if ($targetStockToAdd > 0) {
                        $medicine->increment('stock', $targetStockToAdd);
                        if ($isWarehouse) {
                            $targetBatch->increment('stock', $targetStockToAdd);
                        }
                    }

                    if (!$isWarehouse) {
                        if (!$transferHeaderId) {
                            $transferHeaderId = MedicineTransfers::create([
                                'code' => $this->generateTransfersCode(),
                                'status' => 1,
                                'user_id' => auth()->id() ?? 1,
                            ])->id;
                        }
                        MedicineTransferItems::create([
                            'medicine_transfer_id' => $transferHeaderId,
                            'batches_id' => $targetBatch->id,
                            'receiving_items_id' => $item->id,
                            'etalases_id' => 99,
                            'qty' => $targetStockToAdd,
                            'original_qty' => $newActualQty,
                            'status' => 1,
                        ]);
                    }
                    $itemData['batches_id'] = $targetBatch->id;
                }

                if (!$sameBatch) {
                    $afterReverse = $stockBefore - $stockReversed;
                    if ($stockReversed > 0) {
                        ItemsLog::create([
                            'transaction_code' => 'REV-' . $item->id . '-OUT',
                            'code' => $this->generateItemsLogCode(),
                            'type' => 'RV',
                            'medicine_id' => $medicine->id,
                            'qty' => -$stockReversed,
                            'qty_before' => $stockBefore,
                            'qty_after' => $afterReverse,
                            'total' => 0,
                            'date' => Carbon::now()->format('Y-m-d H:i:s'),
                            'status' => 8,
                            'batches_id' => $oldBatchId,
                            'user_id' => auth()->id(),
                        ]);
                    }
                    if ($stockAdded > 0) {
                        ItemsLog::create([
                            'transaction_code' => 'REV-' . $item->id . '-IN',
                            'code' => $this->generateItemsLogCode(),
                            'type' => 'RV',
                            'medicine_id' => $medicine->id,
                            'qty' => $stockAdded,
                            'qty_before' => $afterReverse,
                            'qty_after' => (float) $medicine->fresh()->stock,
                            'total' => $total,
                            'date' => Carbon::now()->format('Y-m-d H:i:s'),
                            'status' => 8,
                            'batches_id' => $targetBatch->id,
                            'user_id' => auth()->id(),
                        ]);
                    }
                } else {
                    $stockDelta = $stockAdded - $stockReversed;
                    if ($stockDelta != 0) {
                        ItemsLog::create([
                            'transaction_code' => 'REV-' . $item->id,
                            'code' => $this->generateItemsLogCode(),
                            'type' => 'RV',
                            'medicine_id' => $medicine->id,
                            'qty' => $stockDelta,
                            'qty_before' => $stockBefore,
                            'qty_after' => (float) $medicine->fresh()->stock,
                            'total' => $total - (float) $item->total,
                            'date' => Carbon::now()->format('Y-m-d H:i:s'),
                            'status' => 8,
                            'batches_id' => $itemData['batches_id'] ?? $oldBatchId,
                            'user_id' => auth()->id(),
                        ]);
                    }
                }

                if ($orderItem->note === 'Item susulan/pengganti saat revisi faktur') {
                    $orderItem->update([
                        'price' => $rawPrice,
                        'quantity' => $qty,
                        'total' => $total,
                    ]);
                }

                $item->update($itemData);
            }

            if ($oldDetailId && (int) $oldDetailId !== (int) $targetDetail->id
                && !ReceivingItems::where('receiving_details_id', $oldDetailId)->exists()) {
                ReceivingDetails::whereKey($oldDetailId)->first()?->delete();
            }

            if ($isCommittedToStock && $targetDetail->receiving_id) {
                Receiving::syncPostedZeroStatus(null, [(int) $targetDetail->receiving_id]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $isCommittedToStock
                    ? 'Revisi disimpan; stok dan kartu stok disesuaikan berdasarkan unit dasar yang masih tersedia.'
                    : 'Revisi draft disimpan; stok belum berubah karena penerimaan belum dibukukan.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengubah data: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function deleteReceivingItem($id)
    {
        try {
            DB::beginTransaction();

            $item = ReceivingItems::with(['order_items', 'batches', 'receiving_details.receiving'])
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();
            if (!$item->order_items) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Item tidak terhubung ke obat yang valid.'], 422);
            }

            if ($paidDetail = $this->findFirstPaidDetailLocked([$item->receiving_details_id])) {
                DB::rollBack();
                return $this->paidReceivingDetailResponse($paidDetail, 'menghapus item');
            }

            $orderItem = OrderItems::whereKey($item->order_items_id)->lockForUpdate()->firstOrFail();
            $qtyToReverse = 0;

            // A null batch means the receipt is still a draft and never affected stock.
            if ($item->batches_id) {
                $medicine = Medicines::whereKey($orderItem->medicine_id)->lockForUpdate()->firstOrFail();
                $pharmacyId = $item->batches?->pharmacy_id
                    ?? $item->receiving_details?->receiving?->pharmacy_id
                    ?? $orderItem->orders?->pharmacy_id
                    ?? getPurchasingPharmacyId()
                    ?? getActivePharmacyId();
                $isWarehouse = isWarehousePharmacy($pharmacyId);
                $receiptIsPack = $item->receipt_is_pack !== null ? (bool) $item->receipt_is_pack : (bool) $orderItem->pack;
                $content = max(1, (int) ($item->stock_unit_factor
                    ?? ($receiptIsPack ? ($medicine->content ?? 1) : 1)));
                $actualQty = max(0, (float) $item->qty_received * $content);
                $stockBefore = (float) $medicine->stock;
                $batch = $isWarehouse
                    ? Batches::whereKey($item->batches_id)->lockForUpdate()->first()
                    : null;
                if ($isWarehouse && !$batch) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Batch stok tidak ditemukan; stok tidak diubah.'], 409);
                }

                $branchTransferItems = collect();
                if (!$isWarehouse) {
                    // Di apotek cabang, barang dari faktur ini mungkin masih di Etalase 99,
                    // atau sudah dimutasi ke etalase lain (misal Etalase Kasir/Depan).
                    // Kumpulkan semua baris transfer milik batch ini di cabang tersebut:
                    $branchTransferItems = MedicineTransferItems::where('batches_id', $item->batches_id)
                        ->lockForUpdate()
                        ->get();

                    if ($branchTransferItems->isEmpty()) {
                        DB::rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => 'Relasi stok cabang ke batch penerimaan tidak ditemukan. Penghapusan dibatalkan agar stok/kartu stok transaksi lain tidak berubah.',
                        ], 409);
                    }

                    // Total stok fisik batch yang masih ada di cabang (di seluruh etalase):
                    $availableFromReceipt = (float) $branchTransferItems->sum(fn($row) => max(0, (float) $row->qty));
                } else {
                    $availableFromReceipt = (float) $batch->stock;
                }

                $postedInfo = $this->resolveReceiptPostedLedgerQty(
                    $item,
                    (int) $orderItem->medicine_id,
                    (int) $pharmacyId,
                    (float) $actualQty,
                    !$isWarehouse ? $branchTransferItems : null
                );
                $effectiveReceiptQty = $postedInfo['effective_qty'];

                $qtyToReverse = min($effectiveReceiptQty, max(0, $availableFromReceipt));
                $unreversedQty = $postedInfo['allow_unreversed']
                    ? max(0, $effectiveReceiptQty - $qtyToReverse)
                    : 0.0;

                if ($qtyToReverse > 0) {
                    $medicine->decrement('stock', $qtyToReverse);
                    if ($isWarehouse) {
                        $batch->decrement('stock', $qtyToReverse);
                    } else {
                        // Kurangi stok di cabang dengan urutan prioritas:
                        // 1. Baris yang terhubung langsung ke receiving_items_id faktur ini
                        // 2. Baris di Etalase 99 (Gudang Penerimaan Cabang)
                        // 3. Baris di etalase lainnya (Etalase Kasir/Depan, dll.)
                        $sortedBranchItems = $branchTransferItems->sortBy(function ($row) use ($item) {
                            if ((int) $row->receiving_items_id === (int) $item->id) {
                                return 1;
                            }
                            if ((int) $row->etalases_id === 99) {
                                return 2;
                            }
                            return 3;
                        });

                        $remainingDeduct = $qtyToReverse;
                        foreach ($sortedBranchItems as $row) {
                            $rowQty = max(0, (float) $row->qty);
                            if ($rowQty <= 0) {
                                continue;
                            }

                            $deduct = min($remainingDeduct, $rowQty);
                            $newQty = $rowQty - $deduct;
                            $remainingDeduct -= $deduct;

                            $row->qty = $newQty;
                            $row->original_qty = max(0, (float) ($row->original_qty ?? 0) - $deduct);
                            $row->save();

                            if ($remainingDeduct <= 0) {
                                break;
                            }
                        }
                    }
                }

                if ($qtyToReverse > 0 || $unreversedQty > 0) {
                    ItemsLog::create([
                        'transaction_code' => 'REV-DEL-' . $item->id,
                        'code' => $this->generateItemsLogCode(),
                        'type' => 'RV',
                        'medicine_id' => $orderItem->medicine_id,
                        'qty' => -$qtyToReverse,
                        'qty_before' => $stockBefore,
                        'qty_after' => (float) $medicine->fresh()->stock,
                        'total' => $unreversedQty,
                        'date' => Carbon::now()->format('Y-m-d H:i:s'),
                        'status' => 9,
                        'batches_id' => $item->batches_id,
                        'user_id' => auth()->id(),
                    ]);
                }

                if (!$isWarehouse) {
                    // Bersihkan baris transfer penerimaan spesifik milik item faktur ini jika ada
                    $directTransferItem = $branchTransferItems->firstWhere('receiving_items_id', $item->id);
                    if ($directTransferItem) {
                        $transferHeaderId = $directTransferItem->medicine_transfer_id;
                        $directTransferItem->delete();
                        if ($transferHeaderId && !MedicineTransferItems::where('medicine_transfer_id', $transferHeaderId)->exists()) {
                            MedicineTransfers::whereKey($transferHeaderId)->delete();
                        }
                    }
                }
            }

            $item->delete();

            // Only remove the auxiliary order line created by this revision flow. Keep original BPBA lines intact.
            if ($orderItem->note === 'Item susulan/pengganti saat revisi faktur'
                && !ReceivingItems::where('order_items_id', $orderItem->id)->exists()) {
                $orderItem->delete();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => !$item->batches_id
                    ? 'Draft penerimaan dihapus; stok dan kartu stok tidak berubah.'
                    : ($actualQty > $qtyToReverse
                        ? 'Item dihapus. ' . rtrim(rtrim(number_format($actualQty - $qtyToReverse, 2, ',', '.'), '0'), ',') . ' unit sudah terjual/tidak tersedia; stok dan kartu stok hanya dikurangi untuk unit yang masih tersisa.'
                        : 'Item dihapus dan stok serta kartu stok disesuaikan.'),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Revision delete error', ['message' => $e->getMessage(), 'line' => $e->getLine()]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus item',
            ], 500);
        }
    }

    public function deleteReceivingDraftItem($id)
    {
        try {
            DB::beginTransaction();

            $item = ReceivingItems::with('order_items')->whereKey($id)->lockForUpdate()->firstOrFail();

            if (!is_null($item->batches_id)) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Barang sudah diterima dan disimpan, tidak dapat dihapus',
                ], 422);
            }

            $orderId = $item->order_items?->order_id;
            $detailId = $item->receiving_details_id;

            if ($paidDetail = $this->findFirstPaidDetailLocked([$detailId])) {
                DB::rollBack();
                return $this->paidReceivingDetailResponse($paidDetail, 'menghapus draft item');
            }

            $item->delete();

            if ($detailId && !ReceivingItems::where('receiving_details_id', $detailId)->exists()) {
                ReceivingDetails::whereKey($detailId)->first()?->delete();
            }

            DB::commit();

            $activeDraftDetails = $orderId
                ? $this->getActiveDraftFakturReceivingDetails((int) $orderId, $detailId ? (int) $detailId : null)
                : collect();
            $summary = self::summarizeReceivingDetailsByPrintRule($activeDraftDetails);
            $draftFakturSummaries = $orderId
                ? $this->buildDraftFakturSummariesForOrder((int) $orderId)
                : [];

            return response()->json([
                'success' => true,
                'message' => 'Item berhasil dihapus',
                'summary' => $summary,
                'draft_summaries' => $draftFakturSummaries,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Delete draft item error', ['message' => $e->getMessage(), 'line' => $e->getLine()]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus item',
            ], 500);
        }
    }

    public function invoiceRevision($orderId)
    {
        $order = Order::with([
            'order_items.medicines',
            'order_items.creditors',
            'order_items.receivingItems.batches',
            'order_items.receivingItems.locations',
            'order_items.receivingItems.etalases',
        ])->findOrFail($orderId);

        $rdIdsFromItems = ReceivingItems::whereIn('order_items_id', $order->order_items->pluck('id'))
            ->pluck('receiving_details_id')
            ->unique()
            ->filter();

        $orderSpCodes = $order->order_items->pluck('order_items_code')->filter();

        $allReceivingDetails = ReceivingDetails::where(function ($q) use ($rdIdsFromItems, $order, $orderSpCodes) {
            $q->whereIn('id', $rdIdsFromItems);
            if ($order->receiving_id) {
                $q->orWhere('receiving_id', $order->receiving_id);
            }
            if ($orderSpCodes->isNotEmpty()) {
                $q->orWhereIn('sp_code', $orderSpCodes);
            }
        })
            ->with([
                'receiving_items' => function ($q) use ($order) {
                    $q
                        ->whereIn('order_items_id', $order->order_items->pluck('id'))
                        ->with(['order_items.medicines', 'batches', 'locations', 'etalases']);
                },
                'creditor'
            ])
            ->when(Schema::hasTable('finance_payments'), fn ($q) => $q->withCount('payments'))
            ->when(
                Schema::hasTable('purchase_returns'),
                fn ($q) => $q->withCount([
                    'purchaseReturns' => fn ($pr) => $pr->where('status', '!=', 'dibatalkan'),
                ])
            )
            ->when(
                Schema::hasTable('receiving_invoice_revisions'),
                fn ($q) => $q->with(['invoiceRevisions.reviser:id,name'])
            )
            ->orderBy('id', 'asc')
            ->get();

        $knownItemIds = $allReceivingDetails->flatMap->receiving_items->pluck('id');
        $orphanedItems = ReceivingItems::whereIn('order_items_id', $order->order_items->pluck('id'))
            ->whereNotIn('id', $knownItemIds)
            ->with(['order_items.medicines', 'batches', 'locations', 'etalases'])
            ->get();

        $orderItemsData = $order->order_items->map(function ($oi) {
            $receivedQty = $oi->receivingItems->whereNotNull('batches_id')->sum('qty_received');
            $remainingQty = max(0, (float) $oi->quantity - (float) $receivedQty);
            return [
                'id' => $oi->id,
                'medicine_id' => $oi->medicine_id,
                'medicine_name' => $oi->medicines->name ?? '-',
                'ordered_qty' => (float) $oi->quantity,
                'received_qty' => (float) $receivedQty,
                'remaining_qty' => (float) $remainingQty,
                'price' => (float) ($oi->price ?? 0),
                'raw_price' => (float) ($oi->medicines->raw_price ?? 0),
                'content' => (int) ($oi->medicines->content ?? 1),
                'unit' => $oi->medicines->unit ?? '',
                'packaging' => $oi->medicines->packaging ?? '',
                'discount' => (float) ($oi->discount ?? 0),
                'pack' => (bool) $oi->pack,
            ];
        });

        $canEditPaidInvoice = hasFeatureAccess(
            'receiving.edit_paid_invoice_number',
            ['administrator', 'General Manager', 'Finance', 'HO'],
            auth()->user()
        );

        return view('orders.revision', compact(
            'order',
            'allReceivingDetails',
            'orphanedItems',
            'orderItemsData',
            'canEditPaidInvoice'
        ));
    }

    public function searchMasterMedicine(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $search = preg_replace('/\s+/', ' ', $search);
        $historyFilter = $request->boolean('history_filter');

        if (mb_strlen($search) < ($historyFilter ? 1 : 2)) {
            return response()->json(['data' => []]);
        }

        $tokens = array_values(array_filter(explode(' ', $search)));

        $items = Medicines::query()
            ->select([
                'medicines.id',
                'medicines.code',
                'medicines.name',
                'medicines.raw_price',
                'medicines.content',
                'medicines.unit',
                'medicines.packaging',
                'factories.name as factory_name',
            ])
            ->leftJoin('factories', 'factories.id', '=', 'medicines.factory_id')
            ->where(function ($q) use ($tokens) {
                foreach ($tokens as $token) {
                    $q->where(function ($tq) use ($token) {
                        $tq->where('medicines.name', 'like', "%{$token}%")
                            ->orWhere('medicines.code', 'like', "%{$token}%");
                    });
                }
            })
            ->orderByRaw("
                CASE 
                    WHEN medicines.name LIKE ? THEN 1
                    WHEN medicines.name LIKE ? THEN 2
                    WHEN medicines.code LIKE ? THEN 3
                    ELSE 4
                END, medicines.name ASC
            ", [$search . '%', '%-' . $search . '%', $search . '%'])
            ->limit($historyFilter ? 10 : 20)
            ->get();

        return response()->json([
            'data' => $items->map(fn($m) => [
                'id' => $m->id,
                'code' => $m->code,
                'name' => $m->name,
                'raw_price' => (float) $m->raw_price,
                'content' => (int) ($m->content ?? 1),
                'unit' => $m->unit,
                'packaging' => $m->packaging,
                'factory_name' => $m->factory_name,
            ]),
        ]);
    }

    public function addRevisionItem(Request $request, $orderId)
    {
        $request->validate([
            'receiving_details_id' => 'required|integer|exists:receiving_details,id',
            'batch' => 'required|string|max:255',
            'expired_date' => 'required|date',
            'qty_received' => 'required|numeric|min:0.01',
            'raw_price' => 'required|numeric|min:0.01',
            'discount' => 'nullable|numeric|min:0',
            'extra_discount' => 'nullable|numeric|min:0',
            'pack' => 'nullable|boolean',
        ]);

        try {
            DB::beginTransaction();

            $order = Order::with('order_items')->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $detail = ReceivingDetails::whereKey($request->receiving_details_id)->lockForUpdate()->firstOrFail();
            $detailBelongsToOrder = $this->revisionDetailBelongsToOrder($order, $detail);
            if (!$detailBelongsToOrder) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Nomor terima bukan bagian dari faktur ini.'], 422);
            }

            if (ReceivingDetails::hasFinancePaymentsForDetail((int) $detail->id, true)) {
                DB::rollBack();
                return $this->paidReceivingDetailResponse($detail, 'menambahkan item');
            }

            if ($request->filled('order_items_id')) {
                $orderItem = OrderItems::with('medicines')->where('order_id', $orderId)
                    ->lockForUpdate()->findOrFail($request->order_items_id);
                if ($request->has('pack') && $request->boolean('pack') !== (bool) $orderItem->pack) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Kemasan untuk item dari faktur mengikuti kemasan pesanan awal. Gunakan mode Master Obat untuk menambah item dengan kemasan berbeda.',
                    ], 422);
                }
                if ($orderItem->note !== 'Item susulan/pengganti saat revisi faktur') {
                    $alreadyReceived = (float) $orderItem->receivingItems()->sum('qty_received');
                    if ($alreadyReceived + (float) $request->qty_received > (float) $orderItem->quantity + 0.000001) {
                        DB::rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => 'Jumlah tambahan melampaui sisa kuantitas pada BPBA. Tambahkan item lewat mode Master Obat jika ini barang susulan/pengganti.',
                        ], 422);
                    }
                }
            } elseif ($request->filled('medicine_id')) {
                $medicine = Medicines::findOrFail($request->medicine_id);
                $firstItem = $order->order_items->first();
                $orderItem = OrderItems::create([
                    'order_items_code' => $firstItem->order_items_code ?? ('SP-' . $order->id),
                    'order_id' => $order->id,
                    'medicine_id' => $medicine->id,
                    'creditor_code' => $detail->creditor_code ?? $firstItem?->creditor_code,
                    'pack' => $request->boolean('pack') ? 1 : 0,
                    'price' => (float) preg_replace('/[^\d.]/', '', (string) $request->raw_price),
                    'quantity' => (float) $request->qty_received,
                    'total' => (float) preg_replace('/[^\d.]/', '', (string) ($request->total ?? 0)),
                    'note' => 'Item susulan/pengganti saat revisi faktur',
                    'status' => 1,
                ]);
            } else {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Pilih obat terlebih dahulu.'], 422);
            }

            $medicineId = $orderItem->medicine_id;
            $medicine = Medicines::whereKey($medicineId)->lockForUpdate()->firstOrFail();
            $pharmacyId = $order->pharmacy_id
                ?? $detail->receiving?->pharmacy_id
                ?? getPurchasingPharmacyId()
                ?? getActivePharmacyId();

            $isPack = $request->filled('order_items_id')
                ? (bool) $orderItem->pack
                : $request->boolean('pack');
            $content = $isPack ? max(1, (int) ($medicine->content ?? 1)) : 1;
            $qtyReceived = (float) $request->qty_received;
            $actualQty = $qtyReceived * $content;

            $rawPrice = (float) preg_replace('/[^\d.]/', '', (string) $request->raw_price);
            $discount = (float) preg_replace('/[^\d.]/', '', (string) ($request->discount ?? 0));
            $extraDiscount = (float) preg_replace('/[^\d.]/', '', (string) ($request->extra_discount ?? 0));
            $ppnType = strtoupper(trim((string) ($detail->invoice_ppn ?? $orderItem->creditors?->ppn_type ?? 'TANPA')));
            $lineAmounts = self::computeReceivingLineAmounts($qtyReceived, $rawPrice, $discount, $extraDiscount, $ppnType);
            $total = $lineAmounts['total'];

            // Keep the auxiliary order line's commercial quantity and amount in the same unit as its receipt row.
            if ($orderItem->note === 'Item susulan/pengganti saat revisi faktur') {
                $orderItem->update([
                    'pack' => $isPack ? 1 : 0,
                    'price' => $rawPrice,
                    'quantity' => $qtyReceived,
                    'total' => $total,
                ]);
            }

            $batch = Batches::firstOrCreate(
                [
                    'medicine_id' => $medicineId,
                    'name' => $request->batch,
                    'expired_date' => $request->expired_date,
                    'pharmacy_id' => $pharmacyId,
                ],
                [
                    'status' => 0,
                    'stock' => 0,
                ]
            );

            $isWarehouse = isWarehousePharmacy($pharmacyId);
            $absorbedQty = $this->absorbUnreversedDeletedReceipts(
                (int) $medicineId,
                (int) $pharmacyId,
                (int) $batch->id,
                (float) $actualQty,
                (bool) $isWarehouse,
                (int) $order->id,
                $detail->creditor_code,
                $detail->invoice_number
            );
            $effectiveQtyToAdd = max(0, $actualQty - $absorbedQty);

            $qtyBefore = (float) $medicine->stock;
            if ($effectiveQtyToAdd > 0) {
                $medicine->increment('stock', $effectiveQtyToAdd);
            }

            if (!$isWarehouse) {
                $transferHeader = MedicineTransfers::create([
                    'code' => $this->generateTransfersCode(),
                    'status' => 1,
                    'user_id' => auth()->user()->id ?? 1,
                ]);
            } elseif ($effectiveQtyToAdd > 0) {
                Batches::where('id', $batch->id)->increment('stock', $effectiveQtyToAdd);
                app(StockLedgerService::class)->settleNegativeWarehouseStock(
                    (int) $medicineId,
                    (int) $pharmacyId,
                    $batch,
                    (float) $effectiveQtyToAdd
                );
            }

            $receivingItem = ReceivingItems::create([
                'receiving_details_id' => $detail->id,
                'order_items_id' => $orderItem->id,
                'qty_received' => $qtyReceived,
                'qty' => $qtyReceived,
                'receipt_is_pack' => $isPack,
                'stock_unit_factor' => $content,
                'raw_price' => $rawPrice,
                'discount' => $discount,
                'extra_discount' => $extraDiscount,
                'expired_date' => $request->expired_date,
                'batch' => $request->batch,
                'total' => $total,
                'status' => $request->status ?? 1,
                'batches_id' => $batch->id,
            ]);

            if ($detail->receiving_id) {
                Receiving::syncPostedZeroStatus(null, [(int) $detail->receiving_id]);
            }

            if (!$isWarehouse && isset($transferHeader)) {
                $createdTransferItem = MedicineTransferItems::create([
                    'medicine_transfer_id' => $transferHeader->id,
                    'batches_id' => $batch->id,
                    'receiving_items_id' => $receivingItem->id,
                    'etalases_id' => 99,
                    'qty' => $effectiveQtyToAdd,
                    'original_qty' => $actualQty,
                    'status' => 1,
                ]);

                if ((float) $effectiveQtyToAdd > 0) {
                    app(StockLedgerService::class)->settleNegativeCounterStock(
                        (int) $batch->medicine_id,
                        (int) $batch->pharmacy_id,
                        $createdTransferItem
                    );
                }
            }

            if ($effectiveQtyToAdd > 0) {
                ItemsLog::create([
                    'transaction_code' => 'REV-ADD-' . $receivingItem->id,
                    'code' => $this->generateItemsLogCode(),
                    'type' => 'RV',
                    'medicine_id' => $medicineId,
                    'qty' => $effectiveQtyToAdd,
                    'qty_before' => $qtyBefore,
                    'qty_after' => (float) $medicine->fresh()->stock,
                    'total' => $total,
                    'date' => Carbon::now()->format('Y-m-d H:i:s'),
                    'status' => 8,
                    'batches_id' => $batch->id,
                    'user_id' => auth()->user()->id,
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Obat {$medicine->name} berhasil ditambahkan ke Nomor Terima {$detail->receiving_details_code}.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Revision add item error', ['message' => $e->getMessage(), 'line' => $e->getLine()]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal menambahkan item: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Kunci dan cari Nomor Terima pertama dalam daftar yang sudah memiliki catatan pembayaran di Finance.
     */
    private function findFirstPaidDetailLocked(array $detailIds): ?ReceivingDetails
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $detailIds))));
        if (empty($ids)) {
            return null;
        }

        $details = ReceivingDetails::whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($ids as $detailId) {
            $detail = $details->get($detailId);
            if ($detail && ReceivingDetails::hasFinancePaymentsForDetail($detailId, true)) {
                return $detail;
            }
        }

        return null;
    }

    /**
     * Respon seragam (HTTP 422) saat user mencoba memodifikasi atau menghapus faktur yang sudah dibayar.
     */
    private function paidReceivingDetailResponse(ReceivingDetails $detail, string $action): \Illuminate\Http\JsonResponse
    {
        $label = $detail->invoice_number
            ? "{$detail->receiving_details_code} (No. Faktur: {$detail->invoice_number})"
            : ($detail->receiving_details_code ?: ('#' . $detail->id));

        return response()->json([
            'success' => false,
            'message' => "Tidak dapat {$action}: Nomor Terima / Faktur {$label} sudah memiliki catatan pembayaran di Finance. Batalkan atau hapus pembayarannya di menu Finance terlebih dahulu.",
        ], 422);
    }

    /**
     * Batasi qty penghapusan dan hitung ulang sisa unit unreversed berdasarkan jejak kartu stok (items_log) item terkait.
     * Mencegah unit legacy/corrupt (mis. salah faktor satuan) memunculkan utang unreversed fiktif.
     *
     * @return array{effective_qty: float, allow_unreversed: bool}
     */
    private function resolveReceiptPostedLedgerQty(
        ReceivingItems $item,
        int $medicineId,
        int $pharmacyId,
        float $fallbackActualQty,
        ?\Illuminate\Support\Collection $branchTransferItems = null
    ): array {
        $latestOpeningAnchorDate = ItemsLog::where('medicine_id', $medicineId)
            ->where('type', 'SO-SALDO-AWAL')
            ->whereHas('batches', fn($q) => $q->where('pharmacy_id', $pharmacyId))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->value('date');

        $revSpecificCodes = [
            'REV-ADD-' . $item->id,
            'REV-' . $item->id,
            'REV-' . $item->id . '-IN',
            'REV-' . $item->id . '-OUT',
        ];

        $revLogs = ItemsLog::where('medicine_id', $medicineId)
            ->whereIn('transaction_code', $revSpecificCodes)
            ->get();

        $isRevisionAddedItem = $revLogs->contains(fn($l) => $l->transaction_code === 'REV-ADD-' . $item->id)
            || ($item->order_items?->note === 'Item susulan/pengganti saat revisi faktur');

        if ($isRevisionAddedItem) {
            if ($revLogs->isEmpty()) {
                return ['effective_qty' => 0.0, 'allow_unreversed' => false];
            }

            $posted = max(0.0, (float) $revLogs->sum('qty'));
            $allPreAnchor = $latestOpeningAnchorDate
                && $revLogs->every(fn($l) => (string) $l->date <= (string) $latestOpeningAnchorDate);

            return [
                'effective_qty' => min($fallbackActualQty, $posted),
                'allow_unreversed' => !$allPreAnchor,
            ];
        }

        $recCode = $item->receiving_details?->receiving?->code;
        $status2Logs = collect();

        if (!empty($recCode)) {
            $hasBatchTransferRev = $revLogs->contains(fn($l) => str_ends_with((string) $l->transaction_code, '-OUT'));
            $status2Query = ItemsLog::where('medicine_id', $medicineId)
                ->where('status', 2)
                ->where('transaction_code', $recCode)
                ->whereHas('batches', fn($q) => $q->where('pharmacy_id', $pharmacyId));

            if (!$hasBatchTransferRev && $item->batches_id) {
                $status2Query->where('batches_id', $item->batches_id);
            }

            $status2Logs = $status2Query->get();
        }

        $ledgerLogs = $status2Logs->concat($revLogs);

        if ($ledgerLogs->isEmpty()) {
            $directMti = $branchTransferItems?->firstWhere('receiving_items_id', $item->id);
            if ($directMti && (float) ($directMti->original_qty ?? 0) > 0 && (float) $directMti->qty <= 0) {
                return ['effective_qty' => 0.0, 'allow_unreversed' => false];
            }

            return ['effective_qty' => $fallbackActualQty, 'allow_unreversed' => false];
        }

        $posted = max(0.0, (float) $ledgerLogs->sum('qty'));
        $allPreAnchor = $latestOpeningAnchorDate
            && $ledgerLogs->every(fn($l) => (string) $l->date <= (string) $latestOpeningAnchorDate);

        return [
            'effective_qty' => min($fallbackActualQty, $posted),
            'allow_unreversed' => !$allPreAnchor,
        ];
    }

    /**
     * Ambil batas rekonsiliasi terakhir (SO-SALDO-AWAL / Stock Opname / Revisi Stok) untuk obat & apotek terkait.
     *
     * @return array{latest_opening_date: ?string, latest_reconcile_id: ?int}
     */
    private function getLatestReconciliationMarkers(int $medicineId, int $pharmacyId): array
    {
        $pharmacyScope = function ($q) use ($pharmacyId) {
            $q->whereHas('batches', fn($b) => $b->where('pharmacy_id', $pharmacyId))
                ->orWhere(function ($noBatch) use ($pharmacyId) {
                    $noBatch->whereNull('batches_id')
                        ->whereHas('users', fn($u) => $u->where('pharmacy_id', $pharmacyId));
                });
        };

        $latestOpeningDate = ItemsLog::where('medicine_id', $medicineId)
            ->where('type', 'SO-SALDO-AWAL')
            ->where($pharmacyScope)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->value('date');

        $latestReconcileId = ItemsLog::where('medicine_id', $medicineId)
            ->where(function ($q) {
                $q->where(function ($q6) {
                    $q6->where('status', 6)
                        ->where(fn($t) => $t->whereNull('type')->orWhere('type', '!=', 'SO-REBASE'));
                })->orWhere(function ($q5) {
                    $q5->where('status', 5)
                        ->where(fn($t) => $t->whereNull('type')->orWhere('type', '!=', 'SO-SALDO-AWAL'));
                });
            })
            ->where($pharmacyScope)
            ->max('id');

        return [
            'latest_opening_date' => $latestOpeningDate ? (string) $latestOpeningDate : null,
            'latest_reconcile_id' => $latestReconcileId ? (int) $latestReconcileId : null,
        ];
    }

    /**
     * Pastikan kompensasi hapus-terima hanya berlaku ke order/faktur pengganti yang relevan,
     * bukan ke BPBA/faktur pembelian baru yang terpisah.
     */
    private function deletedLogMatchesIncomingSource(
        ItemsLog $delLog,
        int $medicineId,
        int $pharmacyId,
        ?int $orderId,
        ?string $creditorCode,
        ?string $invoiceNumber,
        bool $requireSourceMatch
    ): bool {
        if (!$delLog->batches_id) {
            return !$requireSourceMatch;
        }

        $batchIdsToSearch = [(int) $delLog->batches_id];
        if (preg_match('/^REV-DEL-(\d+)$/', (string) $delLog->transaction_code, $m)) {
            $hasRevAddLog = ItemsLog::where('medicine_id', $medicineId)
                ->where('transaction_code', 'REV-ADD-' . $m[1])
                ->where('id', '<', $delLog->id)
                ->exists();
            if ($hasRevAddLog) {
                return !$requireSourceMatch;
            }

            $outBatchId = ItemsLog::where('medicine_id', $medicineId)
                ->where('transaction_code', 'REV-' . $m[1] . '-OUT')
                ->where('id', '<', $delLog->id)
                ->orderByDesc('id')
                ->value('batches_id');
            if ($outBatchId) {
                $batchIdsToSearch[] = (int) $outBatchId;
            }
        }

        $priorLog = ItemsLog::where('medicine_id', $medicineId)
            ->whereIn('batches_id', array_values(array_unique($batchIdsToSearch)))
            ->where('id', '<', $delLog->id)
            ->where('status', 2)
            ->orderByDesc('id')
            ->first();

        if (!$priorLog) {
            return !$requireSourceMatch;
        }

        $priorReceiving = Receiving::with(['receiving_details.receiving_items.order_items'])
            ->where('code', $priorLog->transaction_code)
            ->where('pharmacy_id', $pharmacyId)
            ->first()
            ?? Receiving::with(['receiving_details.receiving_items.order_items'])
                ->where('code', $priorLog->transaction_code)
                ->first();

        if (!$priorReceiving) {
            return !$requireSourceMatch;
        }

        $spCodes = $priorReceiving->receiving_details->pluck('sp_code')->filter()->unique()->values()->all();
        $priorOrderIds = array_values(array_unique(array_merge(
            Order::where('receiving_id', $priorReceiving->id)->pluck('id')->all(),
            $priorReceiving->receiving_details
                ->flatMap(fn($d) => $d->receiving_items->pluck('order_items.order_id'))
                ->filter()
                ->all(),
            !empty($spCodes) ? OrderItems::whereIn('order_items_code', $spCodes)->pluck('order_id')->all() : []
        )));

        if ($orderId !== null && in_array((int) $orderId, array_map('intval', $priorOrderIds), true)) {
            return true;
        }

        $normalizedCreditor = $creditorCode !== null ? trim($creditorCode) : '';
        $normalizedInvoice = $invoiceNumber !== null ? trim($invoiceNumber) : '';
        if ($normalizedCreditor !== '' && $normalizedInvoice !== '') {
            $matchesInvoice = $priorReceiving->receiving_details->contains(function ($detail) use ($normalizedCreditor, $normalizedInvoice) {
                return trim((string) $detail->creditor_code) === $normalizedCreditor
                    && trim((string) $detail->invoice_number) === $normalizedInvoice;
            });
            if ($matchesInvoice) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kompensasi unit yang sudah terpakai (terjual / sedang dimutasi) dari penerimaan yang dihapus sebelumnya,
     * serta alihkan referensi batch mutasi dan sisa stok kembalian mutasi ke batch pengganti yang baru.
     */
    private function absorbUnreversedDeletedReceipts(
        int $medicineId,
        int $pharmacyId,
        int $targetBatchId,
        float $desiredStockToAdd,
        bool $isWarehouse,
        ?int $orderId = null,
        ?string $creditorCode = null,
        ?string $invoiceNumber = null,
        bool $requireSourceMatch = false
    ): float {
        if ($desiredStockToAdd <= 0) {
            return 0.0;
        }

        $deletedLogs = ItemsLog::where('medicine_id', $medicineId)
            ->where('status', 9)
            ->whereHas('batches', fn($q) => $q->where('pharmacy_id', $pharmacyId))
            ->whereNotNull('total')
            ->whereNotIn('total', ['', '0', '0.0', '0.00', '0.000', '-'])
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get()
            ->filter(fn($row) => is_numeric($row->total) && (float) $row->total > 0)
            ->values();

        if ($deletedLogs->isEmpty()) {
            return 0.0;
        }

        $markers = $this->getLatestReconciliationMarkers($medicineId, $pharmacyId);
        $latestOpeningDate = $markers['latest_opening_date'];
        $latestReconcileId = $markers['latest_reconcile_id'];

        $remainingDesired = $desiredStockToAdd;

        foreach ($deletedLogs as $delLog) {
            if ($remainingDesired <= 0) {
                break;
            }

            if (($latestReconcileId !== null && (int) $delLog->id < $latestReconcileId)
                || ($latestOpeningDate !== null && (string) $delLog->date <= $latestOpeningDate)) {
                $delLog->update(['total' => '0']);
                continue;
            }

            if (($orderId !== null || $requireSourceMatch)
                && !$this->deletedLogMatchesIncomingSource(
                    $delLog,
                    $medicineId,
                    $pharmacyId,
                    $orderId,
                    $creditorCode,
                    $invoiceNumber,
                    $requireSourceMatch
                )) {
                continue;
            }

            $unreversed = max(0.0, (float) $delLog->total);
            if ($unreversed <= 0) {
                continue;
            }

            $absorb = min($remainingDesired, $unreversed);
            $remainingDesired -= $absorb;
            $newUnreversed = max(0.0, $unreversed - $absorb);

            $delLog->update([
                'total' => $newUnreversed > 0 ? (string) $newUnreversed : '0',
            ]);

            $oldBatchId = (int) $delLog->batches_id;
            if ($oldBatchId && $oldBatchId !== $targetBatchId) {
                // 1. Alihkan mutasi keluar yang masih pending agar jika ditolak kembali ke batch baru
                MedicineTransferItems::where('status', 0)
                    ->where('source_batches_id', $oldBatchId)
                    ->update(['source_batches_id' => $targetBatchId]);

                // 2. Jika batch lama sudah tidak punya item penerimaan aktif, pindahkan sisa stok (misal dari batal mutasi) ke batch baru
                $hasActiveReceiptsOnOldBatch = ReceivingItems::where('batches_id', $oldBatchId)->exists();
                if (!$hasActiveReceiptsOnOldBatch) {
                    if ($isWarehouse) {
                        $oldBatch = Batches::whereKey($oldBatchId)->lockForUpdate()->first();
                        if ($oldBatch && (float) $oldBatch->stock > 0) {
                            $orphanStock = (float) $oldBatch->stock;
                            $oldBatch->decrement('stock', $orphanStock);
                            Batches::whereKey($targetBatchId)->increment('stock', $orphanStock);
                        }
                    } else {
                        MedicineTransferItems::where('batches_id', $oldBatchId)
                            ->where('status', 1)
                            ->where('qty', '>', 0)
                            ->update(['batches_id' => $targetBatchId]);
                    }

                    // Update batch pada log mutasi kembali yang terjadi setelah penghapusan
                    ItemsLog::where('medicine_id', $medicineId)
                        ->where('status', 7)
                        ->where('batches_id', $oldBatchId)
                        ->where('id', '>', $delLog->id)
                        ->update(['batches_id' => $targetBatchId]);
                }
            }
        }

        return max(0.0, $desiredStockToAdd - $remainingDesired);
    }

    private function revisionDetailBelongsToOrder(Order $order, ReceivingDetails $detail): bool
    {
        if ($order->receiving_id && (int) $detail->receiving_id === (int) $order->receiving_id) {
            return true;
        }

        $itemIds = $order->order_items->pluck('id');
        $codes = $order->order_items->pluck('order_items_code')->filter();
        if ($detail->sp_code && $codes->contains($detail->sp_code)) {
            return true;
        }

        return ReceivingItems::where('receiving_details_id', $detail->id)
            ->whereIn('order_items_id', $itemIds)
            ->exists();
    }

    public function mergeRevisionDetails(Request $request, $orderId)
    {
        $request->validate([
            'source_details_id' => 'required|exists:receiving_details,id',
            'target_details_id' => 'required|exists:receiving_details,id|different:source_details_id',
        ]);

        try {
            DB::beginTransaction();

            $order = Order::with('order_items')->findOrFail($orderId);
            $source = ReceivingDetails::whereKey($request->source_details_id)->lockForUpdate()->firstOrFail();
            $target = ReceivingDetails::whereKey($request->target_details_id)->lockForUpdate()->firstOrFail();
            if (!$this->revisionDetailBelongsToOrder($order, $source)
                || !$this->revisionDetailBelongsToOrder($order, $target)) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Nomor terima sumber/tujuan bukan bagian dari faktur ini.'], 422);
            }

            foreach ([$source, $target] as $checkedDetail) {
                if (ReceivingDetails::hasFinancePaymentsForDetail((int) $checkedDetail->id, true)) {
                    DB::rollBack();
                    return $this->paidReceivingDetailResponse($checkedDetail, 'menggabungkan Nomor Terima');
                }
            }

            $orderItemIds = $order->order_items->pluck('id');
            if (ReceivingItems::where('receiving_details_id', $source->id)
                ->whereNotIn('order_items_id', $orderItemIds)->exists()) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Nomor terima sumber berisi item pesanan lain; penggabungan dibatalkan agar data stok/faktur lain tidak berubah.'], 422);
            }

            $sourceCode = $source->receiving_details_code;
            $targetCode = $target->receiving_details_code;

            $count = ReceivingItems::where('receiving_details_id', $source->id)->whereIn('order_items_id', $orderItemIds)->count();

            ReceivingItems::where('receiving_details_id', $source->id)
                ->whereIn('order_items_id', $orderItemIds)
                ->update(['receiving_details_id' => $target->id]);

            if (!ReceivingItems::where('receiving_details_id', $source->id)->exists()) {
                $source->delete();
            }

            if ($target->receiving_id) {
                Receiving::syncPostedZeroStatus(null, [(int) $target->receiving_id]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Berhasil memindahkan {$count} item dari {$sourceCode} ke {$targetCode}.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Merge revision details error', ['message' => $e->getMessage(), 'line' => $e->getLine()]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal menggabungkan nomor terima: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function moveRevisionItem(Request $request, $orderId)
    {
        $request->validate([
            'receiving_item_id' => 'nullable|exists:receiving_items,id',
            'receiving_item_ids' => 'nullable|array',
            'receiving_item_ids.*' => 'exists:receiving_items,id',
            'target_details_id' => 'nullable|exists:receiving_details,id',
            'new_invoice_number' => 'nullable|string|max:150',
            'received_at' => 'nullable|date',
        ]);

        $newInvoiceNumber = trim((string) $request->input('new_invoice_number', ''));
        $splitToNew = $newInvoiceNumber !== '';
        if (!$splitToNew && !$request->filled('target_details_id')) {
            return response()->json(['success' => false, 'message' => 'Pilih Nomor Terima tujuan atau isi Nomor Faktur baru.'], 422);
        }

        $itemIds = $request->input('receiving_item_ids', []);
        if (empty($itemIds) && $request->filled('receiving_item_id')) {
            $itemIds = [$request->input('receiving_item_id')];
        }

        if (empty($itemIds)) {
            return response()->json(['success' => false, 'message' => 'Pilih minimal satu item obat untuk dipindahkan.'], 422);
        }

        try {
            DB::beginTransaction();

            $order = Order::with('order_items')->findOrFail($orderId);
            if ($splitToNew) {
                $firstItem = ReceivingItems::whereIn('id', $itemIds)->orderBy('id')->first();
                $splitSource = $firstItem ? ReceivingDetails::with('receiving')->whereKey($firstItem->receiving_details_id)->lockForUpdate()->first() : null;
                if (!$splitSource || !$this->revisionDetailBelongsToOrder($order, $splitSource)) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Faktur asal item tidak ditemukan atau bukan bagian dari faktur ini.'], 422);
                }
                if (ReceivingItems::whereIn('id', $itemIds)->where('receiving_details_id', '!=', $splitSource->id)->exists()) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Item yang dipisahkan harus berasal dari satu Nomor Terima yang sama.'], 422);
                }
                if (ReceivingDetails::hasFinancePaymentsForDetail((int) $splitSource->id, true)) {
                    DB::rollBack();
                    return $this->paidReceivingDetailResponse($splitSource, 'memisahkan item');
                }
                $remaining = ReceivingItems::where('receiving_details_id', $splitSource->id)->whereNotIn('id', $itemIds)->count();
                if ($remaining === 0) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Semua item faktur dipilih. Gunakan Ubah Nomor Faktur jika hanya ingin mengganti nomornya.'], 422);
                }
                $targetDetail = new ReceivingDetails([
                    'sp_code' => $splitSource->sp_code,
                    'receiving_id' => $splitSource->receiving_id,
                    'creditor_code' => $splitSource->creditor_code,
                    'invoice_number' => $newInvoiceNumber,
                    'invoice_date' => $splitSource->invoice_date,
                    'invoice_times' => $splitSource->invoice_times,
                    'invoice_due' => $splitSource->invoice_due,
                    'invoice_payment' => $splitSource->invoice_payment,
                    'invoice_ppn' => $splitSource->invoice_ppn,
                    'is_submitted' => $splitSource->is_submitted,
                ]);
                $splitPharmacyId = $order->pharmacy_id ?? $splitSource->receiving?->pharmacy_id ?? getPurchasingPharmacyId();
                $targetDetail->receiving_details_code = $this->generateReceivingDetailsCode($splitPharmacyId);
                // Tanggal terima = waktu input item paling awal yang dipisahkan, atau tanggal pilihan user.
                $earliest = ReceivingItems::whereIn('id', $itemIds)->min('created_at');
                $baseTime = Carbon::parse($earliest ?? now());
                $targetDetail->created_at = $request->filled('received_at')
                    ? Carbon::parse($request->received_at)->setTimeFromTimeString($baseTime->format('H:i:s'))
                    : $baseTime;
                $targetDetail->save();
            } else {
                $targetDetail = ReceivingDetails::whereKey($request->target_details_id)->lockForUpdate()->firstOrFail();
                if (!$this->revisionDetailBelongsToOrder($order, $targetDetail)) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Nomor terima tujuan bukan bagian dari faktur ini.'], 422);
                }
            }
            $items = ReceivingItems::with('order_items.medicines', 'receiving_details')
                ->whereIn('id', $itemIds)
                ->whereIn('order_items_id', $order->order_items->pluck('id'))
                ->lockForUpdate()
                ->get();
            if ($items->count() !== count(array_unique($itemIds))) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Sebagian item bukan milik faktur ini; tidak ada item yang dipindahkan.'], 422);
            }

            $involvedDetailIds = $items->pluck('receiving_details_id')
                ->when(!$splitToNew, fn ($c) => $c->push($targetDetail->id))
                ->filter()
                ->all();
            if ($paidDetail = $this->findFirstPaidDetailLocked($involvedDetailIds)) {
                DB::rollBack();
                return $this->paidReceivingDetailResponse($paidDetail, 'memindahkan item');
            }

            $movedCount = 0;
            $oldDetailIds = [];

            if (!$splitToNew && !$request->boolean('confirm_different_invoice')) {
                $targetInv = mb_strtoupper(trim((string) $targetDetail->invoice_number));
                $mismatch = $items
                    ->filter(fn ($i) => $i->receiving_details_id != $targetDetail->id
                        && mb_strtoupper(trim((string) ($i->receiving_details?->invoice_number ?? ''))) !== $targetInv)
                    ->map(fn ($i) => (string) ($i->receiving_details?->invoice_number ?: '-'))
                    ->unique()->values()->all();
                if (!empty($mismatch)) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'requires_confirmation' => true,
                        'message' => 'Nomor faktur item (' . implode(', ', $mismatch) . ') berbeda dengan faktur tujuan (' . ($targetDetail->invoice_number ?: '-') . '). Item akan ikut berubah menjadi faktur tujuan. Lanjutkan?',
                    ], 409);
                }
            }
            foreach ($items as $item) {
                if ($item->receiving_details_id == $targetDetail->id) {
                    continue;
                }

                if ($item->receiving_details_id) {
                    $oldDetailIds[] = $item->receiving_details_id;
                }

                $item->receiving_details_id = $targetDetail->id;
                $item->save();
                $movedCount++;
            }

            // Cleanup any source receiving_details that have 0 items left
            $oldDetailIds = array_unique($oldDetailIds);
            foreach ($oldDetailIds as $oldId) {
                if ($oldId != $targetDetail->id && ReceivingItems::where('receiving_details_id', $oldId)->count() === 0) {
                    ReceivingDetails::whereKey($oldId)->first()?->delete();
                }
            }

            if ($targetDetail->receiving_id) {
                Receiving::syncPostedZeroStatus(null, [(int) $targetDetail->receiving_id]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "{$movedCount} item berhasil dipindahkan / digabung ke Nomor Terima {$targetDetail->receiving_details_code}.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Move revision item error', ['message' => $e->getMessage(), 'line' => $e->getLine()]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal memindahkan item: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function checkInvoiceNumber(Request $request)
    {
        $invoiceNumber = trim((string) $request->input('invoice_number', ''));
        $creditorCode = trim((string) $request->input('creditor_code', ''));
        $orderId = $request->filled('order_id') ? (int) $request->input('order_id') : null;
        $receivingId = $request->filled('receiving_id') ? (int) $request->input('receiving_id') : null;
        $excludeDetailId = $request->filled('exclude_detail_id') ? (int) $request->input('exclude_detail_id') : null;

        $pharmacyId = null;
        if ($orderId) {
            $pharmacyId = Order::whereKey($orderId)->value('pharmacy_id');
        }
        if (!$pharmacyId && $receivingId) {
            $pharmacyId = Receiving::whereKey($receivingId)->value('pharmacy_id');
        }
        if (!$pharmacyId) {
            $pharmacyId = getPurchasingPharmacyId() ?? getActivePharmacyId();
        }

        return response()->json(
            $this->inspectInvoiceNumberQuality(
                $invoiceNumber,
                $creditorCode !== '' ? $creditorCode : null,
                $pharmacyId ? (int) $pharmacyId : null,
                $orderId,
                $receivingId,
                $excludeDetailId
            )
        );
    }

    /**
     * Evaluasi pola nomor faktur mencurigakan (angka urut/berulang/dummy) serta cek duplikasi PBF di cabang.
     */
    private function inspectInvoiceNumberQuality(
        string $invoiceNumber,
        ?string $creditorCode = null,
        ?int $pharmacyId = null,
        ?int $orderId = null,
        ?int $receivingId = null,
        ?int $excludeDetailId = null
    ): array {
        $trimmed = trim($invoiceNumber);
        if ($trimmed === '') {
            return [
                'invoice_number' => '',
                'is_suspicious' => false,
                'suspicious_reasons' => [],
                'same_order_duplicate' => null,
                'duplicate_match' => null,
                'has_warning' => false,
            ];
        }

        $suspiciousReasons = [];
        $alnum = preg_replace('/[^A-Za-z0-9]/', '', $trimmed) ?? '';
        $upper = mb_strtoupper($trimmed);

        if (mb_strlen($trimmed) < 3) {
            $suspiciousReasons[] = 'Nomor faktur terlalu pendek (kurang dari 3 karakter).';
        } elseif ($alnum !== '' && preg_match('/^(.)\1{2,}$/u', $alnum)) {
            $suspiciousReasons[] = "Nomor faktur \"{$trimmed}\" berisi karakter berulang (seperti 0000 / 1111 / AAAA).";
        } elseif ($alnum === '' && preg_match('/^(.)\1*$/u', $trimmed)) {
            $suspiciousReasons[] = "Nomor faktur \"{$trimmed}\" tidak valid (hanya tanda baca/simbol).";
        } elseif (
            preg_match('/^\d{4,}$/', $alnum)
            && (str_contains('01234567890123456789', $alnum) || str_contains('98765432109876543210', $alnum))
        ) {
            $suspiciousReasons[] = "Nomor faktur \"{$trimmed}\" terlihat seperti deret angka contoh/dummy (mis. 1234567).";
        }

        $dummyWords = [
            'TEST', 'TESTING', 'DUMMY', 'ASDF', 'QWERTY', 'TIDAK ADA', 'BELUM ADA',
            'TANPA FAKTUR', 'N/A', 'NA', 'NONE', 'NIHIL', 'XXX', 'XXXX', 'DRAFT',
        ];
        if (in_array($upper, $dummyWords, true) || str_starts_with($upper, 'TEST-') || str_starts_with($upper, 'DUMMY-')) {
            $suspiciousReasons[] = "Nomor faktur \"{$trimmed}\" terlihat seperti placeholder sementara.";
        }

        $invNorm = mb_strtoupper($trimmed);
        $credNorm = mb_strtoupper(trim((string) ($creditorCode ?? '')));
        $order = $orderId ? Order::with('order_items:id,order_id,order_items_code')->find($orderId) : null;
        $orderItemIds = $order ? $order->order_items->pluck('id') : collect();
        $orderSpCodes = $order ? $order->order_items->pluck('order_items_code')->filter() : collect();
        $orderReceivingId = $receivingId ?: ($order?->receiving_id ? (int) $order->receiving_id : null);

        $scopeToCurrentOrder = function ($q) use ($order, $orderItemIds, $orderSpCodes, $orderReceivingId) {
            $q->where(function ($sub) use ($order, $orderItemIds, $orderSpCodes, $orderReceivingId) {
                if ($orderReceivingId) {
                    $sub->orWhere('receiving_id', $orderReceivingId);
                }
                if ($orderSpCodes->isNotEmpty()) {
                    $sub->orWhereIn('sp_code', $orderSpCodes);
                }
                if ($order && $orderItemIds->isNotEmpty()) {
                    $sub->orWhereHas('receiving_items', fn ($ri) => $ri->whereIn('order_items_id', $orderItemIds));
                }
            });
        };

        $sameOrderDuplicate = null;
        if ($order && $excludeDetailId) {
            $sameOrderQuery = ReceivingDetails::query()
                ->where('id', '!=', $excludeDetailId)
                ->whereRaw("UPPER(TRIM(COALESCE(invoice_number, ''))) = ?", [$invNorm]);
            $scopeToCurrentOrder($sameOrderQuery);
            if ($credNorm !== '') {
                $sameOrderQuery->whereRaw("UPPER(TRIM(COALESCE(creditor_code, ''))) = ?", [$credNorm]);
            }
            if ($sameMatch = $sameOrderQuery->first(['id', 'receiving_details_code', 'invoice_number'])) {
                $sameOrderDuplicate = [
                    'id' => $sameMatch->id,
                    'receiving_details_code' => $sameMatch->receiving_details_code,
                    'invoice_number' => $sameMatch->invoice_number,
                ];
            }
        }

        $crossOrderQuery = ReceivingDetails::query()
            ->with('receiving:id,code,pharmacy_id')
            ->whereRaw("UPPER(TRIM(COALESCE(invoice_number, ''))) = ?", [$invNorm]);

        if ($excludeDetailId) {
            $crossOrderQuery->where('id', '!=', $excludeDetailId);
        }
        if ($credNorm !== '') {
            $crossOrderQuery->whereRaw("UPPER(TRIM(COALESCE(creditor_code, ''))) = ?", [$credNorm]);
        }
        if ($pharmacyId) {
            $crossOrderQuery->where(function ($pq) use ($pharmacyId) {
                $pq->whereHas('receiving', fn ($r) => $r->where('pharmacy_id', $pharmacyId))
                    ->orWhereHas('receiving_items.order_items.orders', fn ($oq) => $oq->where('pharmacy_id', $pharmacyId));
            });
        }
        if ($orderReceivingId || $order) {
            $crossOrderQuery->whereNot(function ($curr) use ($scopeToCurrentOrder) {
                $scopeToCurrentOrder($curr);
            });
        }

        $crossMatch = $crossOrderQuery->orderByDesc('id')->first(['id', 'receiving_id', 'receiving_details_code', 'invoice_number', 'invoice_date']);
        $duplicateMatch = $crossMatch ? [
            'id' => $crossMatch->id,
            'receiving_details_code' => $crossMatch->receiving_details_code,
            'receiving_code' => $crossMatch->receiving?->code,
            'invoice_number' => $crossMatch->invoice_number,
            'invoice_date' => $crossMatch->invoice_date,
        ] : null;

        return [
            'invoice_number' => $trimmed,
            'is_suspicious' => !empty($suspiciousReasons),
            'suspicious_reasons' => $suspiciousReasons,
            'same_order_duplicate' => $sameOrderDuplicate,
            'duplicate_match' => $duplicateMatch,
            'has_warning' => !empty($suspiciousReasons) || $duplicateMatch !== null,
        ];
    }

    public function updateRevisionInvoiceNumber(Request $request, $orderId, $detailsId)
    {
        $validated = $request->validate([
            'invoice_number' => 'required|string|max:150',
            'reason' => 'required|string|min:3|max:255',
            'confirm_warning' => 'nullable|boolean',
        ], [
            'invoice_number.required' => 'Nomor faktur baru wajib diisi.',
            'reason.required' => 'Alasan perubahan nomor faktur wajib diisi.',
            'reason.min' => 'Alasan perubahan minimal 3 karakter.',
        ]);

        try {
            DB::beginTransaction();

            $order = Order::with('order_items')->lockForUpdate()->findOrFail($orderId);
            $detail = ReceivingDetails::with('receiving')->whereKey($detailsId)->lockForUpdate()->firstOrFail();
            if (!$this->revisionDetailBelongsToOrder($order, $detail)) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Nomor terima bukan bagian dari faktur ini.'], 422);
            }

            $newInvoice = trim((string) $validated['invoice_number']);
            $oldInvoice = trim((string) ($detail->invoice_number ?? ''));
            if ($newInvoice === $oldInvoice) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Nomor faktur baru sama dengan nomor faktur saat ini.',
                ], 422);
            }

            $hasFinancePayment = ReceivingDetails::hasFinancePaymentsForDetail((int) $detail->id, true);
            $hasPurchaseReturn = Schema::hasTable('purchase_returns')
                && PurchaseReturn::where('receiving_id', $detail->id)
                    ->where('status', '!=', 'dibatalkan')
                    ->exists();

            if (($hasFinancePayment || $hasPurchaseReturn)
                && !hasFeatureAccess('receiving.edit_paid_invoice_number', ['administrator', 'General Manager', 'Finance', 'HO'], auth()->user())) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Faktur ini sudah memiliki pembayaran Finance atau retur pembelian. Hanya Admin, Finance, General Manager, atau HO yang dapat mengubah nomor faktur.',
                ], 403);
            }

            $pharmacyId = $order->pharmacy_id
                ?? $detail->receiving?->pharmacy_id
                ?? getPurchasingPharmacyId()
                ?? getActivePharmacyId();

            $quality = $this->inspectInvoiceNumberQuality(
                $newInvoice,
                $detail->creditor_code,
                $pharmacyId ? (int) $pharmacyId : null,
                (int) $order->id,
                $detail->receiving_id ? (int) $detail->receiving_id : null,
                (int) $detail->id
            );

            if ($quality['same_order_duplicate']) {
                DB::rollBack();
                $dupCode = $quality['same_order_duplicate']['receiving_details_code'] ?? '#' . $quality['same_order_duplicate']['id'];
                return response()->json([
                    'success' => false,
                    'message' => "Nomor faktur \"{$newInvoice}\" sudah ada pada Nomor Terima {$dupCode} di pesanan ini. Gunakan tombol Gabungkan / Pindahkan Item untuk menyatukan item.",
                ], 422);
            }

            if ($quality['has_warning'] && !$request->boolean('confirm_warning')) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'requires_confirmation' => true,
                    'warning' => $quality,
                    'message' => 'Nomor faktur baru terdeteksi mencurigakan atau pernah dipakai di penerimaan lain. Konfirmasi jika tetap ingin menggunakan nomor ini.',
                ], 409);
            }

            $detail->invoice_number = $newInvoice;
            $detail->save();

            $syncedReturnsCount = 0;
            if (Schema::hasTable('purchase_returns')) {
                $syncedReturnsCount = PurchaseReturn::where('receiving_id', $detail->id)
                    ->update(['invoice_number' => $newInvoice]);
            }

            if (Schema::hasTable('receiving_invoice_revisions')) {
                ReceivingInvoiceRevision::create([
                    'receiving_details_id' => $detail->id,
                    'receiving_id' => $detail->receiving_id,
                    'order_id' => $order->id,
                    'pharmacy_id' => $pharmacyId ? (int) $pharmacyId : null,
                    'creditor_code' => $detail->creditor_code,
                    'old_invoice_number' => $oldInvoice !== '' ? $oldInvoice : null,
                    'new_invoice_number' => $newInvoice,
                    'reason' => trim((string) $validated['reason']),
                    'had_finance_payment' => $hasFinancePayment,
                    'synced_purchase_returns_count' => $syncedReturnsCount,
                    'revised_by' => auth()->id(),
                ]);
            }

            DB::commit();

            $syncNote = $syncedReturnsCount > 0
                ? " ({$syncedReturnsCount} dokumen Retur Pembelian ikut disinkronkan)"
                : '';

            return response()->json([
                'success' => true,
                'invoice_number' => $newInvoice,
                'synced_purchase_returns_count' => $syncedReturnsCount,
                'message' => "Nomor faktur {$detail->receiving_details_code} berhasil diubah menjadi {$newInvoice}{$syncNote}.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Update revision invoice number error', ['message' => $e->getMessage(), 'line' => $e->getLine()]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengubah nomor faktur: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function deleteEmptyRevisionDetails($orderId, $detailsId)
    {
        try {
            DB::beginTransaction();

            $order = Order::with('order_items')->findOrFail($orderId);
            $detail = ReceivingDetails::whereKey($detailsId)->lockForUpdate()->firstOrFail();
            if (!$this->revisionDetailBelongsToOrder($order, $detail)) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Nomor terima bukan bagian dari faktur ini.'], 422);
            }

            if (ReceivingDetails::hasFinancePaymentsForDetail((int) $detail->id, true)) {
                DB::rollBack();
                return $this->paidReceivingDetailResponse($detail, 'menghapus Nomor Terima');
            }
            $itemCount = ReceivingItems::where('receiving_details_id', $detail->id)->count();

            if ($itemCount > 0) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Nomor terima ini masih memiliki item obat. Hapus atau pindahkan obatnya terlebih dahulu.',
                ], 422);
            }

            $code = $detail->receiving_details_code;
            $detail->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Nomor terima {$code} berhasil dihapus.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus nomor terima: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function orderComparison($orderId)
    {
        $order = Order::with([
            'pharmacy',
            'user',
            'order_items' => function ($q) {
                $q->orderBy('creditor_code')->orderBy('id');
            },
            'order_items.medicines',
            'order_items.creditors',
            'order_items.receivingItems.receiving_details',
            'order_items.receivingItems.batches',
        ])->findOrFail($orderId);

        $orderItems = $order->order_items;
        $totalItems = $orderItems->count();

        $fullCount = 0;
        $partialCount = 0;
        $zeroCount = 0;

        $totalOrderedQty = 0;
        $totalReceivedQty = 0;
        $totalOrderedValue = 0;
        $totalReceivedValue = 0;

        $processedItems = $orderItems->map(function ($item) use (
            &$fullCount,
            &$partialCount,
            &$zeroCount,
            &$totalOrderedQty,
            &$totalReceivedQty,
            &$totalOrderedValue,
            &$totalReceivedValue
        ) {
            $qtyOrdered = floatval($item->quantity ?? 0);
            // Hanya hitung item yang sudah fix masuk/disimpan ke stok (batches_id tidak null)
            $savedReceivingItems = $item->receivingItems->whereNotNull('batches_id')->values();

            $qtyReceived = floatval($savedReceivingItems->sum('qty_received') ?? 0);
            $rawPrice = floatval($item->price ?? 0);

            $orderedSubtotal = $qtyOrdered * $rawPrice;
            $receivedSubtotal = $savedReceivingItems->sum(function ($ri) use ($rawPrice) {
                $p = floatval($ri->raw_price ?? $rawPrice);
                $q = floatval($ri->qty_received ?? 0);
                return $p * $q;
            });

            $qtyDiff = $qtyOrdered - $qtyReceived;
            $valueDiff = $orderedSubtotal - $receivedSubtotal;

            if ($qtyReceived >= $qtyOrdered && $qtyOrdered > 0) {
                $statusKey = 'full';
                $statusLabel = 'Lengkap';
                $fullCount++;
            } elseif ($qtyReceived > 0 && $qtyReceived < $qtyOrdered) {
                $statusKey = 'partial';
                $statusLabel = 'Sebagian';
                $partialCount++;
            } else {
                $statusKey = 'zero';
                $statusLabel = 'Tidak Datang';
                $zeroCount++;
            }

            $totalOrderedQty += $qtyOrdered;
            $totalReceivedQty += $qtyReceived;
            $totalOrderedValue += $orderedSubtotal;
            $totalReceivedValue += $receivedSubtotal;

            $fakturList = $savedReceivingItems->map(function ($ri) {
                return [
                    'invoice_number' => $ri->receiving_details->invoice_number ?? '-',
                    'batch' => $ri->batch ?? '-',
                    'expired_date' => $ri->expired_date ? date('d/m/Y', strtotime($ri->expired_date)) : '-',
                    'qty' => floatval($ri->qty_received ?? 0),
                    'price' => floatval($ri->raw_price ?? 0),
                    'is_saved' => true,
                ];
            })->values();

            return (object) [
                'id' => $item->id,
                'sp_code' => $item->order_items_code ?? '-',
                'creditor_code' => $item->creditor_code ?? '-',
                'creditor_name' => $item->creditors->name ?? ($item->creditor_code ?? '-'),
                'medicine_code' => $item->medicines->code ?? '-',
                'medicine_name' => $item->medicines->name ?? '-',
                'unit' => $item->medicines->unit ?? 'Satuan',
                'pack' => (bool) $item->pack,
                'content' => $item->medicines->content ?? 1,
                'qty_ordered' => $qtyOrdered,
                'qty_received' => $qtyReceived,
                'qty_diff' => $qtyDiff,
                'raw_price' => $rawPrice,
                'ordered_subtotal' => $orderedSubtotal,
                'received_subtotal' => $receivedSubtotal,
                'value_diff' => $valueDiff,
                'status_key' => $statusKey,
                'status_label' => $statusLabel,
                'fakturs' => $fakturList,
            ];
        });

        $creditors = $processedItems->pluck('creditor_name', 'creditor_code')->unique();

        return view('orders.comparison', compact(
            'order',
            'processedItems',
            'totalItems',
            'fullCount',
            'partialCount',
            'zeroCount',
            'totalOrderedQty',
            'totalReceivedQty',
            'totalOrderedValue',
            'totalReceivedValue',
            'creditors'
        ));
    }

    public function rincianIndex(Request $request)
    {
        $pharmacyId = getPurchasingPharmacyId();

        if ($request->filled('rd_id')) {
            $rd = ReceivingDetails::with('receiving_items.order_items')->find($request->rd_id);
            if ($rd) {
                $actualOrderId = $rd->receiving_items->first()?->order_items?->order_id;
                if (!$actualOrderId && $rd->sp_code) {
                    $actualOrderId = \App\Models\OrderItems::where('order_items_code', $rd->sp_code)->value('order_id');
                }
                if ($actualOrderId) {
                    return redirect()->route('orders.rincian', ['orderId' => $actualOrderId, 'rd_id' => $request->rd_id]);
                }
            }
        }

        $latestOrder = Order::query()
            ->when($pharmacyId > 0, fn($q) => $q->where('pharmacy_id', $pharmacyId))
            ->where(function ($q) {
                $q->where('status', 3)
                    ->orWhereHas('order_items.receivingItems');
            })
            ->orderByDesc('id')
            ->first();

        if ($latestOrder) {
            return redirect()->route('orders.rincian', array_filter(['orderId' => $latestOrder->id, 'rd_id' => $request->get('rd_id')]));
        }

        return view('orders.rincian', [
            'order' => null,
            'availableOrders' => collect(),
            'creditorOption' => collect(),
            'allFakturs' => collect(),
            'faktursData' => [],
            'itemsData' => collect(),
        ]);
    }

    public function orderRincian($orderId)
    {
        $pharmacyId = getPurchasingPharmacyId();

        $order = Order::find($orderId);

        // Jika $orderId bukan id dari tabel orders (misal yang dikirim adalah receiving_id dari tabel receiving)
        if (!$order) {
            $rec = Receiving::find($orderId);
            if ($rec) {
                $actualOrderId = $rec->receiving_items()->first()?->order_items?->order_id;
                if ($actualOrderId) {
                    $order = Order::find($actualOrderId);
                }
            }
        }

        // Jika masih belum ketemu dan ada rd_id di URL
        if (!$order && request()->filled('rd_id')) {
            $rd = ReceivingDetails::with('receiving_items.order_items')->find(request()->get('rd_id'));
            if ($rd) {
                $actualOrderId = $rd->receiving_items->first()?->order_items?->order_id;
                if (!$actualOrderId && $rd->sp_code) {
                    $actualOrderId = \App\Models\OrderItems::where('order_items_code', $rd->sp_code)->value('order_id');
                }
                if ($actualOrderId) {
                    $order = Order::find($actualOrderId);
                }
            }
        }

        if (!$order) {
            abort(404, 'Data pesanan/penerimaan tidak ditemukan.');
        }

        $order->load([
            'order_items.medicines.factory',
            'order_items.medicines.creditors',
            'order_items.creditors',
            'order_items.receivingItems.receiving_details.creditor',
            'order_items.receivingItems.batches',
            'order_items.receivingItems.locations',
            'order_items.receivingItems.etalases',
        ]);

        // List of all orders that have saved draft receiving items or are completed
        $availableOrders = Order::query()
            ->when($pharmacyId > 0, fn($q) => $q->where('pharmacy_id', $pharmacyId))
            ->where(function ($q) {
                $q->where('status', 3)
                    ->orWhereHas('order_items.receivingItems');
            })
            ->orderByDesc('id')
            ->select('id', 'code', 'status', 'created_at')
            ->get();

        $rdIdsFromItems = $order->order_items->flatMap->receivingItems
            ->pluck('receiving_details_id')
            ->unique()
            ->filter();

        $orderSpCodes = $order->order_items->pluck('order_items_code')->filter();

        $allFakturs = ReceivingDetails::where(function ($q) use ($rdIdsFromItems, $order, $orderSpCodes) {
            $q->whereIn('id', $rdIdsFromItems);
            if ($order->receiving_id) {
                $q->orWhere('receiving_id', $order->receiving_id);
            }
            if ($orderSpCodes->isNotEmpty()) {
                $q->orWhereIn('sp_code', $orderSpCodes);
            }
        })
            ->with(['creditor', 'receiving'])
            ->orderBy('id', 'asc')
            ->get();

        // Creditor options: from order_items + allFakturs
        $creditorOption = $order->order_items->map(fn($oi) => $oi->creditors)->filter()
            ->concat($allFakturs->map(fn($f) => $f->creditor)->filter())
            ->unique('code')
            ->values();

        $faktursData = $allFakturs->map(function ($f) {
            return [
                'id' => $f->id,
                'receiving_details_code' => $f->receiving_details_code ?? '-',
                'sp_code' => $f->sp_code ?? '-',
                'invoice_number' => $f->invoice_number ?? '-',
                'invoice_date' => $f->invoice_date ? (is_string($f->invoice_date) ? $f->invoice_date : Carbon::parse($f->invoice_date)->format('Y-m-d')) : '-',
                'invoice_payment' => $f->invoice_payment ?? '-',
                'invoice_times' => $f->invoice_times ?? 0,
                'invoice_due' => $f->invoice_due ?? '-',
                'invoice_ppn' => $f->invoice_ppn ?? 'TANPA',
                'creditor_code' => $f->creditor_code ?? '',
                'creditor_name' => $f->creditor->name ?? '-',
                'receiving_date' => $f->receiving->date ?? ($f->created_at ? $f->created_at->format('d/m/Y') : '-'),
            ];
        })->values();

        $itemsData = collect();

        foreach ($order->order_items as $orderItem) {
            $creditorCode = $orderItem->creditor_code;
            $creditorPpn = $orderItem->creditors?->ppn_type ?? 'TANPA';
            $medCred = $orderItem->medicines?->creditors?->firstWhere('code', $creditorCode) ?? $orderItem->medicines?->creditors?->first();
            $pbfDiscRaw = floatval($medCred?->pivot?->discount ?? 0);
            $pbfDiscStr = ($pbfDiscRaw > 0) ? (($pbfDiscRaw == (int) $pbfDiscRaw ? (int) $pbfDiscRaw : $pbfDiscRaw) . '%') : '0%';

            if ($orderItem->receivingItems->isEmpty()) {
                $rawPrice = floatval($orderItem->price ?? 0);
                $disc = floatval($orderItem->discount ?? 0);
                $extraDisc = floatval($orderItem->extra_discount ?? 0);
                $line = self::computeReceivingLineAmounts(
                    floatval($orderItem->quantity ?? 0),
                    $rawPrice,
                    $disc,
                    $extraDisc,
                    $creditorPpn
                );

                $itemsData->push([
                    'order_item_id' => $orderItem->id,
                    'medicine_id' => $orderItem->medicine_id,
                    'medicine_name' => $orderItem->medicines->name ?? '-',
                    'medicine_code' => $orderItem->medicines->code ?? '-',
                    'quantity_ordered' => (float) $orderItem->quantity,
                    'quantity_received' => 0,
                    'batch' => '-',
                    'expired_date' => '-',
                    'raw_price' => $rawPrice,
                    'gross' => $line['gross'],
                    'discount_nominal' => $line['discount_nominal'],
                    'ppn_type' => $line['ppn_type'],
                    'hna' => $line['hna'],
                    'harga_ppn' => $line['harga_ppn'],
                    'discount' => $disc,
                    'extra_discount' => $extraDisc,
                    'pbf_discount' => $pbfDiscStr,
                    'total' => $line['total'],
                    'status' => 'Belum Diterima',
                    'status_class' => 'bg-amber-50 text-amber-700 border-amber-200',
                    'creditor_code' => $creditorCode,
                    'receiving_details_id' => null,
                ]);
            } else {
                foreach ($orderItem->receivingItems as $ri) {
                    $details = $ri->receiving_details;
                    $ppnType = strtoupper(trim($details?->invoice_ppn ?? $creditorPpn));
                    $activePrice = floatval($ri->raw_price ?? $orderItem->price ?? 0);
                    $qtyReceived = floatval($ri->qty_received ?? 0);
                    $disc = floatval($ri->discount ?? 0);
                    $extraDisc = floatval($ri->extra_discount ?? 0);
                    $line = self::computeReceivingLineAmounts(
                        $qtyReceived,
                        $activePrice,
                        $disc,
                        $extraDisc,
                        $ppnType
                    );

                    $batchNo = $ri->batches->batch_number ?? $ri->batch ?? '-';
                    $expDate = $ri->batches->expired_date ?? $ri->expired_date ?? '-';
                    if ($expDate !== '-' && strlen($expDate) >= 10) {
                        try {
                            $expDate = Carbon::parse($expDate)->format('d/m/Y');
                        } catch (\Exception $e) {}
                    }

                    $itemsData->push([
                        'order_item_id' => $orderItem->id,
                        'medicine_id' => $orderItem->medicine_id,
                        'medicine_name' => $orderItem->medicines->name ?? '-',
                        'medicine_code' => $orderItem->medicines->code ?? '-',
                        'quantity_ordered' => (float) $orderItem->quantity,
                        'quantity_received' => $qtyReceived,
                        'batch' => $batchNo,
                        'expired_date' => $expDate,
                        'raw_price' => $activePrice,
                        'gross' => $line['gross'],
                        'discount_nominal' => $line['discount_nominal'],
                        'ppn_type' => $line['ppn_type'],
                        'hna' => $line['hna'],
                        'harga_ppn' => $line['harga_ppn'],
                        'discount' => $disc,
                        'extra_discount' => $extraDisc,
                        'pbf_discount' => $pbfDiscStr,
                        'total' => $line['total'],
                        'status' => 'Diterima',
                        'status_class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'creditor_code' => $details?->creditor_code ?? $creditorCode,
                        'receiving_details_id' => $ri->receiving_details_id,
                    ]);
                }
            }
        }

        return view('orders.rincian', compact(
            'order',
            'availableOrders',
            'creditorOption',
            'allFakturs',
            'faktursData',
            'itemsData'
        ));
    }

    public function index()
    {
        $now = Carbon::now()->format('d/m/Y');
        $receiving_code = $this->generateReceivingCode();
        return view('orders.index', compact('receiving_code', 'now'));
    }

    public function receive($id)
    {
        $now = Carbon::now()->format('d/m/Y');
        $datenow = Carbon::now()->format('Y-m-d');

        $getOrder = Order::findOrFail($id);
        $orderPharmacyId = $getOrder->pharmacy_id;

        // Prioritaskan header receiving yang sudah memiliki item penerimaan untuk BPBA ini
        // (termasuk yang berstatus 2 setelah sebagian faktur disimpan ke stok).
        $transaction = Receiving::with('receiving_details')
            ->where('status', '!=', 3)
            ->where('pharmacy_id', $orderPharmacyId)
            ->whereHas('receiving_details.receiving_items.order_items', function ($q) use ($id) {
                $q->where('order_id', $id);
            })
            ->orderByDesc('id')
            ->first();

        if (!$transaction && $getOrder->receiving_id) {
            $transaction = Receiving::with('receiving_details')
                ->where('status', '!=', 3)
                ->where('pharmacy_id', $orderPharmacyId)
                ->whereDoesntHave('receiving_details.receiving_items.order_items', function ($q) use ($id) {
                    $q->where('order_id', '!=', $id);
                })
                ->find($getOrder->receiving_id);
        }

        if ($getOrder->status == 3) {
            return redirect()->route('receiving.index')->with('success', 'Pesanan ini sudah selesai diterima.');
        }

        $orderItemCount = OrderItems::where('order_id', $id)->count();
        if ($orderItemCount === 0) {
            return redirect()
                ->route('orders.create', ['order_id' => $getOrder->id])
                ->with('warning', 'Pesanan ini belum memiliki item obat. Silakan isi item obat terlebih dahulu.');
        }

        $creditorOption = OrderItems::where('order_id', $id)
            ->select('creditor_code')
            ->distinct()
            ->with('creditors:id,code,name')
            ->get()
            ->pluck('creditors')
            ->filter()
            ->unique('code')
            ->values();

        $allFakturs = $this->getOrderInputtedReceivingDetails((int) $id);

        $pId = $orderPharmacyId ?? getPurchasingPharmacyId();
        foreach ($allFakturs as $faktur) {
            if (empty($faktur->receiving_details_code)) {
                $faktur->receiving_details_code = $this->generateReceivingDetailsCode($pId);
                $faktur->save();
            }
        }

        if (!$transaction) {
            $receiving_code = $this->generateReceivingCode();

            $transaction = Receiving::create([
                'creditors_id' => NULL,
                'pharmacy_id' => $orderPharmacyId,
                'code' => $receiving_code,
                'date' => $now,
                'status' => 0,
            ]);
        }

        $receiving_id = $transaction->id;
        $orderUpdates = [];
        if (!$getOrder->receiving_id || (int) $getOrder->receiving_id !== (int) $transaction->id) {
            $orderUpdates['receiving_id'] = $transaction->id;
        }
        if ((int) $getOrder->status === 0 && $allFakturs->isNotEmpty()) {
            $orderUpdates['status'] = 2;
        }
        if (!empty($orderUpdates)) {
            $getOrder->update($orderUpdates);
        }

        $receiving_code = $transaction->code;
        $order_id = $getOrder->id;
        $order_code = $getOrder->code;

        // Ringkasan bawah hanya menampilkan total per faktur yang sedang di-input (sebelum Simpan Draft)
        $activeDraftDetails = $this->getActiveDraftFakturReceivingDetails((int) $id);
        $summary = self::summarizeReceivingDetailsByPrintRule($activeDraftDetails);
        $d_price = $summary['price_item'];
        $d_ppn = $summary['price_ppn'];
        $d_total = $summary['price_total'];
        $draftFakturSummaries = $this->buildDraftFakturSummariesForOrder((int) $id);

        $hasSavedBatches = \App\Models\ReceivingItems::whereHas('order_items', fn($q) => $q->where('order_id', $id))
            ->whereNotNull('batches_id')
            ->exists();

        return view('orders.receiving', compact('order_id', 'd_price', 'd_ppn', 'd_total', 'order_code', 'creditorOption', 'receiving_code', 'transaction', 'now', 'datenow', 'receiving_id', 'allFakturs', 'hasSavedBatches', 'draftFakturSummaries'));
    }

    public function addReceivingItem(Request $request)
    {
        $request->validate([
            'receiving_id' => 'required',
            'order_items_id' => 'required',
            'qty_received' => 'required|numeric|min:1',
            'raw_price' => 'required|numeric|min:0',
            'discount' => 'required',
            'extra_discount' => 'required',
            'expired_date' => 'required',
            'batch' => 'required',
            'status' => 'required',
            'invoice_date' => 'required|date',
            'invoice_due' => 'nullable',
            'invoice_number' => 'required',
            'invoice_payment' => 'required',
            'invoice_ppn' => 'required',
            'invoice_times' => 'nullable|integer|min:0',
        ]);

        $receiving = Receiving::findOrFail($request->receiving_id);

        if ($receiving->status == 3) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan ini sudah diselesaikan dan tidak bisa diubah.',
            ], 422);
        }

        DB::beginTransaction();

        try {
            $orderItem = OrderItems::whereKey($request->order_items_id)->lockForUpdate()->firstOrFail();
            $sourceOrder = Order::findOrFail($orderItem->order_id);
            $otherQty = $orderItem
                ->receivingItems()
                ->when($request->filled('receiving_items_id'), fn($q) => $q->where('id', '!=', $request->receiving_items_id))
                ->sum('qty_received');
            $protectedItem = $orderItem->original_quantity !== null || $orderItem->incomingMovement()->exists();
            $hasPostedReceipt = $orderItem->receivingItems()->whereNotNull('batches_id')->exists();
            $wrongEdit = $request->filled('receiving_items_id') && !$orderItem
                ->receivingItems()
                ->whereKey($request->receiving_items_id)
                ->whereNull('batches_id')
                ->whereHas('receiving_details', fn($q) => $q->where('receiving_id', $receiving->id))
                ->exists();
            if ((int) $sourceOrder->pharmacy_id !== getPurchasingPharmacyId() ||
                (int) $sourceOrder->receiving_id !== (int) $receiving->id ||
                (int) $sourceOrder->status === 3 ||
                (string) $orderItem->creditor_code !== (string) $request->creditor_code ||
                $wrongEdit ||
                ($hasPostedReceipt && $request->has('pack') && (bool) $request->pack !== (bool) $orderItem->pack) ||
                ($protectedItem && ((float) $request->qty_received + (float) $otherQty > (float) $orderItem->quantity ||
                    ($request->has('pack') && (bool) $request->pack !== (bool) $orderItem->pack)))) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'BPBA/PBF tidak sesuai atau jumlah/satuan melampaui pesanan konsolidasi. Muat ulang penerimaan.'], 422);
            }
            $details = ReceivingDetails::where('invoice_number', $request->invoice_number)
                ->where('creditor_code', $request->creditor_code)
                ->whereHas('receiving_items.order_items', function ($oq) use ($sourceOrder) {
                    $oq->where('order_id', $sourceOrder->id);
                })
                ->first();

            if ($details) {
                $details = ReceivingDetails::whereKey($details->id)->lockForUpdate()->first();
                if ($details && ReceivingDetails::hasFinancePaymentsForDetail((int) $details->id, true)) {
                    DB::rollBack();
                    return $this->paidReceivingDetailResponse($details, 'menambahkan item atau mengubah faktur');
                }
            }

            if (!$details) {
                $details = new ReceivingDetails([
                    'receiving_id' => $request->receiving_id,
                    'invoice_number' => $request->invoice_number,
                    'creditor_code' => $request->creditor_code,
                ]);
            }
            $creditorPpn = Creditor::where('code', $request->creditor_code)->value('ppn_type');
            $invoicePpn = $details->exists && filled($details->invoice_ppn)
                ? strtoupper(trim((string) $details->invoice_ppn))
                : strtoupper(trim((string) ($creditorPpn ?: 'TANPA')));
            $invoicePayment = strtoupper(trim((string) $request->invoice_payment));
            $invoiceTimes = $invoicePayment === 'TUNAI' ? 0 : (int) ($request->invoice_times ?? 0);
            $invoiceDue = ($invoicePayment === 'TUNAI' || empty($request->invoice_due))
                ? Carbon::parse($request->invoice_date)->addDays($invoiceTimes)->toDateString()
                : Carbon::parse($request->invoice_due)->toDateString();
            $details->fill([
                'invoice_date' => $request->invoice_date,
                'invoice_times' => $invoiceTimes,
                'invoice_due' => $invoiceDue,
                'invoice_payment' => $invoicePayment,
                'invoice_ppn' => $invoicePpn,
            ]);
            if (empty($details->receiving_details_code)) {
                $pId = $receiving->pharmacy_id ?? getPurchasingPharmacyId();
                $details->receiving_details_code = $this->generateReceivingDetailsCode($pId);
            }
            $details->save();

            $discountVal = (float) str_replace(',', '.', (string) ($request->discount ?? 0));
            $extraDiscountVal = (float) str_replace(',', '.', (string) ($request->extra_discount ?? 0));
            $lineAmounts = self::computeReceivingLineAmounts(
                (float) $request->qty_received,
                (float) $request->raw_price,
                $discountVal,
                $extraDiscountVal,
                $invoicePpn
            );

            $itemData = [
                'receiving_details_id' => $details->id,
                'order_items_id' => $request->order_items_id,
                'qty_received' => $request->qty_received,
                'qty' => $request->qty_received,
                'raw_price' => $request->raw_price,
                'discount' => $discountVal,
                'extra_discount' => $extraDiscountVal,
                'expired_date' => $request->expired_date,
                'batch' => $request->batch,
                'location' => null,
                'etalase' => null,
                'total' => $lineAmounts['total'],
                'status' => $request->status,
            ];

            $receiptIsPack = $request->has('pack') ? $request->boolean('pack') : (bool) $orderItem->pack;
            $itemData['receipt_is_pack'] = $receiptIsPack;
            $itemData['stock_unit_factor'] = $receiptIsPack
                ? max(1, (int) ($orderItem->medicines?->content ?? 1))
                : 1;

            if ($request->has('pack')) {
                OrderItems::where('id', $request->order_items_id)->update([
                    'pack' => $request->pack ? 1 : 0,
                ]);
            }

            if ($request->filled('receiving_items_id')) {
                // Editing an existing batch row for this order item
                $item = ReceivingItems::findOrFail($request->receiving_items_id);
                $item->update($itemData);
            } else {
                // Prevent duplicate draft items: if uncommitted draft item with same batch already exists for this order item & faktur, update it
                $batchName = trim((string) $request->batch);
                $existingDraft = ReceivingItems::where('receiving_details_id', $details->id)
                    ->where('order_items_id', $request->order_items_id)
                    ->whereNull('batches_id')
                    ->where('batch', $batchName)
                    ->first();

                if ($existingDraft) {
                    $existingDraft->update($itemData);
                    $item = $existingDraft;
                } else {
                    $item = ReceivingItems::create($itemData);
                }
            }

            if ((int) $sourceOrder->status === 0) {
                $sourceOrder->update(['status' => 2]);
            }

            DB::commit();

            $activeDraftDetails = $this->getActiveDraftFakturReceivingDetails((int) $sourceOrder->id, (int) $details->id);
            $summary = self::summarizeReceivingDetailsByPrintRule($activeDraftDetails);
            $draftFakturSummaries = $this->buildDraftFakturSummariesForOrder((int) $sourceOrder->id);

            return response()->json([
                'success' => true,
                'receiving' => $receiving,
                'receiving_details_code' => $details->receiving_details_code,
                'item' => $item,
                'summary' => $summary,
                'draft_summaries' => $draftFakturSummaries,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengubah status',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function printReceiving($id, $fakturId = null)
    {
        $order = Order::with('pharmacy')->find($id);
        $receiving = null;

        if ($order) {
            $orderId = $order->id;
            if ($order->receiving_id) {
                $receiving = Receiving::with('pharmacy')->find($order->receiving_id);
            }
        } else {
            $receiving = Receiving::with('pharmacy')->find($id);
            if ($receiving) {
                $order = Order::where('receiving_id', $receiving->id)->first();
                if (!$order) {
                    $order = Order::whereHas('order_items.receivingItems.receiving_details', function ($q) use ($receiving) {
                        $q->where('receiving_id', $receiving->id);
                    })->first();
                }
            }
            $orderId = $order ? $order->id : null;
        }

        if (!$receiving && !$order) {
            abort(404, 'Data penerimaan tidak ditemukan.');
        }

        if (!$receiving && $order) {
            $receiving = new Receiving([
                'pharmacy_id' => $order->pharmacy_id,
                'code' => $order->code,
            ]);
            $receiving->setRelation('pharmacy', $order->pharmacy);
        }

        if ($orderId) {
            // Strictly get receiving details and items that belong to THIS ORDER only
            $allDetails = ReceivingDetails::whereHas('receiving_items.order_items', function ($sub) use ($orderId) {
                $sub->where('order_id', $orderId);
            })
                ->with([
                    'receiving_items' => function ($q) use ($orderId) {
                        $q->whereHas('order_items', function ($sub) use ($orderId) {
                            $sub->where('order_id', $orderId);
                        })->where(function ($q2) {
                            $q2->whereNotNull('batches_id')->orWhere('qty_received', '>', 0);
                        });
                    },
                    'receiving_items.order_items.medicines',
                    'creditor'
                ])
                ->get()
                ->filter(fn($d) => $d->receiving_items->isNotEmpty())
                ->unique('id')
                ->values();
        } else {
            $allDetails = $receiving
                ->receiving_details()
                ->with([
                    'receiving_items.order_items.medicines',
                    'creditor'
                ])
                ->get();
        }

        $fakturFilter = $fakturId ?? request('faktur') ?? request()->route('faktur_id');
        if ($fakturFilter) {
            $filteredDetails = $allDetails->where('id', $fakturFilter)->values();
            if ($filteredDetails->isNotEmpty()) {
                $allDetails = $filteredDetails;
            }
        }
        $receiving->setRelation('receiving_details', $allDetails);

        if ($receiving->receiving_details->isEmpty() || $receiving->receiving_details->flatMap->receiving_items->isEmpty()) {
            return redirect()->back()->with('warning', 'Belum ada faktur atau barang yang tersimpan dalam draft penerimaan ini.');
        }

        $pId = $receiving->pharmacy_id ?? getPurchasingPharmacyId();
        foreach ($receiving->receiving_details as $detail) {
            if (empty($detail->receiving_details_code)) {
                $detail->receiving_details_code = $this->generateReceivingDetailsCode($pId);
                $detail->save();
            }
        }

        $totalDiscount = 0;
        $extraDiscount = 0;
        $subtotal = 0;

        foreach ($receiving->receiving_details as $detail) {
            $totalDiscount += $detail->receiving_items->sum('discount');
            $extraDiscount += $detail->receiving_items->sum('extra_discount');
            $subtotal += $detail->receiving_items->sum('total');
        }

        $totaldiscount = $totalDiscount + $extraDiscount;
        $totalwithdiscount = $subtotal;
        $total_receiving = $subtotal - $totaldiscount;

        return view('orders.printReceiving', compact(
            'totaldiscount',
            'totalwithdiscount',
            'total_receiving',
            'receiving'
        ));
    }

    public function printInvoice($id)
    {
        $invoice = ReceivingDetails::with([
            'receiving',
            'receiving_items.order_items.medicines',
            'creditor'
        ])->findOrFail($id);

        $totalDiscount = $invoice->receiving_items->sum('discount');
        $extraDiscount = $invoice->receiving_items->sum('extra_discount');
        $subtotal = $invoice->receiving_items->sum('total');

        $totaldiscount = $totalDiscount + $extraDiscount;
        $totalwithdiscount = $subtotal;
        $total_receiving = $subtotal - $totaldiscount;

        return view('orders.printInvoice', compact(
            'totaldiscount',
            'totalwithdiscount',
            'total_receiving',
            'invoice'
        ));
    }

    public function generateTransfersCode()
    {
        return \App\Services\MedicineTransferCodeGenerator::generate();
    }

    public function saveOrder(Request $request)
    {
        $request->validate([
            'receivingid' => 'required',
            'orderid' => 'required',
        ]);

        try {
            DB::beginTransaction();

            $order = Order::whereKey($request->orderid)->lockForUpdate()->firstOrFail();

            if ($order->status == 3) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Pesanan ini sudah diselesaikan dan tidak bisa diubah.',
                ], 422);
            }

            $receiving = Receiving::with(['receiving_details.receiving_items.order_items'])
                ->find($request->receivingid);

            // Generate Nomor Terima (NT) and SP Code for any ReceivingDetails on this order that doesn't have one yet
            $allDetails = ReceivingDetails::whereHas('receiving_items.order_items', fn($q) => $q->where('order_id', $order->id))
                ->with(['receiving_items.order_items'])
                ->get();

            foreach ($allDetails as $details) {
                $needsSave = false;
                $pId = $order->pharmacy_id ?? getPurchasingPharmacyId();
                if (empty($details->receiving_details_code)) {
                    $details->receiving_details_code = $this->generateReceivingDetailsCode($pId);
                    $needsSave = true;
                }
                if (empty($details->sp_code)) {
                    $firstItem = $details->receiving_items->first();
                    $details->sp_code = $firstItem && $firstItem->order_items ? $firstItem->order_items->order_items_code : $this->generateSPCode($pId);
                    $needsSave = true;
                }
                if ($needsSave) {
                    $details->save();
                }
            }

            // Find all uncommitted receiving items for this order with lockForUpdate to prevent race conditions
            $receivingItems = ReceivingItems::whereNull('batches_id')
                ->whereHas('order_items', fn($q) => $q->where('order_id', $order->id))
                ->lockForUpdate()
                ->with(['order_items.medicines', 'receiving_details.receiving'])
                ->get();

            if ($receivingItems->isEmpty()) {
                DB::commit();
                return response()->json([
                    'success' => true,
                    'message' => 'Seluruh item faktur telah tersimpan ke stok.',
                    'all_fakturs' => $this->formatFakturOptionsForOrder((int) $order->id),
                ]);
            }

            $now = Carbon::now()->format('Y-m-d H:i:s');
            $pharmacyId = $order->pharmacy_id ?? getPurchasingPharmacyId();

            $medicineIds = $receivingItems->pluck('order_items.medicine_id')->filter()->unique()->values();
            $batchNames = $receivingItems->pluck('batch')->filter()->unique()->values();
            $medicines = Medicines::whereIn('id', $medicineIds)->get()->keyBy('id');

            $existingBatches = Batches::where('pharmacy_id', $pharmacyId)
                ->whereIn('medicine_id', $medicineIds)
                ->whereIn('name', $batchNames)
                ->get()
                ->keyBy(fn($b) => "{$b->medicine_id}|{$b->name}|{$b->expired_date}");

            $itemsLogInserts = [];
            $medicineIncrements = [];
            $batchIncrements = [];
            $receivingItemUpdates = [];
            $transferItemsInserts = [];

            $transferHeader = null;
            if (!isWarehousePharmacy($pharmacyId)) {
                $transferHeader = MedicineTransfers::create([
                    'code' => $this->generateTransfersCode(),
                    'status' => 1,
                ]);
            }

            $baseLogCode = $this->generateItemsLogCode();
            $parts = explode('LOG-', $baseLogCode);
            $logPrefix = $parts[0] . 'LOG-';
            $currentLogNum = (int) ($parts[1] ?? substr($baseLogCode, -4));

            $recCode = $receiving ? $receiving->code : ($order->code ?? 'REC');

            foreach ($receivingItems as $index => $item) {
                $medicineId = $item->order_items->medicine_id;
                $medicine = $medicines->get($medicineId);

                if (!$medicine) {
                    throw new \Exception("Medicine ID {$medicineId} not found.");
                }

                $batchKey = "{$medicineId}|{$item->batch}|{$item->expired_date}";

                if (!isset($existingBatches[$batchKey])) {
                    $batch = Batches::create([
                        'medicine_id' => $medicineId,
                        'name' => $item->batch,
                        'expired_date' => $item->expired_date,
                        'status' => 0,
                        'pharmacy_id' => $pharmacyId,
                        'stock' => 0,
                    ]);
                    $existingBatches[$batchKey] = $batch;
                }

                $batch = $existingBatches[$batchKey];
                $qtyBefore = $medicine->stock;

                $isPack = $item->receipt_is_pack !== null
                    ? (bool) $item->receipt_is_pack
                    : (bool) $item->order_items->pack;
                $content = max(1, (int) ($item->stock_unit_factor
                    ?? ($isPack ? ($medicine->content ?? 1) : 1)));
                $desiredStockQty = (float) $item->qty_received * $content;
                $absorbedQty = $this->absorbUnreversedDeletedReceipts(
                    (int) $medicineId,
                    (int) $pharmacyId,
                    (int) $batch->id,
                    (float) $desiredStockQty,
                    (bool) isWarehousePharmacy($pharmacyId),
                    (int) $order->id,
                    $item->receiving_details?->creditor_code ?? $item->order_items?->creditor_code,
                    $item->receiving_details?->invoice_number,
                    true
                );
                $actualStockQty = max(0, $desiredStockQty - $absorbedQty);

                $medicine->stock += $actualStockQty;

                if ($actualStockQty > 0) {
                    $medicineIncrements[$medicineId] = ($medicineIncrements[$medicineId] ?? 0) + $actualStockQty;
                }
                $receivingItemUpdates[$item->id] = [
                    'batch_id' => $batch->id,
                    'receipt_is_pack' => $isPack,
                    'stock_unit_factor' => $content,
                ];

                if (!isWarehousePharmacy($pharmacyId)) {
                    $transferItemsInserts[] = [
                        'medicine_transfer_id' => $transferHeader->id,
                        'batches_id' => $batch->id,
                        'receiving_items_id' => $item->id,
                        'etalases_id' => 99,
                        'qty' => $actualStockQty,
                        'original_qty' => $desiredStockQty,
                        'status' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                } elseif ($actualStockQty > 0) {
                    $batchIncrements[$batch->id] = ($batchIncrements[$batch->id] ?? 0) + $actualStockQty;
                }

                if ($actualStockQty > 0) {
                    $itemRecCode = $item->receiving_details?->receiving?->code ?: $recCode;
                    $itemsLogInserts[] = [
                        'transaction_code' => $itemRecCode,
                        'code' => $logPrefix . str_pad($currentLogNum + $index, 4, '0', STR_PAD_LEFT),
                        'type' => 'OR',
                        'medicine_id' => $medicineId,
                        'qty' => $actualStockQty,
                        'qty_before' => $qtyBefore,
                        'qty_after' => $medicine->stock,
                        'total' => $item->order_items->total ?? 0,
                        'date' => $now,
                        'status' => 2,
                        'batches_id' => $batch->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            foreach ($medicineIncrements as $medicineId => $qty) {
                Medicines::where('id', $medicineId)->increment('stock', $qty);
            }

            $stockLedger = app(StockLedgerService::class);
            $isWarehouseForSettlement = isWarehousePharmacy($pharmacyId);
            foreach ($batchIncrements as $batchId => $qty) {
                Batches::where('id', $batchId)->increment('stock', $qty);
                if ($isWarehouseForSettlement && $qty > 0) {
                    $incBatch = Batches::find($batchId);
                    if ($incBatch) {
                        $stockLedger->settleNegativeWarehouseStock(
                            (int) $incBatch->medicine_id,
                            (int) ($incBatch->pharmacy_id ?? $pharmacyId),
                            $incBatch,
                            (float) $qty
                        );
                    }
                }
            }

            if (!empty($transferItemsInserts)) {
                collect($transferItemsInserts)
                    ->chunk(500)
                    ->each(fn($chunk) => MedicineTransferItems::insert($chunk->toArray()));

                if (!isWarehousePharmacy($pharmacyId)) {
                    $insertedBatchIds = array_values(array_unique(array_column($transferItemsInserts, 'batches_id')));
                    $createdTransferItems = MedicineTransferItems::with('batches:id,medicine_id,pharmacy_id')
                        ->where('medicine_transfer_id', $transferHeader->id)
                        ->whereIn('batches_id', $insertedBatchIds)
                        ->where('qty', '>', 0)
                        ->where('status', 1)
                        ->orderBy('id')
                        ->get();

                    $stockLedger = app(StockLedgerService::class);
                    foreach ($createdTransferItems as $createdTransferItem) {
                        $medId = (int) optional($createdTransferItem->batches)->medicine_id;
                        $pharmId = (int) (optional($createdTransferItem->batches)->pharmacy_id ?? $pharmacyId);
                        if ($medId > 0 && $pharmId > 0) {
                            $stockLedger->settleNegativeCounterStock($medId, $pharmId, $createdTransferItem);
                        }
                    }
                }
            }

            // Persist batch and the exact unit conversion used when stock was posted.
            $itemsByBatch = [];
            foreach ($receivingItemUpdates as $itemId => $itemUpdate) {
                $groupKey = implode('|', [$itemUpdate['batch_id'], (int) $itemUpdate['receipt_is_pack'], $itemUpdate['stock_unit_factor']]);
                $itemsByBatch[$groupKey]['attributes'] = $itemUpdate;
                $itemsByBatch[$groupKey]['ids'][] = $itemId;
            }
            foreach ($itemsByBatch as $group) {
                ReceivingItems::whereIn('id', $group['ids'])->update([
                    'batches_id' => $group['attributes']['batch_id'],
                    'receipt_is_pack' => $group['attributes']['receipt_is_pack'],
                    'stock_unit_factor' => $group['attributes']['stock_unit_factor'],
                ]);
            }

            collect($itemsLogInserts)
                ->chunk(500)
                ->each(function ($chunk) {
                    ItemsLog::insert($chunk->toArray());
                });

            // Update order items status to received (2) for all items in this save
            $savedOrderItemIds = $receivingItems->pluck('order_items_id')->filter()->unique();
            if ($savedOrderItemIds->isNotEmpty()) {
                OrderItems::whereIn('id', $savedOrderItemIds)->update(['status' => 2]);
            }

            // Naikkan status semua header receiving yang item-nya sudah masuk stok (batches_id tidak null) dari 0 -> 2.
            $postedReceivingIds = $receivingItems
                ->pluck('receiving_details.receiving_id')
                ->push($receiving?->id)
                ->push($order->receiving_id)
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (!empty($postedReceivingIds)) {
                Receiving::syncPostedZeroStatus(null, $postedReceivingIds);
            }
            if ($order && in_array((int) $order->status, [0, 1], true)) {
                $order->update(['status' => 2]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Faktur berhasil disimpan ke stok!',
                'all_fakturs' => $this->formatFakturOptionsForOrder((int) $order->id),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            \Log::error('Error saving receiving order', [
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan faktur: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function completeOrder(Request $request)
    {
        $request->validate([
            'receivingid' => 'required',
            'orderid' => 'required',
        ]);

        try {
            DB::beginTransaction();

            $order = Order::with(['order_items.receivingItems'])->findOrFail($request->orderid);

            if ($order->status == 3) {
                DB::commit();
                return response()->json([
                    'success' => true,
                    'message' => 'Pesanan sudah diselesaikan sebelumnya',
                ]);
            }

            $allOrderReceivingItems = $order->order_items->flatMap->receivingItems;

            if ($allOrderReceivingItems->whereNull('batches_id')->isNotEmpty()) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Masih ada item faktur yang belum disimpan ke stok. Silakan klik tombol "Simpan Faktur" terlebih dahulu.',
                ], 422);
            }

            // Lock and complete the Order
            $order->update(['status' => 3]);
            $receivedItemIds = $order->order_items->filter(fn($oi) => $oi->receivingItems->whereNotNull('batches_id')->isNotEmpty())->pluck('id');
            if ($receivedItemIds->isNotEmpty()) {
                OrderItems::whereIn('id', $receivedItemIds)->update(['status' => 2]);
            }

            // Lock and complete all associated Receiving headers for this order
            if ($order->receiving_id) {
                Receiving::where('id', $order->receiving_id)->update(['status' => 3]);
            }
            if ($request->receivingid) {
                Receiving::where('id', $request->receivingid)->update(['status' => 3]);
            }
            Receiving::whereHas('receiving_details.receiving_items.order_items', function ($q) use ($order) {
                $q->where('order_id', $order->id);
            })->update(['status' => 3]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pesanan Berhasil Diselesaikan',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            \Log::error('Error completing receiving', [
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyelesaikan pesanan: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function generateSPCode($pharmacyId)
    {
        $code = 'R';
        $year = now()->format('y');
        $month = now()->format('m');
        $prefix = "SP-O-{$year}{$month}/";

        $lastItem = \App\Models\ReceivingDetails::where('sp_code', 'like', $prefix . '%')
            ->whereHas('receiving', function ($query) use ($pharmacyId) {
                $query->where('pharmacy_id', $pharmacyId);
            })
            ->orderBy('sp_code', 'desc')
            ->first();

        if ($lastItem && $lastItem->sp_code) {
            $parts = explode('/', $lastItem->sp_code);
            $lastPart = end($parts);
            $serialPart = explode('-', $lastPart)[0];
            $lastSerial = intval($serialPart);
            $nextSerial = $lastSerial + 1;
        } else {
            $nextSerial = 1;
        }

        return $prefix . str_pad($nextSerial, 6, '0', STR_PAD_LEFT) . '-' . $pharmacyId;
    }

    /**
     * Hitung rincian nilai per baris penerimaan mengikuti aturan jenis PPN faktur.
     *
     * @return array{ppn_type: string, gross: float, discount_nominal: float, net: float, hna: float, harga_ppn: float, total: float}
     */
    public static function computeReceivingLineAmounts(
        float $qty,
        float $activePrice,
        float $discount = 0.0,
        float $extraDiscount = 0.0,
        ?string $ppnType = 'TANPA'
    ): array {
        $normalizedPpn = strtoupper(trim((string) ($ppnType ?: 'TANPA')));
        $gross = $qty * $activePrice;
        $nomDisc = ($discount > 0 && $discount <= 100) ? ($gross * $discount / 100) : $discount;
        $nomExtraDisc = ($extraDiscount > 0 && $extraDiscount <= 100) ? ($gross * $extraDiscount / 100) : $extraDiscount;
        $discountNominal = $nomDisc + $nomExtraDisc;
        $net = max(0.0, $gross - $discountNominal);

        if ($normalizedPpn === 'EXCLUDE') {
            $priceHna = $activePrice;
            $pricePpn = floor($activePrice * 1.11);
        } elseif ($normalizedPpn === 'INCLUDE') {
            $priceHna = floor($activePrice / 1.11);
            $pricePpn = $activePrice;
        } else {
            $priceHna = $activePrice;
            $pricePpn = $activePrice;
        }

        // Total per baris = QTY * HNA - DISC; PPN ditotalkan di akhir per faktur.
        $itemTotal = $net;

        return [
            'ppn_type' => $normalizedPpn,
            'gross' => $gross,
            'discount_nominal' => $discountNominal,
            'net' => $net,
            'hna' => $priceHna,
            'harga_ppn' => $pricePpn,
            'total' => $itemTotal,
        ];
    }

    /**
     * Hitung ringkasan DPP, PPN, dan Total Tagihan per faktur mengikuti aturan otoritatif faktur penerimaan.
     *
     * @return array{dpp_hna: float, ppn: float, grand_total: float}
     */
    public static function computeInvoiceSummaryFromTotals(float $subtotal, float $discount, ?string $ppnType = 'TANPA'): array
    {
        $summary = ReceivingInvoiceTotals::calculateFromSubtotalDiscount($subtotal, $discount, $ppnType);

        return [
            'dpp_hna' => $summary['subtotal'],
            'ppn' => $summary['ppn'],
            'grand_total' => $summary['total'],
        ];
    }

    /**
     * Ambil daftar faktur (ReceivingDetails) beserta item yang benar-benar sudah di-input
     * khusus untuk pesanan (BPBA) tertentu saja.
     */
    private function getOrderInputtedReceivingDetails(int $orderId)
    {
        return ReceivingDetails::whereHas('receiving_items', function ($q) use ($orderId) {
            $q->whereHas('order_items', function ($sub) use ($orderId) {
                $sub->where('order_id', $orderId);
            })->where(function ($q2) {
                $q2->whereNotNull('batches_id')->orWhere('qty_received', '>', 0);
            });
        })
            ->with([
                'receiving_items' => function ($q) use ($orderId) {
                    $q->whereHas('order_items', function ($sub) use ($orderId) {
                        $sub->where('order_id', $orderId);
                    })->where(function ($q2) {
                        $q2->whereNotNull('batches_id')->orWhere('qty_received', '>', 0);
                    })->with('order_items.medicines');
                },
                'creditor',
            ])
            ->orderBy('id', 'asc')
            ->get()
            ->filter(fn($d) => $d->receiving_items->isNotEmpty())
            ->unique('id')
            ->values();
    }

    /**
     * Ambil daftar faktur (ReceivingDetails) yang sedang di-input (belum Simpan Draft / batches_id masih NULL)
     * khusus untuk pesanan (BPBA) tertentu.
     */
    private function getOrderDraftReceivingDetails(int $orderId, ?int $receivingDetailsId = null)
    {
        return ReceivingDetails::whereHas('receiving_items', function ($q) use ($orderId) {
            $q->whereNull('batches_id')
                ->where('qty_received', '>', 0)
                ->whereHas('order_items', function ($sub) use ($orderId) {
                    $sub->where('order_id', $orderId);
                });
        })
            ->when($receivingDetailsId !== null, fn($q) => $q->where('id', $receivingDetailsId))
            ->with([
                'receiving_items' => function ($q) use ($orderId) {
                    $q->whereNull('batches_id')
                        ->where('qty_received', '>', 0)
                        ->whereHas('order_items', function ($sub) use ($orderId) {
                            $sub->where('order_id', $orderId);
                        })
                        ->with('order_items.medicines');
                },
                'creditor',
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn($d) => $d->receiving_items->isNotEmpty())
            ->unique('id')
            ->values();
    }

    /**
     * Ambil 1 faktur aktif yang sedang di-input sekarang (sebelum Simpan Draft) untuk ringkasan transaksi.
     */
    private function getActiveDraftFakturReceivingDetails(int $orderId, ?int $receivingDetailsId = null)
    {
        return $this->getOrderDraftReceivingDetails($orderId, $receivingDetailsId)->take(1);
    }

    /**
     * Bangun peta ringkasan per faktur draft (belum Simpan Draft) dengan key "CREDITOR_CODE||INVOICE_NUMBER".
     *
     * @return array<string, array{price_item: float, price_ppn: float, price_total: float}>
     */
    private function buildDraftFakturSummariesForOrder(int $orderId): array
    {
        $draftDetails = $this->getOrderDraftReceivingDetails($orderId);
        $map = [];

        foreach ($draftDetails as $detail) {
            $cred = strtoupper(trim((string) ($detail->creditor_code ?? '')));
            $inv = trim((string) ($detail->invoice_number ?? ''));
            $key = "{$cred}||{$inv}";
            $map[$key] = self::summarizeReceivingDetailsByPrintRule([$detail]);
        }

        return $map;
    }

    /**
     * Format daftar opsi faktur order untuk sinkronisasi dropdown Pilih Faktur di UI penerimaan.
     *
     * @return array<int, array<string, mixed>>
     */
    private function formatFakturOptionsForOrder(int $orderId): array
    {
        return $this->getOrderInputtedReceivingDetails($orderId)
            ->map(fn ($detail) => [
                'id' => $detail->id,
                'creditor_code' => $detail->creditor_code,
                'receiving_details_code' => $detail->receiving_details_code,
                'sp_code' => $detail->sp_code,
                'invoice_number' => $detail->invoice_number,
            ])
            ->values()
            ->all();
    }

    /**
     * Hitung agregat DPP, PPN, dan Total Akhir dari kumpulan faktur penerimaan.
     *
     * @param iterable<object> $receivingDetails
     * @return array{price_item: float, price_ppn: float, price_total: float}
     */
    public static function summarizeReceivingDetailsByPrintRule(iterable $receivingDetails): array
    {
        $dPrice = 0.0;
        $dPpn = 0.0;
        $dTotal = 0.0;

        foreach ($receivingDetails as $detail) {
            $ppnType = strtoupper(trim((string) ($detail->invoice_ppn ?? $detail->creditor?->ppn_type ?? 'TANPA')));
            $detailSubtotal = 0.0;
            $detailDiscount = 0.0;

            foreach ($detail->receiving_items as $rItem) {
                $line = self::computeReceivingLineAmounts(
                    floatval($rItem->qty_received ?? $rItem->qty ?? 0),
                    floatval($rItem->raw_price ?? $rItem->order_items?->price ?? 0),
                    floatval($rItem->discount ?? 0),
                    floatval($rItem->extra_discount ?? 0),
                    $ppnType
                );
                $detailSubtotal += $line['gross'];
                $detailDiscount += $line['discount_nominal'];
            }

            $summary = self::computeInvoiceSummaryFromTotals($detailSubtotal, $detailDiscount, $ppnType);
            $dPrice += $summary['dpp_hna'];
            $dPpn += $summary['ppn'];
            $dTotal += $summary['grand_total'];
        }

        return [
            'price_item' => $dPrice,
            'price_ppn' => $dPpn,
            'price_total' => $dTotal,
        ];
    }
}

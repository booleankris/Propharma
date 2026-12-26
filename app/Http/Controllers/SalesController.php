<?php

namespace App\Http\Controllers;

use App\Models\Batches;
use App\Models\Debtors;
use App\Models\Doctors;
use App\Models\DoctorService;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\Item;
use App\Models\ItemCart;
use App\Models\ItemsLog;
use App\Models\MedicineCart;
use App\Models\Medicines;
use App\Models\MedicineTransactions;
use App\Models\MedicineTransferItems;
use App\Models\MedicineTransfers;
use App\Models\Patients;
use App\Models\PaymentParameters;
use App\Models\ReceivingItems;
use App\Models\Sales;
use App\Models\TicketPayment;
use App\Models\TicketTransaction;
use App\Models\TransactionService;
use App\Models\User;
use App\Services\MedicineTransactionCodeGenerator;
use App\Services\StockLedgerService;
use App\Support\FinanceShift;
use App\Support\LiphTransactionScope;
use App\Support\PaymentMethod;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class SalesController extends Controller
{
    /**
     * Jenis faktur obat yang boleh dipilih pada transaksi tipe JASA.
     * Harga obat tetap mengikuti parameter penjualan masing-masing jenis.
     */
    public const SERVICE_INVOICE_TYPES = ['UPDS', 'HV/OTC', 'RESEP TUNAI'];

    /**
     * Pemetaan jenis faktur obat JASA → kolom parameter harga di payment_parameters.
     */
    private const SERVICE_INVOICE_PARAM_MAP = [
        'UPDS' => 'pdu',
        'HV/OTC' => 'otc',
        'RESEP TUNAI' => 'receipt',
    ];

    public function index($type, $id = null)
    {
        $pharmacy_id = (int) (getActivePharmacyId() ?: Auth::user()->pharmacy_id);
        $user_id = Auth::user()->id;

        // 1. Resolve display-type → DB-type + parameter key
        $typeMap = [
            'resep' => ['db' => 'RESEP TUNAI', 'param_key' => 'receipt', 'code' => '1'],
            'kredit' => ['db' => 'KREDIT', 'param_key' => null, 'code' => '4'],
            'upds' => ['db' => 'UPDS', 'param_key' => 'pdu', 'code' => '2'],
            'hv' => ['db' => 'HV/OTC', 'param_key' => 'otc', 'code' => '3'],
            'jasa' => ['db' => 'JASA', 'param_key' => 'pdu', 'code' => '5'],
        ];

        abort_if(!array_key_exists($type, $typeMap), 404, 'Invalid transaction type.');

        $meta = $typeMap[$type];
        $dbType = $meta['db'];
        $paramKey = $meta['param_key'];

        // 2. Load payment parameters once
        $paymentParams = PaymentParameters::findOrFail(1);
        $parameterHV = $paymentParams->otc;
        $parameterUP = $paymentParams->pdu;
        $parameterRT = $paymentParams->receipt;
        $service = $paymentParams->embalas;
        $ChangeFakturParameters = $paymentParams->pdu;
        $ChangeFakturRounding = $paymentParams->rounding;
        $rounding = $dbType === 'KREDIT' ? '0' : $paymentParams->rounding;
        $parameters = $dbType === 'KREDIT' ? '0' : $paymentParams->{$paramKey};
        // 3. Resolve which transaction to use
        if ($id !== null) {
            // Tab already has a specific transaction, load it, guard status
            $transaction = MedicineTransactions::with(['patients', 'doctors', 'debtors'])
                ->where('pharmacy_id', $pharmacy_id)
                ->where('id', $id)
                ->where('status', 0)
                ->first();

            if (!$transaction) {
                // Transaction finished or doesn't belong to this pharmacy
                // Fall back to opening a fresh transaction of the requested type
                return redirect()->route('transaction', ['type' => $type])->with('message', 'Transaksi sudah selesai atau tidak ditemukan. Membuka transaksi baru.');
            }

            // If another cashier resumes this pending transaction in the same pharmacy, take over user_id so subsequent cart operations and checkout work cleanly
            if ($transaction->user_id !== Auth()->user()->id) {
                $transaction->update(['user_id' => Auth()->user()->id]);
                MedicineCart::where('transaction_id', $transaction->id)
                    ->update(['user_id' => Auth()->user()->id]);
            }

            $trx_id = $transaction->id;
        } else {
            // No ID supplied — DO NOT look for ANY pending transaction.
            // Create a NEW transaction unconditionally to isolate tabs.
            try {
                DB::beginTransaction();

                $transaction = MedicineTransactions::create([
                    'pharmacy_id' => $pharmacy_id,
                    'user_id' => Auth()->user()->id,
                    'debtor_id' => null,
                    'transaction_type' => $dbType,
                    'transaction_code' => null,
                    'subtotal' => null,
                    'discount' => null,
                    'status' => 0,
                ]);

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                return redirect()->back()->with('message', 'Gagal membuat transaksi: ' . $e->getMessage());
            }

            // Redirect WITH the new id so the URL is stable for this tab
            return redirect()->route('transaction', [
                'type' => $type,
                'id' => $transaction->id,
            ]);
        }

        // 4. Handle type switch on an existing transaction ────────────────────
        // If the user navigates to a different type on the same transaction,
        // update the type and clear the cart (prices differ per type).

        if ($transaction->transaction_type !== $dbType) {
            DB::transaction(function () use ($transaction, $dbType, $pharmacy_id) {
                $lockedTx = MedicineTransactions::where('id', $transaction->id)
                    ->where('pharmacy_id', $pharmacy_id)
                    ->where('status', 0)
                    ->lockForUpdate()
                    ->first();

                if ($lockedTx && $lockedTx->transaction_type !== $dbType) {
                    $previousType = strtoupper((string) $lockedTx->transaction_type);

                    $lockedTx->update([
                        'transaction_type' => $dbType,
                        'transaction_code' => null,
                        'subtotal' => null,
                        'discount' => null,
                        // Transaksi JASA membutuhkan penanda jenis faktur obat.
                        'service_invoice_type' => $dbType === 'JASA'
                            ? ($lockedTx->service_invoice_type ?: 'UPDS')
                            : null,
                    ]);
                    MedicineCart::where('transaction_id', $lockedTx->id)
                        ->where('status', 0)
                        ->delete();

                    // Keluar dari tipe JASA → jasa pada transaksi ikut dihapus
                    // agar tidak ada data jasa menggantung.
                    if ($previousType === 'JASA' && $dbType !== 'JASA') {
                        TransactionService::where('medicine_transaction_id', $lockedTx->id)->delete();
                    }

                    $transaction->transaction_type = $dbType;
                    $transaction->transaction_code = null;
                    $transaction->service_invoice_type = $lockedTx->service_invoice_type;
                }
            }, 3);

            Cache::forget("kasir_tx_lease:{$pharmacy_id}:{$transaction->id}");
        }

        $trx_id = $transaction->id;

        // ── Transaksi tipe JASA ──────────────────────────────────────────────
        // Blok ini hanya aktif untuk tipe JASA sehingga rumus transaksi lain
        // (UPDS/HV/Resep/Kredit) tidak berubah sama sekali.
        $isServiceTransaction = $dbType === 'JASA';
        $serviceInvoiceType = $isServiceTransaction
            ? $this->normalizeServiceInvoiceType($transaction->service_invoice_type)
            : null;
        $transactionService = null;
        $serviceAmount = 0.0;

        if ($isServiceTransaction) {
            // Harga obat mengikuti jenis faktur obat yang dipilih kasir.
            $parameters = $paymentParams->{self::SERVICE_INVOICE_PARAM_MAP[$serviceInvoiceType]};

            $transactionService = TransactionService::where('medicine_transaction_id', $transaction->id)->first();
            $serviceAmount = round((float) ($transactionService->price ?? 0), 2);
        }

        if ($dbType === 'KREDIT' && $transaction->debtor_id) {
            $transaction->load('debtors.parameters');
            if ($transaction->debtors && $transaction->debtors->parameters->isNotEmpty()) {
                $debtorParam = $transaction->debtors->parameters->first();
                $parameters = $debtorParam->receipt ?? '0';
                $rounding = $debtorParam->rounding ?? '0';
                $service = $debtorParam->embalas ?? '0';
            }
        }

        // Pending transactions do not reserve a receipt number; the final code
        // is allocated atomically during checkout.
        $transaction_code = $transaction->transaction_code;

        // 5. Collect view data───────────────
        $itemInCart = MedicineCart::with('medicine')
            ->where('transaction_id', $trx_id)
            ->where('status', 0)
            ->orderBy('id', 'asc')
            ->get();

        $activeCart = $itemInCart;
        $totaltransaction = (float) $activeCart->sum('final_price') + $serviceAmount;

        $total_price = (object) [
            'total_price' => (float) $activeCart->sum('total_price'),
            'embalase' => (float) $activeCart->sum('embalase'),
        ];

        $existingpackage = $itemInCart->first(function ($cartItem) {
            return $cartItem->recipe_status == '0' && !empty($cartItem->package);
        });

        $discount_total = (float) $activeCart->sum('discount');
        $initialCartSignature = $this->buildCartSyncPayload((int) $trx_id)['cart_signature'] ?? '';

        $check_transaction = MedicineTransactions::where('pharmacy_id', $pharmacy_id)
            ->where('status', 0)
            ->count();

        $availableBanks = FinanceAccount::getBranchBankOptions($pharmacy_id);

        // Tampilan transaksi JASA mengikuti jenis faktur obatnya agar seluruh
        // perilaku UI lama (racikan, dokter, embalase, cart_type) otomatis sama
        // dengan transaksi biasa. Nilai asli di database tetap 'JASA'.
        if ($isServiceTransaction) {
            $transaction = clone $transaction;
            $transaction->transaction_type = $serviceInvoiceType;
            $transaction->setRelation('service', $transactionService);
        }

        return response()
            ->view('kasir.transaction', compact(
                'transaction_code',
                'check_transaction',
                'type',
                'trx_id',
                'transaction',
                'existingpackage',
                // 'priceTotal',
                'total_price',
                'parameters',
                'rounding',
                'itemInCart',
                'totaltransaction',
                'discount_total',
                'initialCartSignature',
                'ChangeFakturParameters',
                'parameterRT',
                'parameterHV',
                'parameterUP',
                'service',
                'ChangeFakturRounding',
                'availableBanks',
                'isServiceTransaction',
                'serviceInvoiceType',
                'transactionService',
                'serviceAmount'
            ))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    // Helper: build authoritative cart state + totals from DB ──────────────
    private function buildCartSyncPayload(int $transactionId): array
    {
        $items = MedicineCart::with('medicine')
            ->where('transaction_id', $transactionId)
            ->where('status', 0)
            ->orderBy('id', 'asc')
            ->get();

        // Jasa (khusus tipe JASA): nilainya menambah total yang harus dibayar,
        // tanpa mengubah perhitungan obat. Untuk tipe lain nilainya selalu 0.
        $service = null;
        $serviceAmount = 0.0;
        $parentType = strtoupper((string) MedicineTransactions::where('id', $transactionId)->value('transaction_type'));

        if ($parentType === 'JASA') {
            $service = TransactionService::where('medicine_transaction_id', $transactionId)->first();
            $serviceAmount = round((float) ($service->price ?? 0), 2);
        }

        $totalTransaction = (float) $items->sum('final_price') + $serviceAmount;
        $totalDiscount = (float) $items->sum('discount');
        $totalBought = (float) $items->sum('total_price') + (float) $items->sum('embalase');
        $medicineSubtotal = (float) $items->sum('final_price');

        $cartItems = $items->map(function (MedicineCart $row) {
            return [
                'id' => $row->id,
                'medicine_id' => $row->medicine_id,
                'name' => $row->medicine->name ?? '-',
                'unit' => $row->medicine->unit ?? '',
                'packaging' => $row->medicine->packaging ?? '',
                'quantity' => (float) $row->quantity,
                'discount' => (float) $row->discount,
                'total_price' => (float) $row->total_price,
                'embalase' => (float) $row->embalase,
                'service_fee' => (float) ($row->service_fee ?? 0),
                'final_price' => (float) $row->final_price,
                'cart_type' => $row->cart_type,
                'recipe_status' => $row->recipe_status,
                'recipe_number' => $row->recipe_number,
            ];
        })->values()->all();

        $itemFingerprints = $items->map(function (MedicineCart $r) {
            return "{$r->id}:{$r->medicine_id}:{$r->quantity}:{$r->discount}:{$r->total_price}:{$r->embalase}:{$r->final_price}:{$r->cart_type}:{$r->recipe_status}:{$r->recipe_number}";
        })->implode('|');
        $serviceFingerprint = $service
            ? "{$service->id}:{$service->doctor_service_id}:{$service->service_name}:{$service->price}"
            : 'none';
        $cartSignature = sha1($items->count() . '|' . $totalTransaction . '|' . $totalDiscount . '|' . $totalBought . '|' . $itemFingerprints . '|' . $serviceFingerprint);

        return [
            'total_transaction' => $totalTransaction,
            'totaltransaction' => $totalTransaction,
            'total_discount' => $totalDiscount,
            'totalbought' => $totalBought,
            'cart_count' => count($cartItems),
            'cart_signature' => $cartSignature,
            'cart_items' => $cartItems,
            'medicine_subtotal' => $medicineSubtotal,
            'service_amount' => $serviceAmount,
            'service' => $service ? [
                'id' => $service->id,
                'doctor_service_id' => $service->doctor_service_id,
                'name' => $service->service_name,
                'price' => $serviceAmount,
            ] : null,
        ];
    }

    public function heartbeat(Request $request)
    {
        $transactionId = (int) $request->input('transaction_id', 0);
        $clientTabId = trim((string) $request->input('client_tab_id', ''));
        $clientSignature = trim((string) $request->input('cart_signature', ''));
        $pharmacyId = (int) (getActivePharmacyId() ?: Auth::user()->pharmacy_id);

        if ($transactionId <= 0 || $clientTabId === '') {
            return response()->json(['action' => 'noop']);
        }

        $transaction = MedicineTransactions::where('id', $transactionId)
            ->where('pharmacy_id', $pharmacyId)
            ->first();

        if (!$transaction || (int) $transaction->status !== 0) {
            $fallbackType = $transaction
                ? $this->dbTypeToRouteType((string) $transaction->transaction_type)
                : 'resep';

            return response()->json([
                'action' => 'redirect_new',
                'reason' => 'completed_or_missing',
                'redirect_url' => route('transaction', ['type' => $fallbackType]),
            ]);
        }

        $typeSlug = $this->dbTypeToRouteType((string) $transaction->transaction_type);
        $syncPayload = $this->buildCartSyncPayload($transactionId);
        $leaseKey = "kasir_tx_lease:{$pharmacyId}:{$transactionId}";
        $nowTs = now()->timestamp;
        $lease = Cache::get($leaseKey);

        $isHeldByOtherTab = is_array($lease) &&
            !empty($lease['client_tab_id']) &&
            $lease['client_tab_id'] !== $clientTabId &&
            ($nowTs - (int) ($lease['updated_at'] ?? 0)) < 300;

        if ($isHeldByOtherTab) {
            // Jika keranjang dan jasa masih kosong, alihkan tab/PC kedua ke nomor transaksi baru agar tidak tabrakan
            if ($syncPayload['cart_count'] === 0 && empty($syncPayload['service'])) {
                return response()->json([
                    'action' => 'redirect_new',
                    'reason' => 'active_in_other_tab',
                    'redirect_url' => route('transaction', ['type' => $typeSlug]),
                ]);
            }

            // Jika keranjang sudah ada isinya (misal kasir membuka transaksi pending dari menu Cari),
            // paksa sinkronisasi data terbaru dan beri info bahwa transaksi juga terbuka di layar lain.
            $needsSync = ($clientSignature !== $syncPayload['cart_signature']);
            return response()->json([
                'action' => 'shared_active',
                'holder_name' => $lease['user_name'] ?? 'Kasir lain',
                'cart_signature' => $syncPayload['cart_signature'],
                'cart_sync' => $needsSync ? $syncPayload : null,
            ]);
        }

        Cache::put($leaseKey, [
            'client_tab_id' => $clientTabId,
            'user_id' => Auth::id(),
            'user_name' => Auth::user()->name ?? 'Kasir',
            'updated_at' => $nowTs,
        ], 600);

        if ($clientSignature !== '' && $clientSignature !== $syncPayload['cart_signature']) {
            return response()->json([
                'action' => 'sync',
                'cart_signature' => $syncPayload['cart_signature'],
                'cart_sync' => $syncPayload,
            ]);
        }

        return response()->json([
            'action' => 'ok',
            'cart_signature' => $syncPayload['cart_signature'],
        ]);
    }

    // Helper: map DB type string back to route slug ───────────────────────────
    public static function routeSlugForTransactionType(?string $dbType): string
    {
        return match (strtoupper(trim((string) $dbType))) {
            'RESEP TUNAI' => 'resep',
            'KREDIT', 'RESEP KREDIT' => 'kredit',
            'UPDS' => 'upds',
            'HV/OTC' => 'hv',
            'JASA' => 'jasa',
            default => 'resep',
        };
    }

    private function dbTypeToRouteType(string $dbType): string
    {
        return self::routeSlugForTransactionType($dbType);
    }

    function generateItemsLogCode(&$nextNumberRef = null, ?string &$prefixRef = null)
    {
        $now = Carbon::now();
        $prefix = "{$now->format('y')}{$now->format('m')}LOG-";

        if ($nextNumberRef === null) {
            $lastCode = ItemsLog::where('code', 'like', "{$prefix}%")
                ->orderByRaw('LENGTH(code) DESC, code DESC')
                ->lockForUpdate()
                ->value('code');

            if ($lastCode) {
                $numericPart = substr((string) $lastCode, strlen($prefix));
                $lastNumber = (int) preg_replace('/\D/', '', $numericPart);
                $nextNumber = $lastNumber + 1;
            } else {
                $nextNumber = 1;
            }
            $nextNumberRef = $nextNumber;
            $prefixRef = $prefix;
        } else {
            $nextNumberRef++;
            $nextNumber = $nextNumberRef;
        }

        $code = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
        while (ItemsLog::where('code', $code)->exists()) {
            $nextNumber++;
            $nextNumberRef = $nextNumber;
            $code = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    // Transaction Flow
    /*
     * Transaction status code
     * 0 = active transaction
     * 1 = completed transaction
     *
     * Cart status code
     * 0 = In cart
     * 1 = Processed
     * 2 = Paid
     *
     * 1. Create Transaction on transaction page( Status = 0 )
     * 2. If user close or go to other page and go back to transaction page, it check the transaction status, then get the transaction detail of where the transaction status = 0
     * 3. If transaction with status = 0 is not found, then create new transaction
     * 4.
     */
    // Flow 1 Create Transaction
    // Flow 2 Search Item
    public function search(Request $request)
    {
        $q = trim($request->get('q', ''));
        $pharmacyId = getActivePharmacyId();
        $warehouseId = getWarehousePharmacyId();
        $canSeeWarehouse = canAccessWarehouseStock($pharmacyId);

        $query = Medicines::query()
            ->where('medicines.status', 1)
            ->select([
                'medicines.id',
                'medicines.code',
                'medicines.barcode',
                'medicines.name',
                'medicines.factory_id',
                'medicines.raw_price',
                'medicines.het_price',
                'medicines.net_price',
                'medicines.location',
                'medicines.etalase',
                'medicines.strip',
                'medicines.stock',
                'medicines.unit',
                'medicines.packaging',
                'medicines.content',
                'medicines.dosage',
            ])
            ->selectRaw('COALESCE(cs.counter_stock, 0) as counter_stock');

        if ($canSeeWarehouse) {
            $query
                ->selectRaw('COALESCE(bs.storage_stock, 0) as storage_stock')
                ->leftJoinSub(
                    DB::table('batches')
                        ->select('medicine_id', DB::raw('COALESCE(SUM(stock), 0) as storage_stock'))
                        ->where('pharmacy_id', $warehouseId)
                        ->groupBy('medicine_id'),
                    'bs',
                    'bs.medicine_id',
                    '=',
                    'medicines.id'
                );
        } else {
            $query->selectRaw('0 as storage_stock');
        }

        $items = $query
            ->leftJoinSub(
                DB::table('medicine_transfer_items as mt')
                    ->join('batches as b', 'b.id', '=', 'mt.batches_id')
                    ->select('b.medicine_id', DB::raw('COALESCE(SUM(mt.qty), 0) as counter_stock'))
                    ->where('mt.status', 1)
                    ->where('b.pharmacy_id', $pharmacyId)
                    ->where(function ($q) {
                        $q->whereNull('mt.source_type')->orWhere('mt.source_type', '!=', 'retur_gudang');
                    })
                    ->groupBy('b.medicine_id'),
                'cs',
                'cs.medicine_id',
                '=',
                'medicines.id'
            )
            ->with(['etalases', 'locations', 'factory'])
            ->when($q !== '', function ($builder) use ($q) {
                $builder->where(function ($x) use ($q) {
                    $x
                        ->where('medicines.code', 'like', $q . '%')
                        ->orWhere('medicines.barcode', 'like', $q . '%')
                        ->orWhere('medicines.name', 'like', '%' . $q . '%');
                });
            })
            ->orderByRaw(
                'CASE WHEN medicines.code LIKE ? THEN 0 ELSE 1 END, medicines.code ASC',
                [$q . '%']
            )
            ->limit(40)
            ->get();

        $medicineIds = $items->pluck('id')->filter()->toArray();
        if (!empty($medicineIds)) {
            $branchStocks = DB::table('medicine_transfer_items as mt')
                ->join('batches as b', 'b.id', '=', 'mt.batches_id')
                ->select(
                    'b.medicine_id',
                    DB::raw('COALESCE(SUM(CASE WHEN b.pharmacy_id = 1 THEN mt.qty ELSE 0 END), 0) as stock_pmi'),
                    DB::raw('COALESCE(SUM(CASE WHEN b.pharmacy_id = 2 THEN mt.qty ELSE 0 END), 0) as stock_asm'),
                    DB::raw('COALESCE(SUM(CASE WHEN b.pharmacy_id = 3 THEN mt.qty ELSE 0 END), 0) as stock_mim'),
                    DB::raw('COALESCE(SUM(CASE WHEN b.pharmacy_id = 5 THEN mt.qty ELSE 0 END), 0) as stock_asa')
                )
                ->where('mt.status', 1)
                ->whereIn('b.medicine_id', $medicineIds)
                ->whereIn('b.pharmacy_id', [1, 2, 3, 5])
                ->where(function ($q) {
                    $q->whereNull('mt.source_type')->orWhere('mt.source_type', '!=', 'retur_gudang');
                })
                ->groupBy('b.medicine_id')
                ->get()
                ->keyBy('medicine_id');

            foreach ($items as $item) {
                $bs = $branchStocks->get($item->id);
                $item->counter_stock = (float) ($item->counter_stock ?? 0);
                $item->storage_stock = (float) ($item->storage_stock ?? 0);
                $item->stock_pmi = (float) ($bs?->stock_pmi ?? 0);
                $item->stock_asm = (float) ($bs?->stock_asm ?? 0);
                $item->stock_mim = (float) ($bs?->stock_mim ?? 0);
                $item->stock_asa = (float) ($bs?->stock_asa ?? 0);
                $item->active_pharmacy_id = (int) $pharmacyId;
            }
        } else {
            foreach ($items as $item) {
                $item->counter_stock = (float) ($item->counter_stock ?? 0);
                $item->storage_stock = (float) ($item->storage_stock ?? 0);
                $item->stock_pmi = 0;
                $item->stock_asm = 0;
                $item->stock_mim = 0;
                $item->stock_asa = 0;
                $item->active_pharmacy_id = (int) $pharmacyId;
            }
        }

        return response()->json($items);
    }

    // public function search(Request $request)
    // {
    //     $q = trim($request->get('q', ''));

    //     $items = Medicines::query()
    //         ->select([
    //             'id',
    //             'code',
    //             'barcode',
    //             'name',
    //             'raw_price',
    //             'het_price',
    //             'net_price',
    //             'location',
    //             'etalase',
    //             'stock',
    //             'unit',
    //             'packaging',
    //             'content',
    //             'dosage',
    //             DB::raw('(SELECT COALESCE(SUM(stock), 0) FROM batches WHERE medicine_id = medicines.id) as storage_stock'),
    //             DB::raw('(SELECT COALESCE(SUM(mt.stock), 0) FROM medicine_transfer_items mt JOIN batches b ON b.id = mt.batches_id WHERE b.medicine_id = medicines.id AND mt.status = 1) as counter_stock'),
    //         ])
    //         ->with(['etalases', 'locations'])
    //         ->when(
    //             $q !== '',
    //             fn($query) =>
    //             $query->where('code',      'like', $q . '%')
    //                 ->orWhere('barcode', 'like', $q . '%')
    //                 ->orWhere('name',    'like', '%' . $q . '%')
    //         )
    //         ->orderByRaw("CASE WHEN code LIKE ? THEN 0 ELSE 1 END, code ASC", [$q . '%'])
    //         ->limit(40)
    //         ->get();

    //     return response()->json($items);
    // }
    public function searchDebtors(Request $request)
    {
        $q = trim($request->get('q', ''));

        $items = Debtors::with('parameters')
            ->when($q !== '', function ($builder) use ($q) {
                $builder->where(function ($x) use ($q) {
                    $x
                        ->where('code', 'like', '%' . $q . '%')
                        ->orWhere('name', 'like', '%' . $q . '%')
                        ->orWhere('phone', 'like', '%' . $q . '%');
                });
            })
            ->select(['id', 'code', 'name', 'address', 'city', 'phone', 'contact', 'email', 'status'])
            ->orderByRaw('CASE WHEN code LIKE ? THEN 0 ELSE 1 END, code ASC', [$q . '%'])
            ->limit(10)
            ->get();

        return response()->json($items);
    }

    // Transaction Type
    // 1 = Resep Tunai
    // 2 = UPDS
    // 3 = HV/OTC
    // 4 = Resep Kredit
    public function generateTransactionCode($code, ?int $pharmacyId = null)
    {
        return MedicineTransactionCodeGenerator::generate((string) $code, $pharmacyId);
    }

    public function regenerateTransactionCode($newTypeCode, $oldCode)
    {
        return $this->generateTransactionCode($newTypeCode);
    }

    public function searchPatients(Request $request)
    {
        $q = trim($request->get('q', ''));
        $hasStatus = Schema::hasColumn('patients', 'status');

        $columns = ['id', 'code', 'name', 'address', 'city', 'phone', 'birth'];
        if ($hasStatus) {
            $columns[] = 'status';
        }

        $query = Patients::select($columns);

        if ($hasStatus) {
            $query->where('status', 1);
        }

        $items = $query
            ->where(function ($query) use ($q) {
                $query
                    ->where('code', 'like', "%{$q}%")
                    ->orWhere('name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', '%' . $q . '%');
            })
            ->orderByRaw('CASE WHEN code LIKE ? THEN 0 ELSE 1 END, code ASC', [$q . '%'])
            ->limit(15)
            ->get();

        return response()->json($items);
    }

    public function searchDoctors(Request $request)
    {
        $q = trim($request->get('q', ''));

        $items = Doctors::select(['id', 'code', 'name', 'address', 'city', 'phone', 'status'])
            ->where('status', 1)
            ->where(function ($query) use ($q) {
                $query
                    ->where('code', 'like', "%{$q}%")
                    ->orWhere('name', 'like', "%{$q}%");
            })
            ->orderByRaw('CASE WHEN code LIKE ? THEN 0 ELSE 1 END, code ASC', [$q . '%'])
            ->limit(10)
            ->get();

        return response()->json($items);
    }

    public function createTransaction(Request $request)
    {
        if ($request->get('type') == 'resep') {
            $typenew = 'RESEP TUNAI';
        } else if ($request->get('type') == 'kredit') {
            $typenew = 'KREDIT';
        } else if ($request->get('type') == 'upds') {
            $typenew = 'UPDS';
        } else if ($request->get('type') == 'hv') {
            $typenew = 'HV/OTC';
        } else if ($request->get('type') == 'jasa') {
            $typenew = 'JASA';
        }

        try {
            DB::beginTransaction();

            $pharmacyId = (int) (getActivePharmacyId() ?: Auth::user()->pharmacy_id);
            $transaction = MedicineTransactions::create([
                'pharmacy_id' => $pharmacyId,
                'user_id' => Auth()->user()->id,
                'debtor_id' => NULL,
                'transaction_type' => $typenew,
                'transaction_code' => NULL,
                'subtotal' => NULL,
                'discount' => NULL,
                'status' => 0,
            ]);

            DB::commit();
            return redirect()->route('transaction', [
                'type' => $request->get('type'),
                'id' => $transaction->id
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('message', 'Gagal Menyimpan! ' . $e->getMessage());
        }
    }

    public function deleteTransaction(Request $request)
    {
        $pharmacyId = (int) (getActivePharmacyId() ?: Auth::user()->pharmacy_id);
        $trxId = (int) $request->get('trxid');

        DB::transaction(function () use ($trxId, $pharmacyId) {
            $item = MedicineTransactions::where('id', $trxId)
                ->where('pharmacy_id', $pharmacyId)
                ->where('status', 0)
                ->lockForUpdate()
                ->first();

            if ($item) {
                MedicineCart::where('transaction_id', $item->id)
                    ->where('status', 0)
                    ->delete();
                $item->delete();
            }
        }, 3);

        Cache::forget("kasir_tx_lease:{$pharmacyId}:{$trxId}");

        return redirect()->route('home');
    }

    // Flow 4 Add to Cart

    public function addToCart(Request $request)
    {
        $pharmacyId = (int) (getActivePharmacyId() ?: Auth::user()->pharmacy_id);
        $clientTabId = trim((string) $request->input('client_tab_id', ''));
        $clientCartCount = $request->has('client_cart_count') ? (int) $request->input('client_cart_count') : null;
        $movedToNewTransaction = false;

        $transaction = DB::transaction(function () use ($request, $pharmacyId, $clientTabId, $clientCartCount, &$movedToNewTransaction) {
            // Serialize cart writes on the parent transaction. This prevents two
            // tabs/devices from both selecting the same "next recipe" state.
            $requestedTxId = (int) $request->get('transaction_id');
            $parentTransaction = MedicineTransactions::where('id', $requestedTxId)
                ->where('pharmacy_id', $pharmacyId)
                ->lockForUpdate()
                ->first();

            $fallbackType = $parentTransaction?->transaction_type
                ?: (in_array($request->get('medicine_type'), ['RESEP TUNAI', 'KREDIT', 'UPDS', 'HV/OTC'], true)
                    ? $request->get('medicine_type')
                    : 'RESEP TUNAI');

            $shouldForkNewTransaction = false;
            if (!$parentTransaction || (int) $parentTransaction->status !== 0) {
                // Transaksi sudah selesai/dihapus di tab/PC lain -> buatkan transaksi baru otomatis
                $shouldForkNewTransaction = true;
            } elseif ($clientCartCount === 0) {
                // Layar kasir di tab/PC ini sebelumnya kosong (0 item).
                // Cek apakah transaksi ini ternyata sudah dipakai / diisi item oleh tab/PC lain:
                $dbCartCount = MedicineCart::where('transaction_id', $parentTransaction->id)
                    ->where('status', 0)
                    ->count();
                $leaseKey = "kasir_tx_lease:{$pharmacyId}:{$parentTransaction->id}";
                $lease = Cache::get($leaseKey);
                $nowTs = now()->timestamp;
                $isHeldByOtherTab = is_array($lease) &&
                    !empty($lease['client_tab_id']) &&
                    $clientTabId !== '' &&
                    $lease['client_tab_id'] !== $clientTabId &&
                    ($nowTs - (int) ($lease['updated_at'] ?? 0)) < 300;

                if ($dbCartCount > 0 || $isHeldByOtherTab) {
                    $shouldForkNewTransaction = true;
                }
            }

            if ($shouldForkNewTransaction) {
                $parentTransaction = MedicineTransactions::create([
                    'pharmacy_id' => $pharmacyId,
                    'user_id' => auth()->id(),
                    'debtor_id' => $request->filled('debtor_id') ? $request->get('debtor_id') : ($parentTransaction?->debtor_id ?? null),
                    'transaction_type' => $fallbackType,
                    'service_invoice_type' => strtoupper((string) $fallbackType) === 'JASA'
                        ? $this->normalizeServiceInvoiceType($parentTransaction?->service_invoice_type)
                        : null,
                    'transaction_code' => null,
                    'subtotal' => null,
                    'discount' => null,
                    'status' => 0,
                ]);
                $movedToNewTransaction = true;
            }

            $cartType = $request->get('cart_type');
            $medicineType = $request->get('medicine_type');
            $embalase = (float) ($request->get('embalase') ?: 0);
            if ($parentTransaction->transaction_type === 'KREDIT') {
                if (!in_array($cartType, ['UK', 'UP', 'HV'], true)) {
                    abort(422, 'Jenis item resep kredit tidak valid.');
                }
                // Keep the parent invoice as credit, but persist the selected
                // invoice type on each item for database/detail reporting.
                $medicineType = [
                    'UK' => 'KREDIT',
                    'UP' => 'UPDS',
                    'HV' => 'HV/OTC',
                ][$cartType];
                if ($cartType !== 'UK') {
                    $embalase = 0;
                }
            }

            $effectiveTransactionType = strtoupper((string) $parentTransaction->transaction_type) === 'JASA'
                ? $this->normalizeServiceInvoiceType($parentTransaction->service_invoice_type)
                : strtoupper((string) $parentTransaction->transaction_type);

            if (strtoupper((string) $parentTransaction->transaction_type) === 'JASA' && empty(trim((string) $cartType))) {
                $cartType = LiphTransactionScope::resolveEffectiveCartAbbr($parentTransaction);
            }

            $isRecipe = (int) $request->get('racikstatus') === 1;
            if ($isRecipe && !in_array($effectiveTransactionType, ['RESEP TUNAI', 'KREDIT'], true)) {
                abort(422, 'Racikan hanya dapat ditambahkan pada resep tunai atau kredit.');
            }

            $recipeNumber = null;
            $recipeStatus = null;
            if ($isRecipe) {
                $startNewRecipe = $request->boolean('start_new_recipe');
                $latestRecipeItem = MedicineCart::where('transaction_id', $parentTransaction->id)
                    ->where('status', 0)
                    ->whereNotNull('recipe_number')
                    ->latest('id')
                    ->first();

                if ($latestRecipeItem && (int) $latestRecipeItem->recipe_status === 0) {
                    $recipeNumber = (int) $latestRecipeItem->recipe_number;
                } elseif (!$latestRecipeItem && $startNewRecipe) {
                    $recipeNumber = 1;
                } elseif ($latestRecipeItem && (int) $latestRecipeItem->recipe_status === 1 && $startNewRecipe) {
                    $highestRecipeNumber = MedicineCart::where('transaction_id', $parentTransaction->id)
                        ->where('status', 0)
                        ->whereNotNull('recipe_number')
                        ->pluck('recipe_number')
                        ->map(fn($number) => (int) $number)
                        ->max();
                    $recipeNumber = ((int) $highestRecipeNumber) + 1;
                } else {
                    abort(409, 'Racikan sebelumnya sudah selesai. Matikan lalu aktifkan kembali mode racikan untuk memulai racikan baru.');
                }
                $recipeStatus = 0;
            }

            // Service Filter: only non-recipe UM/UK items may receive service fee.
            $service = $isRecipe
                ? 0
                : (in_array($cartType, ['UM', 'UK'], true) ? $request->get('service', 0) : 0);

            if ($request->has('debtor_id') && $request->filled('debtor_id') && $parentTransaction->transaction_type === 'KREDIT') {
                $parentTransaction->update(['debtor_id' => $request->get('debtor_id')]);
            }

            $itemSubtotal = round((float) $request->get('final_price', 0), 2);
            $itemDiscount = round((float) $request->get('discount', 0), 2);
            $itemEmbalase = round((float) $embalase, 2);
            $itemFinalPrice = max(0, $itemSubtotal - $itemDiscount) + $itemEmbalase;

            return MedicineCart::create([
                'user_id' => auth()->id(),
                'medicine_id' => $request->get('medicine_id'),
                'transaction_id' => $parentTransaction->id,
                'quantity' => $request->get('quantity'),
                'discount' => $itemDiscount,
                'embalase' => $itemEmbalase,
                'cart_type' => $cartType,
                'package' => $request->get('package'),
                'dosage_r' => $request->get('dosage_r'),
                'item_price' => $request->get('price2'),
                'raw_total' => $request->get('raw_total'),
                'total_price' => $itemSubtotal,
                'final_price' => $itemFinalPrice,
                'status' => 0,
                'recipe_status' => $recipeStatus,
                'recipe_number' => $recipeNumber,
                'medicine_type' => $medicineType,
                'service_fee' => $service,
            ]);
        }, 3);

        $transaction->load('medicine', 'transactions');
        $activeTxId = (int) $transaction->transaction_id;

        if ($clientTabId !== '') {
            $leaseKey = "kasir_tx_lease:{$pharmacyId}:{$activeTxId}";
            $existingLease = Cache::get($leaseKey);
            $nowTs = now()->timestamp;
            $heldByOther = is_array($existingLease) &&
                !empty($existingLease['client_tab_id']) &&
                $existingLease['client_tab_id'] !== $clientTabId &&
                ($nowTs - (int) ($existingLease['updated_at'] ?? 0)) < 300;

            if (!$heldByOther || $movedToNewTransaction) {
                Cache::put($leaseKey, [
                    'client_tab_id' => $clientTabId,
                    'user_id' => Auth::id(),
                    'user_name' => Auth::user()->name ?? 'Kasir',
                    'updated_at' => $nowTs,
                ], 600);
            }
        }

        $syncPayload = $this->buildCartSyncPayload($activeTxId);
        $routeType = $this->dbTypeToRouteType((string) ($transaction->transactions?->transaction_type ?? 'RESEP TUNAI'));

        return response()->json(array_merge([
            'id' => $transaction->id,
            'name' => $transaction->medicine->name,
            'unit' => $transaction->medicine->unit,
            'packaging' => $transaction->medicine->packaging,
            'price' => $transaction->medicine->net_price,
            'quantity' => $transaction->quantity,
            'discount' => $transaction->discount,
            'total_price' => $transaction->total_price,
            'embalase' => $transaction->embalase,
            'service_fee' => $transaction->service_fee,
            'final_price' => $transaction->final_price,
            'cart_type' => $transaction->cart_type,
            'remove_url' => route('sales.removeItem', $transaction->id),
            'moved_to_transaction_id' => $movedToNewTransaction ? $activeTxId : null,
            'moved_to_url' => $movedToNewTransaction ? route('transaction', ['type' => $routeType, 'id' => $activeTxId]) : null,
        ], $syncPayload));
    }

    public function getCartItem($id)
    {
        $cart = MedicineCart::with('medicine')->findOrFail($id);
        return response()->json($cart);
    }

    public function deleteCartItem($id)
    {
        $pharmacyId = (int) (getActivePharmacyId() ?: Auth::user()->pharmacy_id);

        [$cart, $transactionId] = DB::transaction(function () use ($id, $pharmacyId) {
            $cart = MedicineCart::where('id', $id)->lockForUpdate()->firstOrFail();
            $transactionId = (int) $cart->transaction_id;

            MedicineTransactions::where('id', $transactionId)
                ->where('pharmacy_id', $pharmacyId)
                ->where('status', 0)
                ->lockForUpdate()
                ->firstOrFail();

            $cart->delete();

            return [$cart, $transactionId];
        }, 3);

        $syncPayload = $this->buildCartSyncPayload($transactionId);
        return response()->json(array_merge([
            'success' => true,
            'item' => $cart,
        ], $syncPayload));
    }

    private function generatePatientCode()
    {
        $last = Patients::where('code', 'like', 'PT%')->orderByDesc('id')->first();

        if (!$last || !$last->code) {
            return 'PT0001';
        }

        $number = (int) substr($last->code, 2);
        return 'PT' . str_pad($number + 1, 4, '0', STR_PAD_LEFT);
    }

    public function addPatient(Request $request)
    {
        $name = trim(preg_replace('/\s+/', ' ', (string) $request->name));
        $phone = trim((string) $request->phone);

        if ($name === '') {
            return response()->json([
                'success' => false,
                'message' => 'Nama pasien wajib diisi.',
            ], 422);
        }

        $hasStatus = Schema::hasColumn('patients', 'status');
        $candidateCols = ['id', 'code', 'name', 'address', 'city', 'phone', 'birth'];
        if ($hasStatus) {
            $candidateCols[] = 'status';
        }

        $candidatesQuery = Patients::select($candidateCols);
        if ($hasStatus) {
            $candidatesQuery->orderByRaw('CASE WHEN COALESCE(status, 0) = 1 THEN 0 ELSE 1 END ASC');
        }
        $candidates = $candidatesQuery->orderBy('id', 'asc')->get();

        $matches = \App\Support\PatientMatcher::findMatches($name, $phone, $candidates);

        // Jika nama sama persis atau no telepon sama persis -> pakai data lama (aktif/non-aktif) dan jangan buat baru
        if ($matches['exact']) {
            $existing = $this->reuseAndActivatePatient($matches['exact'], [
                'phone'   => $phone,
                'address' => $request->get('address'),
                'city'    => $request->get('city'),
                'birth'   => $request->get('birth'),
            ], $hasStatus);

            return response()->json([
                'success'        => true,
                'existing'       => true,
                'is_exact'       => true,
                'is_phone_match' => $matches['is_phone_match'],
                'match_reason'   => $matches['match_reason'],
                'message'        => 'Pasien "' . $existing->name . '" sudah terdaftar sebelumnya (' . $matches['match_reason'] . '), otomatis menggunakan data lama.',
                'patient'        => $existing,
            ]);
        }

        // Jika nama mirip (kemungkinan typo) -> minta konfirmasi jika belum force
        if (!empty($matches['similar']) && !$request->boolean('force')) {
            return response()->json([
                'success' => false,
                'needs_confirmation' => true,
                'is_exact' => false,
                'is_phone_match' => false,
                'match_reason' => 'similar',
                'message' => 'Pasien dengan nama serupa ditemukan di sistem.',
                'suggestions' => $matches['similar'],
            ]);
        }

        $code = $this->generatePatientCode();

        $patientPayload = [
            'code' => $code,
            'name' => $name,
            'address' => $request->get('address') ?: '-',
            'phone' => $phone ?: '-',
            'city' => $request->get('city') ?: '-',
            'birth' => $request->get('birth') ?: '-',
        ];
        if ($hasStatus) {
            $patientPayload['status'] = 1;
        }

        $patient = Patients::create($patientPayload);

        return response()->json([
            'success' => true,
            'patient' => $patient,
        ]);
    }

    /**
     * Aktifkan pasien lama saat dipilih ulang dari modal konfirmasi duplikat kasir.
     */
    public function activateExistingPatient(Request $request)
    {
        $validated = $request->validate([
            'patient_id' => 'required|integer|exists:patients,id',
        ]);

        $patient = Patients::findOrFail((int) $validated['patient_id']);
        $hasStatus = Schema::hasColumn('patients', 'status');
        if ($hasStatus && (int) ($patient->status ?? 0) !== 1) {
            $patient->update(['status' => 1]);
            $patient = $patient->fresh();
        }

        return response()->json([
            'success' => true,
            'patient' => $patient,
        ]);
    }

    private function reuseAndActivatePatient(Patients $patient, array $incomingFields, bool $hasStatus): Patients
    {
        $updates = [];

        if ($hasStatus && (int) ($patient->status ?? 0) !== 1) {
            $updates['status'] = 1;
        }

        $isBlank = fn ($v) => in_array(trim((string) $v), ['', '-', '0'], true);

        if ($isBlank($patient->code ?? null)) {
            $updates['code'] = $this->generatePatientCode();
        }

        foreach (['address', 'city', 'birth'] as $field) {
            $incoming = trim((string) ($incomingFields[$field] ?? ''));
            if ($isBlank($patient->$field ?? null) && !$isBlank($incoming)) {
                $updates[$field] = $incoming;
            }
        }

        $incomingPhone = trim((string) ($incomingFields['phone'] ?? ''));
        $existingHasValidPhone = \App\Support\PatientMatcher::isValidPhone($patient->phone ?? '');
        if ((!$existingHasValidPhone || $isBlank($patient->phone ?? null)) && \App\Support\PatientMatcher::isValidPhone($incomingPhone)) {
            $updates['phone'] = $incomingPhone;
        }

        if (!empty($updates)) {
            $patient->update($updates);
            $patient = $patient->fresh();
        }

        return $patient;
    }

    private function generateDoctorCode()
    {
        $last = Doctors::orderBy('id', 'desc')->first();

        if (!$last || !$last->code) {
            return 'DR0001';
        }

        $number = (int) substr($last->code, 2);
        return 'DR' . str_pad($number + 1, 4, '0', STR_PAD_LEFT);
    }

    public function addDoctor(Request $request)
    {
        $name = trim(preg_replace('/\s+/', ' ', (string) $request->name));
        $specialist = trim((string) $request->specialist);

        if ($name === '') {
            return response()->json([
                'success' => false,
                'message' => 'Nama dokter tidak boleh kosong.',
            ], 422);
        }

        if ($specialist === '') {
            return response()->json([
                'success' => false,
                'message' => 'Spesialis dokter tidak boleh kosong. Silakan isi spesialis (contoh: Umum, Sp.A, Sp.PD).',
            ], 422);
        }

        $matches = \App\Support\DoctorNameMatcher::findMatches(
            $name,
            Doctors::select(['id', 'code', 'name', 'specialist', 'address', 'city', 'phone', 'status'])
                ->where('status', 1)
                ->get()
        );

        // Nama sama persis → minta konfirmasi kasir kecuali jika dipaksa (force)
        if ($matches['exact'] && !$request->boolean('force')) {
            return response()->json([
                'success' => false,
                'needs_confirmation' => true,
                'is_exact' => true,
                'message' => 'Data dokter "' . $matches['exact']->name . '" (' . $matches['exact']->code . ') sudah ada di dalam database.',
                'existing_doctor' => $matches['exact'],
                'suggestions' => [$matches['exact']],
            ]);
        }

        // Nama mirip (kemungkinan typo) → minta konfirmasi kasir, kecuali dipaksa
        if (!empty($matches['similar']) && !$request->boolean('force')) {
            return response()->json([
                'success' => false,
                'needs_confirmation' => true,
                'is_exact' => false,
                'suggestions' => $matches['similar'],
            ]);
        }

        $code = $this->generateDoctorCode();

        $doctor = Doctors::create([
            'pharmacy_id' => '1',
            'code' => $code,
            'name' => $name,
            'specialist' => $specialist ?: '-',
            'address' => trim((string) $request->address) ?: '-',
            'city' => trim((string) $request->city) ?: '-',
            'phone' => trim((string) $request->phone) ?: '-',
            'status' => 1,
        ]);

        return response()->json([
            'success' => true,
            'doctor' => $doctor
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    // public function addToCart(Request $request)
    // {
    //     $items = Item::all();
    //     $carts = ItemCart::where('user_id', Auth()->id())->get();
    //     $item = Item::where('id', $request->get('item_id'))->first();
    //     $addtocart = ItemCart::create([
    //         'user_id' => Auth()->id(),
    //         'items_id' => $item->id,
    //         'quantity'   => 1,
    //     ]);
    //     return redirect()->route('sales.index')
    //         ->with('success', 'Produk berhasil dimasukkan kedalam keranjang');
    // }
    public function moreItem(Request $request)
    {
        $item = ItemCart::findOrFail($request->get('id'));
        $item->update([
            'quantity' => $item->quantity + 1,
        ]);
        return redirect()->route('sales.index');
    }

    public function lessItem(Request $request)
    {
        $item = ItemCart::findOrFail($request->get('id2'));
        if ($item->quantity - 1 == 0) {
            $item->delete();
        } else {
            $item->update([
                'quantity' => $item->quantity - 1,
            ]);
        }

        return redirect()->route('sales.index');
    }

    public function removeItem(Request $request)
    {
        $item = MedicineCart::findOrFail($request->id);
        $item->delete();
        return response()->json([
            'id' => $item->id,
            'name' => $item->medicine->name,
            'total_price' => $item->total_price,
            'remove_url' => route('sales.removeItem', $item->id),
        ]);
    }

    public function ticketPayment($url)
    {
        return redirect()->away($url);
    }

    public function invoice()
    {
        // $transaction = MedicineTransactions::where('id', $request->get('transaction_id'))->first();
        // $cart = MedicineCart::with('medicine')->where('transaction_id', $request->get('transaction_id'))->get();
        // try {
        //     DB::beginTransaction();
        //     // $change_transaction_status =
        //     return redirect()->away($request->transaction_type);
        // } catch (\Exception $e) {
        //     DB::rollBack();
        //     return redirect()->back()->with('message', "Gagal Menyimpan! " . $e->getMessage());
        // }
    }

    // Flow 5 : Checkout
    public function checkout(Request $request)
    {
        $validated = $request->validate([
            'user_id' => Auth()->user()->id,
            'transaction_id' => 'required|integer|',
            'paid' => 'required|numeric|min:0',
            'discounsubtotalvalue' => 'nullable|numeric|min:0',
            'totaltransaction' => 'required|numeric|min:0',
            'changes' => 'required|numeric|min:0',
            'patient_id' => 'nullable|integer|exists:patients,id',
            'doctor_id' => 'nullable|integer|exists:doctors,id',
            'debtor_id' => 'nullable|integer|exists:debtors,id',
            'paymentType' => 'nullable|string',
            'bank_name' => 'nullable|string',
            'user_id' => 'nullable|integer|exists:users,id',
            'shift_logs_id' => 'nullable|integer|exists:shift_logs,id',
            'is_split_bill' => 'nullable',
            'split_cash_amount' => 'nullable|numeric|min:0',
            'has_doctor_shipping_fee' => 'nullable',
            'doctor_shipping_fee' => 'nullable|numeric|min:0',
            'doctor_shipping_payment_method' => 'nullable|string',
            'doctor_shipping_bank_name' => 'nullable|string',
        ]);

        if (filter_var($request->input('is_split_bill', false), FILTER_VALIDATE_BOOLEAN)) {
            MedicineTransactions::ensureSplitBillColumnsExist();
        }

        DB::beginTransaction();
        try {
            $transaction = MedicineTransactions::where('id', $validated['transaction_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $type = $transaction->transaction_type;
            $typeMap = [
                'RESEP TUNAI' => ['db' => 'RESEP TUNAI', 'param_key' => 'receipt', 'code' => '1'],
                'KREDIT' => ['db' => 'KREDIT', 'param_key' => null, 'code' => '4'],
                'UPDS' => ['db' => 'UPDS', 'param_key' => 'pdu', 'code' => '2'],
                'HV/OTC' => ['db' => 'HV/OTC', 'param_key' => 'otc', 'code' => '3'],
                'JASA' => ['db' => 'JASA', 'param_key' => 'pdu', 'code' => '5'],
            ];

            $meta = $typeMap[$type];

            // ── Idempotency ──────────────────────────────────────────
            if ((int) $transaction->status === 1) {
                DB::rollBack();

                $transaction->load('transactions.medicine', 'patients', 'doctors');

                return response()->json([
                    'success' => true,
                    'transaction_id' => $transaction->id,
                    'transaction_type' => $transaction->transaction_type,
                    'is_recipe' => $this->shouldPromptFullReceipt($transaction),
                    'print_url' => route('sales.print', $transaction->id),
                    'print_resep_url' => route('salesrecipe.print', $transaction->id),
                    'commands' => $this->buildEscPos($transaction),
                ]);
            }

            // ── Cart Integrity & Desync Guard ────────────────────────
            $cartSync = $this->buildCartSyncPayload((int) $transaction->id);

            // Tipe JASA: jasa wajib dipilih, tetapi obat boleh kosong.
            // Untuk tipe lain blok ini tidak berjalan (perilaku lama tidak berubah).
            $checkoutService = null;
            if (strtoupper((string) $transaction->transaction_type) === 'JASA') {
                $checkoutService = TransactionService::where('medicine_transaction_id', $transaction->id)->first();

                if (!$checkoutService) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Silakan pilih jasa terlebih dahulu sebelum pembayaran.',
                        'cart_sync' => $cartSync,
                    ], 422);
                }
            }

            if ($cartSync['cart_count'] === 0 && !$checkoutService) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Keranjang transaksi kosong. Tidak dapat melakukan checkout.',
                    'cart_sync' => $cartSync,
                ], 422);
            }

            if ($checkoutService) {
                $medicineSubtotal = round((float) ($cartSync['medicine_subtotal'] ?? 0), 2);
                $submittedTxDiscount = round((float) ($validated['discounsubtotalvalue'] ?? 0), 2);
                if ($submittedTxDiscount > $medicineSubtotal + 0.01) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Diskon transaksi tidak boleh melebihi subtotal obat karena jasa tidak dapat didiskon.',
                    ], 422);
                }
            }

            $dbSubtotal = round((float) $cartSync['total_transaction'], 2);
            $clientSubtotal = round((float) $validated['totaltransaction'], 2);
            if (abs($dbSubtotal - $clientSubtotal) > 1) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'desync_detected' => true,
                    'message' => 'Total transaksi tidak sinkron dengan item di database (Rp ' . number_format($dbSubtotal, 0, ',', '.') . '). Tabel keranjang telah disinkronkan ulang, silakan periksa kembali sebelum pembayaran.',
                    'cart_sync' => $cartSync,
                ], 409);
            }

            $isCreditTransaction = strtoupper((string) ($transaction->transaction_type ?? '')) === 'KREDIT';
            $paymentMethod = $isCreditTransaction ? 'KREDIT' : strtoupper(trim($validated['paymentType'] ?? 'CASH'));
            $isUnpaid = in_array($paymentMethod, ['BELUM BAYAR', 'KREDIT'], true);
            $nonCashPaymentMethods = ['QRIS', 'DEBIT', 'TRANSFER', 'EDC'];
            $bankAccount = null;
            $txPharmacyId = (int) ($transaction->pharmacy_id ?: getActivePharmacyId() ?: Auth::user()->pharmacy_id);

            if (in_array($paymentMethod, $nonCashPaymentMethods, true)) {
                $bankName = trim((string) ($validated['bank_name'] ?? ''));
                if ($bankName === '') {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "Silakan pilih rekening bank terlebih dahulu untuk pembayaran {$paymentMethod}.",
                    ], 422);
                }

                $bankAccount = FinanceAccount::resolveBranchBankAccount($txPharmacyId, $bankName, true, true);
                if (!$bankAccount) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "Rekening {$bankName} belum tersedia di cabang ini. Hubungi admin untuk mengatur rekening Kas & Bank.",
                    ], 422);
                }
            }

            $netTransactionAmount = round(
                max(0, (float) $validated['totaltransaction'] - (float) ($validated['discounsubtotalvalue'] ?? 0)),
                2
            );

            $isSplitBill = filter_var($request->input('is_split_bill', false), FILTER_VALIDATE_BOOLEAN);
            $splitCashAmount = 0.0;
            $splitBankAmount = 0.0;

            if ($isSplitBill) {
                if ($isCreditTransaction || $isUnpaid) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Split Bill tidak dapat digunakan untuk transaksi Kredit atau Belum Bayar.',
                    ], 422);
                }

                if (!in_array($paymentMethod, $nonCashPaymentMethods, true) || !$bankAccount) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Untuk Split Bill, silakan pilih metode pembayaran non-tunai (QRIS, Debit, atau Transfer) dan rekening bank terlebih dahulu.',
                    ], 422);
                }

                $splitCashAmount = round((float) ($validated['split_cash_amount'] ?? 0), 2);
                if ($splitCashAmount <= 0) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Nominal tunai Split Bill wajib diisi dan tidak boleh Rp 0.',
                    ], 422);
                }

                if ($netTransactionAmount <= 0 || $splitCashAmount >= $netTransactionAmount) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Nominal tunai Split Bill harus lebih kecil dari total transaksi (Rp ' . number_format($netTransactionAmount, 0, ',', '.') . ') agar terdapat sisa pembayaran bank.',
                    ], 422);
                }

                $splitBankAmount = round($netTransactionAmount - $splitCashAmount, 2);
            }

            $hasDoctorShippingFee = filter_var($request->input('has_doctor_shipping_fee', false), FILTER_VALIDATE_BOOLEAN);
            $doctorShippingFee = $hasDoctorShippingFee ? round((float) ($request->input('doctor_shipping_fee', 0)), 2) : 0;
            $doctorShippingPaymentMethod = ($hasDoctorShippingFee && $doctorShippingFee > 0)
                ? strtoupper(trim((string) $request->input('doctor_shipping_payment_method', 'CASH')))
                : null;
            $doctorShippingBankName = ($hasDoctorShippingFee && $doctorShippingFee > 0 && in_array($doctorShippingPaymentMethod, $nonCashPaymentMethods, true))
                ? trim((string) $request->input('doctor_shipping_bank_name', ''))
                : null;

            // Ongkir tidak boleh dibayar tunai (CASH) dan wajib punya bank tujuan.
            // Catatan: hanya berlaku bila ongkir diaktifkan; transaksi lain tidak berubah.
            if ($hasDoctorShippingFee && $doctorShippingFee > 0) {
                if (!in_array($doctorShippingPaymentMethod, ['QRIS', 'DEBIT', 'TRANSFER'], true)) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Ongkir tidak dapat dibayar tunai (CASH). Silakan pilih QRIS, Debit, atau Transfer.',
                    ], 422);
                }

                if ($doctorShippingBankName === '') {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Silakan pilih bank tujuan ongkir terlebih dahulu.',
                    ], 422);
                }
            }

            // created_at is intentionally not mass assignable on the model.
            // Set it explicitly at checkout so reports that fall back to the
            // transaction timestamp use the sale time, not when the cart began.
            $checkoutAt = Carbon::now();
            $operationalPaymentDate = FinanceShift::operationalDate($checkoutAt) ?? $checkoutAt->toDateString();

            $transactionUpdateData = [
                'status' => 1,
                'paid' => $validated['paid'],
                'transaction_code' => $this->generateTransactionCode($meta['code'], $txPharmacyId),
                'discount' => $validated['discounsubtotalvalue'],
                'subtotal' => $validated['totaltransaction'],
                'changes' => $validated['changes'],
                'patient_id' => $validated['patient_id'] ?? null,
                'doctor_id' => $validated['doctor_id'] ?? null,
                'debtor_id' => $validated['debtor_id'] ?? null,
                'payment_method' => $paymentMethod,
                'transfer_bank_name' => $isUnpaid ? null : ($validated['bank_name'] ?? null),
                'has_doctor_shipping_fee' => $hasDoctorShippingFee,
                'doctor_shipping_fee' => $doctorShippingFee,
                'doctor_shipping_payment_method' => $doctorShippingPaymentMethod,
                'doctor_shipping_bank_name' => $doctorShippingBankName,
                'user_id' => $validated['user_id'] ?? null,
                'shift_logs_id' => $validated['shift_logs_id'] ?? null,
            ];
            if (Schema::hasColumn('medicine_transactions', 'is_split_bill')) {
                $transactionUpdateData['is_split_bill'] = $isSplitBill;
                $transactionUpdateData['split_cash_amount'] = $splitCashAmount;
                $transactionUpdateData['split_bank_amount'] = $splitBankAmount;
            }

            $transaction->forceFill(['created_at' => $checkoutAt]);
            $transaction->update($transactionUpdateData);

            // Pencatatan otomatis ke Kas & Bank (normal vs split bill) sesuai tanggal operasional 07:30 LIPH.
            if (!$isCreditTransaction && $netTransactionAmount > 0) {
                if ($isSplitBill && $bankAccount) {
                    $bankShort = FinanceAccount::extractShortBankName($validated['bank_name'] ?? $bankAccount->name);
                    FinancePayment::create([
                        'pharmacy_id' => $txPharmacyId,
                        'medicine_transaction_id' => $transaction->id,
                        'account_id' => $bankAccount->id,
                        'payment_type' => 'PENJUALAN NON TUNAI',
                        'payment_date' => $operationalPaymentDate,
                        'amount' => $splitBankAmount,
                        'reference_number' => $transaction->transaction_code,
                        'notes' => "Penerimaan penjualan split bill ({$paymentMethod} melalui {$bankShort})",
                        'created_by' => Auth::id(),
                    ]);
                    $bankAccount->increment('balance', $splitBankAmount);

                    $cashAccount = FinanceAccount::resolveBranchCashAccount($txPharmacyId, true);
                    if ($cashAccount) {
                        FinancePayment::create([
                            'pharmacy_id' => $txPharmacyId,
                            'medicine_transaction_id' => $transaction->id,
                            'account_id' => $cashAccount->id,
                            'payment_type' => 'PENJUALAN TUNAI',
                            'payment_date' => $operationalPaymentDate,
                            'amount' => $splitCashAmount,
                            'reference_number' => $transaction->transaction_code,
                            'notes' => "Penerimaan penjualan split bill (Tunai, pendamping {$paymentMethod} {$bankShort})",
                            'created_by' => Auth::id(),
                        ]);
                        $cashAccount->increment('balance', $splitCashAmount);
                    }

                    Cache::forget('finance_stats_summary_branch_' . $txPharmacyId . '_' . $txPharmacyId);
                    Cache::forget('finance_stats_summary_branch_v3_' . $txPharmacyId . '_' . $txPharmacyId);
                } else {
                    // Penjualan tunai masuk otomatis ke akun Kas Apotek cabang transaksi (tanggal operasional 07:30 LIPH).
                    if ($paymentMethod === 'CASH') {
                        $cashAccount = FinanceAccount::resolveBranchCashAccount($txPharmacyId, true);

                        if ($cashAccount) {
                            FinancePayment::create([
                                'pharmacy_id' => $txPharmacyId,
                                'medicine_transaction_id' => $transaction->id,
                                'account_id' => $cashAccount->id,
                                'payment_type' => 'PENJUALAN TUNAI',
                                'payment_date' => $operationalPaymentDate,
                                'amount' => $netTransactionAmount,
                                'reference_number' => $transaction->transaction_code,
                                'notes' => 'Penerimaan penjualan tunai kasir',
                                'created_by' => Auth::id(),
                            ]);
                            $cashAccount->increment('balance', $netTransactionAmount);
                            Cache::forget('finance_stats_summary_branch_' . $txPharmacyId . '_' . $txPharmacyId);
                            Cache::forget('finance_stats_summary_branch_v3_' . $txPharmacyId . '_' . $txPharmacyId);
                        }
                    }

                    // Pembayaran non-tunai (QRIS, Debit, Transfer, dll.) masuk ke rekening bank sesuai nama bank & cabang transaksi.
                    if ($bankAccount) {
                        $bankShort = FinanceAccount::extractShortBankName($validated['bank_name'] ?? $bankAccount->name);
                        FinancePayment::create([
                            'pharmacy_id' => $txPharmacyId,
                            'medicine_transaction_id' => $transaction->id,
                            'account_id' => $bankAccount->id,
                            'payment_type' => 'PENJUALAN NON TUNAI',
                            'payment_date' => $operationalPaymentDate,
                            'amount' => $netTransactionAmount,
                            'reference_number' => $transaction->transaction_code,
                            'notes' => "Penerimaan penjualan {$paymentMethod} melalui {$bankShort}",
                            'created_by' => Auth::id(),
                        ]);
                        $bankAccount->increment('balance', $netTransactionAmount);
                        Cache::forget('finance_stats_summary_branch_' . $txPharmacyId . '_' . $txPharmacyId);
                        Cache::forget('finance_stats_summary_branch_v3_' . $txPharmacyId . '_' . $txPharmacyId);
                    }
                }
            }

            // Penerimaan talangan Jasa Dokter & Ongkir ke kas / rekening bank apotek cabang transaksi
            // serta pengeluaran talangan ongkir dari Kas Apotek (drawer) sebagai mutasi kategori ONGKIR (tidak masuk Biaya).
            if ($hasDoctorShippingFee && $doctorShippingFee > 0) {
                $shipBankShort = $doctorShippingBankName
                    ? FinanceAccount::extractShortBankName($doctorShippingBankName)
                    : null;

                if ($doctorShippingPaymentMethod === 'CASH') {
                    $shippingCashAccount = FinanceAccount::resolveBranchCashAccount($txPharmacyId, true);

                    if ($shippingCashAccount) {
                        FinancePayment::create([
                            'pharmacy_id' => $txPharmacyId,
                            'medicine_transaction_id' => $transaction->id,
                            'account_id' => $shippingCashAccount->id,
                            'payment_type' => 'PENJUALAN TUNAI',
                            'payment_date' => $operationalPaymentDate,
                            'amount' => $doctorShippingFee,
                            'reference_number' => $transaction->transaction_code,
                            'notes' => 'Penerimaan talangan ongkir (Tunai)',
                            'created_by' => Auth::id(),
                        ]);
                        $shippingCashAccount->increment('balance', $doctorShippingFee);
                    }
                } elseif (in_array($doctorShippingPaymentMethod, $nonCashPaymentMethods, true) && !empty($doctorShippingBankName)) {
                    $shippingBankAccount = FinanceAccount::resolveBranchBankAccount($txPharmacyId, $doctorShippingBankName, true, true);

                    if ($shippingBankAccount) {
                        $shipBankShort = FinanceAccount::extractShortBankName($doctorShippingBankName);
                        FinancePayment::create([
                            'pharmacy_id' => $txPharmacyId,
                            'medicine_transaction_id' => $transaction->id,
                            'account_id' => $shippingBankAccount->id,
                            'payment_type' => 'PENJUALAN NON TUNAI',
                            'payment_date' => $operationalPaymentDate,
                            'amount' => $doctorShippingFee,
                            'reference_number' => $transaction->transaction_code,
                            'notes' => "Penerimaan talangan ongkir ({$doctorShippingPaymentMethod} melalui {$shipBankShort})",
                            'created_by' => Auth::id(),
                        ]);
                        $shippingBankAccount->increment('balance', $doctorShippingFee);
                    }
                }

                $shippingDrawerAccount = FinanceAccount::resolveBranchCashAccount($txPharmacyId, true);
                if ($shippingDrawerAccount) {
                    $drawerShipLabel = $shipBankShort
                        ? "{$doctorShippingPaymentMethod} melalui {$shipBankShort}"
                        : ($doctorShippingPaymentMethod ?: 'Non-Tunai');
                    FinancePayment::create([
                        'pharmacy_id' => $txPharmacyId,
                        'medicine_transaction_id' => $transaction->id,
                        'account_id' => $shippingDrawerAccount->id,
                        'payment_type' => 'ONGKIR',
                        'payment_date' => $operationalPaymentDate,
                        'amount' => $doctorShippingFee,
                        'reference_number' => $transaction->transaction_code,
                        'notes' => "Pengeluaran talangan ongkir dari Kas Apotek ({$drawerShipLabel})",
                        'created_by' => Auth::id(),
                    ]);
                    $shippingDrawerAccount->decrement('balance', $doctorShippingFee);
                }

                Cache::forget('finance_stats_summary_branch_' . $txPharmacyId . '_' . $txPharmacyId);
                Cache::forget('finance_stats_summary_branch_v3_' . $txPharmacyId . '_' . $txPharmacyId);
            }

            // Pengeluaran pembayaran jasa ke dokter/pelaksana selalu keluar dari Kas Tunai (drawer),
            // baik saat pasien membayar tunai (CASH) maupun non-tunai (QRIS/Debit/Transfer/EDC),
            // dengan kategori mutasi khusus JASA (bukan BIAYA operasional).
            $serviceFeeAmount = $checkoutService ? round((float) ($checkoutService->price ?? 0), 2) : 0.0;
            if ($serviceFeeAmount > 0 && !$isCreditTransaction && !$isUnpaid) {
                $serviceDrawerAccount = FinanceAccount::resolveBranchCashAccount($txPharmacyId, true);
                if ($serviceDrawerAccount) {
                    $bankShortLabel = $bankAccount
                        ? FinanceAccount::extractShortBankName($validated['bank_name'] ?? $bankAccount->name)
                        : '';
                    if ($isSplitBill) {
                        $servicePayMethodLabel = trim("Split Bill {$paymentMethod} {$bankShortLabel} + Tunai");
                    } else {
                        $servicePayMethodLabel = $paymentMethod === 'CASH'
                            ? 'CASH'
                            : trim($paymentMethod . ($bankShortLabel !== '' ? ' melalui ' . $bankShortLabel : ''));
                    }

                    FinancePayment::create([
                        'pharmacy_id' => $txPharmacyId,
                        'medicine_transaction_id' => $transaction->id,
                        'account_id' => $serviceDrawerAccount->id,
                        'payment_type' => 'JASA',
                        'payment_date' => $operationalPaymentDate,
                        'amount' => $serviceFeeAmount,
                        'reference_number' => $transaction->transaction_code,
                        'notes' => "Pengeluaran pembayaran jasa ({$checkoutService->service_name}) dari Kas Apotek ({$servicePayMethodLabel})",
                        'created_by' => Auth::id(),
                    ]);
                    $serviceDrawerAccount->decrement('balance', $serviceFeeAmount);
                    Cache::forget('finance_stats_summary_branch_' . $txPharmacyId . '_' . $txPharmacyId);
                    Cache::forget('finance_stats_summary_branch_v3_' . $txPharmacyId . '_' . $txPharmacyId);
                }
            }

            MedicineCart::where('transaction_id', $validated['transaction_id'])
                ->update(['status' => 1]);

            $txWithItems = MedicineTransactions::with('transactions.medicine')
                ->findOrFail($validated['transaction_id']);

            $now = Carbon::now()->format('Y-m-d H:i:s');
            $pharmacyId = (int) ($transaction->pharmacy_id ?: getActivePharmacyId());

            // Urutkan berdasarkan medicine_id ASC agar penguncian baris (lockForUpdate)
            // antar 5-10 komputer di cabang yang sama selalu konsisten (mencegah AB-BA deadlock).
            $sortedCartItems = $txWithItems->transactions->sortBy([
                ['medicine_id', 'asc'],
                ['id', 'asc'],
            ]);

            $nextLogNumber = null;
            $logPrefix = null;

            foreach ($sortedCartItems as $cart) {
                $medicine_id = $cart->medicine->id;
                // Kunci baris medicines sebelum membaca/membuat batch agar transaksi paralel terserialisasi.
                $medicine = Medicines::whereKey($medicine_id)->lockForUpdate()->first() ?? $cart->medicine;
                $qty_bought = $cart->quantity;
                $batchDeductions = [];

                // Ambil transfer item aktif untuk obat ini (FEFO expired_date ASC, MINUS-AUTO paling akhir)
                $transfers = MedicineTransferItems::join('batches', 'medicine_transfer_items.batches_id', '=', 'batches.id')
                    ->where('batches.medicine_id', $medicine_id)
                    ->where('batches.pharmacy_id', $pharmacyId)
                    ->where('medicine_transfer_items.status', 1)
                    ->where(function ($q) {
                        $q
                            ->whereNull('medicine_transfer_items.source_type')
                            ->orWhere('medicine_transfer_items.source_type', '!=', 'retur_gudang');
                    })
                    ->orderByRaw("CASE WHEN batches.name = 'MINUS-AUTO' THEN 1 ELSE 0 END ASC")
                    ->orderByRaw('CASE WHEN batches.expired_date IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderBy('batches.expired_date', 'asc')
                    ->orderBy('medicine_transfer_items.id', 'asc')
                    ->lockForUpdate()
                    ->select('medicine_transfer_items.*')
                    ->get();

                $counterQtyBefore = (float) $transfers->sum('qty');

                // 1. Potong stok counter FIFO dari batch yang ada stok > 0
                foreach ($transfers as $transfer) {
                    if ($qty_bought <= 0)
                        break;
                    if ($transfer->qty <= 0)
                        continue;

                    if ($transfer->qty >= $qty_bought) {
                        $deductedQty = (float) $qty_bought;
                        $transfer->qty -= $qty_bought;
                        $transfer->save();
                        $batchDeductions[$transfer->batches_id] = ($batchDeductions[$transfer->batches_id] ?? 0) + $deductedQty;
                        $qty_bought = 0;
                    } else {
                        $deductedQty = (float) $transfer->qty;
                        $qty_bought -= $deductedQty;
                        $batchDeductions[$transfer->batches_id] = ($batchDeductions[$transfer->batches_id] ?? 0) + $deductedQty;
                        $transfer->qty = 0;
                        $transfer->save();
                    }
                }

                // 2. Jika stok fisik habis namun sistem mengizinkan minus:
                //    - Jangan potong batch fisik/OPN sampai negatif.
                //    - Selalu tampung seluruh kekurangan qty ke 1 baris virtual MINUS-AUTO per obat × cabang.
                if ($qty_bought > 0) {
                    if (!isWarehousePharmacy($pharmacyId)) {
                        $minusItem = app(StockLedgerService::class)->recordNegativeCounterSale(
                            (int) $medicine_id,
                            (int) $pharmacyId,
                            (float) $qty_bought,
                            (int) (auth()->id() ?? 1)
                        );
                        if ($minusItem) {
                            $deductedQty = (float) $qty_bought;
                            $batchDeductions[$minusItem->batches_id] = ($batchDeductions[$minusItem->batches_id] ?? 0) + $deductedQty;
                            $qty_bought = 0;
                        } else {
                            Log::warning("Stok counter tidak ditemukan untuk obat: {$medicine->name} (ID: {$medicine_id}). Penjualan tetap diproses dengan stok minus.");
                        }
                    } else {
                        Log::warning("Stok counter tidak ditemukan untuk obat: {$medicine->name} (ID: {$medicine_id}). Penjualan tetap diproses dengan stok minus.");
                    }
                }

                // Gunakan atomic SQL decrement agar 5-10 PC yang menjual obat sama secara bersamaan tidak saling menimpa stok
                Medicines::where('id', $medicine_id)->decrement('stock', $cart->quantity);

                $trackedQty = array_sum($batchDeductions);
                if ($trackedQty < (float) $cart->quantity) {
                    $batchDeductions['untracked'] = (float) $cart->quantity - $trackedQty;
                }

                $runningCounterQty = $counterQtyBefore;
                foreach ($batchDeductions as $batchId => $deductedQty) {
                    $portion = (float) $cart->quantity > 0 ? $deductedQty / (float) $cart->quantity : 0;
                    $counterQtyAfter = $runningCounterQty - $deductedQty;
                    ItemsLog::create([
                        'transaction_code' => $txWithItems->transaction_code,
                        'code' => $this->generateItemsLogCode($nextLogNumber, $logPrefix),
                        'type' => $cart->cart_type,
                        'medicine_id' => $cart->medicine_id,
                        'qty' => $deductedQty,
                        'qty_before' => $runningCounterQty,
                        'qty_after' => $counterQtyAfter,
                        'total' => round((float) $cart->final_price * $portion, 2),
                        'date' => $now,
                        'status' => 1,
                        'batches_id' => $batchId === 'untracked' ? null : $batchId,
                        'user_id' => auth()->user()->id,
                    ]);
                    $runningCounterQty = $counterQtyAfter;
                }
            }

            DB::commit();
            Cache::forget("kasir_tx_lease:{$pharmacyId}:{$transaction->id}");

            // Load relations needed for receipt
            $txWithItems->load('patients', 'doctors');

            return response()->json([
                'success' => true,
                'transaction_id' => $transaction->id,
                'transaction_type' => $transaction->transaction_type,
                'is_recipe' => $this->shouldPromptFullReceipt($transaction),
                'print_url' => route('sales.print', $transaction->id),
                'print_resep_url' => route('salesrecipe.print', $transaction->id),
                'commands' => $this->buildEscPos($txWithItems),
            ]);
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan.',
            ], 404);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Checkout failed', [
                'transaction_id' => $request->transaction_id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    private function buildEscPos(MedicineTransactions $tx): array
    {
        $width = 32;  // 58mm paper = 32 chars
        $cmds = [];

        $cmds[] = "\e@";

        $cmds[] = "\ea\x01";  // center
        $cmds[] = "\eE\x01";  // bold on
        $cmds[] = "\e!0";  // double size
        $cmds[] = "APOTEK SAHABAT\n";
        $cmds[] = "\e!\0";  // normal size
        $cmds[] = "\eE\0";  // bold off
        $cmds[] = "Jl. Palang Merah Ind No.16 A-B-C\n";
        $cmds[] = "Telp: 081257586688\n";
        $cmds[] = "SAMARINDA\n";

        $cmds[] = str_repeat('-', $width) . "\n";

        $cmds[] = "\ea\0";  // left
        $cmds[] = "Bukti Pembayaran\n";
        $cmds[] = $tx->updated_at->format('d/m/Y H:i:s') . "\n";
        $cmds[] = "\n";
        $cmds[] = 'Nama   : ' . ($tx->patients->name ?? '-') . "\n";
        $cmds[] = 'Alamat : ' . ($tx->patients->address ?? '-') . "\n";

        $cmds[] = str_repeat('-', $width) . "\n";
        $cmds[] = 'Nama Dokter : ' . ($tx->doctors->name ?? '-') . "\n";
        $cmds[] = str_repeat('-', $width) . "\n";

        // ── Items ────────────────────────────────────────────────────
        foreach ($tx->transactions as $cart) {
            $cmds[] = mb_substr($cart->medicine->name, 0, $width) . "\n";

            $left = str_pad(
                $cart->quantity . ' x ' . number_format($cart->item_price, 0, ',', '.'),
                $width - 12
            );
            $right = str_pad(
                number_format($cart->raw_total, 0, ',', '.'),
                12,
                ' ',
                STR_PAD_LEFT
            );
            $cmds[] = $left . $right . "\n";
        }

        // Jasa (khusus transaksi tipe JASA): tampil di struk & menambah total.
        $service = TransactionService::where('medicine_transaction_id', $tx->id)->first();
        $serviceAmount = (float) ($service->price ?? 0);
        if ($service) {
            $cmds[] = mb_substr((string) $service->service_name, 0, $width) . "\n";
            $left = str_pad(
                '1 x ' . number_format($serviceAmount, 0, ',', '.'),
                $width - 12
            );
            $right = str_pad(
                number_format($serviceAmount, 0, ',', '.'),
                12,
                ' ',
                STR_PAD_LEFT
            );
            $cmds[] = $left . $right . "\n";
        }

        $cmds[] = str_repeat('-', $width) . "\n";

        // ── Totals ───────────────────────────────────────────────────
        $row = fn($label, $value) =>
            str_pad($label, $width - 12)
            . str_pad(number_format($value, 0, ',', '.'), 12, ' ', STR_PAD_LEFT) . "\n";

        // Sub Total
        $totalRawTotal = $tx->transactions->sum('raw_total') + $serviceAmount;
        $totaldiscount = $tx->discount ?? 0;
        $payment = max(0, $totalRawTotal - $totaldiscount);

        $cmds[] = $row('Sub Total', $totalRawTotal);
        $cmds[] = $row('Discount', -$totaldiscount);

        // Bold total
        $cmds[] = "\eE\x01";
        $cmds[] = $row('Jumlah', $payment);
        $cmds[] = "\eE\0";

        $cmds[] = $row('Bayar', $tx->paid);
        $cmds[] = $row('Kembalian', $tx->changes);

        $splitSummary = MedicineTransactions::resolveSplitBillSummary($tx, $payment);
        $isSplitBill = $splitSummary['is_split_bill'];
        $paymentLabel = PaymentMethod::receiptLabel(
            $tx->payment_method,
            $tx->transfer_bank_name,
            $tx->transaction_type,
            $isSplitBill
        );
        $cmds[] = $this->formatEscPosTextRow('Metode', $paymentLabel, $width);
        if ($isSplitBill) {
            $cmds[] = $row(mb_substr('  ' . $splitSummary['bank_label'], 0, $width - 13), $splitSummary['bank_amount']);
            $cmds[] = $row('  TUNAI', $splitSummary['cash_amount']);
        }

        // ── Kasir ────────────────────────────────────────────────────
        $cmds[] = str_repeat('-', $width) . "\n";
        $cmds[] = 'Kasir : ' . (auth()->user()?->name ?? ($tx->user?->name ?? '-')) . "\n";
        $cmds[] = str_repeat('-', $width) . "\n";

        // ── Footer ───────────────────────────────────────────────────
        $cmds[] = "\ea\x01";  // center
        $cmds[] = "Terima Kasih\n";
        $cmds[] = "Semoga Lekas Sembuh\n";
        $cmds[] = "\n\n\n";

        // ── Cut ──────────────────────────────────────────────────────
        $cmds[] = "\x1dV\0";

        return $cmds;
    }

    /**
     * Format 1 baris label + nilai teks rata kanan di lebar kertas thermal ESC/POS.
     */
    private function formatEscPosTextRow(string $label, string $value, int $width = 32): string
    {
        $maxValueLen = max(1, $width - mb_strlen($label) - 1);
        $trimmedValue = mb_strlen($value) > $maxValueLen
            ? mb_substr($value, 0, $maxValueLen)
            : $value;

        return str_pad($label, max(1, $width - mb_strlen($trimmedValue))) . $trimmedValue . "\n";
    }

    public function getTransactionItem(Request $request)
    {
        $transactionId = (int) $request->get('transaction_id');
        $itemTransaction = MedicineCart::with('medicine', 'transactions', 'user')
            ->where('transaction_id', $transactionId)
            ->where('status', 0)
            ->orderBy('id', 'asc')
            ->get();
        $parentTransaction = MedicineTransactions::with('user')->find($transactionId);
        $transaction = $itemTransaction->first();
        if (!$transaction && $parentTransaction) {
            // Transaksi tipe JASA dapat diproses tanpa item obat di keranjang.
            $transaction = [
                'transaction_id' => $parentTransaction->id,
                'transactions' => $parentTransaction,
                'user' => $parentTransaction->user ?? Auth::user(),
            ];
        }
        $syncPayload = $this->buildCartSyncPayload($transactionId);

        return response()->json([
            'success' => true,
            'transaction' => $transaction,
            'transaction_header' => $parentTransaction,
            'itemTransaction' => $itemTransaction,
            'cart_sync' => $syncPayload,
        ]);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function sendEmbalase(Request $request)
    {
        $validated = $request->validate([
            'transaction_id' => 'required|integer',
            'jasaValue' => 'required|numeric|min:0',
        ]);
        $transactionId = (int) $validated['transaction_id'];
        $jasaValue = (int) $validated['jasaValue'];
        $pharmacyId = (int) (getActivePharmacyId() ?: Auth::user()->pharmacy_id);

        $cartItem = DB::transaction(function () use ($transactionId, $jasaValue, $pharmacyId) {
            $parentTransaction = MedicineTransactions::where('id', $transactionId)
                ->where('pharmacy_id', $pharmacyId)
                ->where('status', 0)
                ->lockForUpdate()
                ->firstOrFail();

            $openRecipeItem = MedicineCart::where('transaction_id', $parentTransaction->id)
                ->where('status', 0)
                ->whereNotNull('recipe_number')
                ->where('recipe_status', 0)
                ->latest('id')
                ->first();

            $targetRecipeItem = $openRecipeItem ?? MedicineCart::where('transaction_id', $parentTransaction->id)
                ->where('status', 0)
                ->whereNotNull('recipe_number')
                ->latest('id')
                ->first();

            if (!$targetRecipeItem) {
                abort(422, 'Tidak ada racikan aktif yang dapat diselesaikan.');
            }

            $recipeNumber = $targetRecipeItem->recipe_number;
            $recipeItems = MedicineCart::where('transaction_id', $parentTransaction->id)
                ->where('status', 0)
                ->where('recipe_number', $recipeNumber);
            $targetItem = (clone $recipeItems)->latest('id')->firstOrFail();

            $targetItem->update([
                'embalase' => $jasaValue,
                'final_price' => (float) $targetItem->total_price - (float) $targetItem->discount + $jasaValue,
            ]);

            // Scope completion to this one recipe in this one pending transaction.
            $recipeItems->update(['recipe_status' => 1]);

            return $targetItem->fresh();
        }, 3);

        $syncPayload = $this->buildCartSyncPayload($transactionId);

        return response()->json(array_merge([
            'success' => true,
            'message' => 'Data embalase berhasil disimpan.',
            'racikStatus' => 1,
            'item_id' => $cartItem->id,
            'finalprice' => $cartItem->final_price,
        ], $syncPayload));
    }

    public function updateCart(Request $request)
    {
        $pharmacyId = (int) (getActivePharmacyId() ?: Auth::user()->pharmacy_id);

        return DB::transaction(function () use ($request, $pharmacyId) {
            $cart = MedicineCart::where('id', $request->id)
                ->lockForUpdate()
                ->first();

            if (!$cart) {
                return response()->json(['message' => 'Item transaksi tidak ditemukan.'], 404);
            }

            $parentTransaction = MedicineTransactions::where('id', $cart->transaction_id)
                ->where('pharmacy_id', $pharmacyId)
                ->where('status', 0)
                ->lockForUpdate()
                ->first();
            if (!$parentTransaction) {
                return response()->json(['message' => 'Transaksi tidak ditemukan atau sudah selesai.'], 422);
            }

            $cartType = $cart->cart_type;
            $serviceFee = $cart->service_fee;
            $embalase = $cart->embalase;
            $medicineType = $cart->medicine_type;
            if ($parentTransaction->transaction_type === 'KREDIT') {
                $cartType = $request->input('cart_type', $cart->cart_type);
                if (!in_array($cartType, ['UK', 'UP', 'HV'], true)) {
                    return response()->json(['message' => 'Jenis item resep kredit tidak valid.'], 422);
                }
                $medicineType = [
                    'UK' => 'KREDIT',
                    'UP' => 'UPDS',
                    'HV' => 'HV/OTC',
                ][$cartType];
                $serviceFee = $cartType === 'UK' && (int) $request->input('racikstatus', 0) !== 1
                    ? (float) $request->input('service', 0)
                    : 0;
                $embalase = $cartType === 'UK'
                    ? (float) ($request->input('embalase') ?: $cart->embalase)
                    : 0;
            }

            if ($request->has('debtor_id') && $request->filled('debtor_id') && $parentTransaction->transaction_type === 'KREDIT') {
                $parentTransaction->update([
                    'debtor_id' => $request->get('debtor_id'),
                ]);
            }

            $itemSubtotal = round((float) $request->final_price, 2);
            $itemDiscount = round((float) $request->discount, 2);
            $itemEmbalase = round((float) $embalase, 2);
            $itemFinalPrice = max(0, $itemSubtotal - $itemDiscount) + $itemEmbalase;

            $cart->update([
                'cart_type' => $cartType,
                'medicine_type' => $parentTransaction->transaction_type === 'KREDIT'
                    ? $medicineType
                    : $cart->medicine_type,
                'service_fee' => $serviceFee,
                'embalase' => $itemEmbalase,
                'quantity' => $request->quantity,
                'discount' => $itemDiscount,
                'package' => $request->package,
                'dosage_r' => $request->dosage_r,
                'item_price' => $request->price2,
                'raw_total' => $request->raw_total,
                'total_price' => $itemSubtotal,
                'final_price' => $itemFinalPrice,
            ]);

            $cart->load('medicine');
            $syncPayload = $this->buildCartSyncPayload((int) $cart->transaction_id);

            return response()->json(array_merge([
                'success' => true,
                'item' => $cart,
            ], $syncPayload));
        }, 3);
    }

    // =====================================================================
    //  JASA (transaksi tipe JASA) — endpoint khusus, tidak mengubah alur
    //  transaksi UPDS/HV/Resep/Kredit.
    // =====================================================================

    /**
     * Cari jasa pada master data (dipakai kolom pencarian jasa di kasir).
     */
    public function searchServices(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $items = DoctorService::select('id', 'name', 'price')
            ->when($q !== '', function ($query) use ($q) {
                $query->where('name', 'like', '%' . $q . '%');
            })
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(function (DoctorService $service) {
                $price = (float) $service->price;

                return [
                    'id' => $service->id,
                    'name' => $service->name,
                    'price' => $price,
                    'price_label' => 'Rp ' . number_format($price, 0, ',', '.'),
                ];
            })
            ->values();

        return response()->json($items);
    }

    /**
     * Pilih, tambah, atau ubah jasa pada transaksi tipe JASA.
     * Mendukung:
     * 1. Memilih jasa dari Master Jasa (doctor_service_id),
     * 2. Menambah jasa baru beserta biayanya langsung dari kasir (opsional simpan ke Master Jasa),
     * 3. Mengubah nama & biaya jasa yang sedang terpilih (untuk transaksi ini saja atau sekalian perbarui Master Jasa).
     */
    public function saveService(Request $request)
    {
        $validated = $request->validate([
            'transaction_id' => 'required|integer',
            'doctor_service_id' => 'nullable|integer|required_without:service_name',
            'service_name' => 'nullable|string|max:150|required_without:doctor_service_id',
            'price' => 'nullable|numeric|min:0|max:9999999999999',
            'save_to_master' => 'nullable|boolean',
            'invoice_type' => 'nullable|string|in:' . implode(',', self::SERVICE_INVOICE_TYPES),
        ]);

        $transaction = $this->findServiceTransactionOrFail((int) $validated['transaction_id']);
        if (!$transaction instanceof MedicineTransactions) {
            return $transaction;
        }

        $hasCustomName = array_key_exists('service_name', $validated) && $validated['service_name'] !== null;
        $hasCustomPrice = array_key_exists('price', $validated) && $validated['price'] !== null;

        $masterService = !empty($validated['doctor_service_id'])
            ? DoctorService::find((int) $validated['doctor_service_id'])
            : null;

        if (!$hasCustomName && !$masterService) {
            return response()->json([
                'success' => false,
                'message' => 'Jasa tidak ditemukan di Master Jasa.',
                'errors' => ['doctor_service_id' => ['Jasa tidak ditemukan di Master Jasa.']],
            ], 422);
        }
        $saveToMaster = $request->boolean('save_to_master', false);

        $resolvedName = $hasCustomName
            ? trim((string) $validated['service_name'])
            : (string) ($masterService->name ?? '');

        if ($resolvedName === '') {
            return response()->json([
                'success' => false,
                'message' => 'Nama jasa wajib diisi.',
                'errors' => ['service_name' => ['Nama jasa wajib diisi.']],
            ], 422);
        }

        $resolvedPrice = $hasCustomPrice
            ? round((float) $validated['price'], 2)
            : round((float) ($masterService->price ?? 0), 2);

        $isEditAction = $hasCustomName || $hasCustomPrice;
        $savedToMaster = false;

        DB::transaction(function () use (
            $transaction,
            &$masterService,
            $resolvedName,
            $resolvedPrice,
            $saveToMaster,
            &$savedToMaster,
            $validated
        ) {
            if ($saveToMaster) {
                if ($masterService) {
                    $masterService->update([
                        'name' => $resolvedName,
                        'price' => $resolvedPrice,
                    ]);
                } else {
                    $existingMaster = DoctorService::whereRaw('LOWER(name) = ?', [mb_strtolower($resolvedName)])->first();
                    if ($existingMaster) {
                        $existingMaster->update([
                            'name' => $resolvedName,
                            'price' => $resolvedPrice,
                        ]);
                        $masterService = $existingMaster;
                    } else {
                        $masterService = DoctorService::create([
                            'name' => $resolvedName,
                            'price' => $resolvedPrice,
                        ]);
                    }
                }
                $savedToMaster = true;
            }

            $invoiceType = $this->normalizeServiceInvoiceType(
                $validated['invoice_type'] ?? $transaction->service_invoice_type
            );
            $invoiceChanged = $transaction->service_invoice_type !== null &&
                strtoupper((string) $transaction->service_invoice_type) !== $invoiceType;

            $transaction->update(['service_invoice_type' => $invoiceType]);

            TransactionService::updateOrCreate(
                ['medicine_transaction_id' => $transaction->id],
                [
                    'doctor_service_id' => $masterService?->id,
                    'service_name' => $resolvedName,
                    'price' => $resolvedPrice,
                ]
            );

            // Ganti jenis faktur obat = harga obat berubah → kosongkan keranjang,
            // sama seperti perilaku ganti tipe transaksi yang sudah ada.
            if ($invoiceChanged) {
                MedicineCart::where('transaction_id', $transaction->id)
                    ->where('status', 0)
                    ->delete();
            }
        }, 3);

        $message = $savedToMaster
            ? 'Jasa berhasil disimpan & diterapkan.'
            : ($isEditAction ? 'Perubahan jasa berhasil diterapkan.' : 'Jasa berhasil dipilih.');

        return response()->json(array_merge([
            'success' => true,
            'message' => $message,
            'saved_to_master' => $savedToMaster,
        ], $this->buildCartSyncPayload((int) $transaction->id)));
    }

    /**
     * Ubah jenis faktur obat (UPDS / HV / Resep Tunai) pada transaksi JASA.
     * Keranjang obat dikosongkan karena harga per jenis berbeda.
     */
    public function updateServiceInvoiceType(Request $request)
    {
        $validated = $request->validate([
            'transaction_id' => 'required|integer',
            'invoice_type' => 'required|string|in:' . implode(',', self::SERVICE_INVOICE_TYPES),
        ]);

        $transaction = $this->findServiceTransactionOrFail((int) $validated['transaction_id']);
        if (!$transaction instanceof MedicineTransactions) {
            return $transaction;
        }

        $invoiceType = $this->normalizeServiceInvoiceType($validated['invoice_type']);
        $invoiceChanged = strtoupper((string) $transaction->service_invoice_type) !== $invoiceType;

        DB::transaction(function () use ($transaction, $invoiceType, $invoiceChanged) {
            $transaction->update(['service_invoice_type' => $invoiceType]);

            if ($invoiceChanged) {
                MedicineCart::where('transaction_id', $transaction->id)
                    ->where('status', 0)
                    ->delete();
            }
        }, 3);

        return response()->json(array_merge([
            'success' => true,
            'message' => 'Jenis faktur obat diubah ke ' . $invoiceType . '.',
        ], $this->buildCartSyncPayload((int) $transaction->id)));
    }

    /**
     * Lepas jasa dari transaksi (opsional, sebelum pembayaran).
     */
    public function deleteService(Request $request)
    {
        $validated = $request->validate([
            'transaction_id' => 'required|integer',
        ]);

        $transaction = $this->findServiceTransactionOrFail((int) $validated['transaction_id']);
        if (!$transaction instanceof MedicineTransactions) {
            return $transaction;
        }

        TransactionService::where('medicine_transaction_id', $transaction->id)->delete();

        return response()->json(array_merge([
            'success' => true,
            'message' => 'Jasa dihapus.',
        ], $this->buildCartSyncPayload((int) $transaction->id)));
    }

    /**
     * Guard: endpoint jasa hanya untuk transaksi pending bertipe JASA milik cabang aktif.
     */
    private function findServiceTransactionOrFail(int $transactionId)
    {
        $pharmacyId = (int) (getActivePharmacyId() ?: Auth::user()->pharmacy_id);

        $transaction = MedicineTransactions::where('id', $transactionId)
            ->where('pharmacy_id', $pharmacyId)
            ->where('status', 0)
            ->first();

        if (!$transaction) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan atau sudah selesai.',
            ], 404);
        }

        if (strtoupper((string) $transaction->transaction_type) !== 'JASA') {
            return response()->json([
                'success' => false,
                'message' => 'Jasa hanya dapat dipilih pada transaksi tipe Jasa.',
            ], 422);
        }

        return $transaction;
    }

    /**
     * Normalisasi jenis faktur obat untuk transaksi JASA (default UPDS).
     */
    private function normalizeServiceInvoiceType($type): string
    {
        $type = strtoupper(trim((string) $type));

        return in_array($type, self::SERVICE_INVOICE_TYPES, true) ? $type : 'UPDS';
    }

    /**
     * Tentukan apakah transaksi perlu konfirmasi cetak ulang Full Receipt
     * (aktif untuk seluruh tipe Resep, Kredit, dan Jasa).
     */
    private function shouldPromptFullReceipt(MedicineTransactions $transaction): bool
    {
        return in_array(
            strtoupper(trim((string) $transaction->transaction_type)),
            ['RESEP TUNAI', 'KREDIT', 'RESEP KREDIT', 'JASA'],
            true
        );
    }

    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $item = Item::findOrFail($id);

        return view('umkm.sales.edit', compact('item'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'item_name' => 'required',
            'item_desc' => 'required',
            'item_price' => 'required',
            'image' => 'nullable|image|mimes:jpg,jpeg,png|max:5024',
        ]);

        $item = Item::findOrFail($id);

        try {
            DB::beginTransaction();

            // Handle image upload if a new one is submitted
            if ($request->hasFile('image')) {
                $image = $request->file('image');
                $fileName = 'items-' . time() . Str::random(4) . '.' . $image->extension();

                // Delete old image if it exists
                $oldImagePath = public_path('uploads/items/' . $item->item_photo);
                if (File::exists($oldImagePath)) {
                    File::delete($oldImagePath);
                }
                // Save new image
                $image->move(public_path('uploads/items/'), $fileName);

                // Update image path
                $item->item_photo = $fileName;
            }

            // Update item fields
            $item->item_name = $request->item_name;
            $item->item_desc = $request->item_desc;
            $item->item_price = $request->item_price;
            $item->save();

            DB::commit();

            return redirect()->route('items.index')->with('success', 'Produk berhasil diperbarui!');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('message', 'Gagal memperbarui produk!');
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $item = Item::findOrFail($id);

        try {
            DB::beginTransaction();

            if (is_file(public_path('uploads/items/' . $item->photo))) {
                unlink(public_path('uploads/items/' . $item->photo));
            }
            $item->delete();

            DB::commit();

            return redirect()->back()->with('success', 'Produk berhasil dihapus!');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('failed', 'Produk Gagal dihapus!');
        }
    }

    public function openMedicineMaster(Request $request)
    {
        $perPage = 30;

        $query = Medicines::with(['composition', 'factory'])
            ->where('status', 1);

        if ($request->search) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhereHas('composition', function ($q2) use ($search) {
                        $q2->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('factory', function ($q3) use ($search) {
                        $q3->where('name', 'like', "%{$search}%");
                    });
            });
        }

        return response()->json(
            $query->orderBy('id', 'desc')->paginate($perPage)
        );
    }

    public function verifyPin(Request $request)
    {
        $request->validate([
            'pin' => ['required', 'digits:4'],
        ]);

        $user = User::where('secret_pin', $request->pin)->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'PIN salah, silahkan coba lagi'
            ], 200);
        }

        return response()->json([
            'success' => true,
            'message' => 'PIN ditemukan',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
            ]
        ]);
    }

    public function openSearch(Request $request)
    {
        $perPage = 30;

        $query = Medicines::with(['composition', 'factory', 'category'])
            ->where('status', 1);

        if ($request->search) {
            $search = trim($request->search);
            $tokens = array_values(array_filter(explode(' ', $search)));

            $query->where(function ($q) use ($tokens) {
                foreach ($tokens as $token) {
                    $q->where(function ($tq) use ($token) {
                        $tq
                            ->where('medicines.name', 'like', "%{$token}%")
                            ->orWhere('medicines.code', 'like', "%{$token}%")
                            ->orWhere('medicines.barcode', 'like', "%{$token}%")
                            ->orWhere('medicines.dosage', 'like', "%{$token}%")
                            ->orWhere('medicines.generic', 'like', "%{$token}%")
                            ->orWhereHas('composition', fn($cq) => $cq->where('name', 'like', "%{$token}%"))
                            ->orWhereHas('factory', fn($fq) => $fq->where('name', 'like', "%{$token}%"))
                            ->orWhereHas('category', fn($catq) => $catq->where('name', 'like', "%{$token}%"));
                    });
                }
            });
        }

        return response()->json(
            $query->orderBy('name', 'asc')->paginate($perPage)
        );
    }

    // Transaction Data
    public function openTransactionData(Request $request)
    {
        $perPage = 30;

        $restrictedRole = getRestrictedOnlineRole();
        $pharmacyId = getActivePharmacyId();

        $query = MedicineCart::query()
            ->selectRaw('
            transaction_id, 
            MAX(created_at) as created_at,
            SUM(final_price) as final_price
        ')
            ->groupBy('transaction_id')
            ->with([
                'transactions:id,transaction_code,patient_id,created_at,status,transaction_type',
                'transactions.patients:id,name'
            ]);

        if ($pharmacyId) {
            $query->whereHas('transactions', function ($t) use ($pharmacyId) {
                $t->where('pharmacy_id', $pharmacyId);
            });
        }

        if ($restrictedRole) {
            $query->where(function ($sub) use ($restrictedRole) {
                $sub->whereHas('user.roles', function ($r) use ($restrictedRole) {
                    $r->where('name', $restrictedRole);
                })->orWhereHas('transactions.user.roles', function ($r) use ($restrictedRole) {
                    $r->where('name', $restrictedRole);
                })->orWhereHas('transactions.transactions.user.roles', function ($r) use ($restrictedRole) {
                    $r->where('name', $restrictedRole);
                });
            });
        }

        if ($request->search) {
            $search = $request->search;
            $parsedDate = null;

            try {
                $parsedDate = Carbon::createFromFormat('d/m/Y', $search);
            } catch (\Exception $e) {
                $parsedDate = null;
            }
            $query->where(function ($q) use ($search, $parsedDate) {
                if ($parsedDate) {
                    $q->whereDate('created_at', $parsedDate->format('Y-m-d'));
                }

                if (preg_match('/^\d{4}$/', $search)) {
                    $q->orWhereYear('created_at', $search);
                }

                $q->orWhereHas('transactions', function ($t) use ($search) {
                    $t->where('transaction_code', 'like', "%{$search}%");
                });

                $q->orWhereHas('transactions.patients', function ($p) use ($search) {
                    $p->where('name', 'like', "%{$search}%");
                });
            });
        }

        $result = $query->orderByDesc('created_at')->paginate($perPage);
        $servicePricesByTx = collect();
        if (Schema::hasTable('transaction_services')) {
            $jasaTxIds = $result->getCollection()
                ->filter(fn ($row) => strtoupper(trim((string) ($row->transactions?->transaction_type ?? ''))) === 'JASA')
                ->pluck('transaction_id')
                ->filter()
                ->unique()
                ->values()
                ->all();

            if (!empty($jasaTxIds)) {
                $servicePricesByTx = TransactionService::whereIn('medicine_transaction_id', $jasaTxIds)
                    ->pluck('price', 'medicine_transaction_id');
            }
        }

        $result->getCollection()->transform(function ($row) use ($servicePricesByTx) {
            $transaction = $row->transactions;
            $type = $transaction?->transaction_type;
            $servicePrice = (float) ($servicePricesByTx->get($row->transaction_id) ?? 0);

            return [
                'transaction_id' => $row->transaction_id,
                'code' => $transaction?->transaction_code ?? '-',
                'name' => $transaction?->patients?->name ?? '-',
                'date' => Carbon::parse($row->created_at)->format('d-m-Y'),
                'time' => Carbon::parse($row->created_at)->format('H:i:s'),
                'final_price' => (float) $row->final_price + $servicePrice,
                'status' => $transaction?->status ?? null,
                'type' => self::routeSlugForTransactionType($type),
            ];
        });
        return response()->json($result);
    }

    public function getTransactionItems($transactionId)
    {
        $items = MedicineCart::with([
            'medicine:id,name',
        ])
            ->where('transaction_id', $transactionId)
            ->where('status', 1)
            ->get()
            ->map(function ($item) {
                return [
                    'medicine' => $item->medicine?->name ?? '-',
                    'quantity' => $item->quantity,
                    'discount' => $item->discount,
                    'total_price' => $item->total_price,
                    'total' => $item->final_price,
                ];
            });

        return response()->json([
            'data' => $items
        ]);
    }

    public function markVisitor(Request $request)
    {
        $pharmacyId = getActivePharmacyId();
        $transactionId = $request->input('transaction_id');
        $visitorName = trim((string) $request->input('visitor_name'));
        $patientId = $request->input('patient_id');

        $transaction = MedicineTransactions::where('pharmacy_id', $pharmacyId)
            ->where('id', $transactionId)
            ->where('status', 0)
            ->first();

        if (!$transaction) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan atau sudah selesai.',
            ], 404);
        }

        // If visitor name was entered and no patient_id was bound yet:
        if (!empty($visitorName) && empty($transaction->patient_id) && empty($patientId)) {
            $hasStatus = Schema::hasColumn('patients', 'status');
            $candidateCols = ['id', 'code', 'name', 'address', 'city', 'phone', 'birth'];
            if ($hasStatus) {
                $candidateCols[] = 'status';
            }
            $candidatesQuery = Patients::select($candidateCols);
            if ($hasStatus) {
                $candidatesQuery->orderByRaw('CASE WHEN COALESCE(status, 0) = 1 THEN 0 ELSE 1 END ASC');
            }
            $matches = \App\Support\PatientMatcher::findMatches(
                $visitorName,
                null,
                $candidatesQuery->orderBy('id', 'asc')->get()
            );

            $patient = $matches['exact']
                ? $this->reuseAndActivatePatient($matches['exact'], [], $hasStatus)
                : Patients::where('name', $visitorName)->first();

            if ($patient && $hasStatus && (int) ($patient->status ?? 0) !== 1) {
                $patient->update(['status' => 1]);
            }

            if (!$patient) {
                $visitorPatientPayload = [
                    'code' => $this->generatePatientCode(),
                    'name' => $visitorName,
                    'address' => '-',
                    'city' => '-',
                    'phone' => '-',
                ];
                if ($hasStatus) {
                    $visitorPatientPayload['status'] = 1;
                }
                $patient = Patients::create($visitorPatientPayload);
            }
            $transaction->patient_id = $patient->id;
        } elseif (!empty($patientId)) {
            $transaction->patient_id = $patientId;
        }

        // Update totals from cart (+ jasa if transaction_type is JASA)
        $cartSummary = MedicineCart::where('transaction_id', $transaction->id)
            ->selectRaw('SUM(final_price) as final_price, SUM(total_price) as subtotal, SUM(discount) as discount')
            ->first();

        $servicePrice = 0.0;
        if (strtoupper(trim((string) $transaction->transaction_type)) === 'JASA' && Schema::hasTable('transaction_services')) {
            $servicePrice = round((float) (TransactionService::where('medicine_transaction_id', $transaction->id)->value('price') ?? 0), 2);
        }

        $transaction->subtotal = (float) ($cartSummary->subtotal ?? 0) + $servicePrice;
        $transaction->discount = $cartSummary->discount ?? 0;
        $transaction->status = 0;  // Remains pending / visitor
        $transaction->save();

        MedicineCart::where('transaction_id', $transaction->id)->update(['updated_at' => now()]);
        Cache::forget("kasir_tx_lease:{$pharmacyId}:{$transaction->id}");

        // Determine type slug
        $typeSlug = $this->dbTypeToRouteType($transaction->transaction_type ?? 'RESEP TUNAI');

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil ditandai sebagai data pengunjung.',
            'redirect_url' => route('transaction', ['type' => $typeSlug]),
        ]);
    }
}

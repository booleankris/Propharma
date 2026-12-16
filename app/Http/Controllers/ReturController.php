<?php

namespace App\Http\Controllers;

use App\Models\Batches;
use App\Models\History;
use App\Models\ItemsLog;
use App\Models\MedicineCart;
use App\Models\Medicines;
use App\Models\MedicineTransfers;
use App\Models\MedicineTransferItems;
use App\Models\MedicineTransactions;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\Receiving;
use App\Models\ReceivingItems;
use App\Models\ReceivingDetails;
use App\Models\Retur;
use App\Models\User;
use App\Support\FinanceShift;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReturController extends Controller
{
    /**
     * Role yang diizinkan untuk menyetujui Retur Penjualan via PIN pribadi.
     */
    protected const AUTHORIZED_RETUR_PIN_ROLES = [
        'retur',
        'administrator',
        'general manager',
    ];

    /**
     * Cek apakah user memiliki salah satu role otorisasi retur penjualan.
     */
    protected function isAuthorizedReturPinUser(User $user): bool
    {
        $roleNames = $user->relationLoaded('roles')
            ? $user->roles->pluck('name')
            : $user->getRoleNames();

        foreach ($roleNames as $roleName) {
            if (in_array(strtolower(trim((string) $roleName)), self::AUTHORIZED_RETUR_PIN_ROLES, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validasi 4 digit PIN dan pastikan pemilik PIN memiliki role yang berhak (lintas cabang diperbolehkan).
     *
     * @return array{user: ?User, message: ?string, status: int}
     */
    protected function resolveReturPinActor(?string $rawPin): array
    {
        $pin = trim((string) $rawPin);
        if ($pin === '' || !preg_match('/^\d{4}$/', $pin)) {
            return [
                'user' => null,
                'message' => 'PIN wajib diisi 4 digit angka sebelum memproses retur.',
                'status' => 422,
            ];
        }

        $candidates = User::with('roles:id,name')
            ->where('secret_pin', $pin)
            ->get();

        if ($candidates->isEmpty()) {
            return [
                'user' => null,
                'message' => 'PIN salah, silakan coba lagi.',
                'status' => 422,
            ];
        }

        $authorized = $candidates->first(fn (User $candidate) => $this->isAuthorizedReturPinUser($candidate));
        if (!$authorized) {
            return [
                'user' => null,
                'message' => 'PIN tidak memiliki akses Retur (khusus role Retur, General Manager, atau administrator).',
                'status' => 403,
            ];
        }

        return [
            'user' => $authorized,
            'message' => null,
            'status' => 200,
        ];
    }

    /**
     * Endpoint verifikasi PIN untuk modal Retur Penjualan.
     */
    public function verifyReturPin(Request $request)
    {
        $result = $this->resolveReturPinActor($request->input('pin'));
        $user = $result['user'];

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
            ]);
        }

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name ?: ($user->username ?? 'User'),
                'username' => $user->username ?? null,
            ],
        ]);
    }

    /**
     * Ambil daftar akun Kas & Bank aktif untuk cabang tertentu.
     */
    private function getBranchCashBankAccounts(int $pharmacyId)
    {
        if ($pharmacyId > 0) {
            FinanceAccount::ensureBranchDefaultAccounts($pharmacyId);
        }

        return FinanceAccount::where('pharmacy_id', $pharmacyId)
            ->where('category', 'Kas & Bank')
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN account_type = 'kas_apotek' THEN 0 ELSE 1 END")
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'account_type']);
    }

    /**
     * Tentukan metadata pengembalian dana & akun default berdasarkan transaksi asal.
     */
    private function resolveTransactionRefundMeta(MedicineTransactions $transaction, $accounts): array
    {
        $trxPharmacyId = (int) ($transaction->pharmacy_id ?: getActivePharmacyId());
        $payMethod = trim((string) ($transaction->payment_method ?? ''));
        $bankName = trim((string) ($transaction->transfer_bank_name ?? ''));
        $isCredit = in_array($transaction->transaction_type, ['KREDIT', 'RESEP KREDIT'], true)
            || strcasecmp($payMethod, 'KREDIT') === 0;

        if ($isCredit) {
            $paymentMethodDesc = 'Kredit / Piutang';
            $defaultAccountId = 'credit_only';
            $defaultAccountName = 'Potong Piutang (Tanpa Pengeluaran Kas/Bank)';
        } else {
            $isSplitBill = !empty($transaction->is_split_bill) && (float) ($transaction->split_cash_amount ?? 0) > 0;
            if ($isSplitBill) {
                $bankShort = \App\Support\PaymentMethod::cleanBankName($bankName) ?: strtoupper($payMethod ?: 'BANK');
                $paymentMethodDesc = "{$bankShort} + TUNAI ("
                    . 'Bank Rp ' . number_format((float) ($transaction->split_bank_amount ?? 0), 0, ',', '.')
                    . ' • Tunai Rp ' . number_format((float) ($transaction->split_cash_amount ?? 0), 0, ',', '.')
                    . ')';
            } else {
                $paymentMethodDesc = $bankName !== ''
                    ? strtoupper($payMethod ?: 'TRANSFER') . ' - ' . $bankName
                    : strtoupper($payMethod ?: 'TUNAI');
            }

            // Prioritaskan akun persis seperti tercatat di FinancePayment saat penjualan
            $loggedAccountId = FinancePayment::where('medicine_transaction_id', $transaction->id)
                ->whereIn('payment_type', ['PENJUALAN TUNAI', 'PENJUALAN NON TUNAI'])
                ->orderBy('id')
                ->value('account_id');

            $matchedAccount = $loggedAccountId
                ? $accounts->firstWhere('id', (int) $loggedAccountId)
                : null;

            if (!$matchedAccount) {
                $isNonCash = $bankName !== ''
                    || stripos($payMethod, 'transfer') !== false
                    || stripos($payMethod, 'non') !== false
                    || stripos($payMethod, 'qris') !== false
                    || stripos($payMethod, 'debit') !== false
                    || stripos($payMethod, 'edc') !== false;

                if ($isNonCash) {
                    $resolvedBank = FinanceAccount::resolveBranchBankAccount(
                        $trxPharmacyId,
                        $bankName !== '' ? $bankName : $payMethod,
                        false,
                        true
                    );
                    if ($resolvedBank) {
                        $accounts = $this->getBranchCashBankAccounts($trxPharmacyId);
                        $matchedAccount = $accounts->firstWhere('id', $resolvedBank->id) ?? $resolvedBank;
                    }
                }
            }

            if (!$matchedAccount) {
                $resolvedCash = FinanceAccount::resolveBranchCashAccount($trxPharmacyId, false);
                if ($resolvedCash) {
                    $matchedAccount = $accounts->firstWhere('id', $resolvedCash->id) ?? $resolvedCash;
                }
            }

            if (!$matchedAccount) {
                $matchedAccount = $accounts->first();
            }

            $defaultAccountId = $matchedAccount ? $matchedAccount->id : null;
            $defaultAccountName = $matchedAccount
                ? "{$matchedAccount->name} ({$matchedAccount->code})"
                : 'Kas Apotek';
        }

        return [
            'accounts' => $accounts,
            'transaction' => [
                'id' => $transaction->id,
                'transaction_code' => $transaction->transaction_code,
                'transaction_type' => $transaction->transaction_type,
                'payment_method' => $payMethod ?: 'TUNAI',
                'payment_method_desc' => $paymentMethodDesc,
                'is_credit' => $isCredit,
                'default_account_id' => $defaultAccountId,
                'default_account_name' => $defaultAccountName,
            ],
        ];
    }

    public function retur()
    {
        $now = Carbon::now()->format('d/m/Y');
        $retur_code = $this->generateReturCode();
        $accounts = $this->getBranchCashBankAccounts((int) getActivePharmacyId());
        return view('kasir.retur.sales_retur', compact('retur_code', 'now', 'accounts'));
    }
    public function returOrders()
    {
        $now = Carbon::now()->format('d/m/Y');
        $retur_code = $this->generateReturOrderCode();
        return view('kasir.retur.orders_retur', compact('retur_code', 'now'));
    }


    public static function generateMedicineCode()
    {
        return \App\Models\Medicines::generateCode();
    }
    public function returdata(Request $request)
    {
        $search = $request->search;

        $data = MedicineCart::query()
            ->with(['transactions.patients'])
            ->whereHas('transactions', function ($q) use ($search) {
                $q->whereNotIn('medicine_transactions.transaction_type', ['RETUR', 'RETUR JUAL', 'RETUR KREDIT'])
                    // 1. Pastikan pharmacy_id selalu terfilter
                    ->where('medicine_transactions.pharmacy_id', getActivePharmacyId())
                    // 2. Grup terpisah khusus untuk logic pencarian (OR)
                    ->where(function ($q2) use ($search) {
                        $q2->where('medicine_transactions.transaction_code', 'LIKE', "%{$search}%")
                            ->orWhereHas('patients', function ($q3) use ($search) {
                                $q3->where('name', 'LIKE', "%{$search}%");
                            });
                    });
            })
            ->select('transaction_id')
            ->selectRaw('SUM(final_price) as final_price')
            ->groupBy('transaction_id')
            ->orderByDesc('transaction_id')
            ->paginate(10);

        // format response for frontend
        $data->getCollection()->transform(function ($item) {
            return [
                'transaction_code' => $item->transactions->transaction_code,
                'name' => $item->transactions->patients->name,
                'final_price' => $item->final_price,
            ];
        });

        return response()->json($data);
    }
    public function getReturMedicines(Request $request)
    {
        $transactionCode = $request->transaction_code;

        if (empty($transactionCode)) {
            return response()->json([
                'transaction' => null,
                'accounts' => $this->getBranchCashBankAccounts((int) getActivePharmacyId())->values(),
                'items' => [],
            ]);
        }

        // Ambil transaksi berdasarkan transaction_code
        $transaction = MedicineTransactions::where('transaction_code', $transactionCode)->first();
        if (!$transaction) {
            return response()->json([
                'transaction' => null,
                'accounts' => $this->getBranchCashBankAccounts((int) getActivePharmacyId())->values(),
                'items' => [],
            ]);
        }
        $transactionId = $transaction->id;

        // Ambil data retur yang sudah pernah dilakukan pada transaksi ini
        // 1. Dari tabel Retur
        $returData = [];
        if ($transactionId) {
            $returRows = Retur::where('transaction_id', $transactionId)
                ->selectRaw('medicine_id, SUM(qty_retur) as total_qty, SUM(total_retur) as total_amount')
                ->groupBy('medicine_id')
                ->get();
            foreach ($returRows as $r) {
                $returData[$r->medicine_id] = [
                    'qty' => (float) $r->total_qty,
                    'amount' => (float) $r->total_amount,
                ];
            }
        }

        // 2. Dari tabel ItemsLog (status 3 = Retur Sales atau type = 'RT')
        $logRows = ItemsLog::where('transaction_code', $transactionCode)
            ->where(function ($q) {
                $q->where('status', 3)->orWhere('type', 'RT');
            })
            ->selectRaw('medicine_id, SUM(qty) as total_qty, SUM(total) as total_amount')
            ->groupBy('medicine_id')
            ->get();

        $logData = [];
        foreach ($logRows as $l) {
            $logData[$l->medicine_id] = [
                'qty' => (float) $l->total_qty,
                'amount' => (float) $l->total_amount,
            ];
        }

        // Tracking alokasi retur untuk cart items per medicine_id
        $allocatedReturnQty = [];
        $allocatedReturnAmount = [];

        $transactionCart = MedicineCart::with(['medicine', 'transactions'])
            ->whereHas('transactions', function ($q) use ($transactionCode) {
                $q->where('transaction_code', $transactionCode);
            })
            ->get()
            ->map(function ($item) use ($returData, $logData, &$allocatedReturnQty, &$allocatedReturnAmount) {
                $medId = $item->medicine_id;
                $totalReturQty = max($returData[$medId]['qty'] ?? 0, $logData[$medId]['qty'] ?? 0);
                $totalReturAmount = max($returData[$medId]['amount'] ?? 0, $logData[$medId]['amount'] ?? 0);

                $alreadyAllocatedQty = $allocatedReturnQty[$medId] ?? 0;
                $alreadyAllocatedAmount = $allocatedReturnAmount[$medId] ?? 0;

                $unallocatedQty = max(0, $totalReturQty - $alreadyAllocatedQty);
                $unallocatedAmount = max(0, $totalReturAmount - $alreadyAllocatedAmount);

                $purchasedQty = (float) $item->quantity;
                $rowReturnedQty = min($purchasedQty, $unallocatedQty);
                $remainingQty = max(0, $purchasedQty - $rowReturnedQty);

                $originalFinalPrice = (float) $item->final_price;
                $rowReturnedAmount = min($originalFinalPrice, $unallocatedAmount);
                $remainingPrice = max(0, $originalFinalPrice - $rowReturnedAmount);

                $allocatedReturnQty[$medId] = $alreadyAllocatedQty + $rowReturnedQty;
                $allocatedReturnAmount[$medId] = $alreadyAllocatedAmount + $rowReturnedAmount;

                $isLocked = ($remainingQty <= 0);

                return [
                    'id' => $item->id,
                    'medicine_id' => $item->medicine_id,
                    'transaction_id' => $item->transaction_id ?? null,
                    'quantity' => $item->quantity,
                    'returned_qty' => $rowReturnedQty,
                    'remaining_qty' => $remainingQty,
                    'final_price' => $item->final_price,
                    'remaining_price' => $remainingPrice,
                    'item_price' => $item->item_price ?? 0,
                    'is_locked' => $isLocked,
                    'is_returned' => ($rowReturnedQty > 0),
                    'medicine' => [
                        'id' => $item->medicine->id ?? null,
                        'code' => $item->medicine->code ?? '',
                        'name' => $item->medicine->name ?? '',
                        'unit' => $item->medicine->unit ?? '',
                    ],
                ];
            });

        $trxPharmacyId = (int) ($transaction->pharmacy_id ?: getActivePharmacyId());
        $accounts = $this->getBranchCashBankAccounts($trxPharmacyId);
        $refundMeta = $this->resolveTransactionRefundMeta($transaction, $accounts);

        return response()->json([
            'transaction' => $refundMeta['transaction'],
            'accounts' => $refundMeta['accounts']->values(),
            'items' => $transactionCart->values(),
        ]);
    }
    function generateReturCode()
    {
        $now = Carbon::now();

        $year = $now->format('y');
        $month = $now->format('m');
        $prefix = "{$year}{$month}R";

        $lastCode = Retur::where('code', 'like', "{$prefix}%")
            ->orderBy('code', 'desc')
            ->value('code');

        if ($lastCode) {
            $lastNumber = (int) substr($lastCode, -4);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
    function generateReturOrderCode()
    {
        $now = Carbon::now();

        $year = $now->format('y');
        $month = $now->format('m');
        $prefix = "{$year}{$month}R";

        $lastCode = Retur::where('code', 'like', "{$prefix}%")
            ->orderBy('code', 'desc')
            ->value('code');

        if ($lastCode) {
            $lastNumber = (int) substr($lastCode, -4);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
    function generateItemsLogCode()
    {
        $now = Carbon::now();

        $year = $now->format('y');
        $month = $now->format('m');
        $prefix = "{$year}{$month}LOG-";

        $lastCode = ItemsLog::where('code', 'like', "{$prefix}%")
            ->orderBy('code', 'desc')
            ->value('code');

        if ($lastCode) {
            $lastNumber = (int) substr($lastCode, -4);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
    public function returItem(Request $request)
    {
        $request->validate([
            'transaction_id' => 'required|integer',
            'medicine_id' => 'required|integer',
            'cart_id' => 'required|integer',
            'qty_retur' => 'required|numeric|gt:0',
            'total_retur' => 'required',
            'old_qty' => 'required',
            'transfer_id' => 'required',
            'account_id' => 'nullable|string',
            'pin' => ['required', 'digits:4'],
        ], [
            'pin.required' => 'PIN wajib diisi sebelum memproses retur penjualan.',
            'pin.digits' => 'PIN harus terdiri dari 4 digit angka.',
        ]);

        $pinCheck = $this->resolveReturPinActor($request->input('pin'));
        $pinActor = $pinCheck['user'];
        if (!$pinActor) {
            if (!$request->expectsJson() && !$request->ajax()) {
                return redirect()->back()
                    ->withErrors(['pin' => $pinCheck['message']])
                    ->withInput();
            }

            return response()->json([
                'success' => false,
                'message' => $pinCheck['message'],
            ], $pinCheck['status']);
        }

        $findcode = MedicineTransactions::findOrFail($request->transaction_id);

        $cartItem = MedicineCart::where('id', $request->cart_id)
            ->where('transaction_id', $findcode->id)
            ->where('medicine_id', $request->medicine_id)
            ->firstOrFail();

        // Hitung total quantity yang sudah pernah diretur untuk obat ini pada transaksi ini
        $returQtySum = (float) Retur::where('transaction_id', $findcode->id)
            ->where('medicine_id', $request->medicine_id)
            ->sum('qty_retur');

        $logQtySum = (float) ItemsLog::where('transaction_code', $findcode->transaction_code)
            ->where('medicine_id', $request->medicine_id)
            ->where(function ($q) {
                $q->where('status', 3)->orWhere('type', 'RT');
            })
            ->sum('qty');

        $totalAlreadyReturned = max($returQtySum, $logQtySum);

        // Hitung total quantity yang dibeli untuk obat ini pada transaksi ini
        $totalPurchased = (float) MedicineCart::where('transaction_id', $findcode->id)
            ->where('medicine_id', $request->medicine_id)
            ->sum('quantity');

        $remainingQty = max(0, $totalPurchased - $totalAlreadyReturned);

        if ($remainingQty <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Seluruh quantity obat ini pada transaksi ini sudah diretur dan telah dikunci. Tidak dapat diretur kembali.',
            ], 422);
        }

        if ((float) $request->qty_retur > $remainingQty) {
            return response()->json([
                'success' => false,
                'message' => 'Qty retur (' . $request->qty_retur . ') melebihi sisa quantity yang dapat diretur (Maksimal: ' . $remainingQty . ').',
            ], 422);
        }

        DB::beginTransaction();

        try {
            $now = Carbon::now()->format('Y-m-d H:i:s');

            $medicine = Medicines::where('id', $request->medicine_id)
                ->lockForUpdate()
                ->firstOrFail();
            $qty_before = $medicine->stock;

            // Retur stok harus kembali ke cabang transaksi asal, bukan cabang
            // yang mungkin sedang aktif saat user membuka form retur.
            $pharmacyId = (int) $findcode->pharmacy_id;
            $counterPharmacyId = isWarehousePharmacy($pharmacyId) ? 1 : $pharmacyId;

            $isFallback = ($request->transfer_id === 'fallback' || $request->transfer_id === '0' || $request->transfer_id === 0);
            $batchIdForLog = null;

            if (!$isFallback) {
                $transfer = MedicineTransferItems::whereKey($request->transfer_id)
                    ->where('status', 1)
                    ->where(function ($q) {
                        $q->whereNull('source_type')->orWhere('source_type', '!=', 'retur_gudang');
                    })
                    ->whereHas('batches', function ($q) use ($request, $counterPharmacyId) {
                        $q->where('medicine_id', $request->medicine_id)
                            ->where('pharmacy_id', $counterPharmacyId);
                    })
                    ->lockForUpdate()
                    ->first();

                if ($transfer) {
                    $transfer->qty += $request->qty_retur; // add back to counter stock
                    $transfer->save();
                    $batchIdForLog = $transfer->batches_id;
                }
            } else {
                // Jika fallback, cari apakah ada transfer item counter (meski stok 0 / minus) untuk dipulihkan stoknya
                $transfer = MedicineTransferItems::where('status', 1)
                    ->where(function ($q) {
                        $q->whereNull('source_type')->orWhere('source_type', '!=', 'retur_gudang');
                    })
                    ->whereHas('batches', function ($q) use ($request, $counterPharmacyId) {
                        $q->where('medicine_id', $request->medicine_id)
                            ->where('pharmacy_id', $counterPharmacyId);
                    })
                    ->orderBy('id', 'desc')
                    ->lockForUpdate()
                    ->first();

                if ($transfer) {
                    $transfer->qty += $request->qty_retur; // kembalikan stok etalase (hilangkan minus)
                    $transfer->save();
                    $batchIdForLog = $transfer->batches_id;
                }
            }

            if (!$batchIdForLog) {
                $batchIdForLog = Batches::where('medicine_id', $request->medicine_id)
                    ->where(function ($q) use ($pharmacyId) {
                        $q->where('pharmacy_id', $pharmacyId)->orWhereNull('pharmacy_id');
                    })
                    ->value('id');
            }

            if ($batchIdForLog) {
                $b = Batches::find($batchIdForLog);
                if ($b && $b->stock < 0) {
                    $b->increment('stock', $request->qty_retur); // hilangkan minus pada batch jika ada
                }
            }

            // Create Retur Log (Retur Sales = 3)
            $itemsLog = ItemsLog::create([
                'transaction_code' => $findcode->transaction_code,
                'code' => $this->generateItemsLogCode(),
                'type' => "RT",
                'medicine_id' => $request->medicine_id,
                'qty' => $request->qty_retur,
                'qty_before' => $qty_before,
                'qty_after' => $medicine->stock + $request->qty_retur,
                'total' => $request->total_retur,
                'date' => $now,
                'status' => 3,
                'batches_id' => $batchIdForLog,
                'user_id' => $pinActor->id,
            ]);

            // Create record di tabel Retur
            $returCode = $this->generateReturCode();
            $returPayload = [
                'code' => $returCode,
                'transaction_id' => $request->transaction_id,
                'medicine_id' => $request->medicine_id,
                'qty_retur' => $request->qty_retur,
                'total_retur' => $request->total_retur,
                'status' => 1,
            ];
            if (Schema::hasColumn('retur', 'user_id')) {
                $returPayload['user_id'] = $pinActor->id;
            }
            Retur::create($returPayload);

            $activeshift = activeShift();

            // Keep retur type aligned with the original sale so LIPH can
            // report credit returns separately from cash returns.
            $getTransactiondata = $findcode;
            $transaction = MedicineTransactions::create([
                'pharmacy_id' => $getTransactiondata->pharmacy_id,
                "debtor_id" => $getTransactiondata->debtor_id,
                "doctor_id" => $getTransactiondata->doctor_id,
                "patient_id" => $getTransactiondata->patient_id,
                "user_id" => $pinActor->id,
                "transaction_type" => in_array($getTransactiondata->transaction_type, ['KREDIT', 'RESEP KREDIT'], true) ? 'RETUR KREDIT' : 'RETUR JUAL',
                "transaction_code" => "RT",
                "paid" => "-",
                "changes" => "-",
                "subtotal" => $request->total_retur,
                "discount" => "-",
                "shift_logs_id" => $activeshift->id ?? null,
                "status" => $getTransactiondata->status,
                "created_at" => Carbon::now(),
                "updated_at" => Carbon::now(),
            ]);

            // Get & Increase stock
            $medicine->increment('stock', $request->qty_retur);

            // Pencatatan otomatis ke Buku Mutasi Kas & Bank sesuai akun yang dipilih
            // (kecuali user memilih 'credit_only' / potong piutang tanpa pengeluaran kas/bank)
            $returPharmacyId = (int) ($getTransactiondata->pharmacy_id ?: getActivePharmacyId());
            $selectedAccountId = $request->input('account_id');
            $refundAccount = null;

            if ($selectedAccountId === 'credit_only') {
                $refundAccount = null;
            } elseif (is_numeric($selectedAccountId)) {
                $refundAccount = FinanceAccount::where('id', (int) $selectedAccountId)
                    ->where('pharmacy_id', $returPharmacyId)
                    ->where('category', 'Kas & Bank')
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();
            } elseif ($transaction->transaction_type === 'RETUR JUAL') {
                $refundAccount = FinanceAccount::resolveBranchCashAccount($returPharmacyId, true);
            }

            $refundAmount = (float) $request->total_retur;
            if ($refundAccount && $refundAmount > 0) {
                $patientName = $findcode->patients->name ?? ($findcode->debtors->name ?? 'Pelanggan Umum');
                $medName = $medicine->name ?? 'Obat';
                $origCode = $findcode->transaction_code ?? '-';
                $viaLabel = $refundAccount->account_type === 'kas_apotek'
                    ? 'tunai'
                    : ('rekening ' . $refundAccount->name);

                FinancePayment::create([
                    'pharmacy_id' => $returPharmacyId,
                    'medicine_transaction_id' => $transaction->id,
                    'account_id' => $refundAccount->id,
                    'payment_type' => 'RETUR PENJUALAN',
                    'payment_date' => FinanceShift::operationalDate(Carbon::now()) ?? Carbon::now()->toDateString(),
                    'amount' => $refundAmount,
                    'reference_number' => $returCode,
                    'notes' => 'Pengembalian dana retur penjualan (' . $viaLabel . '): ' . $medName . ' (' . $patientName . ' - Struk: ' . $origCode . ')',
                    'created_by' => $pinActor->id,
                ]);

                $refundAccount->decrement('balance', $refundAmount);

                Cache::forget('finance_stats_summary_branch_' . $returPharmacyId . '_' . $returPharmacyId);
                Cache::forget('finance_stats_summary');
            }

            DB::commit();

            $actorName = $pinActor->name ?: ($pinActor->username ?? 'User');
            $newRemainingQty = max(0, $remainingQty - (float) $request->qty_retur);
            return response()->json([
                'success' => true,
                'message' => $newRemainingQty <= 0
                    ? "Retur berhasil disimpan oleh {$actorName}. Seluruh quantity obat ini telah selesai diretur dan dikunci."
                    : "Retur berhasil disimpan oleh {$actorName}. Sisa quantity yang dapat diretur: {$newRemainingQty}.",
                'remaining_qty' => $newRemainingQty,
                'is_locked' => ($newRemainingQty <= 0),
                'retur_code' => $this->generateReturCode(), // next retur code
                'actor' => [
                    'id' => $pinActor->id,
                    'name' => $actorName,
                ],
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            
            \Log::error('Retur Error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan retur: ' . $e->getMessage(),
            ], 500);
        }
    }
    public function getBatchesByMedicine(Request $request)
    {
        $request->validate([
            'medicine_id' => 'required|integer',
            'transaction_id' => 'required|integer',
        ]);

        $medicine_id = $request->medicine_id;
        $sale = MedicineTransactions::findOrFail($request->transaction_id);
        $pharmacyId = (int) $sale->pharmacy_id;
        $counterPharmacyId = isWarehousePharmacy((int) $pharmacyId) ? 1 : (int) $pharmacyId;

        $transfers = MedicineTransferItems::join('batches', 'medicine_transfer_items.batches_id', '=', 'batches.id')
            ->leftJoin('etalases', 'medicine_transfer_items.etalases_id', '=', 'etalases.id')
            ->where('batches.medicine_id', $medicine_id)
            ->where('batches.pharmacy_id', $counterPharmacyId)
            ->where('medicine_transfer_items.status', 1)
            ->where(function ($q) {
                $q->whereNull('medicine_transfer_items.source_type')
                    ->orWhere('medicine_transfer_items.source_type', '!=', 'retur_gudang');
            })
            ->orderBy('batches.expired_date', 'asc') // FEFO
            ->select(
                'medicine_transfer_items.id as transfer_id',
                'medicine_transfer_items.qty as counter_stock',
                'batches.id as batch_id',
                'batches.name as batch_name',
                'batches.expired_date',
                'etalases.name as etalase_name'
            )
            ->get();

        $results = [];
        foreach ($transfers as $item) {
            $results[] = [
                'transfer_id' => $item->transfer_id,
                'counter_stock' => $item->counter_stock,
                'batch_id' => $item->batch_id,
                'batch_name' => $item->batch_name,
                'expired_date' => $this->formatExpiredDateSafe($item->expired_date),
                'etalase_name' => $item->etalase_name ?: 'Etalase Kasir',
                'is_fallback' => false,
            ];
        }

        // Tambahkan opsi Fallback Non-Batch (Penyesuaian Salah Input / Barang Tanpa Stok)
        $results[] = [
            'transfer_id' => 'fallback',
            'counter_stock' => 0,
            'batch_id' => null,
            'batch_name' => 'NON-BATCH (Penyesuaian Salah Input)',
            'expired_date' => '-',
            'etalase_name' => 'Retur Finansial',
            'is_fallback' => true,
        ];

        return response()->json($results);
    }

    /**
     * Format tanggal expired tanpa pernah melempar exception.
     * Data lama ada yang rusak (mis. "2040-01-1107"), jadi jika gagal di-parse
     * tampilkan nilai mentahnya agar endpoint tidak crash (500).
     */
    private function formatExpiredDateSafe($value): string
    {
        if (empty($value) || str_starts_with((string) $value, '0000-00-00')) {
            return '-';
        }

        try {
            return Carbon::parse($value)->format('d/m/Y');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }





    // Retur Order

    public function getBatchesByOrderedMedicine(Request $request)
    {
        $request->validate([
            'medicine_id' => 'required|integer|exists:medicines,id',
        ]);

        $pharmacyId = getActivePharmacyId();
        $targetPharmacyIds = in_array((int) $pharmacyId, [1, 6, 9]) ? [9, 1] : [(int) $pharmacyId];

        // Return batches ordered by active pharmacy first, then latest created.
        // We only return batches with stock > 0 scoped to the active pharmacy/gudang.
        $batches = Batches::where('medicine_id', $request->medicine_id)
            ->where(function ($q) use ($targetPharmacyIds) {
                $q->whereIn('pharmacy_id', $targetPharmacyIds)
                    ->orWhereNull('pharmacy_id');
            })
            ->where('stock', '>', 0)
            ->orderByRaw("CASE WHEN pharmacy_id = ? THEN 0 ELSE 1 END", [$pharmacyId])
            ->orderBy('created_at', 'desc')
            ->get(['id', 'name', 'expired_date', 'stock', 'pharmacy_id']);

        if ($batches->isEmpty()) {
            $batches = Batches::where('medicine_id', $request->medicine_id)
                ->where('stock', '>', 0)
                ->orderByRaw("CASE WHEN pharmacy_id = ? THEN 0 ELSE 1 END", [$pharmacyId])
                ->orderBy('created_at', 'desc')
                ->get(['id', 'name', 'expired_date', 'stock', 'pharmacy_id']);
        }

        return response()->json($batches);
    }

    // ─── 2. Get medicines for a receiving transaction ─────────────────────────────
    public function getReturOrderMedicines(Request $request)
    {
        $transactionCode = $request->transaction_code;

        if (empty($transactionCode)) {
            return response()->json([]);
        }

        $transactionCart = ReceivingItems::with([
            'receiving_details.receiving',
            'order_items.medicines',
        ])
            ->whereHas('receiving_details', function ($q) use ($transactionCode) {
                $q->where('receiving_details_code', $transactionCode)
                    ->orWhere('invoice_number', $transactionCode)
                    ->orWhere('sp_code', $transactionCode)
                    ->orWhereHas('receiving', fn($rq) => $rq->where('code', $transactionCode));
            })
            ->get();

        $result = $transactionCart->map(function ($item) {
            $medicine = $item->order_items->medicines ?? null;
            $receiving = $item->receiving_details->receiving ?? null;
            $orderItem = $item->order_items ?? null;

            $isPack = ($orderItem?->pack == 1);
            $content = (int) ($medicine?->content ?? 1);
            if ($content < 1) $content = 1;

            $packaging = !empty($medicine?->packaging) ? trim($medicine->packaging) : 'BOX';
            $unit = !empty($medicine?->unit) ? trim($medicine->unit) : 'TAB';

            $qtyReceived = (float) ($item->qty_received ?? 0);
            $rawPrice = (float) ($item->raw_price ?: ($medicine?->raw_price ?: ($item->qty_received > 0 ? ($item->total / $item->qty_received) : 0)));

            if ($isPack) {
                $packPrice = $rawPrice;
                $unitPrice = $content > 0 ? round($packPrice / $content, 2) : $packPrice;
                $qtyPack = $qtyReceived;
                $qtyUnit = $qtyReceived * $content;
            } else {
                $unitPrice = $rawPrice;
                $packPrice = round($unitPrice * $content, 2);
                $qtyUnit = $qtyReceived;
                $qtyPack = $content > 1 ? round($qtyReceived / $content, 2) : $qtyReceived;
            }

            // Calculate existing returns for this transaction & medicine
            $alreadyReturnedUnit = (float) ItemsLog::where('transaction_code', $receiving?->code)
                ->where('medicine_id', $medicine?->id)
                ->where('status', 4)
                ->sum('qty');

            $remainingUnit = max(0, $qtyUnit - $alreadyReturnedUnit);
            $remainingPack = $content > 1 ? floor($remainingUnit / $content) : $remainingUnit;

            return [
                'id' => $item->id,
                'medicine_id' => $medicine?->id,
                'code' => $medicine?->code ?? '-',
                'name' => $medicine?->name ?? '-',
                'packaging' => $packaging,
                'unit' => $unit,
                'content' => $content,
                'is_pack' => $isPack,
                'raw_price' => $isPack ? $packPrice : $unitPrice,
                'pack_price' => $packPrice,
                'unit_price' => $unitPrice,
                'qty_received' => $qtyReceived,
                'qty_received_pack' => $qtyPack,
                'qty_received_unit' => $qtyUnit,
                'already_returned_unit' => $alreadyReturnedUnit,
                'remaining_pack' => $remainingPack,
                'remaining_unit' => $remainingUnit,
                'total' => (float) ($item->total ?? 0),
                'receiving_id' => $receiving?->id,
            ];
        });

        return response()->json($result);
    }

    // ─── 3. Search receiving transactions for retur ───────────────────────────────
    public function returOrderdata(Request $request)
    {
        $search = trim((string) $request->search);
        $pharmacyId = getActivePharmacyId();
        $targetPharmacyIds = in_array((int) $pharmacyId, [1, 6, 9]) ? [9, 1] : [(int) $pharmacyId];

        $query = ReceivingDetails::query()
            ->with(['receiving', 'receiving_items.order_items.medicines', 'creditor']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('receiving_details_code', 'LIKE', "%{$search}%")
                    ->orWhere('invoice_number', 'LIKE', "%{$search}%")
                    ->orWhere('sp_code', 'LIKE', "%{$search}%")
                    ->orWhereHas('creditor', fn($cq) => $cq->where('name', 'LIKE', "%{$search}%"))
                    ->orWhereHas('receiving', fn($rq) => $rq->where('code', 'LIKE', "%{$search}%"));
            });
        }

        $data = $query->whereHas('receiving', function ($q) use ($targetPharmacyIds) {
            $q->where('status', '>=', 1)
                ->whereIn('pharmacy_id', $targetPharmacyIds);
        })
        ->orderByDesc('id')
        ->paginate(10);

        $data->getCollection()->transform(function ($item) {
            $finalPrice = $item->receiving_items->sum('total');

            return [
                'transaction_code' => $item->receiving_details_code ?: ($item->receiving?->code ?: $item->invoice_number),
                'invoice_number' => $item->invoice_number,
                'name' => $item->creditor->name ?? '-',
                'final_price' => $finalPrice,
            ];
        });

        return response()->json($data);
    }

    // ─── 4. Save retur item (AJAX-ready, returns JSON, fixes stock-check order) ───
    public function returOrderItems(Request $request)
    {
        // ── Normalize numeric inputs to handle string formatting (Rp, dots, commas) ──
        if ($request->has('total_retur')) {
            $rawTotal = (string) $request->total_retur;
            $rawTotal = str_ireplace(['rp', 'rp.', ' '], '', $rawTotal);
            if (substr_count($rawTotal, '.') > 1) {
                $rawTotal = str_replace('.', '', $rawTotal);
            } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $rawTotal)) {
                $rawTotal = str_replace('.', '', $rawTotal);
            } elseif (str_contains($rawTotal, ',') && str_contains($rawTotal, '.')) {
                $rawTotal = str_replace('.', '', $rawTotal);
                $rawTotal = str_replace(',', '.', $rawTotal);
            } elseif (str_contains($rawTotal, ',')) {
                $rawTotal = str_replace(',', '.', $rawTotal);
            }
            $request->merge(['total_retur' => is_numeric($rawTotal) ? (float) $rawTotal : $rawTotal]);
        }

        if ($request->has('qty_retur')) {
            $rawQty = str_replace([' ', ','], ['', '.'], (string) $request->qty_retur);
            $request->merge(['qty_retur' => is_numeric($rawQty) ? (float) $rawQty : $rawQty]);
        }

        if ($request->has('old_qty')) {
            $rawOldQty = str_replace([' ', ','], ['', '.'], (string) $request->old_qty);
            $request->merge(['old_qty' => is_numeric($rawOldQty) ? (float) $rawOldQty : $rawOldQty]);
        }

        $request->validate([
            'transaction_id' => 'required|integer',
            'medicine_id'    => 'required|integer',
            'batch_id'       => 'required|integer|exists:batches,id',
            'retur_type'     => 'nullable|string|in:packaging,unit',
            'qty_retur'      => 'required|numeric|min:0.01',
            'total_retur'    => 'required|numeric|min:0',
            'old_qty'        => 'required|numeric',
        ], [
            'total_retur.required' => 'Total retur wajib diisi.',
            'total_retur.numeric'  => 'Total retur harus berupa angka.',
            'qty_retur.required'   => 'Qty retur wajib diisi.',
            'qty_retur.numeric'    => 'Qty retur harus berupa angka.',
            'qty_retur.min'        => 'Qty retur minimal 0.01.',
            'batch_id.required'    => 'Batch obat wajib dipilih.',
            'batch_id.exists'      => 'Batch obat tidak valid.',
        ]);

        DB::beginTransaction();

        try {
            $findcode = Receiving::find($request->transaction_id);
            if (!$findcode) {
                $detail = ReceivingDetails::with('receiving')->find($request->transaction_id);
                $findcode = $detail?->receiving;
            }
            if (!$findcode) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Transaksi penerimaan tidak ditemukan.',
                ], 404);
            }
            $now = Carbon::now()->format('Y-m-d');

            // Lock medicine and batch rows to prevent race conditions
            $medicine = Medicines::where('id', $request->medicine_id)
                ->lockForUpdate()
                ->firstOrFail();

            $batch = Batches::where('id', $request->batch_id)
                ->lockForUpdate()
                ->firstOrFail();

            $content = (int) ($medicine->content ?? 1);
            if ($content < 1) $content = 1;

            $returType = $request->input('retur_type', 'unit');
            $qtyInput = (float) $request->qty_retur;

            if ($returType === 'packaging') {
                $actualDeduct = $qtyInput * $content;
            } else {
                $actualDeduct = $qtyInput;
            }

            // ── Stock check BEFORE any decrement ──
            if ($medicine->stock < $actualDeduct) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Stok obat tidak mencukupi untuk diretur (stok saat ini: ' . $medicine->stock . ' ' . $medicine->unit . ', dibutuhkan: ' . $actualDeduct . ' ' . $medicine->unit . ').',
                ], 422);
            }

            if ($batch->stock < $actualDeduct) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Stok batch ' . $batch->name . ' tidak mencukupi untuk diretur (stok batch: ' . $batch->stock . ' ' . $medicine->unit . ', dibutuhkan: ' . $actualDeduct . ' ' . $medicine->unit . ').',
                ], 422);
            }

            $qty_before = $medicine->stock;

            // Decrement both medicine stock and batch stock
            $medicine->decrement('stock', $actualDeduct);
            $batch->decrement('stock', $actualDeduct);

            // Also decrement MedicineTransferItems if present in outlet pharmacy
            $transferItem = MedicineTransferItems::where('batches_id', $batch->id)->first();
            if ($transferItem && $transferItem->qty >= $actualDeduct) {
                $transferItem->decrement('qty', $actualDeduct);
            }

            // Write items log (Retur Pembelian status = 4)
            ItemsLog::create([
                'transaction_code' => $findcode->code,
                'code'             => $this->generateItemsLogCode(),
                'type'             => 'RT',
                'medicine_id'      => $request->medicine_id,
                'qty'              => $actualDeduct, // Disimpan dalam satuan fisik eceran agar kartu stok persediaan akurat!
                'qty_before'       => $qty_before,
                'qty_after'        => $qty_before - $actualDeduct,
                'total'            => $request->total_retur,
                'date'             => $now,
                'status'           => 4,
                'batches_id'       => $batch->id,
                'user_id'          => auth()->user()->id,
            ]);

            DB::commit();

            $unitName = $medicine->unit ?: 'satuan';
            $packName = $medicine->packaging ?: 'kemasan';
            $desc = $returType === 'packaging'
                ? "{$qtyInput} {$packName} ({$actualDeduct} {$unitName})"
                : "{$qtyInput} {$unitName}";

            return response()->json([
                'status'     => 'success',
                'message'    => "Retur pembelian sebanyak {$desc} berhasil disimpan.",
                'retur_code' => $this->generateReturOrderCode(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal menyimpan retur: ' . $e->getMessage(),
            ], 500);
        }
    }
}

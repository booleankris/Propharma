<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Batches;
use App\Models\Creditor;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\ItemsLog;
use App\Models\Medicines;
use App\Models\MedicineTransferItems;
use App\Models\Pharmacies;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\ReceivingDetails;
use App\Models\ReturnPolicy;
use App\Support\ReceivingInvoiceTotals;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseReturnController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            $allowedRoles = ['administrator', 'General Manager', 'Gudang PMI', 'Koordinator', 'koordinator'];
            $hasAccess = $user && hasFeatureAccess('finance.return_policy', $allowedRoles, $user);
            if (!$hasAccess) {
                abort(403, 'Akses ditolak: Input Data Retur / Monitoring Retur Beli hanya dapat diakses oleh role yang memiliki izin.');
            }
            return $next($request);
        });
    }

    protected function getBranchContext(): array
    {
        $activePharmacyId = function_exists('getActivePharmacyId') ? getActivePharmacyId() : 1;
        $activePharmacy = Pharmacies::find($activePharmacyId);
        if (!$activePharmacy) {
            $activePharmacy = Pharmacies::first();
        }

        $user = auth()->user();
        $isHoOrAdmin = $user && hasFeatureAccess('branch.switch_and_filter', ['HO', 'administrator', 'General Manager', 'Koordinator', 'koordinator'], $user);

        $branches = [];
        if ($isHoOrAdmin) {
            $branches = Pharmacies::whereIn('id', [1, 9, 2, 3, 4, 5])
                ->orderByRaw('CASE id WHEN 1 THEN 1 WHEN 9 THEN 2 WHEN 2 THEN 3 WHEN 3 THEN 4 WHEN 4 THEN 5 WHEN 5 THEN 6 ELSE 7 END')
                ->get(['id', 'name']);
        }

        return [
            'activePharmacy' => $activePharmacy ? [
                'id' => $activePharmacy->id,
                'name' => $activePharmacy->name,
            ] : [
                'id' => $activePharmacyId,
                'name' => 'Apotek Cabang',
            ],
            'branches' => $branches,
            'canSwitchBranch' => $isHoOrAdmin,
        ];
    }

    /**
     * Tentukan filter cabang untuk monitoring / export retur beli.
     * - User HO/Admin/GM/Koordinator boleh memilih cabang via ?branch=<id> atau ?branch=all.
     * - User lain selalu dikunci ke cabang aktifnya.
     * Return null berarti semua cabang.
     */
    protected function resolveBranchFilter(Request $request, ?array $branchContext = null): ?int
    {
        $branchContext = $branchContext ?? $this->getBranchContext();
        $activeId = (int) ($branchContext['activePharmacy']['id'] ?? 0);

        if (!empty($branchContext['canSwitchBranch']) && $request->filled('branch')) {
            $branch = (string) $request->input('branch');
            if ($branch === 'all') {
                return null;
            }
            $allowedIds = collect($branchContext['branches'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->all();
            if (in_array((int) $branch, $allowedIds, true)) {
                return (int) $branch;
            }
        }

        return $activeId > 0 ? $activeId : null;
    }

    /**
     * Normalisasi nama pabrik untuk pencocokan toleran terhadap simbol/spasi/tanda kurung
     */
    protected function normalizeFactoryName(?string $str): string
    {
        if (!$str) return '';
        $str = strtoupper(trim($str));
        $str = preg_replace('/\([^)]+\)/', '', $str);
        $str = preg_replace('/[^A-Z0-9]/', '', $str);
        return $str ?: '';
    }

    /**
     * Cari aturan ketentuan retur berdasarkan PBF dan Pabrik
     */
    protected function findReturnPolicy(?string $creditorCode, $factoryId, ?string $factoryName, $preloadedPolicies = null)
    {
        if (!$creditorCode) return null;

        $policies = $preloadedPolicies !== null
            ? $preloadedPolicies
            : ReturnPolicy::where('creditor_code', $creditorCode)->get();

        // 1. Cek pencocokan langsung berdasarkan factory_id
        if ($factoryId) {
            foreach ($policies as $p) {
                if ($p->factory_id == $factoryId) {
                    return $p;
                }
            }
        }

        // 2. Cek pencocokan nama ternormalisasi
        if ($factoryName) {
            $normF = $this->normalizeFactoryName($factoryName);
            if (!empty($normF)) {
                foreach ($policies as $p) {
                    $normP = $this->normalizeFactoryName($p->factory_name);
                    if (!empty($normP)) {
                        if ($normP === $normF || (strlen($normP) >= 4 && str_contains($normF, $normP)) || (strlen($normF) >= 4 && str_contains($normP, $normF))) {
                            return $p;
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Hitung status kesesuaian ketentuan retur berdasarkan tanggal ED dan aturan Master
     */
    protected function evaluateReturnEligibility($policy, ?string $expiredDateStr): array
    {
        if (!$policy) {
            return [
                'status' => 'unknown',
                'badge' => 'bg-slate-100 text-slate-600 border-slate-200',
                'label' => 'Belum Ada Aturan',
                'message' => 'Kombinasi Pabrik & PBF ini belum diatur di Master Ketentuan Retur.',
                'is_returnable' => null,
                'policy' => null,
            ];
        }

        if (!$policy->is_returnable) {
            return [
                'status' => 'forbidden',
                'badge' => 'bg-rose-100 text-rose-800 border-rose-300',
                'label' => 'No Retur (X)',
                'message' => 'Ketentuan: TIDAK BISA DIRETUR (NO RETUR). ' . ($policy->notes ?: ''),
                'is_returnable' => false,
                'policy' => [
                    'id' => $policy->id,
                    'factory_name' => $policy->factory_name,
                    'is_returnable' => false,
                    'notes' => $policy->notes,
                    'raw_rule' => $policy->raw_rule,
                ],
            ];
        }

        $monthsBefore = $policy->months_before_ed ?? 0;
        $monthsAfter = $policy->months_after_ed ?? 0;

        if (empty($expiredDateStr)) {
            return [
                'status' => 'allowed',
                'badge' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                'label' => "Bisa Retur (H-{$monthsBefore})",
                'message' => "Ketentuan retur: " . ($policy->notes ?: "H-{$monthsBefore} Bulan sebelum ED"),
                'is_returnable' => true,
                'policy' => [
                    'id' => $policy->id,
                    'factory_name' => $policy->factory_name,
                    'is_returnable' => true,
                    'months_before_ed' => $monthsBefore,
                    'months_after_ed' => $monthsAfter,
                    'notes' => $policy->notes,
                    'raw_rule' => $policy->raw_rule,
                ],
            ];
        }

        try {
            $now = Carbon::now()->startOfMonth();
            $ed = Carbon::parse($expiredDateStr)->startOfMonth();
            $diffMonths = $now->diffInMonths($ed, false);

            $policyData = [
                'id' => $policy->id,
                'factory_name' => $policy->factory_name,
                'is_returnable' => true,
                'months_before_ed' => $monthsBefore,
                'months_after_ed' => $monthsAfter,
                'notes' => $policy->notes,
                'raw_rule' => $policy->raw_rule,
            ];

            if ($diffMonths <= $monthsBefore && $diffMonths >= (-1 * $monthsAfter)) {
                return [
                    'status' => 'eligible',
                    'badge' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                    'label' => "Sesuai Ketentuan (H-{$monthsBefore})",
                    'message' => "Memenuhi syarat retur: ED " . Carbon::parse($expiredDateStr)->format('m/Y') . " (Sisa {$diffMonths} bln, ketentuan H-{$monthsBefore})",
                    'is_returnable' => true,
                    'policy' => $policyData,
                ];
            } elseif ($diffMonths > $monthsBefore) {
                return [
                    'status' => 'too_early',
                    'badge' => 'bg-amber-100 text-amber-800 border-amber-300',
                    'label' => "Belum Periode (H-{$monthsBefore})",
                    'message' => "ED masih {$diffMonths} bulan lagi. Ketentuan retur adalah H-{$monthsBefore} bulan sebelum ED.",
                    'is_returnable' => true,
                    'policy' => $policyData,
                ];
            } else {
                return [
                    'status' => 'expired_passed',
                    'badge' => 'bg-rose-100 text-rose-800 border-rose-300',
                    'label' => 'Lewat Batas Retur',
                    'message' => "Sudah melewati batas waktu retur (H+{$monthsAfter} bulan setelah ED).",
                    'is_returnable' => true,
                    'policy' => $policyData,
                ];
            }
        } catch (\Exception $e) {
            return [
                'status' => 'allowed',
                'badge' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                'label' => "Bisa Retur",
                'message' => $policy->notes ?: "Bisa retur",
                'is_returnable' => true,
                'policy' => null,
            ];
        }
    }

    public function index(Request $request)
    {
        $search = trim((string) ($request->input('search') ?? ''));
        $creditorFilter = $request->input('creditor_code');
        $statusFilter = $request->input('status');
        $reasonFilter = $request->input('reason');
        $perPage = (int) $request->input('per_page', 25);

        $branchContext = $this->getBranchContext();
        $branchFilter = $this->resolveBranchFilter($request, $branchContext);

        // Query item-level rows to match exact format in Excel monitoring
        $itemsQuery = PurchaseReturnItem::with(['purchaseReturn.creditor', 'purchaseReturn.pharmacy:id,name', 'medicine.factory'])
            ->join('purchase_returns', 'purchase_return_items.purchase_return_id', '=', 'purchase_returns.id')
            ->select('purchase_return_items.*')
            ->orderBy('purchase_returns.created_at', 'desc')
            ->orderBy('purchase_return_items.id', 'desc');

        if ($branchFilter) {
            $itemsQuery->where('purchase_returns.pharmacy_id', $branchFilter);
        }

        if ($search !== '') {
            $itemsQuery->where(function ($q) use ($search) {
                $q->where('purchase_return_items.medicine_name', 'LIKE', "%{$search}%")
                    ->orWhere('purchase_return_items.batch_number', 'LIKE', "%{$search}%")
                    ->orWhere('purchase_returns.invoice_number', 'LIKE', "%{$search}%")
                    ->orWhere('purchase_returns.return_no', 'LIKE', "%{$search}%")
                    ->orWhereHas('purchaseReturn.creditor', function ($cq) use ($search) {
                        $cq->where('name', 'LIKE', "%{$search}%")
                            ->orWhere('code', 'LIKE', "%{$search}%");
                    });
            });
        }

        if (!empty($creditorFilter)) {
            $itemsQuery->where('purchase_returns.creditor_code', $creditorFilter);
        }

        if (!empty($statusFilter)) {
            if (in_array($statusFilter, ['diajukan', 'dikonfirmasi', 'sudah_diambil', 'sudah_potong', 'barang_kembali_pmi'], true)) {
                $itemsQuery->where('purchase_return_items.status', $statusFilter);
            } elseif ($statusFilter === 'belum_potong') {
                $itemsQuery->where('purchase_return_items.status', '!=', 'sudah_potong');
            } elseif ($statusFilter === 'sudah_ambil') {
                $itemsQuery->where(function ($q) {
                    $q->where('purchase_return_items.status', 'sudah_diambil')
                      ->orWhereNotNull('purchase_return_items.pickup_date');
                });
            } elseif ($statusFilter === 'belum_ambil') {
                $itemsQuery->where(function ($q) {
                    $q->where('purchase_return_items.status', '!=', 'sudah_diambil')
                      ->whereNull('purchase_return_items.pickup_date');
                });
            }
        }

        if (!empty($reasonFilter)) {
            $reasonAliases = [
                'ED DEKAT' => ['ED DEKAT', 'ED'],
                'Barang Rusak' => ['Barang Rusak', 'RUSAK'],
                'Salah Barang' => ['Salah Barang', 'SALAH KIRIM', 'SALAH BARANG'],
                'Salah Pesan' => ['Salah Pesan', 'SALAH PESAN'],
                'Recall' => ['Recall', 'RECALL'],
                'Retur Pabrik' => ['Retur Pabrik', 'RETUR PABRIK'],
                'Double' => ['Double', 'TERDOUBLE', 'DOUBLE'],
                'dlsbnya' => ['dlsbnya', 'OVERSTOCK', 'LAINNYA', 'LAIN-LAIN'],
            ];

            if (isset($reasonAliases[$reasonFilter])) {
                $itemsQuery->whereIn('purchase_return_items.reason', $reasonAliases[$reasonFilter]);
            } else {
                $itemsQuery->where('purchase_return_items.reason', $reasonFilter);
            }
        }

        $items = $itemsQuery->paginate($perPage)->withQueryString();

        // Preload policies for creditors in current page
        $usedCreditorCodes = $items->pluck('purchaseReturn.creditor_code')->filter()->unique()->values()->all();
        $creditorPolicies = ReturnPolicy::whereIn('creditor_code', $usedCreditorCodes)->get()->groupBy('creditor_code');

        $items->getCollection()->transform(function ($item) use ($creditorPolicies) {
            $creditorCode = $item->purchaseReturn ? $item->purchaseReturn->creditor_code : null;
            $factoryId = $item->medicine ? $item->medicine->factory_id : null;
            $factoryName = $item->medicine && $item->medicine->factory ? $item->medicine->factory->name : null;

            $policies = $creditorCode && isset($creditorPolicies[$creditorCode]) ? $creditorPolicies[$creditorCode] : collect();
            $policy = $this->findReturnPolicy($creditorCode, $factoryId, $factoryName, $policies);
            $evaluation = $this->evaluateReturnEligibility($policy, $item->expired_date);

            $item->factory_name = $factoryName;
            $item->return_policy_info = $evaluation;
            $item->formatted_expired_date = $item->expired_date ? Carbon::parse($item->expired_date)->format('d/m/Y') : '-';
            $item->formatted_invoice_date = ($item->purchaseReturn && $item->purchaseReturn->invoice_date) ? Carbon::parse($item->purchaseReturn->invoice_date)->format('d/m/Y') : '-';
            $item->formatted_status_date = $item->status_date ? Carbon::parse($item->status_date)->format('d/m/Y') : ($item->created_at ? $item->created_at->format('d/m/Y') : '-');
            $item->formatted_pickup_date = $item->pickup_date ? Carbon::parse($item->pickup_date)->format('d/m/Y') : null;
            $item->formatted_confirmed_date = $item->confirmed_date ? Carbon::parse($item->confirmed_date)->format('d/m/Y') : null;
            return $item;
        });

        // Metrik Monitoring (Dioptimalkan dalam 1 query agregasi tunggal untuk efisiensi jutaan data)
        $metrics = PurchaseReturnItem::join('purchase_returns', 'purchase_return_items.purchase_return_id', '=', 'purchase_returns.id')
            ->when($branchFilter, fn ($q) => $q->where('purchase_returns.pharmacy_id', $branchFilter))
            ->selectRaw('
                COUNT(*) as total_items,
                COALESCE(SUM(purchase_return_items.subtotal), 0) as total_value,
                COUNT(CASE WHEN purchase_return_items.status = "diajukan" OR purchase_return_items.status IS NULL THEN 1 END) as diajukan_count,
                COUNT(CASE WHEN purchase_return_items.status = "dikonfirmasi" THEN 1 END) as dikonfirmasi_count,
                COUNT(CASE WHEN purchase_return_items.status = "sudah_diambil" THEN 1 END) as sudah_diambil_count,
                COUNT(CASE WHEN purchase_return_items.status = "sudah_potong" THEN 1 END) as sudah_potong_count,
                COUNT(CASE WHEN purchase_return_items.status = "barang_kembali_pmi" THEN 1 END) as pmi_count
            ')->first();

        $totalItemsCount = (int) ($metrics->total_items ?? 0);
        $totalReturValue = (float) ($metrics->total_value ?? 0);
        $diajukanCount = (int) ($metrics->diajukan_count ?? 0);
        $dikonfirmasiCount = (int) ($metrics->dikonfirmasi_count ?? 0);
        $sudahDiambilCount = (int) ($metrics->sudah_diambil_count ?? 0);
        $sudahPotongCount = (int) ($metrics->sudah_potong_count ?? 0);
        $pmiCount = (int) ($metrics->pmi_count ?? 0);

        $creditors = Creditor::select('code', 'name')
            ->whereNotNull('code')
            ->where('code', '!=', '')
            ->orderBy('name')
            ->get();

        $activeTab = $request->query('tab', 'monitoring');

        $approachingFilters = [
            'search' => $request->query('approaching_search', ''),
            'creditor_code' => $request->query('approaching_creditor', ''),
            'urgency' => $request->query('approaching_urgency', ''),
        ];

        $alertService = new \App\Services\Finance\PurchaseReturnAlertService();
        $approachingResult = $alertService->getApproachingReturns($branchFilter ?? 0, $approachingFilters, 25);

        $viewData = [
            'activeTab' => $activeTab,
            'items' => $items,
            'filters' => [
                'search' => $search,
                'creditor_code' => $creditorFilter,
                'status' => $statusFilter,
                'reason' => $reasonFilter,
                'per_page' => $perPage,
                'branch' => $branchFilter ? (string) $branchFilter : 'all',
            ],
            'stats' => [
                'total_items' => $totalItemsCount,
                'total_value' => $totalReturValue,
                'diajukan' => $diajukanCount,
                'dikonfirmasi' => $dikonfirmasiCount,
                'sudah_diambil' => $sudahDiambilCount,
                'sudah_potong' => $sudahPotongCount,
                'barang_kembali_pmi' => $pmiCount,
                'approaching_count' => $approachingResult['stats']['total_count'] ?? 0,
                'eligible_count' => $approachingResult['stats']['eligible_count'] ?? 0,
            ],
            'approachingItems' => $approachingResult['data'],
            'approachingStats' => $approachingResult['stats'],
            'approachingFilters' => $approachingFilters,
            'creditors' => $creditors,
            'branchContext' => $branchContext,
        ];

        if ($request->header('X-Inertia')) {
            return Inertia::render('Finance/PurchaseReturns', $viewData);
        }

        return view('orders.purchase_returns', $viewData);
    }

    /**
     * Cari faktur penerimaan yang sudah ada di sistem
     */
    public function searchInvoices(Request $request)
    {
        $q = trim($request->input('query', ''));
        if (strlen($q) < 2) {
            return response()->json([]);
        }

        $activePharmacyId = function_exists('getActivePharmacyId') ? getActivePharmacyId() : 0;

        $invoices = ReceivingDetails::with(['creditor'])
            ->whereNotNull('invoice_number')
            ->where('invoice_number', '!=', '')
            ->when($activePharmacyId > 0, function ($query) use ($activePharmacyId) {
                $query->whereHas('receiving', fn ($rq) => $rq->where('pharmacy_id', $activePharmacyId));
            })
            ->where(function ($query) use ($q) {
                $query->where('invoice_number', 'LIKE', "%{$q}%")
                    ->orWhere('receiving_details_code', 'LIKE', "%{$q}%")
                    ->orWhere('creditor_code', 'LIKE', "%{$q}%")
                    ->orWhereHas('creditor', function ($cq) use ($q) {
                        $cq->where('name', 'LIKE', "%{$q}%");
                    });
            })
            ->orderBy('id', 'desc')
            ->limit(20)
            ->get();

        $results = $invoices->map(function ($inv) {
            return [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'receiving_code' => $inv->receiving_details_code,
                'invoice_date' => $inv->invoice_date,
                'creditor_code' => $inv->creditor_code,
                'creditor_name' => $inv->creditor ? $inv->creditor->name : $inv->creditor_code,
            ];
        });

        return response()->json($results);
    }

    /**
     * Cari retur aktif (status != dibatalkan) yang benar-benar milik faktur ini.
     *
     * Ketika receivingDetailId tersedia, retur lain yang tertaut ke receiving_id
     * berbeda (meskipun memiliki nomor faktur identik seperti '1234567') tidak
     * boleh ikut mengunci faktur ini. Pencocokan invoice_number hanya dipakai
     * untuk retur manual/legacy tanpa receiving_id pada PBF & cabang yang sama.
     */
    protected function findExistingReturnedItems(
        ?int $receivingDetailId,
        ?string $invoiceNumber,
        ?string $creditorCode = null,
        ?int $pharmacyId = null
    ) {
        $normalizedInvoice = mb_strtoupper(trim((string) $invoiceNumber));
        $normalizedCreditor = mb_strtoupper(trim((string) $creditorCode));

        $query = DB::table('purchase_return_items')
            ->join('purchase_returns', 'purchase_return_items.purchase_return_id', '=', 'purchase_returns.id')
            ->where('purchase_returns.status', '!=', 'dibatalkan');

        if ($receivingDetailId) {
            $query->where(function ($q) use ($receivingDetailId, $normalizedInvoice, $normalizedCreditor, $pharmacyId) {
                $q->where('purchase_returns.receiving_id', $receivingDetailId);

                if ($normalizedInvoice !== '') {
                    $q->orWhere(function ($legacy) use ($normalizedInvoice, $normalizedCreditor, $pharmacyId) {
                        $legacy->whereNull('purchase_returns.receiving_id')
                            ->whereRaw("UPPER(TRIM(COALESCE(purchase_returns.invoice_number, ''))) = ?", [$normalizedInvoice]);

                        if ($normalizedCreditor !== '') {
                            $legacy->whereRaw("UPPER(TRIM(COALESCE(purchase_returns.creditor_code, ''))) = ?", [$normalizedCreditor]);
                        }
                        if ($pharmacyId) {
                            $legacy->where('purchase_returns.pharmacy_id', $pharmacyId);
                        }
                    });
                }
            });
        } else {
            if ($normalizedInvoice === '') {
                return collect();
            }

            $query->whereRaw("UPPER(TRIM(COALESCE(purchase_returns.invoice_number, ''))) = ?", [$normalizedInvoice]);
            if ($normalizedCreditor !== '') {
                $query->whereRaw("UPPER(TRIM(COALESCE(purchase_returns.creditor_code, ''))) = ?", [$normalizedCreditor]);
            }
            if ($pharmacyId) {
                $query->where('purchase_returns.pharmacy_id', $pharmacyId);
            }
        }

        return $query->get([
            'purchase_return_items.medicine_id',
            'purchase_return_items.medicine_name',
            'purchase_returns.return_no',
        ]);
    }

    /**
     * Ambil rincian obat dari faktur penerimaan
     * Mengunci obat yang sudah pernah diretur untuk faktur ini
     */
    public function getInvoiceItems($id)
    {
        $receivingDetail = ReceivingDetails::with(['creditor', 'receiving'])->findOrFail($id);
        $pharmacyId = (int) ($receivingDetail->receiving?->pharmacy_id ?: (function_exists('getActivePharmacyId') ? getActivePharmacyId() : 9));
        $isWarehouse = function_exists('isWarehousePharmacy') ? isWarehousePharmacy($pharmacyId) : ($pharmacyId === 9);

        $items = DB::table('receiving_items')
            ->leftJoin('batches', 'receiving_items.batches_id', '=', 'batches.id')
            ->leftJoin('medicines as mb', 'batches.medicine_id', '=', 'mb.id')
            ->leftJoin('factories as fb', 'mb.factory_id', '=', 'fb.id')
            ->leftJoin('order_items', 'receiving_items.order_items_id', '=', 'order_items.id')
            ->leftJoin('medicines as mo', 'order_items.medicine_id', '=', 'mo.id')
            ->leftJoin('factories as fo', 'mo.factory_id', '=', 'fo.id')
            ->where('receiving_items.receiving_details_id', $receivingDetail->id)
            ->select(
                'receiving_items.id as ri_id',
                'receiving_items.batch',
                'receiving_items.expired_date',
                'receiving_items.qty_received',
                'receiving_items.qty',
                'receiving_items.raw_price',
                'receiving_items.discount',
                'receiving_items.extra_discount',
                'receiving_items.total',
                'receiving_items.receipt_is_pack',
                'receiving_items.stock_unit_factor',
                'order_items.pack as oi_pack',
                'batches.id as batch_id',
                'batches.stock as current_stock',
                DB::raw('COALESCE(mb.id, mo.id) as medicine_id'),
                DB::raw('COALESCE(mb.name, mo.name) as medicine_name'),
                DB::raw('COALESCE(mb.packaging, mo.packaging) as packaging'),
                DB::raw('COALESCE(mb.unit, mo.unit, "PCS") as stock_unit'),
                DB::raw('COALESCE(NULLIF(mb.content, ""), NULLIF(mo.content, ""), 1) as content'),
                DB::raw('COALESCE(mb.factory_id, mo.factory_id) as factory_id'),
                DB::raw('COALESCE(fb.name, fo.name) as factory_name')
            )
            ->get();

        // Jika batches_id belum tertaut di receiving_items, cocokan batch berdasarkan obat, cabang & nomor batch
        $missingBatchMedIds = $items
            ->filter(fn ($it) => empty($it->batch_id) && !empty($it->medicine_id) && trim((string) ($it->batch ?? '')) !== '' && trim((string) $it->batch) !== '-')
            ->pluck('medicine_id')
            ->unique()
            ->values();

        if ($missingBatchMedIds->isNotEmpty()) {
            $fallbackBatches = Batches::whereIn('medicine_id', $missingBatchMedIds)
                ->where('pharmacy_id', $pharmacyId)
                ->orderByDesc('id')
                ->get(['id', 'medicine_id', 'name', 'stock']);

            $batchLookup = [];
            foreach ($fallbackBatches as $fb) {
                $k = $fb->medicine_id . '|' . mb_strtoupper(trim((string) $fb->name));
                if (!isset($batchLookup[$k])) {
                    $batchLookup[$k] = $fb;
                }
            }

            foreach ($items as $it) {
                if (!empty($it->batch_id) || empty($it->medicine_id)) {
                    continue;
                }
                $batchKey = $it->medicine_id . '|' . mb_strtoupper(trim((string) ($it->batch ?? '')));
                if (isset($batchLookup[$batchKey])) {
                    $it->batch_id = $batchLookup[$batchKey]->id;
                    $it->current_stock = $batchLookup[$batchKey]->stock;
                }
            }
        }

        // Di cabang outlet non-gudang, stok fisik batch disimpan di medicine_transfer_items (bukan batches.stock)
        $outletBatchStocks = collect();
        $resolvedBatchIds = $items->pluck('batch_id')->filter()->unique()->values();
        if (!$isWarehouse && $resolvedBatchIds->isNotEmpty() && Schema::hasTable('medicine_transfer_items')) {
            $transferStockQuery = DB::table('medicine_transfer_items')
                ->whereIn('batches_id', $resolvedBatchIds);
            if (Schema::hasColumn('medicine_transfer_items', 'status')) {
                $transferStockQuery->where('status', 1);
            }
            if (Schema::hasColumn('medicine_transfer_items', 'source_type')) {
                $transferStockQuery->where(function ($q) {
                    $q->whereNull('source_type')->orWhere('source_type', '!=', 'retur_gudang');
                });
            }
            $outletBatchStocks = $transferStockQuery
                ->groupBy('batches_id')
                ->selectRaw('batches_id, SUM(qty) as transfer_stock')
                ->pluck('transfer_stock', 'batches_id');
        }

        $policies = ReturnPolicy::where('creditor_code', $receivingDetail->creditor_code)->get();

        // Preload batch positif lain per obat untuk peringatan & pilihan alih batch saat stok batch faktur kurang
        $itemMedicineIds = $items->pluck('medicine_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $availableBatchesByMed = $this->loadAvailablePositiveBatchesMap($itemMedicineIds, (int) $pharmacyId);

        // Cari obat yang sudah pernah diretur pada faktur penerimaan ini
        $existingReturns = $this->findExistingReturnedItems(
            (int) $receivingDetail->id,
            $receivingDetail->invoice_number,
            $receivingDetail->creditor_code,
            $pharmacyId ?: null
        );

        $returnedMedicineIds = $existingReturns->pluck('medicine_id')->filter()->all();
        $returnedMedicineNames = $existingReturns->pluck('medicine_name')->map(fn($n) => strtoupper(trim($n)))->all();

        $itemsWithPolicy = $items->map(function ($it) use ($receivingDetail, $policies, $returnedMedicineIds, $returnedMedicineNames, $outletBatchStocks, $availableBatchesByMed) {
            $policy = $this->findReturnPolicy($receivingDetail->creditor_code, $it->factory_id, $it->factory_name, $policies);
            $evaluation = $this->evaluateReturnEligibility($policy, $it->expired_date);

            $isAlreadyReturned = ($it->medicine_id && in_array($it->medicine_id, $returnedMedicineIds))
                || in_array(strtoupper(trim($it->medicine_name)), $returnedMedicineNames);

            // Tentukan satuan stok eceran dan kemasan utuh
            $stockUnit = $it->stock_unit ?: 'PCS';
            $content = (int) ($it->stock_unit_factor ?: $it->content ?: 1);
            if ($content < 1) $content = 1;
            $packaging = $it->packaging ?: ($content > 1 ? 'BOX' : $stockUnit);
            $hasPack = ($content > 1 && !empty($packaging));

            // Cek apakah saat penerimaan diterima dalam bentuk kemasan (pack)
            $isReceivedPack = $it->receipt_is_pack !== null ? (bool) $it->receipt_is_pack : (bool) $it->oi_pack;

            // Hitung harga satuan faktur penerimaan (termasuk PPN agar retur langsung memotong tagihan final faktur)
            $qtyReceived = (float) ($it->qty_received ?: $it->qty ?: 1);
            $deductionLineTotal = ReceivingInvoiceTotals::linePayableDeductionTotal($it, $receivingDetail->invoice_ppn);
            $consistentUnitPrice = $qtyReceived > 0 ? round($deductionLineTotal / $qtyReceived, 2) : (float) $it->raw_price;

            // Konversi harga & qty untuk Kemasan vs Eceran
            if ($isReceivedPack && $content > 1) {
                $packPrice = $consistentUnitPrice;
                $pricePerUnit = round($packPrice / $content, 4);
                $qtyReceivedPack = $qtyReceived;
                $qtyReceivedUnit = round($qtyReceived * $content, 2);
                $defaultReturType = 'packaging';
                $defaultUnit = $packaging;
                $defaultPrice = $packPrice;
                $defaultQty = $qtyReceivedPack;
            } else {
                $pricePerUnit = $consistentUnitPrice;
                $packPrice = round($pricePerUnit * $content, 2);
                $qtyReceivedUnit = $qtyReceived;
                $qtyReceivedPack = $content > 1 ? round($qtyReceived / $content, 2) : $qtyReceived;
                $defaultReturType = 'unit';
                $defaultUnit = $stockUnit;
                $defaultPrice = $pricePerUnit;
                $defaultQty = $qtyReceivedUnit;
            }

            // Stok batch saat ini (stok fisik selalu dalam satuan eceran/stockUnit; cabang outlet baca dari medicine_transfer_items)
            $currentStockUnit = ($it->batch_id && $outletBatchStocks->has($it->batch_id))
                ? (float) $outletBatchStocks->get($it->batch_id)
                : (float) ($it->current_stock ?? 0);
            $currentStockPack = $content > 1 ? round($currentStockUnit / $content, 2) : $currentStockUnit;

            return [
                'ri_id' => $it->ri_id,
                'batch' => $it->batch,
                'expired_date' => $it->expired_date,
                'qty_received' => $it->qty_received,
                'qty' => $defaultQty,
                'raw_price' => $it->raw_price,
                'unit_price' => $defaultPrice,
                'total' => $deductionLineTotal,
                'batch_id' => $it->batch_id,
                'current_stock' => $currentStockUnit,
                'current_stock_unit' => $currentStockUnit,
                'current_stock_pack' => $currentStockPack,
                'medicine_id' => $it->medicine_id,
                'medicine_name' => $it->medicine_name,
                'unit' => $defaultUnit,
                'retur_type' => $defaultReturType,
                'stock_unit_factor' => $defaultReturType === 'packaging' ? $content : 1,
                'packaging' => $packaging,
                'stock_unit' => $stockUnit,
                'content' => $content,
                'has_pack' => $hasPack,
                'pack_price' => $packPrice,
                'price_per_unit' => $pricePerUnit,
                'qty_received_pack' => $qtyReceivedPack,
                'qty_received_unit' => $qtyReceivedUnit,
                'factory_id' => $it->factory_id,
                'factory_name' => $it->factory_name,
                'return_policy' => $evaluation,
                'is_already_returned' => $isAlreadyReturned,
                'available_batches' => $availableBatchesByMed[(int) $it->medicine_id] ?? [],
            ];
        });

        return response()->json([
            'invoice' => [
                'id' => $receivingDetail->id,
                'invoice_number' => $receivingDetail->invoice_number,
                'invoice_date' => $receivingDetail->invoice_date,
                'creditor_code' => $receivingDetail->creditor_code,
                'creditor_name' => $receivingDetail->creditor ? $receivingDetail->creditor->name : $receivingDetail->creditor_code,
            ],
            'items' => $itemsWithPolicy,
        ]);
    }

    /**
     * Cari obat dari master medicines untuk custom/manual return
     */
    public function searchMedicines(Request $request)
    {
        $q = trim($request->input('query', ''));
        $creditorCode = $request->input('creditor_code', '');

        if (strlen($q) < 2) {
            return response()->json([]);
        }

        $medicines = Medicines::with(['factory'])
            ->where(function ($query) use ($q) {
                $query->where('name', 'LIKE', "%{$q}%")
                    ->orWhere('code', 'LIKE', "%{$q}%")
                    ->orWhere('barcode', 'LIKE', "%{$q}%");
            })
            ->orderBy('name')
            ->limit(20)
            ->get();

        $policies = $creditorCode ? ReturnPolicy::where('creditor_code', $creditorCode)->get() : collect();
        $targetPharmacyId = function_exists('getActivePharmacyId') ? getActivePharmacyId() : 9;

        $medIds = $medicines->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $availableBatchesByMed = $this->loadAvailablePositiveBatchesMap($medIds, (int) $targetPharmacyId);

        $results = $medicines->map(function ($m) use ($creditorCode, $policies, $availableBatchesByMed) {
            $factoryName = $m->factory ? $m->factory->name : null;
            $policy = $creditorCode ? $this->findReturnPolicy($creditorCode, $m->factory_id, $factoryName, $policies) : null;
            $evaluation = $this->evaluateReturnEligibility($policy, null);

            $stockUnit = $m->unit ?: 'PCS';
            $content = (int) ($m->content ?: 1);
            if ($content < 1) $content = 1;
            $packaging = $m->packaging ?: ($content > 1 ? 'BOX' : $stockUnit);
            $hasPack = ($content > 1);

            $rawPrice = (float) $m->raw_price;
            $packPrice = $rawPrice;
            $pricePerUnit = $hasPack ? round($packPrice / $content, 4) : $packPrice;

            $currentStockUnit = (float) ($m->stock ?? 0);
            $currentStockPack = $hasPack ? round($currentStockUnit / $content, 2) : $currentStockUnit;

            $availableBatches = $availableBatchesByMed[(int) $m->id] ?? [];

            return [
                'id' => $m->id,
                'code' => $m->code,
                'name' => $m->name,
                'unit' => $hasPack ? $packaging : $stockUnit,
                'retur_type' => $hasPack ? 'packaging' : 'unit',
                'stock_unit_factor' => $hasPack ? $content : 1,
                'packaging' => $packaging,
                'stock_unit' => $stockUnit,
                'content' => $content,
                'has_pack' => $hasPack,
                'raw_price' => $rawPrice,
                'pack_price' => $packPrice,
                'price_per_unit' => $pricePerUnit,
                'current_stock' => $currentStockUnit,
                'current_stock_unit' => $currentStockUnit,
                'current_stock_pack' => $currentStockPack,
                'factory_id' => $m->factory_id,
                'factory_name' => $factoryName,
                'return_policy' => $evaluation,
                'available_batches' => $availableBatches,
            ];
        });

        return response()->json($results);
    }

    /**
     * Ambil daftar batch bersaldo positif (> 0) per medicine_id untuk Gudang (batches.stock)
     * maupun cabang outlet (agregasi medicine_transfer_items.qty).
     *
     * @param array<int> $medicineIds
     * @return array<int, array<int, array{id: int, name: string, expired_date: ?string, stock: float}>>
     */
    protected function loadAvailablePositiveBatchesMap(array $medicineIds, int $pharmacyId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $medicineIds))));
        if (empty($ids) || $pharmacyId <= 0) {
            return [];
        }

        $isWarehouse = function_exists('isWarehousePharmacy') ? isWarehousePharmacy($pharmacyId) : ($pharmacyId === 9);
        $map = [];

        if ($isWarehouse) {
            $rows = Batches::whereIn('medicine_id', $ids)
                ->where(function ($q) use ($pharmacyId) {
                    $q->where('pharmacy_id', $pharmacyId)
                        ->orWhereNull('pharmacy_id');
                })
                ->orderByRaw('CASE WHEN expired_date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('expired_date', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'medicine_id', 'name', 'expired_date', 'stock']);

            foreach ($rows as $b) {
                $qty = (float) str_replace(',', '.', trim((string) ($b->stock ?? '0')));
                if ($qty <= 0) {
                    continue;
                }
                $map[(int) $b->medicine_id][] = [
                    'id' => (int) $b->id,
                    'name' => (string) $b->name,
                    'expired_date' => $b->expired_date ? Carbon::parse($b->expired_date)->format('Y-m-d') : null,
                    'stock' => round($qty, 3),
                ];
            }

            return $map;
        }

        if (!Schema::hasTable('medicine_transfer_items')) {
            return [];
        }

        $query = DB::table('medicine_transfer_items as mti')
            ->join('batches as b', 'b.id', '=', 'mti.batches_id')
            ->whereIn('b.medicine_id', $ids)
            ->where('b.pharmacy_id', $pharmacyId);
        if (Schema::hasColumn('medicine_transfer_items', 'status')) {
            $query->where('mti.status', 1);
        }
        if (Schema::hasColumn('medicine_transfer_items', 'source_type')) {
            $query->where(function ($q) {
                $q->whereNull('mti.source_type')->orWhere('mti.source_type', '!=', 'retur_gudang');
            });
        }

        $rows = $query
            ->groupBy('b.id', 'b.medicine_id', 'b.name', 'b.expired_date')
            ->havingRaw('SUM(mti.qty) > 0')
            ->orderByRaw('CASE WHEN b.expired_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('b.expired_date', 'asc')
            ->orderBy('b.id', 'asc')
            ->selectRaw('b.id, b.medicine_id, b.name, b.expired_date, SUM(mti.qty) as stock_qty')
            ->get();

        foreach ($rows as $b) {
            $map[(int) $b->medicine_id][] = [
                'id' => (int) $b->id,
                'name' => (string) $b->name,
                'expired_date' => $b->expired_date ? Carbon::parse($b->expired_date)->format('Y-m-d') : null,
                'stock' => round((float) $b->stock_qty, 3),
            ];
        }

        return $map;
    }

    /**
     * Simpan input retur pembelian baru (Bisa custom/manual atau dari faktur sistem)
     * Mengunci 1 faktur 1 obat hanya bisa dikembalikan 1 kali
     * Retur langsung berstatus 'dikonfirmasi' dan stok otomatis dipotong saat disimpan.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'invoice_number' => 'required|string|max:100',
            'invoice_date' => 'nullable|date',
            'received_date' => 'nullable|date',
            'creditor_code' => 'required|exists:creditors,code',
            'receiving_id' => 'nullable|integer',
            'source' => 'nullable|string|in:invoice,manual',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.medicine_id' => 'nullable|integer',
            'items.*.batch_id' => 'nullable|integer',
            'items.*.medicine_name' => 'required|string|max:255',
            'items.*.unit' => 'nullable|string|max:50',
            'items.*.retur_type' => 'nullable|string|in:packaging,unit',
            'items.*.stock_unit_factor' => 'nullable|integer|min:1',
            'items.*.batch_number' => 'nullable|string|max:100',
            'items.*.expired_date' => 'nullable|date',
            'items.*.qty' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.reason' => 'nullable|string|max:100',
            'items.*.pickup_date' => 'nullable|date',
            'items.*.deduction_note' => 'nullable|string|max:255',
        ]);

        $invoiceNumber = trim($validated['invoice_number']);
        $source = $validated['source'] ?? null;
        $receivingId = $validated['receiving_id'] ?? null;
        $isFromReceiving = false;
        if ($source === 'invoice') {
            $isFromReceiving = true;
        } elseif ($source === 'manual') {
            $isFromReceiving = false;
        } else {
            // Fallback jika flag source tidak dikirim secara eksplisit
            $isFromReceiving = !empty($receivingId);
        }

        $activePharmacyId = function_exists('getActivePharmacyId') ? getActivePharmacyId() : 1;
        $receivingDetail = !empty($receivingId)
            ? ReceivingDetails::with('receiving')->find($receivingId)
            : null;
        $targetPharmacyId = (int) ($receivingDetail?->receiving?->pharmacy_id ?: $activePharmacyId);

        // Kunci jika obat sudah pernah diajukan retur pada faktur penerimaan yang sama
        $existingReturns = $this->findExistingReturnedItems(
            $receivingDetail?->id ?? ($receivingId ? (int) $receivingId : null),
            $invoiceNumber,
            $validated['creditor_code'] ?? null,
            $targetPharmacyId ?: null
        );

        $existingMedIds = $existingReturns->pluck('medicine_id')->filter()->all();
        $existingMedNames = $existingReturns->pluck('medicine_name')->map(fn($n) => strtoupper(trim($n)))->all();

        $medIds = collect($validated['items'])->pluck('medicine_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $medsById = !empty($medIds) ? Medicines::whereIn('id', $medIds)->get()->keyBy('id') : collect();
        $deductPharmacyId = (int) $activePharmacyId;
        $availableBatchesByMed = $this->loadAvailablePositiveBatchesMap($medIds, $deductPharmacyId);
        $plannedQtyPerPosBatch = [];

        foreach ($validated['items'] as $it) {
            $mId = !empty($it['medicine_id']) ? (int) $it['medicine_id'] : null;
            $mName = strtoupper(trim($it['medicine_name']));
            if (($mId && in_array($mId, $existingMedIds)) || in_array($mName, $existingMedNames)) {
                $dupMsg = "Obat '{$it['medicine_name']}' sudah pernah di-input retur pada faktur '{$invoiceNumber}'. Dalam 1 faktur, 1 obat hanya bisa dikembalikan 1 kali.";
                return $this->jsonOrBackError($request, ['items' => [$dupMsg]], $dupMsg);
            }

            $med = $mId ? $medsById->get($mId) : null;
            $batchId = !empty($it['batch_id']) ? (int) $it['batch_id'] : null;
            $batchName = (!empty($it['batch_number']) && trim((string) $it['batch_number']) !== '-')
                ? trim((string) $it['batch_number'])
                : '';

            if ($med && ($batchId || $batchName !== '')) {
                [, $factor] = $this->resolveReturnItemTypeAndFactor($it, $med);
                $qtyBase = round((float) $it['qty'] * $factor, 3);
                $posBatches = collect($availableBatchesByMed[$med->id] ?? []);

                if ($posBatches->isNotEmpty() && $qtyBase > 0) {
                    $matchedPos = $posBatches->first(function ($b) use ($batchId, $batchName) {
                        if ($batchId && (int) $b['id'] === $batchId) {
                            return $batchName === '' || strcasecmp(trim((string) $b['name']), $batchName) === 0;
                        }
                        return $batchName !== '' && strcasecmp(trim((string) $b['name']), $batchName) === 0;
                    });

                    $posKey = $matchedPos ? (int) $matchedPos['id'] : null;
                    $alreadyPlanned = $posKey ? ($plannedQtyPerPosBatch[$posKey] ?? 0.0) : 0.0;
                    $selectedStock = $matchedPos ? max(0.0, round((float) $matchedPos['stock'] - $alreadyPlanned, 3)) : 0.0;
                    if (($selectedStock + 0.0001) < $qtyBase) {
                        $posAlts = $posBatches->filter(function ($b) use ($matchedPos, $plannedQtyPerPosBatch) {
                            if ($matchedPos && (int) $b['id'] === (int) $matchedPos['id']) {
                                return false;
                            }
                            $rem = (float) $b['stock'] - ($plannedQtyPerPosBatch[(int) $b['id']] ?? 0.0);
                            return $rem > 0.0001;
                        })->map(function ($b) use ($plannedQtyPerPosBatch) {
                            $b['stock'] = round((float) $b['stock'] - ($plannedQtyPerPosBatch[(int) $b['id']] ?? 0.0), 3);
                            return $b;
                        });
                        $hasEnoughAlt = $posAlts->contains(fn ($b) => ((float) $b['stock'] + 0.0001) >= $qtyBase);
                        $emptyWithPositiveAlt = ($selectedStock <= 0.0001) && $posAlts->isNotEmpty();

                        if ($posAlts->isNotEmpty() && ($hasEnoughAlt || $emptyWithPositiveAlt)) {
                            $displayBatch = $batchName !== '' ? $batchName : ($matchedPos['name'] ?? "#{$batchId}");
                            $stockUnit = $med->unit ?: 'PCS';
                            $altSummary = $posAlts->take(3)
                                ->map(fn ($b) => "{$b['name']} (" . $this->formatStockNumber((float) $b['stock']) . " {$stockUnit})")
                                ->implode(', ');
                            $selectedStr = $this->formatStockNumber($selectedStock);
                            $qtyBaseStr = $this->formatStockNumber($qtyBase);

                            $batchMsg = "Stok batch '{$displayBatch}' untuk {$it['medicine_name']} hanya tersisa {$selectedStr} {$stockUnit} (retur {$qtyBaseStr} {$stockUnit}), sedangkan masih ada batch bersaldo positif ({$altSummary}). Pilih batch yang stoknya masih tersedia agar tidak membuat stok batch menjadi minus.";
                            return $this->jsonOrBackError($request, ['items' => [$batchMsg]], $batchMsg);
                        }
                    }

                    if ($posKey) {
                        $plannedQtyPerPosBatch[$posKey] = round($alreadyPlanned + $qtyBase, 3);
                    }
                }
            }
        }

        $yearMonth = date('ym');
        $returnNo = $this->generateReturnNo($yearMonth);
        $todayDate = now()->toDateString();

        // Setiap retur pembelian yang diinput langsung berstatus 'dikonfirmasi', tanggal konfirmasi terisi hari ini, dan stok langsung dipotong
        $initialStatus = 'dikonfirmasi';
        $confirmedDate = $todayDate;

        DB::transaction(function () use ($validated, $activePharmacyId, $returnNo, $todayDate, $isFromReceiving, $initialStatus, $confirmedDate, $medsById) {
            $totalAmount = 0;
            foreach ($validated['items'] as $it) {
                $subtotal = (float)$it['qty'] * (float)$it['unit_price'];
                $totalAmount += $subtotal;
            }

            $purchaseReturn = PurchaseReturn::create([
                'return_no' => $returnNo,
                'invoice_number' => $validated['invoice_number'],
                'invoice_date' => $validated['invoice_date'] ?? null,
                'received_date' => $validated['received_date'] ?? null,
                'creditor_code' => $validated['creditor_code'],
                'pharmacy_id' => $activePharmacyId,
                'user_id' => auth()->id(),
                'receiving_id' => $validated['receiving_id'] ?? null,
                'total_amount' => $totalAmount,
                'status' => $initialStatus,
                'status_date' => $todayDate,
                'confirmed_date' => $confirmedDate,
                'notes' => $validated['notes'] ?? null,
                'is_manual' => !$isFromReceiving,
            ]);

            foreach ($validated['items'] as $it) {
                $subtotal = (float)$it['qty'] * (float)$it['unit_price'];
                $med = !empty($it['medicine_id']) ? ($medsById->get((int) $it['medicine_id']) ?? Medicines::find($it['medicine_id'])) : null;
                [$returType, $factor] = $this->resolveReturnItemTypeAndFactor($it, $med);

                $returnItem = PurchaseReturnItem::create([
                    'purchase_return_id' => $purchaseReturn->id,
                    'medicine_id' => $it['medicine_id'] ?? null,
                    'batch_id' => $it['batch_id'] ?? null,
                    'medicine_name' => $it['medicine_name'],
                    'unit' => $it['unit'] ?? 'PCS',
                    'retur_type' => $returType,
                    'stock_unit_factor' => max(1, $factor),
                    'batch_number' => $it['batch_number'] ?? '-',
                    'expired_date' => $it['expired_date'] ?? null,
                    'qty' => $it['qty'],
                    'unit_price' => $it['unit_price'],
                    'subtotal' => $subtotal,
                    'status' => $initialStatus,
                    'status_date' => $todayDate,
                    'confirmed_date' => $confirmedDate,
                    'stock_deducted' => false,
                    'reason' => $it['reason'] ?? 'ED DEKAT',
                    'pickup_date' => $it['pickup_date'] ?? null,
                    'deduction_note' => $it['deduction_note'] ?? null,
                ]);

                // Pengajuan manual juga langsung mengurangi stok agar barang tidak
                // tetap tersedia untuk dijual selama menunggu proses retur ke PBF.
                $returnItem->setRelation('purchaseReturn', $purchaseReturn);
                $this->deductStockForItem($returnItem, $todayDate);
                $returnItem->save();
            }
        });

        $successMsg = 'Data Retur Pembelian berhasil disimpan dan langsung dikonfirmasi (stok telah dipotong).';

        if ($request->wantsJson() || $request->ajax() || $request->isJson() || $request->header('Accept') === 'application/json') {
            return response()->json([
                'success' => true,
                'message' => $successMsg,
            ]);
        }

        return redirect()->back()->with('success', $successMsg);
    }

    /**
     * Resolve retur_type dan faktor konversi ke satuan stok dasar untuk item retur.
     *
     * @return array{0: string, 1: int}
     */
    protected function resolveReturnItemTypeAndFactor(array $it, ?Medicines $med): array
    {
        $content = (int) ($med?->content ?: 1);
        $itUnit = strtoupper(trim((string) ($it['unit'] ?? '')));
        $medPack = strtoupper(trim((string) ($med?->packaging ?? '')));
        $medUnit = strtoupper(trim((string) ($med?->unit ?? '')));

        $returType = $it['retur_type'] ?? 'unit';
        $factor = (int) ($it['stock_unit_factor'] ?? 1);

        if ($returType === 'packaging' && $factor <= 1 && $content > 1) {
            $factor = $content;
        } elseif ($returType === 'unit' && $content > 1) {
            if ($itUnit === $medPack || in_array($itUnit, ['BOX', 'DUS', 'PACK', 'KEMASAN'])) {
                $returType = 'packaging';
                $factor = $content;
            } elseif (!empty($itUnit) && $itUnit !== $medUnit && !in_array($itUnit, ['TAB', 'KAPS', 'CAP', 'PCS', 'BTL', 'VIAL', 'AMP', 'TUBE', 'POT', 'SACHET', 'STRIP'])) {
                $returType = 'packaging';
                $factor = $content;
            } else {
                $factor = 1;
            }
        }

        return [$returType, max(1, $factor)];
    }

    /**
     * Kembalikan response error JSON 422 atau redirect back sesuai jenis request.
     */
    private function jsonOrBackError(Request $request, array $errors, string $message, int $status = 422)
    {
        if ($request->wantsJson() || $request->ajax() || $request->isJson() || $request->header('Accept') === 'application/json') {
            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => $errors,
            ], $status);
        }

        return back()->withErrors($errors);
    }

    /**
     * Format angka stok ringkas untuk pesan error validasi.
     */
    private function formatStockNumber(float $value): string
    {
        $formatted = number_format($value, 2, '.', '');
        return str_contains($formatted, '.') ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }

    /**
     * Generate nomor retur pembelian yang aman dari duplikasi meskipun ada retur yang dihapus.
     */
    protected function generateReturnNo(string $yearMonth): string
    {
        $prefix = "RET-{$yearMonth}/";
        $maxSeq = 0;

        $existingReturnNos = PurchaseReturn::where('return_no', 'LIKE', "{$prefix}%")
            ->pluck('return_no')
            ->merge(
                ItemsLog::where('transaction_code', 'LIKE', "{$prefix}%")
                    ->where('status', 4)
                    ->pluck('transaction_code')
            );

        foreach ($existingReturnNos as $code) {
            if (preg_match('/^RET-' . preg_quote($yearMonth, '/') . '\/(\d+)/', (string) $code, $matches)) {
                $seq = (int) $matches[1];
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        $next = $maxSeq + 1;
        do {
            $candidate = $prefix . str_pad($next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (PurchaseReturn::where('return_no', $candidate)->exists());

        return $candidate;
    }

    /**
     * Generate Kode Items Log (Kartu Stok)
     */
    protected function generateItemsLogCode(): string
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

    /**
     * Resolusi faktor konversi kemasan ke satuan stok fisik dasar.
     * Mengonversi kemasan (misal BOX, DUS, PACK) ke jumlah tablet/pcs/eceran sesuai isi (@content).
     */
    protected function resolveStockFactor(PurchaseReturnItem $item, ?Medicines $med = null): int
    {
        if ($item->retur_type === 'packaging' && (int)$item->stock_unit_factor > 1) {
            return (int) $item->stock_unit_factor;
        }

        $med = $med ?: ($item->medicine ?: Medicines::find($item->medicine_id));
        if (!$med) {
            return max(1, (int) ($item->stock_unit_factor ?: 1));
        }

        $content = (int) ($med->content ?: 1);
        if ($content <= 1) {
            return 1;
        }

        $itUnit = strtoupper(trim((string) ($item->unit ?? '')));
        $medPack = strtoupper(trim((string) ($med->packaging ?? '')));
        $medUnit = strtoupper(trim((string) ($med->unit ?? '')));

        if (!empty($itUnit)) {
            if ($itUnit === $medPack || in_array($itUnit, ['BOX', 'DUS', 'PACK', 'KEMASAN'])) {
                return $content;
            }
            if (!empty($medUnit) && $itUnit !== $medUnit && !in_array($itUnit, ['TAB', 'KAPS', 'CAP', 'PCS', 'BTL', 'VIAL', 'AMP', 'TUBE', 'POT', 'SACHET', 'STRIP'])) {
                return $content;
            }
        }

        if ($item->retur_type === 'packaging') {
            return $content;
        }

        return 1;
    }

    /**
     * Sesuaikan stok etalase (MedicineTransferItems) untuk farmasi outlet non-gudang.
     * Prioritas pemotongan (delta < 0):
     * 1. Potong dari MedicineTransferItems aktif milik batch yang persis cocok (qty > 0).
     * 2. Fallback ke MedicineTransferItems aktif milik obat & cabang yang sama (OPN-* / ED sama / FIFO, qty > 0).
     * 3. Jika stok etalase masih kurang atau belum ada baris etalase, kurangi/buat baris minus pada batch retur
     *    (sama seperti Gudang) agar total STOK ETALASE selalu turun sesuai qty retur dan SALDO AWAL Kartu Stok tidak bergeser.
     */
    protected function adjustOutletTransferStock(?Batches $batch, int $pharmacyId, float $delta): void
    {
        if (!$batch || abs($delta) < 0.0001) {
            return;
        }

        if (function_exists('isWarehousePharmacy') && isWarehousePharmacy($pharmacyId)) {
            return;
        }

        if (!Schema::hasTable('medicine_transfer_items')) {
            return;
        }

        $hasStatusCol = Schema::hasColumn('medicine_transfer_items', 'status');
        $hasSourceTypeCol = Schema::hasColumn('medicine_transfer_items', 'source_type');

        $applyActiveScope = function ($query) use ($hasStatusCol, $hasSourceTypeCol) {
            if ($hasStatusCol) {
                $query->where('medicine_transfer_items.status', 1);
            }
            if ($hasSourceTypeCol) {
                $query->where(function ($q) {
                    $q->whereNull('medicine_transfer_items.source_type')
                      ->orWhere('medicine_transfer_items.source_type', '!=', 'retur_gudang');
                });
            }
            return $query;
        };

        $exactItems = $applyActiveScope(MedicineTransferItems::where('batches_id', $batch->id))
            ->orderByDesc('qty')
            ->orderBy('id', 'asc')
            ->get();

        $siblingQuery = MedicineTransferItems::join('batches', 'medicine_transfer_items.batches_id', '=', 'batches.id')
            ->where('batches.medicine_id', $batch->medicine_id)
            ->where('batches.pharmacy_id', $pharmacyId)
            ->where('medicine_transfer_items.batches_id', '!=', $batch->id)
            ->select('medicine_transfer_items.*');
        $applyActiveScope($siblingQuery);

        if (!empty($batch->expired_date)) {
            $siblingQuery->orderByRaw('CASE WHEN batches.expired_date = ? THEN 0 ELSE 1 END ASC', [$batch->expired_date]);
        }
        $siblingItems = $siblingQuery
            ->orderBy('batches.expired_date', 'asc')
            ->orderBy('medicine_transfer_items.id', 'asc')
            ->get();

        if ($delta < 0) {
            $remaining = abs($delta);

            // 1. Potong dari batch yang persis cocok (yang masih punya qty > 0)
            foreach ($exactItems as $item) {
                if ($remaining <= 0.0001) {
                    break;
                }
                if ((float) $item->qty <= 0) {
                    continue;
                }
                $take = min((float) $item->qty, $remaining);
                $item->decrement('qty', $take);
                $remaining -= $take;
            }

            // 2. Fallback: potong dari batch aktif lain milik obat & cabang yang sama (misal OPN-* / FIFO)
            if ($remaining > 0.0001) {
                foreach ($siblingItems as $sib) {
                    if ($remaining <= 0.0001) {
                        break;
                    }
                    if ((float) $sib->qty <= 0) {
                        continue;
                    }
                    $take = min((float) $sib->qty, $remaining);
                    $sib->decrement('qty', $take);
                    $remaining -= $take;
                }
            }

            // 3. Jika masih ada sisa (stok etalase kurang / 0 / belum ada), buat minus di etalase
            if ($remaining > 0.0001) {
                $targetMinusItem = $exactItems->first();
                if ($targetMinusItem) {
                    $targetMinusItem->decrement('qty', $remaining);
                } else {
                    $created = $this->createOutletTransferItem($batch, $pharmacyId, -$remaining);
                    if (!$created && $siblingItems->isNotEmpty()) {
                        $siblingItems->last()->decrement('qty', $remaining);
                    }
                }
            }

            return;
        }

        // Restorasi stok (delta > 0)
        $remainingRestore = $delta;

        // 1. Pulihkan terlebih dahulu baris yang minus (mulai dari batch persis, lalu saudara) hingga kembali ke 0
        foreach ($exactItems->concat($siblingItems) as $item) {
            if ($remainingRestore <= 0.0001) {
                break;
            }
            if ((float) $item->qty < 0) {
                $heal = min(abs((float) $item->qty), $remainingRestore);
                $item->increment('qty', $heal);
                $remainingRestore -= $heal;
            }
        }

        if ($remainingRestore <= 0.0001) {
            return;
        }

        // 2. Pulihkan baris yang sebelumnya terpotong di bawah original_qty (> 0)
        if (Schema::hasColumn('medicine_transfer_items', 'original_qty')) {
            foreach ($exactItems->concat($siblingItems) as $item) {
                if ($remainingRestore <= 0.0001) {
                    break;
                }
                $orig = (float) ($item->original_qty ?? 0);
                $curr = (float) $item->qty;
                if ($orig > 0 && $curr < $orig) {
                    $restoreAmt = min($orig - $curr, $remainingRestore);
                    $item->increment('qty', $restoreAmt);
                    $remainingRestore -= $restoreAmt;
                }
            }
        }

        if ($remainingRestore <= 0.0001) {
            return;
        }

        // 3. Tambahkan sisa pemulihan ke batch persis jika ada, atau fallback ke batch etalase saudara (OPN-*), atau buat baru
        if ($exactItems->isNotEmpty()) {
            $exactItems->first()->increment('qty', $remainingRestore);
        } elseif ($siblingItems->isNotEmpty()) {
            $siblingItems->first()->increment('qty', $remainingRestore);
        } else {
            $this->createOutletTransferItem($batch, $pharmacyId, $remainingRestore);
        }
    }

    /**
     * Buat baris MedicineTransferItems aktif untuk batch di cabang non-gudang.
     */
    protected function createOutletTransferItem(Batches $batch, int $pharmacyId, float $qty): ?MedicineTransferItems
    {
        $data = [
            'batches_id' => $batch->id,
            'qty' => $qty,
        ];

        if (Schema::hasColumn('medicine_transfer_items', 'medicine_transfer_id')) {
            $headerId = null;
            if (Schema::hasTable('medicine_transfers')) {
                $initCode = 'TRF-INIT-RET-' . $pharmacyId;
                $headerId = DB::table('medicine_transfers')
                    ->where('code', $initCode)
                    ->value('id');

                if (!$headerId) {
                    $headerData = [
                        'code' => $initCode,
                        'status' => 1,
                        'user_id' => auth()->id() ?: 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    if (Schema::hasColumn('medicine_transfers', 'source_pharmacy_id')) {
                        $headerData['source_pharmacy_id'] = $pharmacyId;
                    }
                    if (Schema::hasColumn('medicine_transfers', 'destination_pharmacy_id')) {
                        $headerData['destination_pharmacy_id'] = $pharmacyId;
                    }
                    $headerId = DB::table('medicine_transfers')->insertGetId($headerData);
                }
            }

            if (!$headerId) {
                $headerId = MedicineTransferItems::whereHas('batches', function ($q) use ($pharmacyId) {
                        $q->where('pharmacy_id', $pharmacyId);
                    })
                    ->whereNotNull('medicine_transfer_id')
                    ->orderByDesc('id')
                    ->value('medicine_transfer_id');
            }

            if ($headerId) {
                $data['medicine_transfer_id'] = $headerId;
            }
        }

        if (Schema::hasColumn('medicine_transfer_items', 'source_batches_id')) {
            $data['source_batches_id'] = $batch->id;
        }

        if (Schema::hasColumn('medicine_transfer_items', 'source_type')) {
            $data['source_type'] = 'pelayanan';
        }

        if (Schema::hasColumn('medicine_transfer_items', 'status')) {
            $data['status'] = 1;
        }

        if (Schema::hasColumn('medicine_transfer_items', 'original_qty')) {
            $data['original_qty'] = $qty > 0 ? $qty : 0;
        }

        if (Schema::hasColumn('medicine_transfer_items', 'etalases_id')) {
            $etalaseId = MedicineTransferItems::whereHas('batches', function ($q) use ($batch, $pharmacyId) {
                    $q->where('pharmacy_id', $pharmacyId)
                      ->where('medicine_id', $batch->medicine_id);
                })
                ->whereNotNull('etalases_id')
                ->value('etalases_id');

            if (!$etalaseId && Schema::hasTable('etalases')) {
                $etalaseId = DB::table('etalases')
                    ->where('pharmacy_id', $pharmacyId)
                    ->orderByDesc('status')
                    ->orderBy('id')
                    ->value('id')
                    ?? DB::table('etalases')->orderBy('id')->value('id');
            }

            if ($etalaseId) {
                $data['etalases_id'] = $etalaseId;
            }
        }

        return MedicineTransferItems::create($data);
    }

    /**
     * Potong stok obat dan catat ItemsLog (Kartu Stok) saat retur dikonfirmasi.
     * Dijamin memotong stok batch fisik di cabang terkait (auto-fallback FIFO hanya jika batch tidak ditentukan).
     */
    protected function deductStockForItem(PurchaseReturnItem $item, string $actionDate): void
    {
        if ($item->stock_deducted) {
            return;
        }

        if ($item->medicine_id) {
            $med = Medicines::find($item->medicine_id);
            if ($med) {
                // Konversi qty retur ke satuan stok fisik dasar (jika kemasan box/pack, kalikan isi content)
                $factor = $this->resolveStockFactor($item, $med);
                $qtyDeduct = (float) $item->qty * $factor;
                $qtyBefore = (float) $med->stock;

                if ($factor > 1) {
                    $item->retur_type = 'packaging';
                    $item->stock_unit_factor = $factor;
                }

                // Kurangi stok fisik obat (diperbolehkan minus stok)
                $med->decrement('stock', $qtyDeduct);
                $qtyAfter = $qtyBefore - $qtyDeduct;

                // Tentukan pharmacy_id target retur (default Gudang PMI jika tidak ada)
                $pharmacyId = (int) ($item->purchaseReturn?->pharmacy_id ?: (function_exists('getActivePharmacyId') ? getActivePharmacyId() : 9));

                // Cari atau resolve batch yang wajib dipotong
                $batch = $this->resolveBatchForItem($item, $med, $pharmacyId);

                if ($batch) {
                    $batch->decrement('stock', $qtyDeduct);
                    $this->adjustOutletTransferStock($batch, $pharmacyId, -$qtyDeduct);
                    $item->batch_id = $batch->id;
                    $item->batch_number = $batch->name;
                    if (empty($item->expired_date) && $batch->expired_date) {
                        $item->expired_date = $batch->expired_date;
                    }
                }

                // Catat ke kartu stok / ItemsLog (status 4 = Retur Pembelian)
                ItemsLog::create([
                    'transaction_code' => $item->purchaseReturn?->return_no ?? ('RET-' . date('ymd')),
                    'code' => $this->generateItemsLogCode(),
                    'type' => 'RT',
                    'medicine_id' => $med->id,
                    'qty' => $qtyDeduct,
                    'qty_before' => $qtyBefore,
                    'qty_after' => $qtyAfter,
                    'total' => $item->subtotal,
                    'date' => $actionDate,
                    'status' => 4,
                    'batches_id' => $batch?->id ?? null,
                    'user_id' => auth()->id() ?: 1,
                ]);
            }
        }

        $item->stock_deducted = true;
    }

    /**
     * Kembalikan stok obat jika status retur dibatalkan / barang kembali ke PMI
     */
    protected function restoreStockForItem(PurchaseReturnItem $item, string $actionDate): void
    {
        if (!$item->stock_deducted) {
            return;
        }

        if ($item->medicine_id) {
            $med = Medicines::find($item->medicine_id);
            if ($med) {
                // Konversi qty retur ke satuan stok fisik dasar (jika kemasan box/pack, kalikan isi content)
                $factor = $this->resolveStockFactor($item, $med);
                $qtyRestore = (float) $item->qty * $factor;
                $qtyBefore = (float) $med->stock;

                if ($factor > 1) {
                    $item->retur_type = 'packaging';
                    $item->stock_unit_factor = $factor;
                }

                $med->increment('stock', $qtyRestore);
                $qtyAfter = $qtyBefore + $qtyRestore;

                $pharmacyId = (int) ($item->purchaseReturn?->pharmacy_id ?: (function_exists('getActivePharmacyId') ? getActivePharmacyId() : 9));
                $batch = $this->resolveBatchForItem($item, $med, $pharmacyId);

                if ($batch) {
                    $batch->increment('stock', $qtyRestore);
                    $this->adjustOutletTransferStock($batch, $pharmacyId, $qtyRestore);
                    $item->batch_id = $batch->id;
                    $item->batch_number = $batch->name;
                }

                ItemsLog::create([
                    'transaction_code' => ($item->purchaseReturn?->return_no ?? ('RET-' . date('ymd'))) . '-BATAL',
                    'code' => $this->generateItemsLogCode(),
                    'type' => 'RT_BATAL',
                    'medicine_id' => $med->id,
                    'qty' => $qtyRestore,
                    'qty_before' => $qtyBefore,
                    'qty_after' => $qtyAfter,
                    'total' => $item->subtotal,
                    'date' => $actionDate,
                    // Status 6 memakai delta qty_after - qty_before pada kartu stok
                    'status' => 6,
                    'batches_id' => $batch?->id ?? null,
                    'user_id' => auth()->id() ?: 1,
                ]);
            }
        }

        $item->stock_deducted = false;
        $item->confirmed_date = null;
    }

    /**
     * Cari atau tentukan batch yang tepat untuk item retur di cabang terkait.
     * 1. Berdasarkan batch_id langsung jika ada DAN sesuai dengan batch_number (jika batch_number diisi)
     * 2. Berdasarkan nomor batch eksplisit di cabang ini (atau tanpa pharmacy_id, atau buat batch baru di cabang ini)
     * 3. AUTO-FALLBACK (hanya jika batch_number kosong / '-'): Batch dengan stok > 0 di cabang ini (prioritas ED terdekat / FIFO)
     * 4. AUTO-FALLBACK (hanya jika batch_number kosong / '-'): Batch terbaru di cabang ini
     * 5. AUTO-FALLBACK: Buat batch default jika sama sekali belum ada
     */
    protected function resolveBatchForItem(PurchaseReturnItem $item, Medicines $med, int $pharmacyId): Batches
    {
        $batch = null;
        $batchName = (!empty($item->batch_number) && trim((string) $item->batch_number) !== '-')
            ? trim((string) $item->batch_number)
            : '';

        // 1. Berdasarkan batch_id langsung jika ada (dan cocok dengan batch_number jika diisi)
        if (!empty($item->batch_id)) {
            $candidate = Batches::find($item->batch_id);
            if ($candidate && (int) $candidate->medicine_id === (int) $med->id) {
                if ($batchName === '' || strcasecmp(trim((string) $candidate->name), $batchName) === 0) {
                    $batch = $candidate;
                }
            }
        }

        // 2. Berdasarkan nomor batch eksplisit di cabang terkait
        if (!$batch && $batchName !== '') {
            $batch = Batches::where('medicine_id', $med->id)
                ->where('pharmacy_id', $pharmacyId)
                ->where(function ($q) use ($batchName) {
                    $q->where('name', $batchName)
                      ->orWhereRaw('TRIM(name) = ?', [$batchName]);
                })
                ->first();

            // Fallback cari batch legacy yang pharmacy_id-nya NULL
            if (!$batch) {
                $batch = Batches::where('medicine_id', $med->id)
                    ->whereNull('pharmacy_id')
                    ->where(function ($q) use ($batchName) {
                        $q->where('name', $batchName)
                          ->orWhereRaw('TRIM(name) = ?', [$batchName]);
                    })
                    ->first();
            }

            // Jika nomor batch sudah diisi secara eksplisit tetapi belum ada di tabel batches cabang ini,
            // buat batch sesuai nomor yang diinput (JANGAN jatuh ke batch FIFO lain seperti LWJ24215!)
            if (!$batch) {
                $batch = Batches::create([
                    'medicine_id' => $med->id,
                    'pharmacy_id' => $pharmacyId,
                    'name' => $batchName,
                    'expired_date' => $item->expired_date ?: now()->addYears(2)->toDateString(),
                    'stock' => 0,
                    'status' => 1,
                ]);
            }
        }

        // 3. AUTO-FALLBACK (hanya jika nomor batch kosong): Ambil batch yang punya stok > 0 di farmasi ini (prioritas FIFO / ED terdekat)
        if (!$batch) {
            $batch = Batches::where('medicine_id', $med->id)
                ->where('pharmacy_id', $pharmacyId)
                ->where('stock', '>', 0)
                ->orderBy('expired_date', 'asc')
                ->orderBy('created_at', 'asc')
                ->first();
        }

        // 4. Jika semua batch stoknya 0 / minus, ambil batch terbaru yang ada di farmasi ini
        if (!$batch) {
            $batch = Batches::where('medicine_id', $med->id)
                ->where('pharmacy_id', $pharmacyId)
                ->orderBy('created_at', 'desc')
                ->first();
        }

        // 5. Jika sama sekali belum pernah ada batch untuk obat ini di farmasi ini, buat batch default
        if (!$batch) {
            $batch = Batches::create([
                'medicine_id' => $med->id,
                'pharmacy_id' => $pharmacyId,
                'name' => $batchName !== '' ? $batchName : ('RET-' . date('ymd')),
                'expired_date' => $item->expired_date ?: now()->addYears(2)->toDateString(),
                'stock' => 0,
                'status' => 1,
            ]);
        }

        return $batch;
    }

    /**
     * Konfirmasi Retur: Ubah status ke 'dikonfirmasi' dan kurangi stok barang (perbolehkan minus stok)
     * NOTE: Wajib mencatat tanggal konfirmasi retur
     */
    public function confirmItem(Request $request, $id)
    {
        $validated = $request->validate([
            'confirmed_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $item = PurchaseReturnItem::with(['purchaseReturn', 'medicine'])->findOrFail($id);
        $confirmedDate = $validated['confirmed_date'];

        DB::transaction(function () use ($item, $confirmedDate, $validated) {
            $this->deductStockForItem($item, $confirmedDate);

            $item->status = 'dikonfirmasi';
            $item->status_date = $confirmedDate;
            $item->confirmed_date = $confirmedDate;
            if (!empty($validated['notes'])) {
                $item->notes = $validated['notes'];
            }
            $item->save();

            $p = $item->purchaseReturn;
            if ($p) {
                $p->update([
                    'status' => 'dikonfirmasi',
                    'status_date' => $confirmedDate,
                    'confirmed_date' => $confirmedDate,
                ]);
            }
        });

        $msg = "Retur {$item->medicine_name} berhasil dikonfirmasi. Stok barang telah dikurangi.";

        if ($request->wantsJson() || $request->ajax() || $request->isJson() || $request->header('Accept') === 'application/json') {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'item' => $item,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Ubah Status Retur setelah dikonfirmasi:
     * - 'diajukan' (Kembalikan ke status diajukan & pulihkan stok)
     * - 'dikonfirmasi' (Sudah Dikonfirmasi)
     * - 'sudah_potong' (Sudah Potong Tagihan -> kurangi tagihan hutang dagang pada receiving terkait secara konsisten)
     * - 'barang_kembali_pmi' (Barang Kembali PMI)
     * NOTE: TIAP PERUBAHAN STATUS, WAJIB CATAT TANGGALNYA
     */
    public function changeItemStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:diajukan,dikonfirmasi,sudah_diambil,sudah_potong,barang_kembali_pmi',
            'status_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $item = PurchaseReturnItem::with(['purchaseReturn', 'medicine'])->findOrFail($id);
        $oldStatus = $item->status;
        $newStatus = $validated['status'];
        $statusDate = $validated['status_date'];

        DB::transaction(function () use ($item, $oldStatus, $newStatus, $statusDate, $validated) {
            $p = $item->purchaseReturn;
            $refNo = ($p ? $p->return_no : 'RET') . '-ITEM-' . $item->id;

            // Cari receiving detail terkait jika ada
            $receivingDetail = null;
            if ($p) {
                if ($p->receiving_id) {
                    $receivingDetail = ReceivingDetails::with(['receiving', 'receiving_items'])->find($p->receiving_id);
                }
                if (!$receivingDetail && $p->invoice_number) {
                    $receivingDetail = ReceivingDetails::with(['receiving', 'receiving_items'])
                        ->where('invoice_number', $p->invoice_number)
                        ->first();
                }
            }

            if ($newStatus === 'sudah_potong') {
                $this->deductStockForItem($item, $statusDate);
                $item->deduction_date = $statusDate;
                if (empty($item->pickup_date)) {
                    $item->pickup_date = $statusDate;
                }
                $formattedDate = Carbon::parse($statusDate)->format('d/m/Y');
                $item->deduction_note = "SUDAH POTONG TAGIHAN ({$formattedDate})";

                // Potong tagihan hutang dagang pada receiving terkait
                if ($receivingDetail) {
                    $pharmacyId = $receivingDetail->receiving?->pharmacy_id ?? $p?->pharmacy_id ?? 1;
                    $account = FinanceAccount::where('pharmacy_id', $pharmacyId)->where('category', 'Kas & Bank')->first()
                        ?? FinanceAccount::where('category', 'Kas & Bank')->first()
                        ?? FinanceAccount::first();

                    $payment = FinancePayment::firstOrNew(['reference_number' => $refNo]);
                    $payment->pharmacy_id = $pharmacyId;
                    $payment->receiving_id = $receivingDetail->receiving_id;
                    $payment->receiving_detail_id = $receivingDetail->id;
                    $payment->account_id = $account?->id ?? 1;
                    $payment->payment_type = 'RETUR';
                    $payment->payment_date = $statusDate;
                    $payment->amount = (float) $item->subtotal;
                    $payment->reference_number = $refNo;
                    $payment->notes = 'Potong Tagihan Retur Beli: ' . $item->medicine_name . ' (' . ($p->return_no ?? '-') . ')';
                    $payment->created_by = auth()->id();
                    $payment->save();

                    // Cek jika seluruh faktur penerimaan sudah lunas
                    $ppnType = strtoupper(trim($receivingDetail->invoice_ppn ?? $receivingDetail->creditor?->ppn_type ?? 'TANPA'));
                    $totalInvoice = ReceivingInvoiceTotals::calculate($receivingDetail->receiving_items, $ppnType)['total'];
                    $totalPaid = (float) FinancePayment::where('receiving_detail_id', $receivingDetail->id)->sum('amount');
                    if (($totalPaid >= $totalInvoice || ($totalInvoice - $totalPaid) < 0.005) && $receivingDetail->receiving) {
                        $receivingDetail->receiving->update(['status' => 3]);
                    }
                }
            } elseif ($newStatus === 'sudah_diambil') {
                // Status Baru: Sudah Diambil oleh PBF
                $this->deductStockForItem($item, $statusDate);
                $item->pickup_date = $statusDate; // Tanggal diambil wajib sama dan konsisten dengan tanggal status
                if (!$item->confirmed_date) {
                    $item->confirmed_date = $statusDate;
                }

                // Hapus potongan tagihan jika sebelumnya sudah_potong
                if ($oldStatus === 'sudah_potong') {
                    FinancePayment::where('reference_number', $refNo)->delete();
                    $item->deduction_date = null;
                    $item->deduction_note = null;
                }
            } elseif ($newStatus === 'dikonfirmasi') {
                $this->deductStockForItem($item, $statusDate);
                $item->confirmed_date = $statusDate;

                // Hapus potongan tagihan jika sebelumnya sudah_potong
                if ($oldStatus === 'sudah_potong') {
                    FinancePayment::where('reference_number', $refNo)->delete();
                    $item->deduction_date = null;
                    $item->deduction_note = null;
                }
            } elseif ($newStatus === 'barang_kembali_pmi') {
                // Barang kembali ke PMI (misal retur ditolak / dikembalikan oleh PBF ke gudang/apotek PMI)
                // Stok fisik yang sebelumnya dipotong saat retur harus DIKEMBALIKAN (RESTORE) ke stok fisik PMI.
                $this->restoreStockForItem($item, $statusDate);
                $item->pickup_date = $statusDate;

                // Hapus potongan tagihan jika sebelumnya sudah_potong
                if ($oldStatus === 'sudah_potong') {
                    FinancePayment::where('reference_number', $refNo)->delete();
                    $item->deduction_date = null;
                    $item->deduction_note = null;
                }
            } elseif ($newStatus === 'diajukan') {
                // Retur manual yang kembali ke status menunggu tetap menahan stok;
                // retur dari faktur mengikuti perilaku lama dan memulihkan stok.
                if (!$p?->is_manual) {
                    $this->restoreStockForItem($item, $statusDate);
                }
                FinancePayment::where('reference_number', $refNo)->delete();
                $item->pickup_date = null;
                $item->confirmed_date = null;
                $item->deduction_date = null;
                $item->deduction_note = null;
            }

            // Update status receiving jika pembayaran berubah
            if ($oldStatus === 'sudah_potong' && $newStatus !== 'sudah_potong' && $receivingDetail && $receivingDetail->receiving && (int)$receivingDetail->receiving->status === 3) {
                $ppnType = strtoupper(trim($receivingDetail->invoice_ppn ?? $receivingDetail->creditor?->ppn_type ?? 'TANPA'));
                $totalInvoice = ReceivingInvoiceTotals::calculate($receivingDetail->receiving_items, $ppnType)['total'];
                $totalPaid = (float) FinancePayment::where('receiving_detail_id', $receivingDetail->id)->sum('amount');
                if ($totalPaid < $totalInvoice) {
                    $receivingDetail->receiving->update(['status' => $totalPaid > 0 ? 2 : 1]);
                }
            }

            $item->status = $newStatus;
            $item->status_date = $statusDate;
            if (isset($validated['notes'])) {
                $item->notes = $validated['notes'];
            }
            $item->save();

            if ($p) {
                $p->update([
                    'status' => $newStatus,
                    'status_date' => $statusDate,
                ]);
            }
        });

        $statusLabels = [
            'diajukan' => 'Diajukan Retur',
            'dikonfirmasi' => 'Sudah Dikonfirmasi',
            'sudah_diambil' => 'Sudah Diambil',
            'sudah_potong' => 'Sudah Potong Tagihan',
            'barang_kembali_pmi' => 'Barang Kembali PMI',
        ];
        $label = $statusLabels[$newStatus] ?? $newStatus;
        $msg = "Status retur {$item->medicine_name} berhasil diubah menjadi: {$label}.";

        if ($request->wantsJson() || $request->ajax() || $request->isJson() || $request->header('Accept') === 'application/json') {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'item' => $item,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Normalisasi tanggal ED batch agar aman dipakai pada input type="date" & validasi date.
     */
    protected function normalizeBatchIsoDate($rawDate): ?string
    {
        if (empty($rawDate)) {
            return null;
        }
        $str = trim((string) $rawDate);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $str, $m)) {
            return null;
        }
        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
        if ($year < 1970 || $year > 2100 || !checkdate($month, $day, $year)) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * Ambil daftar seluruh batch milik obat & cabang dari suatu item retur
     * (untuk dropdown edit batch langsung di modal Edit Rincian Item Retur).
     */
    public function getItemBatches($id)
    {
        $item = PurchaseReturnItem::with(['purchaseReturn', 'medicine'])->findOrFail($id);
        $parent = $item->purchaseReturn;
        $med = $item->medicine ?: ($item->medicine_id ? Medicines::find($item->medicine_id) : null);
        $pharmacyId = (int) ($parent?->pharmacy_id ?: (function_exists('getActivePharmacyId') ? getActivePharmacyId() : 9));
        $isWarehouse = function_exists('isWarehousePharmacy') ? isWarehousePharmacy($pharmacyId) : ($pharmacyId === 9);
        $factor = $med ? $this->resolveStockFactor($item, $med) : max(1, (int) ($item->stock_unit_factor ?: 1));
        $currentBatchId = $item->batch_id ? (int) $item->batch_id : null;

        $batches = [];
        if ($med) {
            $batchModels = Batches::where('medicine_id', $med->id)
                ->where(function ($q) use ($pharmacyId, $isWarehouse, $currentBatchId) {
                    $q->where('pharmacy_id', $pharmacyId);
                    if ($isWarehouse) {
                        $q->orWhereNull('pharmacy_id');
                    }
                    if ($currentBatchId) {
                        $q->orWhere('id', $currentBatchId);
                    }
                })
                ->get(['id', 'medicine_id', 'pharmacy_id', 'name', 'expired_date', 'stock']);

            $outletStocks = collect();
            if (!$isWarehouse && $batchModels->isNotEmpty() && Schema::hasTable('medicine_transfer_items')) {
                $transferQuery = DB::table('medicine_transfer_items')
                    ->whereIn('batches_id', $batchModels->pluck('id')->all());
                if (Schema::hasColumn('medicine_transfer_items', 'status')) {
                    $transferQuery->where('status', 1);
                }
                if (Schema::hasColumn('medicine_transfer_items', 'source_type')) {
                    $transferQuery->where(function ($q) {
                        $q->whereNull('source_type')->orWhere('source_type', '!=', 'retur_gudang');
                    });
                }
                $outletStocks = $transferQuery
                    ->groupBy('batches_id')
                    ->selectRaw('batches_id, SUM(qty) as transfer_stock')
                    ->pluck('transfer_stock', 'batches_id');
            }

            $batches = $batchModels->map(function ($b) use ($isWarehouse, $outletStocks, $currentBatchId) {
                $stockQty = $isWarehouse
                    ? (float) str_replace(',', '.', trim((string) ($b->stock ?? '0')))
                    : (float) ($outletStocks->get($b->id, 0));
                $isoDate = $this->normalizeBatchIsoDate($b->expired_date);
                return [
                    'id' => (int) $b->id,
                    'name' => (string) $b->name,
                    'expired_date' => $isoDate,
                    'expired_date_label' => $isoDate ? Carbon::parse($isoDate)->format('d/m/Y') : ($b->expired_date ? (string) $b->expired_date : '-'),
                    'stock' => round($stockQty, 3),
                    'has_pharmacy' => $b->pharmacy_id !== null,
                    'is_current' => $currentBatchId !== null && (int) $b->id === $currentBatchId,
                ];
            })->sort(function ($a, $b) {
                $aPos = $a['stock'] > 0 ? 0 : 1;
                $bPos = $b['stock'] > 0 ? 0 : 1;
                if ($aPos !== $bPos) {
                    return $aPos <=> $bPos;
                }
                if ($a['has_pharmacy'] !== $b['has_pharmacy']) {
                    return $a['has_pharmacy'] ? -1 : 1;
                }
                $aEd = $a['expired_date'] ?: '9999-12-31';
                $bEd = $b['expired_date'] ?: '9999-12-31';
                if ($aEd !== $bEd) {
                    return strcmp($aEd, $bEd);
                }
                return $a['id'] <=> $b['id'];
            })->values()->all();
        }

        return response()->json([
            'success' => true,
            'item_id' => (int) $item->id,
            'medicine_id' => $med ? (int) $med->id : null,
            'medicine_name' => (string) $item->medicine_name,
            'pharmacy_id' => $pharmacyId,
            'is_warehouse' => $isWarehouse,
            'stock_deducted' => (bool) $item->stock_deducted,
            'retur_type' => (string) ($item->retur_type ?: ($factor > 1 ? 'packaging' : 'unit')),
            'stock_unit_factor' => $factor,
            'unit' => (string) ($item->unit ?: 'PCS'),
            'stock_unit' => (string) ($med?->unit ?: $item->unit ?: 'PCS'),
            'packaging' => (string) ($med?->packaging ?: 'BOX'),
            'content' => (int) ($med?->content ?: 1),
            'current_qty' => (float) $item->qty,
            'current_deducted_qty' => round((float) $item->qty * $factor, 3),
            'current_batch_id' => $currentBatchId,
            'current_batch_number' => (string) ($item->batch_number ?: ''),
            'current_expired_date' => $this->normalizeBatchIsoDate($item->expired_date),
            'batches' => $batches,
        ]);
    }

    /**
     * Update status item retur (misal update tanggal diambil, qty, harga, batch, atau potong tagihan langsung di tabel)
     * serta menyelaraskan stok fisik (medicines & batches), Kartu Stok (ItemsLog), dan potongan tagihan (FinancePayment).
     */
    public function updateItem(Request $request, $id)
    {
        $item = PurchaseReturnItem::with(['purchaseReturn', 'medicine'])->findOrFail($id);

        $validated = $request->validate([
            'pickup_date' => 'nullable|date',
            'deduction_note' => 'nullable|string|max:255',
            'reason' => 'nullable|string|max:100',
            'qty' => 'nullable|numeric|min:0.01',
            'unit_price' => 'nullable|numeric|min:0',
            'batch_number' => 'nullable|string|max:100',
            'batch_id' => 'nullable|integer',
            'expired_date' => 'nullable|date',
        ]);

        if (!empty($validated['batch_id'])) {
            $parentPharmacyId = (int) ($item->purchaseReturn?->pharmacy_id ?: (function_exists('getActivePharmacyId') ? getActivePharmacyId() : 9));
            $isWarehouse = function_exists('isWarehousePharmacy') ? isWarehousePharmacy($parentPharmacyId) : ($parentPharmacyId === 9);
            $candidate = Batches::find($validated['batch_id']);
            $validMedicine = $candidate && (!$item->medicine_id || (int) $candidate->medicine_id === (int) $item->medicine_id);
            $validPharmacy = $candidate && (
                $candidate->pharmacy_id === null
                || (int) $candidate->pharmacy_id === $parentPharmacyId
                || ($isWarehouse && (int) $candidate->pharmacy_id === 9)
                || ($item->batch_id && (int) $candidate->id === (int) $item->batch_id)
            );

            if (!$candidate || !$validMedicine || !$validPharmacy) {
                $invalidMsg = 'Batch yang dipilih tidak sesuai dengan obat atau cabang retur ini.';
                if ($request->wantsJson() || $request->ajax() || $request->isJson() || $request->header('Accept') === 'application/json') {
                    return response()->json([
                        'success' => false,
                        'message' => $invalidMsg,
                        'errors' => ['batch_id' => [$invalidMsg]],
                    ], 422);
                }
                return back()->withErrors(['batch_id' => $invalidMsg]);
            }

            if ((int) $candidate->id !== (int) $item->batch_id) {
                if (!array_key_exists('batch_number', $validated) || trim((string) ($validated['batch_number'] ?? '')) === '') {
                    $validated['batch_number'] = $candidate->name;
                }
                if (!array_key_exists('expired_date', $validated) && $candidate->expired_date) {
                    $validated['expired_date'] = $this->normalizeBatchIsoDate($candidate->expired_date);
                }
            }
        }

        DB::transaction(function () use ($item, $validated) {
            $parent = $item->purchaseReturn;
            $med = $item->medicine ?: ($item->medicine_id ? Medicines::find($item->medicine_id) : null);
            $pharmacyId = (int) ($parent?->pharmacy_id ?: (function_exists('getActivePharmacyId') ? getActivePharmacyId() : 9));

            $wasDeducted = (bool) $item->stock_deducted;
            $oldBatchId = $item->batch_id ? (int) $item->batch_id : null;
            $oldFactor = $med ? $this->resolveStockFactor($item, $med) : 1;
            $oldDeductedQty = (float) $item->qty * $oldFactor;

            if (isset($validated['qty']) || isset($validated['unit_price'])) {
                $qty = $validated['qty'] ?? $item->qty;
                $unitPrice = $validated['unit_price'] ?? $item->unit_price;
                $validated['subtotal'] = (float) $qty * (float) $unitPrice;
            }

            if (array_key_exists('batch_number', $validated) && !array_key_exists('batch_id', $validated)) {
                $newBatchNo = trim((string) ($validated['batch_number'] ?? ''));
                if ($newBatchNo !== '' && strcasecmp($newBatchNo, trim((string) $item->batch_number)) !== 0) {
                    $validated['batch_id'] = null;
                }
            }

            // Jangan menghapus expired_date lama bila user hanya menyimpan field lain tanpa mengganti batch
            $targetBatchId = array_key_exists('batch_id', $validated) ? ($validated['batch_id'] ? (int) $validated['batch_id'] : null) : $oldBatchId;
            $sameBatchSelected = ($targetBatchId !== null && $oldBatchId !== null && $targetBatchId === $oldBatchId)
                || ($targetBatchId === null && $oldBatchId === null && (
                    !array_key_exists('batch_number', $validated)
                    || strcasecmp(trim((string) ($validated['batch_number'] ?? '')), trim((string) ($item->batch_number ?? ''))) === 0
                ));
            if ($sameBatchSelected && array_key_exists('expired_date', $validated) && empty($validated['expired_date']) && !empty($item->expired_date)) {
                unset($validated['expired_date']);
            }

            // Terapkan perubahan data item terlebih dahulu sebelum kalkulasi/potong stok
            $item->fill($validated);

            if (!empty($validated['pickup_date'])) {
                // Jika tanggal diambil diisi, pastikan status dan tanggal konsisten
                if (in_array($item->status, ['diajukan', 'dikonfirmasi'])) {
                    $item->status = 'sudah_diambil';
                    $item->status_date = $validated['pickup_date'];
                    if (!$item->confirmed_date) {
                        $item->confirmed_date = $validated['pickup_date'];
                    }
                    if (!$wasDeducted) {
                        $this->deductStockForItem($item, $validated['pickup_date']);
                    }
                } elseif ($item->status === 'sudah_diambil') {
                    $item->status_date = $validated['pickup_date'];
                }
            }

            // Jika stok sebelumnya sudah dipotong, selaraskan perubahan qty / batch / subtotal ke stok fisik & ItemsLog
            if ($wasDeducted && $med) {
                $med = Medicines::whereKey($med->id)->lockForUpdate()->first() ?? $med;
                $newFactor = $this->resolveStockFactor($item, $med);
                if ($newFactor > 1) {
                    $item->retur_type = 'packaging';
                    $item->stock_unit_factor = $newFactor;
                }
                $newDeductedQty = (float) $item->qty * $newFactor;
                $newBatch = $this->resolveBatchForItem($item, $med, $pharmacyId);
                $newBatchId = (int) $newBatch->id;

                $returnNo = $parent?->return_no ?? ('RET-' . date('ymd'));
                $candidateLogs = ItemsLog::where('transaction_code', $returnNo)
                    ->where('medicine_id', $med->id)
                    ->where('status', 4)
                    ->orderBy('id', 'asc')
                    ->get();

                // Kecualikan log yang sudah terpasang persis ke item saudara pada retur yang sama (multi-batch)
                $claimedSiblingLogIds = [];
                if ($parent) {
                    $siblingItems = PurchaseReturnItem::whereHas('purchaseReturn', fn($q) => $q->where('return_no', $returnNo))
                        ->where('medicine_id', $med->id)
                        ->where('id', '!=', $item->id)
                        ->get();

                    foreach ($siblingItems as $sib) {
                        $sibQty = (float) $sib->qty * $this->resolveStockFactor($sib, $med);
                        $sibLog = $candidateLogs->first(function ($log) use ($sib, $sibQty, $claimedSiblingLogIds) {
                            return !in_array($log->id, $claimedSiblingLogIds, true)
                                && $sib->batch_id
                                && (int) $log->batches_id === (int) $sib->batch_id
                                && abs((float) $log->qty - $sibQty) < 0.001;
                        });
                        if ($sibLog) {
                            $claimedSiblingLogIds[] = $sibLog->id;
                        }
                    }
                }

                $unclaimedLogs = $candidateLogs->reject(fn($log) => in_array($log->id, $claimedSiblingLogIds, true));

                $matchingLog = $unclaimedLogs->first(function ($log) use ($oldBatchId, $oldDeductedQty) {
                    return $oldBatchId
                        && (int) $log->batches_id === $oldBatchId
                        && abs((float) $log->qty - $oldDeductedQty) < 0.001;
                }) ?? $unclaimedLogs->first(function ($log) use ($oldBatchId) {
                    return $oldBatchId && (int) $log->batches_id === $oldBatchId;
                }) ?? $unclaimedLogs->first(function ($log) use ($oldDeductedQty) {
                    return abs((float) $log->qty - $oldDeductedQty) < 0.001;
                }) ?? $unclaimedLogs->first();

                $loggedOldBatchId = $matchingLog?->batches_id ? (int) $matchingLog->batches_id : $oldBatchId;
                $loggedOldQty = $matchingLog ? (float) $matchingLog->qty : $oldDeductedQty;
                $deltaQty = $newDeductedQty - $loggedOldQty;

                if ($loggedOldBatchId !== $newBatchId) {
                    if ($loggedOldBatchId) {
                        $oldBatch = Batches::find($loggedOldBatchId);
                        if ($oldBatch) {
                            $this->adjustBatchStockSafe($oldBatch, $loggedOldQty);
                            $this->adjustOutletTransferStock($oldBatch, $pharmacyId, $loggedOldQty);
                        }
                    }
                    $this->adjustBatchStockSafe($newBatch, -$newDeductedQty);
                    $this->adjustOutletTransferStock($newBatch, $pharmacyId, -$newDeductedQty);
                } elseif (abs($deltaQty) >= 0.0001) {
                    $this->adjustBatchStockSafe($newBatch, -$deltaQty);
                    $this->adjustOutletTransferStock($newBatch, $pharmacyId, -$deltaQty);
                }

                if (abs($deltaQty) >= 0.0001) {
                    if ($deltaQty > 0) {
                        $med->decrement('stock', $deltaQty);
                    } else {
                        $med->increment('stock', abs($deltaQty));
                    }
                }

                $item->batch_id = $newBatch->id;
                $item->batch_number = $newBatch->name;
                if ($newBatch->expired_date && (empty($item->expired_date) || ($loggedOldBatchId !== $newBatchId && empty($validated['expired_date'])))) {
                    $item->expired_date = $newBatch->expired_date;
                }

                if ($matchingLog) {
                    $matchingLog->update([
                        'batches_id' => $newBatch->id,
                        'qty' => $newDeductedQty,
                        'qty_after' => (float) $matchingLog->qty_before - $newDeductedQty,
                        'total' => $item->subtotal,
                    ]);
                } else {
                    $med->refresh();
                    ItemsLog::create([
                        'transaction_code' => $returnNo,
                        'code' => $this->generateItemsLogCode(),
                        'type' => 'RT',
                        'medicine_id' => $med->id,
                        'qty' => $newDeductedQty,
                        'qty_before' => (float) $med->stock + $newDeductedQty,
                        'qty_after' => (float) $med->stock,
                        'total' => $item->subtotal,
                        'date' => $item->confirmed_date ?: ($item->status_date ?: now()->toDateString()),
                        'status' => 4,
                        'batches_id' => $newBatch->id,
                        'user_id' => auth()->id() ?: 1,
                    ]);
                }
            }

            $item->save();

            // Jika status sudah_potong, perbarui nominal potongan tagihan FinancePayment agar tetap sinkron
            if ($item->status === 'sudah_potong' && $parent) {
                $refNo = $parent->return_no . '-ITEM-' . $item->id;
                FinancePayment::where('reference_number', $refNo)->update([
                    'amount' => (float) $item->subtotal,
                ]);
            }

            // Recalculate total header amount
            if ($parent) {
                $newTotal = $parent->items()->sum('subtotal');
                $parent->update(['total_amount' => $newTotal]);
            }
        });

        $msg = 'Item retur berhasil diperbarui.';

        if ($request->wantsJson() || $request->ajax() || $request->isJson() || $request->header('Accept') === 'application/json') {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'item' => $item,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Tambah/kurangi stok pada baris batch dengan aman (menghindari NULL + qty = NULL atau koma desimal).
     */
    protected function adjustBatchStockSafe(Batches $batch, float $delta): void
    {
        if (abs($delta) < 0.0001) {
            return;
        }
        $locked = Batches::whereKey($batch->id)->lockForUpdate()->first() ?? $batch;
        $raw = str_replace(',', '.', trim((string) ($locked->stock ?? '0')));
        $current = is_numeric($raw) ? (float) $raw : 0.0;
        $next = round($current + $delta, 3);
        if (abs($next - round($next)) < 0.0001) {
            $next = (float) round($next);
        }
        $locked->update(['stock' => $next]);
        $batch->stock = $next;
    }

    /**
     * Hapus item retur
     */
    public function destroyItem(Request $request, $id)
    {
        $item = PurchaseReturnItem::with('purchaseReturn')->findOrFail($id);
        $parent = $item->purchaseReturn;

        if ($item->status === 'sudah_potong') {
            return response()->json([
                'success' => false,
                'message' => 'Retur yang sudah dipotong ke tagihan tidak dapat dihapus. Ubah status potong tagihan terlebih dahulu.',
            ], 422);
        }

        DB::transaction(function () use ($item, $parent) {
            // Penghapusan membatalkan retur, jadi pulihkan stok yang pernah dipotong.
            $this->restoreStockForItem($item, now()->toDateString());
            $item->delete();

            if ($parent) {
                if ($parent->items()->count() === 0) {
                    $parent->delete();
                } else {
                    $parent->update(['total_amount' => $parent->items()->sum('subtotal')]);
                }
            }
        });

        $msg = 'Item retur berhasil dihapus.';

        if ($request->wantsJson() || $request->ajax() || $request->isJson() || $request->header('Accept') === 'application/json') {
            return response()->json([
                'success' => true,
                'message' => $msg,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Export Laporan Monitoring Retur Beli ke Excel
     */
    public function export(Request $request)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $search = trim((string) ($request->input('search') ?? ''));
        $creditorFilter = $request->input('creditor_code');
        $statusFilter = $request->input('status');
        $reasonFilter = $request->input('reason');
        $branchFilter = $this->resolveBranchFilter($request);

        $itemsQuery = PurchaseReturnItem::with(['purchaseReturn.creditor', 'purchaseReturn.pharmacy:id,name', 'medicine.factory'])
            ->join('purchase_returns', 'purchase_return_items.purchase_return_id', '=', 'purchase_returns.id')
            ->select('purchase_return_items.*')
            ->orderBy('purchase_returns.created_at', 'desc')
            ->orderBy('purchase_return_items.id', 'desc');

        if ($branchFilter) {
            $itemsQuery->where('purchase_returns.pharmacy_id', $branchFilter);
        }

        if ($search !== '') {
            $itemsQuery->where(function ($q) use ($search) {
                $q->where('purchase_return_items.medicine_name', 'LIKE', "%{$search}%")
                    ->orWhere('purchase_return_items.batch_number', 'LIKE', "%{$search}%")
                    ->orWhere('purchase_returns.invoice_number', 'LIKE', "%{$search}%")
                    ->orWhere('purchase_returns.return_no', 'LIKE', "%{$search}%")
                    ->orWhereHas('purchaseReturn.creditor', function ($cq) use ($search) {
                        $cq->where('name', 'LIKE', "%{$search}%")
                            ->orWhere('code', 'LIKE', "%{$search}%");
                    });
            });
        }

        if (!empty($creditorFilter)) {
            $itemsQuery->where('purchase_returns.creditor_code', $creditorFilter);
        }

        if (!empty($statusFilter)) {
            if (in_array($statusFilter, ['diajukan', 'dikonfirmasi', 'sudah_diambil', 'sudah_potong', 'barang_kembali_pmi'], true)) {
                $itemsQuery->where('purchase_return_items.status', $statusFilter);
            } elseif ($statusFilter === 'belum_potong') {
                $itemsQuery->where('purchase_return_items.status', '!=', 'sudah_potong');
            } elseif ($statusFilter === 'sudah_ambil') {
                $itemsQuery->where(function ($q) {
                    $q->where('purchase_return_items.status', 'sudah_diambil')
                      ->orWhereNotNull('purchase_return_items.pickup_date');
                });
            } elseif ($statusFilter === 'belum_ambil') {
                $itemsQuery->where(function ($q) {
                    $q->where('purchase_return_items.status', '!=', 'sudah_diambil')
                      ->whereNull('purchase_return_items.pickup_date');
                });
            }
        }

        if (!empty($reasonFilter)) {
            $reasonAliases = [
                'ED DEKAT' => ['ED DEKAT', 'ED'],
                'Barang Rusak' => ['Barang Rusak', 'RUSAK'],
                'Salah Barang' => ['Salah Barang', 'SALAH KIRIM', 'SALAH BARANG'],
                'Salah Pesan' => ['Salah Pesan', 'SALAH PESAN'],
                'Recall' => ['Recall', 'RECALL'],
                'Retur Pabrik' => ['Retur Pabrik', 'RETUR PABRIK'],
                'Double' => ['Double', 'TERDOUBLE', 'DOUBLE'],
                'dlsbnya' => ['dlsbnya', 'OVERSTOCK', 'LAINNYA', 'LAIN-LAIN'],
            ];

            if (isset($reasonAliases[$reasonFilter])) {
                $itemsQuery->whereIn('purchase_return_items.reason', $reasonAliases[$reasonFilter]);
            } else {
                $itemsQuery->where('purchase_return_items.reason', $reasonFilter);
            }
        }

        // Ambil data dengan batasan maksimal 10.000 baris untuk direct excel stream
        $items = $itemsQuery->limit(10000)->get();

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Monitoring Retur Beli');

        $headers = [
            'NO', 'CABANG', 'NAMA OBAT', 'JUMLAH', 'SATUAN', 'BATCH', 'NO FAKTUR',
            'ED', 'KETENTUAN RETUR', 'PBF', 'TANGGAL ENTRI / FAKTUR', 'KETERANGAN', 'TGL BRG DI AMBIL', 'STATUS POTONG TAGIHAN', 'TOTAL HARGA'
        ];
        $sheet->fromArray($headers, null, 'A1');

        $usedCreditorCodes = $items->pluck('purchaseReturn.creditor_code')->filter()->unique()->values()->all();
        $creditorPolicies = ReturnPolicy::whereIn('creditor_code', $usedCreditorCodes)->get()->groupBy('creditor_code');

        $rows = [];
        foreach ($items as $idx => $it) {
            $p = $it->purchaseReturn;
            $creditorCode = $p ? $p->creditor_code : null;
            $factoryId = $it->medicine ? $it->medicine->factory_id : null;
            $factoryName = $it->medicine && $it->medicine->factory ? $it->medicine->factory->name : null;

            $policies = $creditorCode && isset($creditorPolicies[$creditorCode]) ? $creditorPolicies[$creditorCode] : collect();
            $policy = $this->findReturnPolicy($creditorCode, $factoryId, $factoryName, $policies);
            $eval = $this->evaluateReturnEligibility($policy, $it->expired_date);

            $rows[] = [
                $idx + 1,
                $p && $p->pharmacy ? $p->pharmacy->name : '-',
                $it->medicine_name . ($factoryName ? " ({$factoryName})" : ''),
                (float) $it->qty,
                $it->unit,
                $it->batch_number,
                $p ? $p->invoice_number : '',
                $it->expired_date ? Carbon::parse($it->expired_date)->format('d/m/Y') : '-',
                $eval['label'] . ($eval['policy']['notes'] ?? '' ? ' - ' . $eval['policy']['notes'] : ''),
                $p && $p->creditor ? $p->creditor->name : ($p->creditor_code ?? ''),
                $p && $p->invoice_date ? Carbon::parse($p->invoice_date)->format('d/m/Y') : ($it->created_at->format('d/m/Y')),
                $it->reason ?: ($p->reason ?? 'ED DEKAT'),
                $it->pickup_date ? Carbon::parse($it->pickup_date)->format('d/m/Y') : '-',
                $it->deduction_note ?: '-',
                (float) $it->subtotal,
            ];
        }

        if (!empty($rows)) {
            $sheet->fromArray($rows, null, 'A2');
        }

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $fileName = 'Monitoring_Retur_Beli_' . date('Ymd_His') . '.xlsx';

        return new StreamedResponse(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Cache-Control' => 'max-age=0',
        ]);
    }
}

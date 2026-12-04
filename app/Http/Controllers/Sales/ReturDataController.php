<?php

namespace App\Http\Controllers\Sales;

use App\Exports\Report\ReturDataExport;
use App\Http\Controllers\Controller;
use App\Models\Pharmacies;
use Carbon\Carbon;
use DataTables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ReturDataController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $search     = trim((string) $request->input('search.value'));
            $startDate  = $request->input('start_date');
            $endDate    = $request->input('end_date');
            $jenis      = $request->input('jenis');
            $pharmacyId = getActivePharmacyId();

            $query = self::buildFilteredQuery(
                $pharmacyId ? (int) $pharmacyId : null,
                $startDate,
                $endDate,
                $search,
                $jenis
            )->orderBy('created_at', 'desc');

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn(
                    'date',
                    fn($row) => Carbon::parse($row->created_at)->format('d/m/Y')
                )
                ->addColumn(
                    'time',
                    fn($row) => Carbon::parse($row->created_at)->format('H:i:s')
                )
                ->addColumn('qty_retur', fn($row) => $row->qty)
                ->addColumn(
                    'total_formatted',
                    fn($row) => '- Rp ' . number_format($row->total, 0, ',', '.')
                )
                ->addColumn('jenis', function ($row) {
                    return $row->jenis === 'RETUR PENJUALAN'
                        ? '<span class="badge bg-danger">RETUR PENJUALAN</span>'
                        : '<span class="badge bg-success">RETUR PEMBELIAN</span>';
                })
                ->rawColumns(['jenis'])
                ->make(true);
        }

        return view('sales.returdata');
    }

    public function export(Request $request)
    {
        $pharmacyId = $request->filled('pharmacy_id') ? (int) $request->input('pharmacy_id') : getActivePharmacyId();
        $startDate  = $request->input('start_date');
        $endDate    = $request->input('end_date');
        $search     = trim((string) $request->input('search', ''));
        $jenis      = trim((string) $request->input('jenis', ''));

        $pharmacy     = $pharmacyId ? Pharmacies::find($pharmacyId) : null;
        $safePharmacy = $pharmacy ? preg_replace('/[^A-Za-z0-9_]/', '_', $pharmacy->name) . '_' : '';
        $jenisSuffix  = match (strtoupper($jenis)) {
            'PENJUALAN', 'RETUR PENJUALAN' => 'Penjualan_',
            'PEMBELIAN', 'RETUR PEMBELIAN' => 'Pembelian_',
            default => '',
        };
        $fileName = 'Data_Retur_' . $safePharmacy . $jenisSuffix . date('Ymd_His') . '.xlsx';

        return Excel::download(
            new ReturDataExport(
                $pharmacyId,
                $startDate,
                $endDate,
                $search !== '' ? $search : null,
                $jenis !== '' ? $jenis : null
            ),
            $fileName
        );
    }

    public static function buildFilteredQuery(
        ?int $pharmacyId,
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $search = null,
        ?string $jenis = null
    ) {
        $search = $search !== null ? trim($search) : '';
        $parsedDate = $search !== '' ? self::parseDate($search) : null;

        $sub = DB::table('items_log')
            ->leftJoin('medicines', 'medicines.id', '=', 'items_log.medicine_id')
            ->leftJoin('batches', 'batches.id', '=', 'items_log.batches_id')
            ->leftJoin('medicine_transactions', 'medicine_transactions.transaction_code', '=', 'items_log.transaction_code')
            ->leftJoin('patients', 'patients.id', '=', 'medicine_transactions.patient_id')
            ->leftJoin('receiving', 'receiving.code', '=', 'items_log.transaction_code')
            ->leftJoin('purchase_returns', 'purchase_returns.return_no', '=', 'items_log.transaction_code')
            ->leftJoin('users as actor', 'actor.id', '=', 'items_log.user_id')
            ->whereIn('items_log.status', [3, 4])
            ->select([
                'items_log.id',
                'items_log.transaction_code',
                'items_log.qty',
                'items_log.total',
                'items_log.created_at',
                DB::raw('COALESCE(medicine_transactions.pharmacy_id, receiving.pharmacy_id, purchase_returns.pharmacy_id, batches.pharmacy_id) as pharmacy_id'),
                'medicines.name as medicine_name',
                'medicines.unit as medicine_unit',
                'patients.name  as patient_name',
                DB::raw("COALESCE(NULLIF(actor.name, ''), actor.username, '-') as actor_name"),
                DB::raw("
                    CASE
                        WHEN items_log.status = 3 THEN 'RETUR PENJUALAN'
                        WHEN items_log.status = 4 THEN 'RETUR PEMBELIAN'
                    END as jenis
                "),
            ]);

        if ($pharmacyId) {
            $targetPharmacyIds = in_array((int) $pharmacyId, [1, 6, 9], true) ? [9, 1] : [(int) $pharmacyId];
            $sub->where(function ($q) use ($pharmacyId, $targetPharmacyIds) {
                $q->where(function ($sales) use ($pharmacyId) {
                    $sales->where('items_log.status', 3)
                        ->whereRaw('COALESCE(medicine_transactions.pharmacy_id, batches.pharmacy_id) = ?', [(int) $pharmacyId]);
                })->orWhere(function ($purch) use ($targetPharmacyIds) {
                    $placeholders = implode(',', array_fill(0, count($targetPharmacyIds), '?'));
                    $purch->where('items_log.status', 4)
                        ->whereRaw(
                            "COALESCE(receiving.pharmacy_id, purchase_returns.pharmacy_id, batches.pharmacy_id) IN ({$placeholders})",
                            $targetPharmacyIds
                        );
                });
            });
        }

        $normalizedJenis = strtoupper(trim((string) $jenis));
        if (in_array($normalizedJenis, ['PENJUALAN', 'RETUR PENJUALAN'], true)) {
            $sub->where('items_log.status', 3);
        } elseif (in_array($normalizedJenis, ['PEMBELIAN', 'RETUR PEMBELIAN'], true)) {
            $sub->where('items_log.status', 4);
        }

        $query = DB::table(DB::raw("({$sub->toSql()}) as retur_data"))
            ->mergeBindings($sub)
            ->select('*');

        if ($search !== '') {
            $query->where(function ($q) use ($search, $parsedDate) {
                if ($parsedDate) {
                    $q->orWhereDate('created_at', $parsedDate->format('Y-m-d'));
                }

                if (preg_match('/^\d{4}$/', $search)) {
                    $q->orWhereYear('created_at', $search);
                }

                $q->orWhere('transaction_code', 'like', "%{$search}%")
                    ->orWhere('medicine_name', 'like', "%{$search}%")
                    ->orWhere('patient_name', 'like', "%{$search}%")
                    ->orWhere('actor_name', 'like', "%{$search}%")
                    ->orWhere('jenis', 'like', "%{$search}%");
            });
        }

        if ($startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        }

        return $query;
    }

    /**
     * Helper untuk parsing tanggal format d/m/Y
     */
    private static function parseDate($search)
    {
        try {
            return Carbon::createFromFormat('d/m/Y', $search);
        } catch (\Exception $e) {
            return null;
        }
    }
}

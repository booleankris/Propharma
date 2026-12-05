<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Patients;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use DataTables;
use Form;

class PatientsController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $summary = $this->getSummaryStats();

        if ($request->ajax()) {
            $statusFilter = (string) $request->input('status_filter', 'all');
            $hasTxTable = Schema::hasTable('medicine_transactions');

            $patients = Patients::query();

            if ($hasTxTable) {
                $txAgg = DB::table('medicine_transactions')
                    ->selectRaw('patient_id, COUNT(*) as tx_count, MAX(created_at) as last_transaction_at')
                    ->whereNotNull('patient_id')
                    ->groupBy('patient_id');

                $patients->leftJoinSub($txAgg, 'tx_agg', 'tx_agg.patient_id', '=', 'patients.id')
                    ->select(
                        'patients.id',
                        'patients.code',
                        'patients.name',
                        'patients.address',
                        'patients.city',
                        'patients.phone',
                        'patients.birth',
                        'patients.status',
                        'patients.created_at',
                        DB::raw('COALESCE(tx_agg.tx_count, 0) as tx_count'),
                        'tx_agg.last_transaction_at'
                    );
            } else {
                $patients->select(
                    'patients.id',
                    'patients.code',
                    'patients.name',
                    'patients.address',
                    'patients.city',
                    'patients.phone',
                    'patients.birth',
                    'patients.status',
                    'patients.created_at',
                    DB::raw('0 as tx_count'),
                    DB::raw('NULL as last_transaction_at')
                );
            }

            if ($statusFilter === '1') {
                $patients->where('patients.status', 1);
            } elseif ($statusFilter === '0') {
                $patients->whereRaw('COALESCE(patients.status, 0) != 1');
            }

            if (!$request->has('order')) {
                $patients->orderBy('patients.id', 'desc');
            }

            $dt = DataTables::of($patients)
                ->addIndexColumn()
                ->filterColumn('DT_RowIndex', function () {
                    // Virtual index column
                })
                ->filterColumn('tx_count', function () {
                    // Aggregated metric column
                })
                ->orderColumn('tx_count', function ($query, $order) use ($hasTxTable) {
                    if ($hasTxTable) {
                        $dir = strtolower($order) === 'asc' ? 'asc' : 'desc';
                        $query->orderByRaw("COALESCE(tx_agg.tx_count, 0) {$dir}");
                    }
                })
                ->addColumn('status_label', function ($patient) {
                    return (int) $patient->status === 1
                        ? '<span class="ui-status-pill is-active"><span class="ui-status-dot"></span>Aktif</span>'
                        : '<span class="ui-status-pill is-inactive"><span class="ui-status-dot"></span>Non-Aktif</span>';
                })
                ->addColumn('action', function ($patient) {
                    $btn = '<div class="btn-toolbar" role="toolbar"><div class="btn-group m-1 mr-2" role="group">';
                    $btn .= '<a class="btn btn-primary btn-sm" href="' . e(route('patients.edit', $patient->id)) . '">Edit</a>';
                    $btn .= '</div><div class="btn-group m-1" role="group">';
                    $btn .= Form::button('Delete', [
                        'id'         => 'button_delete_' . $patient->id,
                        'class'      => 'btn btn-danger btn-sm',
                        'data-route' => route('patients.destroy', $patient->id),
                        'onclick'    => 'delete_data(' . (int) $patient->id . ')',
                    ]);
                    $btn .= '</div></div>';

                    return $btn;
                })
                ->with(['summary' => $summary])
                ->escapeColumns([])
                ->toJson();

            return $dt;
        }

        return view('master.patients.index', compact('summary'));
    }

    private function getSummaryStats(): array
    {
        $stats = Patients::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN COALESCE(status, 0) = 1 THEN 1 ELSE 0 END) as active')
            ->selectRaw('SUM(CASE WHEN COALESCE(status, 0) != 1 THEN 1 ELSE 0 END) as inactive')
            ->first();

        $withTx = Schema::hasTable('medicine_transactions')
            ? (int) DB::table('medicine_transactions')->whereNotNull('patient_id')->distinct()->count('patient_id')
            : 0;

        return [
            'total'    => (int) ($stats->total ?? 0),
            'active'   => (int) ($stats->active ?? 0),
            'inactive' => (int) ($stats->inactive ?? 0),
            'with_tx'  => $withTx,
        ];
    }

    public function create()
    {
        return view('master.patients.create');
    }

    private function generatePatientCode(): string
    {
        $maxNumber = 0;
        $codes = Patients::where('code', 'like', 'PT%')->pluck('code');

        foreach ($codes as $code) {
            if (preg_match('/^PT(\d+)$/', trim((string) $code), $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        return 'PT' . str_pad((string) ($maxNumber + 1), 4, '0', STR_PAD_LEFT);
    }

    private function normalizeOptionalText(?string $value): ?string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '' || $trimmed === '-') {
            return null;
        }

        return $trimmed;
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'    => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'city'    => 'nullable|string|max:100',
            'phone'   => 'nullable|string|max:50',
            'birth'   => 'nullable|date',
            'status'  => 'nullable|in:0,1',
        ]);

        $code = $this->generatePatientCode();

        $patient = Patients::create([
            'code'    => $code,
            'name'    => preg_replace('/\s+/', ' ', trim($validated['name'])),
            'address' => $this->normalizeOptionalText($validated['address'] ?? null),
            'city'    => $this->normalizeOptionalText($validated['city'] ?? null),
            'phone'   => $this->normalizeOptionalText($validated['phone'] ?? null),
            'birth'   => $this->normalizeOptionalText($validated['birth'] ?? null),
            'status'  => isset($validated['status']) ? (int) $validated['status'] : 1,
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Data pasien berhasil disimpan.',
                'data'    => $patient,
            ]);
        }

        return redirect()->route('patients.index')
            ->with('success', 'Data pasien berhasil disimpan.');
    }

    public function edit(Request $request, $id)
    {
        $patient = Patients::findOrFail($id);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data'    => $patient,
            ]);
        }

        return view('master.patients.edit', compact('patient'));
    }

    public function update(Request $request, Patients $patient)
    {
        $validated = $request->validate([
            'name'    => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'city'    => 'nullable|string|max:100',
            'phone'   => 'nullable|string|max:50',
            'birth'   => 'nullable|date',
            'status'  => 'nullable|in:0,1',
        ]);

        $patient->update([
            'name'    => preg_replace('/\s+/', ' ', trim($validated['name'])),
            'address' => $this->normalizeOptionalText($validated['address'] ?? null),
            'city'    => $this->normalizeOptionalText($validated['city'] ?? null),
            'phone'   => $this->normalizeOptionalText($validated['phone'] ?? null),
            'birth'   => $this->normalizeOptionalText($validated['birth'] ?? null),
            'status'  => isset($validated['status']) ? (int) $validated['status'] : (int) ($patient->status ?? 1),
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Data pasien berhasil diperbarui.',
                'data'    => $patient->fresh(),
            ]);
        }

        return redirect()->route('patients.index')
            ->with('success', 'Data pasien berhasil diperbarui.');
    }

    public function toggleStatus($id)
    {
        $patient = Patients::findOrFail($id);
        $newStatus = ((int) $patient->status === 1) ? 0 : 1;
        $patient->update(['status' => $newStatus]);

        return response()->json([
            'success' => true,
            'status'  => $newStatus,
            'message' => $newStatus === 1 ? 'Pasien berhasil diaktifkan.' : 'Pasien berhasil dinonaktifkan.',
        ]);
    }

    public function destroy($id)
    {
        $patient = Patients::findOrFail($id);

        // FK medicine_transactions.patient_id = ON DELETE CASCADE:
        // menghapus pasien yang punya transaksi akan menghapus riwayat transaksinya.
        $used = 0;
        if (Schema::hasTable('medicine_transactions')) {
            $used += (int) DB::table('medicine_transactions')->where('patient_id', $patient->id)->count();
        }
        if (Schema::hasTable('medicine_transactions_archive')) {
            $used += (int) DB::table('medicine_transactions_archive')->where('patient_id', $patient->id)->count();
        }

        if ($used > 0) {
            return response()->json([
                'status'  => false,
                'success' => false,
                'message' => "Pasien dipakai di {$used} transaksi, tidak bisa dihapus. Ubah status ke Non-Aktif jika sudah tidak aktif.",
            ], 422);
        }

        $patient->delete();

        return response()->json([
            'status'  => true,
            'success' => true,
            'message' => 'Data pasien berhasil dihapus.',
        ]);
    }
}

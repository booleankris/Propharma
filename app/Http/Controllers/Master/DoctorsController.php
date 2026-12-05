<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Doctors;
use App\Models\Pharmacies;
use App\Support\DoctorNameMatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use DataTables;
use Form;

class DoctorsController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $hasPractice = Schema::hasColumn('doctors', 'practice');
        $summary = $this->getSummaryStats();

        // AJAX: DataTables
        if ($request->ajax()) {
            $statusFilter = (string) $request->input('status_filter', 'all');
            $hasTxTable = Schema::hasTable('medicine_transactions');

            $select = [
                'doctors.id',
                'doctors.pharmacy_id',
                'doctors.code',
                'doctors.name',
                'doctors.specialist',
                'doctors.address',
                'doctors.city',
                'doctors.phone',
                'doctors.status',
                'doctors.created_at',
                DB::raw("COALESCE(pharmacies.name, '-') as pharmacy_name"),
                $hasPractice ? 'doctors.practice' : DB::raw('NULL as practice'),
            ];

            $doctors = Doctors::leftJoin('pharmacies', 'doctors.pharmacy_id', '=', 'pharmacies.id');

            if ($hasTxTable) {
                $txAgg = DB::table('medicine_transactions')
                    ->selectRaw('doctor_id, COUNT(*) as tx_count, MAX(created_at) as last_transaction_at')
                    ->whereNotNull('doctor_id')
                    ->groupBy('doctor_id');

                $doctors->leftJoinSub($txAgg, 'tx_agg', 'tx_agg.doctor_id', '=', 'doctors.id');
                $select[] = DB::raw('COALESCE(tx_agg.tx_count, 0) as tx_count');
                $select[] = 'tx_agg.last_transaction_at';
            } else {
                $select[] = DB::raw('0 as tx_count');
                $select[] = DB::raw('NULL as last_transaction_at');
            }

            $doctors->select($select);

            if ($request->filled('pharmacy_id')) {
                $doctors->where('doctors.pharmacy_id', (int) $request->pharmacy_id);
            }

            if ($statusFilter === '1') {
                $doctors->where('doctors.status', 1);
            } elseif ($statusFilter === '0') {
                $doctors->whereRaw('COALESCE(doctors.status, 0) != 1');
            }

            if (!$request->has('order')) {
                $doctors->orderBy('doctors.id', 'desc');
            }

            return DataTables::of($doctors)
                ->addIndexColumn()
                ->filterColumn('DT_RowIndex', function () {
                    // Virtual index column
                })
                ->filterColumn('pharmacy_name', function ($query, $keyword) {
                    $query->where('pharmacies.name', 'like', "%{$keyword}%");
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
                ->addColumn('pharmacy_name', function ($doctor) {
                    return $doctor->pharmacy_name ?: '-';
                })
                ->addColumn('status_label', function ($doctor) {
                    return (int) $doctor->status === 1
                        ? '<span class="ui-status-pill is-active"><span class="ui-status-dot"></span>Aktif</span>'
                        : '<span class="ui-status-pill is-inactive"><span class="ui-status-dot"></span>Non-Aktif</span>';
                })
                ->addColumn('action', function ($doctor) {
                    $btn  = '<div class="btn-toolbar" role="toolbar">';
                    $btn .= '<div class="btn-group m-1 mr-2" role="group">';
                    $btn .= '<button class="btn btn-primary btn-sm" onclick="editData(' . (int) $doctor->id . ')">Edit</button>';
                    $btn .= '</div>';

                    $btn .= '<div class="btn-group m-1" role="group">';
                    $btn .= Form::button('Delete', [
                        'id'         => 'button_delete_' . $doctor->id,
                        'class'      => 'btn btn-danger btn-sm',
                        'data-route' => route('doctors.destroy', $doctor->id),
                        'onclick'    => 'delete_data(' . (int) $doctor->id . ')',
                    ]);
                    $btn .= '</div></div>';

                    return $btn;
                })
                ->with(['summary' => $summary])
                ->escapeColumns([])
                ->toJson();
        }

        // Page render (table + form)
        $pharmacies = Pharmacies::orderBy('name')->get();

        return view('master.doctors.index', compact('pharmacies', 'summary', 'hasPractice'));
    }

    private function getSummaryStats(): array
    {
        $stats = Doctors::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN COALESCE(status, 0) = 1 THEN 1 ELSE 0 END) as active')
            ->selectRaw('SUM(CASE WHEN COALESCE(status, 0) != 1 THEN 1 ELSE 0 END) as inactive')
            ->first();

        $withTx = Schema::hasTable('medicine_transactions')
            ? (int) DB::table('medicine_transactions')->whereNotNull('doctor_id')->distinct()->count('doctor_id')
            : 0;

        $pharmaciesCount = (int) Pharmacies::count();

        return [
            'total'            => (int) ($stats->total ?? 0),
            'active'           => (int) ($stats->active ?? 0),
            'inactive'         => (int) ($stats->inactive ?? 0),
            'with_tx'          => $withTx,
            'pharmacies_count' => $pharmaciesCount,
        ];
    }

    private function generateDoctorCode(): string
    {
        $maxNumber = 0;
        $codes = Doctors::where('code', 'like', 'DR%')->pluck('code');

        foreach ($codes as $code) {
            if (preg_match('/^DR(\d+)$/', trim((string) $code), $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        return 'DR' . str_pad((string) ($maxNumber + 1), 4, '0', STR_PAD_LEFT);
    }

    private function normalizeRequiredDash(?string $value): string
    {
        $trimmed = trim((string) $value);
        return $trimmed !== '' ? $trimmed : '-';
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
            'pharmacy_id' => 'required|exists:pharmacies,id',
            'name'        => 'required|string|max:255',
            'specialist'  => 'nullable|string|max:255',
            'practice'    => 'nullable|string|max:255',
            'address'     => 'nullable|string|max:255',
            'city'        => 'nullable|string|max:100',
            'phone'       => 'nullable|string|max:50',
            'status'      => 'nullable|in:0,1',
        ]);

        $cleanName = preg_replace('/\s+/', ' ', trim($validated['name']));
        $this->ensureNotDuplicate($cleanName);

        $code = $this->generateDoctorCode();
        $payload = [
            'code'        => $code,
            'pharmacy_id' => (int) $validated['pharmacy_id'],
            'name'        => $cleanName,
            'specialist'  => $this->normalizeRequiredDash($validated['specialist'] ?? null),
            'address'     => $this->normalizeRequiredDash($validated['address'] ?? null),
            'city'        => $this->normalizeRequiredDash($validated['city'] ?? null),
            'phone'       => $this->normalizeRequiredDash($validated['phone'] ?? null),
            'status'      => isset($validated['status']) ? (int) $validated['status'] : 1,
        ];

        if (Schema::hasColumn('doctors', 'practice')) {
            $payload['practice'] = $this->normalizeOptionalText($validated['practice'] ?? null);
        }

        $doctor = Doctors::create($payload);

        return response()->json([
            'success' => true,
            'message' => 'Data dokter berhasil disimpan.',
            'data'    => $doctor,
        ]);
    }

    public function show(Doctors $doctor)
    {
        return response()->json($doctor);
    }

    public function edit(Request $request, $id)
    {
        $doctor = Doctors::findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $doctor,
        ]);
    }

    public function update(Request $request, Doctors $doctor)
    {
        $validated = $request->validate([
            'pharmacy_id' => 'required|exists:pharmacies,id',
            'name'        => 'required|string|max:255',
            'specialist'  => 'nullable|string|max:255',
            'practice'    => 'nullable|string|max:255',
            'address'     => 'nullable|string|max:255',
            'city'        => 'nullable|string|max:100',
            'phone'       => 'nullable|string|max:50',
            'status'      => 'nullable|in:0,1',
        ]);

        $cleanName = preg_replace('/\s+/', ' ', trim($validated['name']));
        $this->ensureNotDuplicate($cleanName, $doctor->id);

        $payload = [
            'pharmacy_id' => (int) $validated['pharmacy_id'],
            'name'        => $cleanName,
            'specialist'  => $this->normalizeRequiredDash($validated['specialist'] ?? null),
            'address'     => $this->normalizeRequiredDash($validated['address'] ?? null),
            'city'        => $this->normalizeRequiredDash($validated['city'] ?? null),
            'phone'       => $this->normalizeRequiredDash($validated['phone'] ?? null),
            'status'      => isset($validated['status']) ? (int) $validated['status'] : (int) ($doctor->status ?? 1),
        ];

        if (Schema::hasColumn('doctors', 'practice')) {
            $payload['practice'] = $this->normalizeOptionalText($validated['practice'] ?? null);
        }

        $doctor->update($payload);

        return response()->json([
            'success' => true,
            'message' => 'Data dokter berhasil diperbarui.',
            'data'    => $doctor->fresh(),
        ]);
    }

    public function toggleStatus($id)
    {
        $doctor = Doctors::findOrFail($id);
        $newStatus = ((int) $doctor->status === 1) ? 0 : 1;
        $doctor->update(['status' => $newStatus]);

        return response()->json([
            'success' => true,
            'status'  => $newStatus,
            'message' => $newStatus === 1 ? 'Dokter berhasil diaktifkan.' : 'Dokter berhasil dinonaktifkan.',
        ]);
    }

    public function destroy($id)
    {
        $doctor = Doctors::findOrFail($id);

        // FK medicine_transactions.doctor_id = ON DELETE CASCADE:
        // menghapus dokter yang dipakai transaksi akan ikut menghapus transaksinya.
        $used = 0;
        if (Schema::hasTable('medicine_transactions')) {
            $used += (int) DB::table('medicine_transactions')->where('doctor_id', $doctor->id)->count();
        }
        if (Schema::hasTable('medicine_transactions_archive')) {
            $used += (int) DB::table('medicine_transactions_archive')->where('doctor_id', $doctor->id)->count();
        }

        if ($used > 0) {
            return response()->json([
                'status'  => false,
                'success' => false,
                'message' => "Dokter dipakai di {$used} transaksi, tidak bisa dihapus. Ubah status ke Non-Aktif jika sudah tidak berpraktik.",
            ], 422);
        }

        $doctor->delete();

        return response()->json([
            'status'  => true,
            'success' => true,
            'message' => 'Data dokter berhasil dihapus.',
        ]);
    }

    private function ensureNotDuplicate(string $name, ?int $ignoreId = null): void
    {
        $key = DoctorNameMatcher::strictKey($name);

        $existing = Doctors::select(['id', 'code', 'name'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get()
            ->first(fn ($d) => DoctorNameMatcher::strictKey($d->name) === $key);

        if ($existing) {
            throw ValidationException::withMessages([
                'name' => "Dokter \"{$existing->name}\" ({$existing->code}) sudah terdaftar.",
            ]);
        }
    }

    public function getDuplicates()
    {
        $txCounts = [];
        if (Schema::hasTable('medicine_transactions')) {
            $txCounts = DB::table('medicine_transactions')
                ->whereNotNull('doctor_id')
                ->selectRaw('doctor_id, COUNT(*) as c')
                ->groupBy('doctor_id')
                ->pluck('c', 'doctor_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }
        if (Schema::hasTable('medicine_transactions_archive')) {
            $archCounts = DB::table('medicine_transactions_archive')
                ->whereNotNull('doctor_id')
                ->selectRaw('doctor_id, COUNT(*) as c')
                ->groupBy('doctor_id')
                ->pluck('c', 'doctor_id')
                ->map(fn ($v) => (int) $v)
                ->all();

            foreach ($archCounts as $did => $c) {
                $txCounts[$did] = ($txCounts[$did] ?? 0) + $c;
            }
        }

        $doctors = Doctors::with('pharmacy:id,name')
            ->orderBy('id')
            ->get()
            ->each(function ($d) use ($txCounts) {
                $d->tx_count = $txCounts[$d->id] ?? 0;
                $d->pharmacy_name = $d->pharmacy?->name ?? '-';
            })
            ->reject(fn ($d) => DoctorNameMatcher::isPlaceholder($d->name));

        $buckets = [];
        foreach ($doctors as $d) {
            $buckets[DoctorNameMatcher::strictKey($d->name)][] = $d;
        }
        $keys = array_keys($buckets);

        $parent = array_combine($keys, $keys);
        $find = function ($k) use (&$parent, &$find) {
            return $parent[$k] === $k ? $k : ($parent[$k] = $find($parent[$k]));
        };

        $parsed = [];
        foreach ($keys as $k) {
            $parsed[$k] = DoctorNameMatcher::parse($buckets[$k][0]->name);
        }

        $n = count($keys);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                if (DoctorNameMatcher::isFuzzyMatch($parsed[$keys[$i]], $parsed[$keys[$j]])) {
                    $parent[$find($keys[$i])] = $find($keys[$j]);
                }
            }
        }

        $clusters = [];
        foreach ($keys as $k) {
            $clusters[$find($k)][] = $k;
        }

        $groups = [];
        foreach ($clusters as $bucketKeys) {
            $members = array_merge(...array_map(fn ($k) => $buckets[$k], $bucketKeys));
            if (count($members) < 2) {
                continue;
            }

            usort($members, fn ($a, $b) => [$b->tx_count, $a->id] <=> [$a->tx_count, $b->id]);
            $type = count($bucketKeys) > 1 ? 'FUZZY' : 'EXACT';

            $groups[] = [
                'type'      => $type,
                'canonical' => $members[0],
                'members'   => $members,
            ];
        }

        usort($groups, fn ($a, $b) => count($b['members']) <=> count($a['members']));

        return response()->json([
            'success' => true,
            'groups'  => $groups,
        ]);
    }

    private function isBlankField($value): bool
    {
        $trimmed = trim((string) $value);
        return $trimmed === '' || $trimmed === '-';
    }

    public function mergeDuplicates(Request $request)
    {
        $validated = $request->validate([
            'canonical_id'    => 'required|integer|exists:doctors,id',
            'duplicate_ids'   => 'required|array|min:1',
            'duplicate_ids.*' => 'integer|exists:doctors,id',
        ]);

        $canonicalId = (int) $validated['canonical_id'];
        $dupIds = array_values(array_unique(array_filter(
            array_map('intval', $validated['duplicate_ids']),
            fn ($id) => $id !== $canonicalId
        )));

        if (empty($dupIds)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada ID duplikat yang valid.'], 422);
        }

        DB::transaction(function () use ($canonicalId, $dupIds) {
            // Remap transactions first because FK uses ON DELETE CASCADE
            if (Schema::hasTable('medicine_transactions')) {
                DB::table('medicine_transactions')
                    ->whereIn('doctor_id', $dupIds)
                    ->update(['doctor_id' => $canonicalId]);
            }

            if (Schema::hasTable('medicine_transactions_archive')) {
                DB::table('medicine_transactions_archive')
                    ->whereIn('doctor_id', $dupIds)
                    ->update(['doctor_id' => $canonicalId]);
            }

            // Fill missing or placeholder ('-') fields on canonical from duplicates
            $canonical = Doctors::find($canonicalId);
            $duplicates = Doctors::whereIn('id', $dupIds)->get();

            $fill = [];
            $fields = ['specialist', 'address', 'city', 'phone'];
            if (Schema::hasColumn('doctors', 'practice')) {
                $fields[] = 'practice';
            }

            foreach ($fields as $f) {
                if ($canonical && $this->isBlankField($canonical->$f)) {
                    foreach ($duplicates as $d) {
                        if (!$this->isBlankField($d->$f)) {
                            $fill[$f] = $d->$f;
                            break;
                        }
                    }
                }
            }

            if ($canonical && !empty($fill)) {
                $canonical->update($fill);
            }

            // Delete duplicate doctors
            Doctors::whereIn('id', $dupIds)->delete();
        });

        return response()->json([
            'success' => true,
            'status'  => true,
            'message' => 'Dokter duplikat berhasil digabungkan.',
        ]);
    }
}

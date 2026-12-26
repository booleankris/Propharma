<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Patients;
use App\Support\PatientMatcher;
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

        $cleanName = preg_replace('/\s+/', ' ', trim($validated['name']));
        $cleanPhone = $this->normalizeOptionalText($validated['phone'] ?? null);

        $eval = PatientMatcher::evaluateNewPatient($cleanName, $cleanPhone);
        if ($eval['decision'] === 'reject') {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success'          => false,
                    'blocked'          => true,
                    'duplicate_reason' => 'same_name_and_phone',
                    'message'          => $eval['message'],
                    'existing_patient' => $eval['matches']['exact'],
                ], 422);
            }

            return redirect()->back()
                ->withInput()
                ->withErrors(['name' => $eval['message']]);
        }

        $code = $this->generatePatientCode();

        $patient = Patients::create([
            'code'    => $code,
            'name'    => $cleanName,
            'address' => $this->normalizeOptionalText($validated['address'] ?? null),
            'city'    => $this->normalizeOptionalText($validated['city'] ?? null),
            'phone'   => $cleanPhone,
            'birth'   => $this->normalizeOptionalText($validated['birth'] ?? null),
            'status'  => isset($validated['status']) ? (int) $validated['status'] : 1,
        ]);

        $hasWarning = in_array($eval['decision'], ['allow_with_warning', 'confirm_similar'], true);

        if ($request->ajax() || $request->wantsJson()) {
            $payload = [
                'success' => true,
                'message' => 'Data pasien berhasil disimpan.',
                'data'    => $patient,
            ];
            if ($hasWarning) {
                $payload['warning'] = true;
                $payload['warning_type'] = $eval['warning_type'];
                $payload['warning_message'] = $eval['message'];
            }

            return response()->json($payload);
        }

        $redirect = redirect()->route('patients.index')
            ->with('success', 'Data pasien berhasil disimpan.');
        if ($hasWarning) {
            $redirect->with('warning', $eval['message']);
        }

        return $redirect;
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

    /**
     * Cari pasien untuk memilih Pasien Tujuan pada dialog Gabung Data Pasien manual.
     */
    public function mergeSearch(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $excludeIds = array_values(array_unique(array_filter(array_map('intval', (array) $request->query('exclude_ids', [])))));

        $txCounts = $this->loadTransactionCounts();

        $query = Patients::select(['id', 'code', 'name', 'address', 'city', 'phone', 'birth', 'status']);
        if (!empty($excludeIds)) {
            $query->whereNotIn('id', $excludeIds);
        }
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('name', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('address', 'like', "%{$q}%")
                    ->orWhere('city', 'like', "%{$q}%");
            });
        }

        $patients = $query
            ->orderByRaw('CASE WHEN COALESCE(status, 0) = 1 THEN 0 ELSE 1 END ASC')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->each(function ($p) use ($txCounts) {
                $p->tx_count = $txCounts[$p->id] ?? 0;
            })
            ->sort(fn ($a, $b) => [
                ((int) $b->status === 1) ? 1 : 0,
                $b->tx_count,
                $a->id,
            ] <=> [
                ((int) $a->status === 1) ? 1 : 0,
                $a->tx_count,
                $b->id,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data'    => $patients,
        ]);
    }

    /**
     * Pindai duplikat pasien secara efisien (O(N) berbasis bucket hash & telefon).
     */
    public function getDuplicates(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $txCounts = $this->loadTransactionCounts();

        $patients = Patients::select(['id', 'code', 'name', 'address', 'city', 'phone', 'birth', 'status'])
            ->orderBy('id')
            ->get()
            ->each(function ($p) use ($txCounts) {
                $p->tx_count = $txCounts[$p->id] ?? 0;
            })
            ->reject(fn ($p) => PatientMatcher::isPlaceholderName($p->name))
            ->values();

        $byId = [];
        $exactBuckets = [];
        $samePhoneBuckets = [];
        $coreBuckets = [];
        $parsedById = [];
        $metaById = [];

        foreach ($patients as $p) {
            $id = (int) $p->id;
            $byId[$id] = $p;

            $strictKey = PatientMatcher::strictNameKey($p->name);
            $normPhone = PatientMatcher::normalizePhone($p->phone ?? '');
            $validPhone = PatientMatcher::isValidPhone($normPhone) ? $normPhone : '';
            $strippedCore = $this->stripLeadingPatientPrefixes($p->name);

            $parsedById[$id] = PatientMatcher::parseName($p->name);
            $metaById[$id] = [
                'strictKey'    => $strictKey,
                'validPhone'   => $validPhone,
                'strippedCore' => $strippedCore,
            ];

            if ($validPhone !== '' && $strictKey !== '') {
                $exactBuckets[$strictKey . '|' . $validPhone][] = $id;
            }
            if ($validPhone !== '') {
                $samePhoneBuckets[$validPhone][] = $id;
            }
            if (strlen($strippedCore) >= 5) {
                $coreBuckets[$strippedCore][] = $id;
            }
        }

        // Union-Find antar ID pasien yang terdeteksi duplikat / mirip
        $parent = [];
        foreach (array_keys($byId) as $id) {
            $parent[$id] = $id;
        }
        $find = function (int $x) use (&$parent, &$find): int {
            return $parent[$x] === $x ? $x : ($parent[$x] = $find($parent[$x]));
        };
        $union = function (int $a, int $b) use (&$parent, &$find): void {
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                $parent[$rb] = $ra;
            }
        };

        foreach ($exactBuckets as $ids) {
            if (count($ids) > 1) {
                $first = $ids[0];
                foreach (array_slice($ids, 1) as $other) {
                    $union($first, $other);
                }
            }
        }

        foreach ($samePhoneBuckets as $ids) {
            $cnt = count($ids);
            if ($cnt < 2) {
                continue;
            }
            for ($i = 0; $i < $cnt; $i++) {
                for ($j = $i + 1; $j < $cnt; $j++) {
                    if (PatientMatcher::isFuzzyNameMatch($parsedById[$ids[$i]], $parsedById[$ids[$j]])) {
                        $union($ids[$i], $ids[$j]);
                    }
                }
            }
        }

        foreach ($coreBuckets as $ids) {
            if (count($ids) > 1) {
                $first = $ids[0];
                foreach (array_slice($ids, 1) as $other) {
                    // Jangan gabungkan otomatis bila dua pasien berbeda nomor telepon valid
                    $pFirst = $metaById[$first]['validPhone'];
                    $pOther = $metaById[$other]['validPhone'];
                    if ($pFirst !== '' && $pOther !== '' && $pFirst !== $pOther) {
                        continue;
                    }
                    $union($first, $other);
                }
            }
        }

        $clusters = [];
        foreach (array_keys($byId) as $id) {
            $root = $find($id);
            $clusters[$root][] = $id;
        }

        $groups = [];
        $exactCount = 0;
        $fuzzyCount = 0;
        $needle = mb_strtolower($search);

        foreach ($clusters as $memberIds) {
            if (count($memberIds) < 2) {
                continue;
            }

            $members = array_map(fn ($id) => $byId[$id], $memberIds);

            if ($needle !== '') {
                $matched = false;
                foreach ($members as $m) {
                    $haystack = mb_strtolower(
                        ($m->name ?? '') . ' ' . ($m->code ?? '') . ' ' . ($m->phone ?? '') . ' ' . ($m->address ?? '')
                    );
                    if (str_contains($haystack, $needle)) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    continue;
                }
            }

            // Canonical default: status Aktif lebih dulu, lalu transaksi terbanyak, lalu ID terkecil
            usort($members, function ($a, $b) {
                $cmpActive = (((int) $b->status === 1) ? 1 : 0) <=> (((int) $a->status === 1) ? 1 : 0);
                if ($cmpActive !== 0) {
                    return $cmpActive;
                }
                $cmpTx = $b->tx_count <=> $a->tx_count;
                if ($cmpTx !== 0) {
                    return $cmpTx;
                }
                return $a->id <=> $b->id;
            });

            $strictKeys = array_unique(array_map(fn ($m) => $metaById[$m->id]['strictKey'], $members));
            $validPhones = array_unique(array_map(fn ($m) => $metaById[$m->id]['validPhone'], $members));
            $isExact = count($strictKeys) === 1
                && count($validPhones) === 1
                && $validPhones[0] !== '';

            if ($isExact) {
                $exactCount++;
            } else {
                $fuzzyCount++;
            }

            $groups[] = [
                'type'      => $isExact ? 'EXACT' : 'FUZZY',
                'canonical' => $members[0],
                'members'   => $members,
            ];
        }

        usort($groups, function ($a, $b) {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'EXACT' ? -1 : 1;
            }
            return count($b['members']) <=> count($a['members']);
        });

        $totalGroups = count($groups);
        $maxReturned = 100;
        $truncated = $totalGroups > $maxReturned;

        return response()->json([
            'success'      => true,
            'total_groups' => $totalGroups,
            'exact_count'  => $exactCount,
            'fuzzy_count'  => $fuzzyCount,
            'truncated'    => $truncated,
            'groups'       => array_slice($groups, 0, $maxReturned),
        ]);
    }

    /**
     * Gabungkan 1 atau beberapa pasien duplikat ke 1 pasien tujuan:
     * pindahkan seluruh transaksi (aktif & arsip) terlebih dulu, lengkapi profil kosong, lalu hapus duplikat.
     */
    public function mergeDuplicates(Request $request)
    {
        $validated = $request->validate([
            'canonical_id'       => 'required|integer|exists:patients,id',
            'duplicate_ids'      => 'required|array|min:1|max:200',
            'duplicate_ids.*'    => 'required|integer|exists:patients,id',
            'activate_canonical' => 'nullable|boolean',
        ]);

        $canonicalId = (int) $validated['canonical_id'];
        $dupIds = array_values(array_unique(array_filter(
            array_map('intval', $validated['duplicate_ids']),
            fn ($id) => $id > 0 && $id !== $canonicalId
        )));

        if (empty($dupIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih minimal 1 pasien duplikat yang berbeda dari pasien tujuan.',
            ], 422);
        }

        $activateCanonical = $request->has('activate_canonical')
            ? $request->boolean('activate_canonical')
            : true;

        $movedTxCount = 0;
        $deletedCount = 0;

        DB::transaction(function () use ($canonicalId, $dupIds, $activateCanonical, &$movedTxCount, &$deletedCount) {
            $canonical = Patients::whereKey($canonicalId)->lockForUpdate()->firstOrFail();
            $duplicates = Patients::whereIn('id', $dupIds)->orderBy('id')->lockForUpdate()->get();

            if ($duplicates->isEmpty()) {
                return;
            }

            // 1. Pindahkan seluruh referensi patient_id SEBELUM menghapus baris duplikat (FK ON DELETE CASCADE)
            if (Schema::hasTable('medicine_transactions')) {
                $movedTxCount += (int) DB::table('medicine_transactions')
                    ->whereIn('patient_id', $dupIds)
                    ->update(['patient_id' => $canonicalId]);
            }

            if (Schema::hasTable('medicine_transactions_archive')) {
                $movedTxCount += (int) DB::table('medicine_transactions_archive')
                    ->whereIn('patient_id', $dupIds)
                    ->update(['patient_id' => $canonicalId]);
            }

            // 2. Lengkapi field profil yang masih kosong pada pasien tujuan dari data duplikat
            $fill = [];
            foreach (['code', 'address', 'city', 'birth'] as $field) {
                if ($this->isBlankPatientField($canonical->$field ?? null)) {
                    foreach ($duplicates as $dup) {
                        if (!$this->isBlankPatientField($dup->$field ?? null)) {
                            $fill[$field] = $dup->$field;
                            break;
                        }
                    }
                }
            }

            $canonicalPhoneValid = PatientMatcher::isValidPhone($canonical->phone ?? '');
            if ($this->isBlankPatientField($canonical->phone ?? null) || !$canonicalPhoneValid) {
                foreach ($duplicates as $dup) {
                    if (PatientMatcher::isValidPhone($dup->phone ?? '')) {
                        $fill['phone'] = $dup->phone;
                        break;
                    }
                }
                if (!isset($fill['phone']) && $this->isBlankPatientField($canonical->phone ?? null)) {
                    foreach ($duplicates as $dup) {
                        if (!$this->isBlankPatientField($dup->phone ?? null)) {
                            $fill['phone'] = $dup->phone;
                            break;
                        }
                    }
                }
            }

            if ($activateCanonical && Schema::hasColumn('patients', 'status') && (int) ($canonical->status ?? 0) !== 1) {
                $fill['status'] = 1;
            }

            if (!empty($fill)) {
                $canonical->update($fill);
            }

            // 3. Pastikan tidak ada lagi transaksi yang merujuk ID duplikat sebelum hapus
            if (Schema::hasTable('medicine_transactions')) {
                $remaining = DB::table('medicine_transactions')->whereIn('patient_id', $dupIds)->count();
                if ($remaining > 0) {
                    throw new \RuntimeException("Masih terdapat {$remaining} transaksi merujuk pasien duplikat.");
                }
            }
            if (Schema::hasTable('medicine_transactions_archive')) {
                $remainingArch = DB::table('medicine_transactions_archive')->whereIn('patient_id', $dupIds)->count();
                if ($remainingArch > 0) {
                    throw new \RuntimeException("Masih terdapat {$remainingArch} transaksi arsip merujuk pasien duplikat.");
                }
            }

            $deletedCount = (int) Patients::whereIn('id', $dupIds)->delete();
        });

        $canonicalFresh = Patients::find($canonicalId);

        return response()->json([
            'success'        => true,
            'status'         => true,
            'message'        => "Berhasil menggabungkan {$deletedCount} pasien duplikat ke {$canonicalFresh?->name}. {$movedTxCount} transaksi dipindahkan.",
            'moved_tx_count' => $movedTxCount,
            'deleted_count'  => $deletedCount,
            'canonical'      => $canonicalFresh,
            'summary'        => $this->getSummaryStats(),
        ]);
    }

    /**
     * Ubah status Aktif/Non-Aktif banyak pasien sekaligus dari Master Data Pasien.
     */
    public function bulkStatus(Request $request)
    {
        $validated = $request->validate([
            'patient_ids'   => 'required|array|min:1|max:200',
            'patient_ids.*' => 'required|integer|exists:patients,id',
            'status'        => 'required|in:0,1',
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['patient_ids'])));
        $newStatus = (int) $validated['status'];

        $updatedCount = DB::transaction(function () use ($ids, $newStatus) {
            return (int) Patients::whereIn('id', $ids)->update(['status' => $newStatus]);
        });

        return response()->json([
            'success'       => true,
            'status'        => $newStatus,
            'updated_count' => $updatedCount,
            'message'       => "{$updatedCount} pasien berhasil " . ($newStatus === 1 ? 'diaktifkan.' : 'dinonaktifkan.'),
            'summary'       => $this->getSummaryStats(),
        ]);
    }

    private function loadTransactionCounts(): array
    {
        $counts = [];
        if (Schema::hasTable('medicine_transactions')) {
            $counts = DB::table('medicine_transactions')
                ->whereNotNull('patient_id')
                ->selectRaw('patient_id, COUNT(*) as c')
                ->groupBy('patient_id')
                ->pluck('c', 'patient_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }
        if (Schema::hasTable('medicine_transactions_archive')) {
            $arch = DB::table('medicine_transactions_archive')
                ->whereNotNull('patient_id')
                ->selectRaw('patient_id, COUNT(*) as c')
                ->groupBy('patient_id')
                ->pluck('c', 'patient_id')
                ->map(fn ($v) => (int) $v)
                ->all();
            foreach ($arch as $pid => $c) {
                $counts[$pid] = ($counts[$pid] ?? 0) + $c;
            }
        }

        return $counts;
    }

    private function isBlankPatientField(?string $value): bool
    {
        return in_array(trim((string) $value), ['', '-', '0'], true);
    }

    private function stripLeadingPatientPrefixes(?string $name): string
    {
        $s = mb_strtoupper((string) $name);
        $s = preg_replace('/[^A-Z0-9]+/u', ' ', $s);
        $tokens = array_values(array_filter(explode(' ', $s), fn ($t) => $t !== ''));

        $prefixes = [
            'OL' => true, 'ONLINE' => true, 'OP' => true,
            'TN' => true, 'TUAN' => true,
            'NY' => true, 'NYONYA' => true,
            'NN' => true, 'NONA' => true,
            'AN' => true, 'ANAK' => true,
            'BY' => true, 'BAYI' => true,
            'SDR' => true, 'SAUDARA' => true,
            'SDRI' => true, 'SAUDARI' => true,
            'MR' => true, 'MRS' => true, 'MS' => true,
        ];

        $idx = 0;
        $count = count($tokens);
        while ($idx < $count - 1 && isset($prefixes[$tokens[$idx]])) {
            $idx++;
        }

        return implode('', array_slice($tokens, $idx));
    }
}

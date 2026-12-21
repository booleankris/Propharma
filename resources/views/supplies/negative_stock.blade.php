@extends('layouts.app')

@section('title', 'Daftar Stok Minus')

@section('content')
<section class="section px-4 pb-12">
    <div class="section-body space-y-4">
        {{-- Header --}}
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center gap-3.5">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-rose-500 to-orange-500 text-white flex items-center justify-center flex-shrink-0 shadow-md shadow-rose-500/20">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-lg font-bold text-slate-800 tracking-tight">Daftar Stok Minus</h1>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                            Rekonsiliasi Batch
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Pantau seluruh obat yang memiliki batch/etalase minus — pisahkan yang <strong>beda batch (siap rebalance 1 klik)</strong> dan yang <strong>kurang stok (cek faktur/opname)</strong>.
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <a href="{{ route('supplies.index') }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition-all">
                    Kartu Stok
                </a>
                @if ($canRebalance && ($summary['safe_groups'] ?? 0) > 0)
                    <button type="button" id="btnRebalanceAll" onclick="rebalanceAllSafe()"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow-sm transition-all">
                        Rebalance Semua yang Aman ({{ $summary['safe_groups'] }})
                    </button>
                @endif
            </div>
        </div>

        {{-- Summary Cards --}}
        @php
            $cardQueryBase = \Illuminate\Support\Arr::except(request()->query(), ['page']);
        @endphp
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
            <a href="{{ route('supplies.negative.index', array_merge($cardQueryBase, ['status' => 'all'])) }}"
               class="bg-white rounded-2xl p-4 border {{ $status === 'all' ? 'border-slate-400 ring-1 ring-slate-300' : 'border-slate-200/80 hover:border-slate-300' }} transition">
                <div class="text-[11px] font-semibold text-slate-500">Total Grup Minus</div>
                <div class="text-2xl font-extrabold text-slate-800 mt-1">{{ $summary['total_groups'] }}</div>
                <div class="text-[10px] text-slate-400 mt-0.5">Gudang: {{ $summary['warehouse_groups'] }} · Etalase: {{ $summary['etalase_groups'] }}</div>
            </a>

            <a href="{{ route('supplies.negative.index', array_merge($cardQueryBase, ['status' => 'return_wrong_batch'])) }}"
               class="bg-white rounded-2xl p-4 border {{ $status === 'return_wrong_batch' ? 'border-amber-400 ring-1 ring-amber-300' : 'border-amber-200/80 hover:border-amber-300' }} transition">
                <div class="text-[11px] font-semibold text-amber-700">Retur Salah Batch</div>
                <div class="text-2xl font-extrabold text-amber-600 mt-1">{{ $summary['return_wrong_batch_groups'] ?? 0 }}</div>
                <div class="text-[10px] text-amber-600 mt-0.5">Total terkait retur: {{ $summary['return_any_groups'] ?? 0 }} grup</div>
            </a>

            <a href="{{ route('supplies.negative.index', array_merge($cardQueryBase, ['status' => 'safe'])) }}"
               class="bg-white rounded-2xl p-4 border {{ $status === 'safe' ? 'border-emerald-400 ring-1 ring-emerald-300' : 'border-emerald-200/80 hover:border-emerald-300' }} transition">
                <div class="text-[11px] font-semibold text-emerald-700">Siap Rebalance (Total &ge; 0)</div>
                <div class="text-2xl font-extrabold text-emerald-700 mt-1">{{ $summary['safe_groups'] }}</div>
                <div class="text-[10px] text-emerald-600 mt-0.5">Beda batch — aman di-offset 1 klik</div>
            </a>

            <a href="{{ route('supplies.negative.index', array_merge($cardQueryBase, ['status' => 'deficit'])) }}"
               class="bg-white rounded-2xl p-4 border {{ $status === 'deficit' ? 'border-rose-400 ring-1 ring-rose-300' : 'border-rose-200/80 hover:border-rose-300' }} transition">
                <div class="text-[11px] font-semibold text-rose-700">Kurang Stok (Total &lt; 0)</div>
                <div class="text-2xl font-extrabold text-rose-700 mt-1">{{ $summary['deficit_groups'] }}</div>
                <div class="text-[10px] text-rose-600 mt-0.5">Cek faktur belum input / mutasi / opname</div>
            </a>

            <div class="bg-white rounded-2xl p-4 border border-slate-200/80">
                <div class="text-[11px] font-semibold text-slate-500">Total Qty Minus</div>
                <div class="text-2xl font-extrabold text-rose-600 mt-1">{{ rtrim(rtrim(number_format($summary['total_negative_qty'], 3, '.', ','), '0'), '.') ?: '0' }}</div>
                <div class="text-[10px] text-slate-400 mt-0.5">Akumulasi baris bersaldo negatif</div>
            </div>
        </div>

        {{-- Filters --}}
        <form method="GET" action="{{ route('supplies.negative.index') }}" class="bg-white rounded-2xl p-4 border border-slate-200/80 flex flex-wrap items-end gap-3 text-xs">
            @if ($canSwitchBranch)
                <div class="min-w-[180px]">
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Cabang</label>
                    <select name="pharmacy_id" class="w-full h-9 rounded-xl border border-slate-200 px-3 bg-slate-50 text-xs font-medium">
                        <option value="all" {{ $selectedPharmacy === 'all' ? 'selected' : '' }}>Semua Cabang</option>
                        @foreach ($pharmacies as $pharm)
                            <option value="{{ $pharm->id }}" {{ (string) $selectedPharmacy === (string) $pharm->id ? 'selected' : '' }}>
                                {{ $pharm->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="min-w-[150px]">
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Lokasi</label>
                <select name="scope" class="w-full h-9 rounded-xl border border-slate-200 px-3 bg-slate-50 text-xs font-medium">
                    <option value="all" {{ $scope === 'all' ? 'selected' : '' }}>Semua Lokasi</option>
                    <option value="batches" {{ $scope === 'batches' ? 'selected' : '' }}>Gudang</option>
                    <option value="etalase" {{ $scope === 'etalase' ? 'selected' : '' }}>Etalase / Pelayanan</option>
                </select>
            </div>

            <div class="min-w-[180px]">
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Status</label>
                <select name="status" class="w-full h-9 rounded-xl border border-slate-200 px-3 bg-slate-50 text-xs font-medium">
                    <option value="all" {{ $status === 'all' ? 'selected' : '' }}>Semua Status</option>
                    <option value="return_wrong_batch" {{ $status === 'return_wrong_batch' ? 'selected' : '' }}>Retur Salah Batch (Total &ge; 0)</option>
                    <option value="return_any" {{ $status === 'return_any' ? 'selected' : '' }}>Semua Terkait Retur Beli</option>
                    <option value="safe" {{ $status === 'safe' ? 'selected' : '' }}>Siap Rebalance (Total &ge; 0)</option>
                    <option value="deficit" {{ $status === 'deficit' ? 'selected' : '' }}>Kurang Stok (Total &lt; 0)</option>
                </select>
            </div>

            <div class="flex-1 min-w-[200px]">
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Cari Obat / Kode / Batch</label>
                <input type="text" name="search" value="{{ $search }}" placeholder="Contoh: CHLORAMFECORT, F51592J, MINUS-AUTO..."
                       class="w-full h-9 rounded-xl border border-slate-200 px-3 bg-slate-50 text-xs">
            </div>

            <div class="min-w-[110px]">
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Per Halaman</label>
                <select name="per_page" onchange="this.form.submit()" class="w-full h-9 rounded-xl border border-slate-200 px-3 bg-slate-50 text-xs font-medium">
                    @foreach ([10, 25, 50, 100] as $opt)
                        <option value="{{ $opt }}" {{ (int) ($perPage ?? 25) === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="h-9 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold">
                    Filter
                </button>
                <a href="{{ route('supplies.negative.index') }}" class="h-9 px-3 inline-flex items-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold">
                    Reset
                </a>
            </div>
        </form>

        <div id="negativeStockFeedback" class="hidden rounded-xl px-4 py-3 text-xs font-semibold border"></div>

        {{-- Table --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="bg-slate-50 text-[11px] text-slate-600 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 font-bold">Obat</th>
                            <th class="px-4 py-3 font-bold">Cabang &amp; Lokasi</th>
                            <th class="px-4 py-3 font-bold">Rincian Batch</th>
                            <th class="px-4 py-3 font-bold text-right">Total Netto</th>
                            <th class="px-4 py-3 font-bold text-center">Status</th>
                            <th class="px-4 py-3 font-bold text-center w-44">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($groups as $g)
                            <tr class="hover:bg-slate-50/70 align-top">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-800">{{ $g['medicine_name'] }}</div>
                                    <div class="text-[10px] font-mono text-slate-500 mt-0.5">{{ $g['medicine_code'] }} · {{ $g['unit'] }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-700">{{ $g['pharmacy_name'] }}</div>
                                    <span class="inline-flex mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $g['scope'] === 'batches' ? 'bg-purple-50 text-purple-700 border border-purple-200' : 'bg-sky-50 text-sky-700 border border-sky-200' }}">
                                        {{ $g['scope_label'] }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($g['batches'] as $b)
                                            @php
                                                $batchReturnRefs = $b['return_refs'] ?? [];
                                                $batchReturnTitle = !empty($batchReturnRefs)
                                                    ? 'Dipotong retur: ' . collect($batchReturnRefs)->map(fn ($r) => $r['return_no'] . ($r['qty'] !== null ? ' (' . rtrim(rtrim(number_format($r['qty'], 2, '.', ''), '0'), '.') . ($r['unit'] ? ' ' . $r['unit'] : '') . ')' : ''))->implode(', ')
                                                    : '';
                                            @endphp
                                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border text-[10px] font-mono {{ $b['qty'] < 0 ? (!empty($batchReturnRefs) ? 'bg-amber-50 text-amber-800 border-amber-300' : 'bg-rose-50 text-rose-700 border-rose-200') : 'bg-emerald-50 text-emerald-700 border-emerald-200' }}"
                                                  @if ($batchReturnTitle) title="{{ $batchReturnTitle }}" @endif>
                                                @if (!empty($batchReturnRefs))
                                                    <span class="px-1 py-0.2 rounded bg-amber-500 text-white font-sans font-extrabold text-[9px] leading-tight">RT</span>
                                                @endif
                                                <span class="font-bold">{{ $b['batch_name'] }}</span>
                                                @if (!empty($b['expired_date']))
                                                    <span class="text-slate-500">({{ $b['expired_date'] }})</span>
                                                @endif
                                                @if (!empty($b['etalase_name']))
                                                    <span class="text-slate-400">· {{ $b['etalase_name'] }}</span>
                                                @endif
                                                <span class="font-extrabold">: {{ $b['qty'] > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format($b['qty'], 3, '.', ''), '0'), '.') }}</span>
                                            </span>
                                        @endforeach
                                    </div>
                                    @if (!empty($g['return_refs']))
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1 text-[10px]">
                                            <span class="text-amber-700 font-semibold">Sumber retur:</span>
                                            @foreach ($g['return_refs'] as $ref)
                                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-100/80 text-amber-900 border border-amber-200 font-mono font-bold">
                                                    {{ $ref['return_no'] }}
                                                    @if ($ref['qty'] !== null)
                                                        <span class="font-sans font-medium text-amber-700">({{ rtrim(rtrim(number_format($ref['qty'], 2, '.', ''), '0'), '.') }}{{ $ref['unit'] ? ' ' . $ref['unit'] : '' }})</span>
                                                    @endif
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-extrabold {{ $g['total_stock'] < 0 ? 'text-rose-600' : 'text-emerald-700' }}">
                                    {{ rtrim(rtrim(number_format($g['total_stock'], 3, '.', ''), '0'), '.') ?: '0' }}
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <div class="flex flex-col items-center gap-1">
                                        @if ($g['classification'] === 'safe')
                                            <span class="inline-flex px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                                Siap Rebalance
                                            </span>
                                        @else
                                            <span class="inline-flex px-2.5 py-1 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200">
                                                Kurang Stok
                                            </span>
                                        @endif
                                        @if (!empty($g['is_return_wrong_batch']))
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">
                                                ⚠ Retur Salah Batch
                                            </span>
                                        @elseif (!empty($g['has_return_deduction']))
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                                Terkait Retur Beli
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <div class="flex flex-col items-center gap-1.5">
                                        @if (!empty($g['has_return_deduction']) && !empty($canManagePurchaseReturns) && !empty($g['return_refs'][0]['return_no']))
                                            <a href="{{ route('finance.purchaseReturns.index', ['tab' => 'monitoring', 'search' => $g['return_refs'][0]['return_no']]) }}"
                                               class="w-full px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-[11px] font-bold transition">
                                                {{ !empty($g['is_return_wrong_batch']) ? 'Ganti Batch Retur' : 'Cek Retur Beli' }}
                                            </a>
                                        @endif
                                        @if ($g['classification'] === 'safe' && $canRebalance)
                                            <button type="button"
                                                    onclick="rebalanceSingle('{{ $g['scope'] }}', {{ $g['pharmacy_id'] }}, {{ $g['medicine_id'] }}, '{{ addslashes($g['medicine_name']) }}', {{ $g['total_stock'] }})"
                                                    class="w-full px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold transition">
                                                Rebalance Batch
                                            </button>
                                        @endif
                                        @if ($canReviseStock)
                                            <a href="{{ route('supplies.revision.index', ['medicine_id' => $g['medicine_id']]) }}"
                                               class="w-full px-3 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[11px] font-semibold transition">
                                                Revisi Stok
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-12 text-center text-slate-400 font-medium">
                                    Tidak ditemukan batch/etalase bersaldo minus pada filter ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($groups->total() > 0)
                <div class="px-4 py-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                    <div class="text-slate-500 font-medium">
                        Menampilkan <span class="font-bold text-slate-700">{{ $groups->firstItem() }}</span>–<span class="font-bold text-slate-700">{{ $groups->lastItem() }}</span>
                        dari <span class="font-bold text-slate-700">{{ $groups->total() }}</span> grup
                    </div>
                    @if ($groups->hasPages())
                        <div>
                            {{ $groups->links() }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</section>

<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    function showNegativeFeedback(message, isSuccess) {
        const el = document.getElementById('negativeStockFeedback');
        if (!el) return;
        el.textContent = message;
        el.className = 'rounded-xl px-4 py-3 text-xs font-semibold border ' + (
            isSuccess
                ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                : 'bg-rose-50 text-rose-700 border-rose-200'
        );
        el.classList.remove('hidden');
    }

    async function rebalanceSingle(scope, pharmacyId, medicineId, medName, totalStock) {
        if (!window.confirm(`Rebalance batch minus untuk "${medName}"?\n\nTotal stok tetap ${totalStock} (zero-sum offset dari batch positif ke batch minus).`)) {
            return;
        }
        try {
            const res = await fetch('{{ route("supplies.negative.rebalance") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ scope, pharmacy_id: pharmacyId, medicine_id: medicineId }),
            });
            const data = await res.json();
            if (!res.ok) {
                showNegativeFeedback(data.message || 'Gagal melakukan rebalance.', false);
                return;
            }
            showNegativeFeedback(data.message || 'Rebalance berhasil.', true);
            setTimeout(() => window.location.reload(), 700);
        } catch (err) {
            showNegativeFeedback('Terjadi kesalahan jaringan saat rebalance.', false);
        }
    }

    async function rebalanceAllSafe() {
        const count = {{ (int) ($summary['safe_groups'] ?? 0) }};
        if (!window.confirm(`Rebalance semua ${count} grup yang aman (Total >= 0) sesuai filter aktif?\n\nTotal stok tiap obat TIDAK berubah (zero-sum offset).`)) {
            return;
        }
        const btn = document.getElementById('btnRebalanceAll');
        if (btn) btn.disabled = true;
        try {
            const res = await fetch('{{ route("supplies.negative.rebalanceAll") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    scope: '{{ $scope }}',
                    pharmacy_id: '{{ $selectedPharmacy }}',
                }),
            });
            const data = await res.json();
            if (!res.ok) {
                showNegativeFeedback(data.message || 'Gagal melakukan rebalance massal.', false);
                if (btn) btn.disabled = false;
                return;
            }
            showNegativeFeedback(data.message || 'Rebalance massal selesai.', true);
            setTimeout(() => window.location.reload(), 900);
        } catch (err) {
            showNegativeFeedback('Terjadi kesalahan jaringan saat rebalance massal.', false);
            if (btn) btn.disabled = false;
        }
    }
</script>
@endsection

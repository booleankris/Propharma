@extends('layouts.app')

@section('title', 'Stok Batch Minus')

@section('style')
    <style>
        .neg-table-region {
            overflow: auto;
            max-inline-size: 100%;
            container-type: inline-size;
        }
        .neg-table {
            border-collapse: separate;
            border-spacing: 0;
            width: 100%;
        }
        .neg-table thead {
            position: sticky;
            inset-block-start: 0;
            z-index: 2;
        }
        @container (width < 760px) {
            .neg-table,
            .neg-table thead,
            .neg-table tbody,
            .neg-table tr,
            .neg-table th,
            .neg-table td {
                display: block;
                width: 100%;
            }
            .neg-table thead {
                display: none;
            }
            .neg-table tbody tr {
                margin-block-end: 0.85rem;
                border: 1px solid #e2e8f0;
                border-radius: 1rem;
                overflow: hidden;
                background: #fff;
            }
            .neg-table tbody th {
                position: sticky;
                inset-block-start: 0;
                z-index: 1;
                background: #f8fafc;
                border-bottom: 1px solid #e2e8f0;
            }
            .neg-table td[data-label]::before {
                content: attr(data-label);
                display: block;
                font-size: 10px;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #64748b;
                margin-bottom: 0.35rem;
            }
        }

        dialog.neg-dialog {
            padding: 0;
            border: 1px solid #e2e8f0;
            border-radius: 1.25rem;
            max-width: 34rem;
            width: calc(100% - 2rem);
            box-shadow: 0 24px 48px -12px rgba(15, 23, 42, 0.25);
            background: #ffffff;
            margin: auto;
        }
        dialog.neg-dialog:modal {
            overscroll-behavior: contain;
        }
        dialog.neg-dialog::backdrop {
            background: rgba(15, 23, 42, 0.5);
            backdrop-filter: blur(2px);
            overflow: hidden;
            overscroll-behavior: contain;
        }
    </style>
@endsection

@section('content')
@php
    $fmtNum = static function ($val): string {
        $n = round((float) $val, 3);
        if (abs($n) < 0.0001) {
            return '0';
        }
        $str = number_format($n, 3, '.', ',');
        return str_contains($str, '.') ? rtrim(rtrim($str, '0'), '.') : $str;
    };
    $fmtEd = static function (?string $raw): string {
        if (empty($raw)) {
            return '-';
        }
        try {
            return \Carbon\Carbon::parse($raw)->format('d/m/Y');
        } catch (\Throwable $e) {
            return (string) $raw;
        }
    };
    $cardQueryBase = \Illuminate\Support\Arr::except(request()->query(), ['page']);
@endphp

<section class="section px-4 pb-12">
    <div class="section-body space-y-4">

        {{-- Header --}}
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-start sm:items-center gap-3.5">
                <div class="w-11 h-11 rounded-2xl bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                </div>
                <div>
                    <h1 class="text-lg font-bold text-slate-900 tracking-tight">Daftar Stok Batch Minus</h1>
                    <p class="text-xs text-slate-500 mt-0.5 leading-relaxed">
                        Halaman ini memisahkan obat yang <strong>salah terpotong batchnya</strong> (stok sebenarnya masih ada di batch lain) dan obat yang <strong>stok fisiknya memang kurang</strong>.
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <a href="{{ route('supplies.index') }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition">
                    Buka Kartu Stok
                </a>
                @if ($canRebalance && ($summary['safe_groups'] ?? 0) > 0)
                    <button type="button" onclick="openBulkCleanupDialog()"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow-xs transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                        <span>Rapikan Semua yang Bisa Disesuaikan ({{ $summary['safe_groups'] }})</span>
                    </button>
                @endif
            </div>
        </div>

        {{-- Kategori Masalah (4 Kartu Saling Melengkapi: Retur Salah Batch + Salah Potong Lain + Stok Kurang = Total) --}}
        <nav aria-label="Filter kategori stok minus" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @php
                $isAllActive = $status === 'all';
                $isReturnActive = $status === 'return_wrong_batch';
                $isOtherSafeActive = $status === 'other_safe';
                $isDeficitActive = $status === 'deficit';
            @endphp

            <a href="{{ route('supplies.negative.index', array_merge($cardQueryBase, ['status' => 'all'])) }}"
               @if ($isAllActive) aria-current="page" @endif
               class="group relative bg-white rounded-2xl p-4 border transition flex flex-col justify-between {{ $isAllActive ? 'border-slate-800 bg-slate-50/70 shadow-xs' : 'border-slate-200 hover:border-slate-400' }}">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-700">Semua Masalah</span>
                        @if ($isAllActive)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-white">Aktif</span>
                        @endif
                    </div>
                    <div class="text-2xl font-extrabold text-slate-900 mt-1.5">{{ $summary['total_groups'] }}</div>
                </div>
                <p class="text-[11px] text-slate-500 mt-1">
                    Gudang {{ $summary['warehouse_groups'] }} · Pelayanan {{ $summary['etalase_groups'] }}
                </p>
                @if ($isAllActive)
                    <span class="block mt-2.5 h-1 w-full rounded-full bg-slate-800" aria-hidden="true"></span>
                @endif
            </a>

            <a href="{{ route('supplies.negative.index', array_merge($cardQueryBase, ['status' => 'return_wrong_batch'])) }}"
               @if ($isReturnActive) aria-current="page" @endif
               class="group relative bg-white rounded-2xl p-4 border transition flex flex-col justify-between {{ $isReturnActive ? 'border-amber-500 bg-amber-50/50 shadow-xs' : 'border-amber-200 hover:border-amber-400' }}">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-amber-800">1. Retur Salah Batch</span>
                        @if ($isReturnActive)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-600 text-white">Aktif</span>
                        @endif
                    </div>
                    <div class="text-2xl font-extrabold text-amber-700 mt-1.5">{{ $summary['return_wrong_batch_groups'] ?? 0 }}</div>
                </div>
                <p class="text-[11px] text-amber-700/90 mt-1">
                    Retur memotong batch kosong, padahal stoknya ada di batch lain.
                </p>
                @if ($isReturnActive)
                    <span class="block mt-2.5 h-1 w-full rounded-full bg-amber-500" aria-hidden="true"></span>
                @endif
            </a>

            <a href="{{ route('supplies.negative.index', array_merge($cardQueryBase, ['status' => 'other_safe'])) }}"
               @if ($isOtherSafeActive) aria-current="page" @endif
               class="group relative bg-white rounded-2xl p-4 border transition flex flex-col justify-between {{ $isOtherSafeActive ? 'border-emerald-600 bg-emerald-50/50 shadow-xs' : 'border-emerald-200 hover:border-emerald-400' }}">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-emerald-800">2. Beda Batch (Non-Retur)</span>
                        @if ($isOtherSafeActive)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-600 text-white">Aktif</span>
                        @endif
                    </div>
                    <div class="text-2xl font-extrabold text-emerald-700 mt-1.5">{{ $summary['other_safe_groups'] ?? 0 }}</div>
                </div>
                <p class="text-[11px] text-emerald-700/90 mt-1">
                    Salah potong batch saat jual/mutasi, stok tersedia di batch lain.
                </p>
                @if ($isOtherSafeActive)
                    <span class="block mt-2.5 h-1 w-full rounded-full bg-emerald-600" aria-hidden="true"></span>
                @endif
            </a>

            <a href="{{ route('supplies.negative.index', array_merge($cardQueryBase, ['status' => 'deficit'])) }}"
               @if ($isDeficitActive) aria-current="page" @endif
               class="group relative bg-white rounded-2xl p-4 border transition flex flex-col justify-between {{ $isDeficitActive ? 'border-rose-600 bg-rose-50/50 shadow-xs' : 'border-rose-200 hover:border-rose-400' }}">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-rose-800">3. Stok Fisik Kurang</span>
                        @if ($isDeficitActive)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-600 text-white">Aktif</span>
                        @endif
                    </div>
                    <div class="text-2xl font-extrabold text-rose-700 mt-1.5">{{ $summary['deficit_groups'] }}</div>
                </div>
                <p class="text-[11px] text-rose-700/90 mt-1">
                    Total semua batch minus — cek faktur belum input atau revisi stok.
                </p>
                @if ($isDeficitActive)
                    <span class="block mt-2.5 h-1 w-full rounded-full bg-rose-600" aria-hidden="true"></span>
                @endif
            </a>
        </nav>

        {{-- Filter Bar Sederhana (tanpa duplikasi Status) --}}
        <form method="GET" action="{{ route('supplies.negative.index') }}" class="bg-white rounded-2xl p-4 border border-slate-200/80 flex flex-wrap items-end gap-3 text-xs">
            <input type="hidden" name="status" value="{{ $status }}">

            @if ($canSwitchBranch)
                <div class="min-w-[170px]">
                    <label for="filterPharmacy" class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Cabang</label>
                    <select id="filterPharmacy" name="pharmacy_id" onchange="this.form.submit()" class="w-full h-9 rounded-xl border border-slate-200 px-3 bg-slate-50 text-xs font-medium text-slate-800">
                        <option value="all" {{ $selectedPharmacy === 'all' ? 'selected' : '' }}>Semua Cabang</option>
                        @foreach ($pharmacies as $pharm)
                            <option value="{{ $pharm->id }}" {{ (string) $selectedPharmacy === (string) $pharm->id ? 'selected' : '' }}>
                                {{ $pharm->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="min-w-[155px]">
                <label for="filterScope" class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Lokasi</label>
                <select id="filterScope" name="scope" onchange="this.form.submit()" class="w-full h-9 rounded-xl border border-slate-200 px-3 bg-slate-50 text-xs font-medium text-slate-800">
                    <option value="all" {{ $scope === 'all' ? 'selected' : '' }}>Semua Lokasi</option>
                    <option value="batches" {{ $scope === 'batches' ? 'selected' : '' }}>Gudang</option>
                    <option value="etalase" {{ $scope === 'etalase' ? 'selected' : '' }}>Etalase / Pelayanan</option>
                </select>
            </div>

            <div class="flex-1 min-w-[220px]">
                <label for="filterSearch" class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Cari Obat / Kode / Batch / No. Retur</label>
                <input id="filterSearch" type="search" name="search" value="{{ $search }}" placeholder="Contoh: FATIGON, RET-2612/0036, OPN-..."
                       class="w-full h-9 rounded-xl border border-slate-200 px-3 bg-slate-50 text-xs text-slate-800">
            </div>

            <div class="min-w-[100px]">
                <label for="filterPerPage" class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Tampilkan</label>
                <select id="filterPerPage" name="per_page" onchange="this.form.submit()" class="w-full h-9 rounded-xl border border-slate-200 px-3 bg-slate-50 text-xs font-medium text-slate-800">
                    @foreach ([10, 25, 50, 100] as $opt)
                        <option value="{{ $opt }}" {{ (int) ($perPage ?? 25) === $opt ? 'selected' : '' }}>{{ $opt }} / hal</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="h-9 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer">
                    Cari
                </button>
                <a href="{{ route('supplies.negative.index') }}" class="h-9 px-3 inline-flex items-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold">
                    Reset
                </a>
            </div>
        </form>

        <div id="negativeStockFeedback" class="hidden rounded-xl px-4 py-3 text-xs font-semibold border" role="status" aria-live="polite"></div>

        {{-- Tabel Utama --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-2xs">
            <div class="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/50">
                <h2 id="negativeTableHeading" class="text-xs font-bold text-slate-700">
                    @if ($status === 'return_wrong_batch')
                        Menampilkan: Retur Salah Batch ({{ $groups->total() }})
                    @elseif ($status === 'other_safe')
                        Menampilkan: Beda Batch Non-Retur ({{ $groups->total() }})
                    @elseif ($status === 'deficit')
                        Menampilkan: Stok Fisik Kurang ({{ $groups->total() }})
                    @elseif ($status === 'safe')
                        Menampilkan: Semua yang Bisa Dirapikan ({{ $groups->total() }})
                    @elseif ($status === 'return_any')
                        Menampilkan: Semua Terkait Retur Beli ({{ $groups->total() }})
                    @else
                        Menampilkan: Semua Masalah Stok Minus ({{ $groups->total() }})
                    @endif
                </h2>
                @if ($status === 'return_wrong_batch')
                    <span class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-1 rounded-lg">
                        Klik <strong>Perbaiki di Retur</strong> untuk memindahkan batch di dokumen retur, atau <strong>Rapikan Saldo</strong> untuk langsung menyamakan stok batch.
                    </span>
                @elseif ($status === 'other_safe')
                    <span class="text-[11px] text-emerald-800 bg-emerald-50 border border-emerald-200 px-2.5 py-1 rounded-lg">
                        Klik <strong>Rapikan Saldo</strong> untuk memindahkan minus ke batch yang bersaldo positif (total stok tidak berubah).
                    </span>
                @elseif ($status === 'deficit')
                    <span class="text-[11px] text-rose-800 bg-rose-50 border border-rose-200 px-2.5 py-1 rounded-lg">
                        Total stok semua batch di bawah 0. Periksa faktur pembelian / mutasi masuk, atau klik <strong>Revisi Stok</strong>.
                    </span>
                @endif
            </div>

            <div tabindex="0" role="region" aria-labelledby="negativeTableHeading" class="neg-table-region">
                <table class="neg-table text-left text-xs">
                    <thead class="bg-slate-50 text-[11px] text-slate-600 border-b border-slate-200">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-bold min-w-[210px]">Obat &amp; Lokasi</th>
                            <th scope="col" class="px-4 py-3 font-bold min-w-[300px]">Batch Minus vs Batch yang Ada Stok</th>
                            <th scope="col" class="px-4 py-3 font-bold text-right whitespace-nowrap">Total Stok</th>
                            <th scope="col" class="px-4 py-3 font-bold min-w-[165px]">Penyebab</th>
                            <th scope="col" class="px-4 py-3 font-bold text-center w-48">Langkah Perbaikan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($groups as $idx => $g)
                            @php
                                $negBatches = array_values(array_filter($g['batches'], fn ($b) => (float) $b['qty'] < -0.0001));
                                $posBatches = array_values(array_filter($g['batches'], fn ($b) => (float) $b['qty'] > 0.0001));
                                $primaryReturnNo = $g['return_refs'][0]['return_no'] ?? null;
                                $rowPreview = [
                                    'scope' => $g['scope'],
                                    'pharmacy_id' => $g['pharmacy_id'],
                                    'pharmacy_name' => $g['pharmacy_name'],
                                    'scope_label' => $g['scope_label'],
                                    'medicine_id' => $g['medicine_id'],
                                    'medicine_name' => $g['medicine_name'],
                                    'unit' => $g['unit'],
                                    'total_stock' => $g['total_stock'],
                                    'return_no' => $primaryReturnNo,
                                    'changes' => array_map(fn ($c) => [
                                        'batch_name' => $c['batch_name'],
                                        'ed' => $fmtEd($c['expired_date'] ?? null),
                                        'etalase_name' => $c['etalase_name'] ?? null,
                                        'old' => $fmtNum($c['old']),
                                        'new' => $fmtNum($c['new']),
                                    ], $g['rebalance_preview'] ?? []),
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/70 align-top">
                                <th scope="row" class="px-4 py-3.5 text-left font-normal">
                                    <div class="font-bold text-slate-900 leading-snug">{{ $g['medicine_name'] }}</div>
                                    <div class="text-[11px] font-mono text-slate-500 mt-0.5">{{ $g['medicine_code'] }} · {{ $g['unit'] }}</div>
                                    <div class="mt-1.5 inline-flex items-center gap-1.5 text-[11px]">
                                        <span class="font-semibold text-slate-700">{{ $g['pharmacy_name'] }}</span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $g['scope'] === 'batches' ? 'bg-purple-50 text-purple-700 border border-purple-200' : 'bg-sky-50 text-sky-700 border border-sky-200' }}">
                                            {{ $g['scope'] === 'batches' ? 'Gudang' : 'Pelayanan' }}
                                        </span>
                                    </div>
                                </th>

                                <td data-label="Kondisi Batch" class="px-4 py-3.5 space-y-2">
                                    {{-- Baris 1: Batch yang minus --}}
                                    <div>
                                        <div class="text-[10px] font-bold uppercase tracking-wide text-rose-700 mb-1">Batch yang minus:</div>
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($negBatches as $b)
                                                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border text-[11px] font-mono bg-rose-50 text-rose-800 border-rose-200">
                                                    <span class="font-bold">{{ $b['batch_name'] }}</span>
                                                    @if (!empty($b['expired_date']))
                                                        <span class="text-rose-600 font-sans text-[10px]">ED {{ $fmtEd($b['expired_date']) }}</span>
                                                    @endif
                                                    @if (!empty($b['etalase_name']))
                                                        <span class="text-slate-500 font-sans text-[10px]">· {{ $b['etalase_name'] }}</span>
                                                    @endif
                                                    <span class="font-extrabold text-rose-700">{{ $fmtNum($b['qty']) }}</span>
                                                </span>
                                            @endforeach
                                        </div>
                                        @if (!empty($g['return_refs']))
                                            <div class="mt-1 text-[11px] text-amber-800 flex flex-wrap items-center gap-1">
                                                <span>Terpotong retur:</span>
                                                @foreach ($g['return_refs'] as $ref)
                                                    <span class="font-mono font-bold bg-amber-100 px-1.5 py-0.5 rounded border border-amber-200">
                                                        {{ $ref['return_no'] }}@if($ref['qty'] !== null) ({{ $fmtNum($ref['qty']) }}{{ $ref['unit'] ? ' ' . $ref['unit'] : '' }})@endif
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>

                                    {{-- Baris 2: Batch lain yang masih punya stok --}}
                                    @if (!empty($posBatches))
                                        <div>
                                            <div class="text-[10px] font-bold uppercase tracking-wide text-emerald-700 mb-1">Stok tersedia di batch lain:</div>
                                            <div class="flex flex-wrap gap-1.5">
                                                @foreach ($posBatches as $b)
                                                    <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border text-[11px] font-mono bg-emerald-50 text-emerald-800 border-emerald-200">
                                                        <span class="font-bold">{{ $b['batch_name'] }}</span>
                                                        @if (!empty($b['expired_date']))
                                                            <span class="text-emerald-700 font-sans text-[10px]">ED {{ $fmtEd($b['expired_date']) }}</span>
                                                        @endif
                                                        @if (!empty($b['etalase_name']))
                                                            <span class="text-slate-500 font-sans text-[10px]">· {{ $b['etalase_name'] }}</span>
                                                        @endif
                                                        <span class="font-extrabold text-emerald-700">+{{ $fmtNum($b['qty']) }}</span>
                                                    </span>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </td>

                                <td data-label="Total Stok" class="px-4 py-3.5 text-right whitespace-nowrap">
                                    <div class="text-sm font-extrabold {{ $g['total_stock'] < 0 ? 'text-rose-600' : 'text-slate-900' }}">
                                        {{ $fmtNum($g['total_stock']) }}
                                        <span class="text-[11px] font-semibold text-slate-500">{{ $g['unit'] }}</span>
                                    </div>
                                    <div class="text-[10px] mt-0.5 {{ $g['total_stock'] < 0 ? 'text-rose-600 font-semibold' : 'text-slate-500' }}">
                                        @if ($g['total_stock'] < -0.0001)
                                            Kurang {{ $fmtNum(abs($g['total_stock'])) }}
                                        @elseif ($g['total_stock'] > 0.0001)
                                            Sisa stok normal
                                        @else
                                            Habis (Pas 0)
                                        @endif
                                    </div>
                                </td>

                                <td data-label="Penyebab" class="px-4 py-3.5">
                                    @if (!empty($g['is_return_wrong_batch']))
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-300">
                                            Retur Salah Batch
                                        </span>
                                        <p class="text-[11px] text-slate-500 mt-1 leading-snug">
                                            Retur memotong batch kosong; stok aslinya ada di batch lain.
                                        </p>
                                    @elseif ($g['classification'] === 'safe')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                            Beda Batch
                                        </span>
                                        <p class="text-[11px] text-slate-500 mt-1 leading-snug">
                                            Penjualan/mutasi kena batch lama atau MINUS-AUTO.
                                        </p>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                            Stok Kurang
                                        </span>
                                        <p class="text-[11px] text-slate-500 mt-1 leading-snug">
                                            @if (!empty($g['has_return_deduction']) && $primaryReturnNo)
                                                Faktur untuk retur {{ $primaryReturnNo }} belum masuk / stok kurang.
                                            @else
                                                Faktur/mutasi belum diinput atau selisih stok opname.
                                            @endif
                                        </p>
                                    @endif
                                </td>

                                <td data-label="Langkah Perbaikan" class="px-4 py-3.5 text-center">
                                    <div class="flex flex-col items-stretch gap-1.5">
                                        @if (!empty($g['is_return_wrong_batch']))
                                            @if (!empty($canManagePurchaseReturns) && $primaryReturnNo)
                                                <a href="{{ route('finance.purchaseReturns.index', ['tab' => 'monitoring', 'branch' => $g['pharmacy_id'], 'search' => $primaryReturnNo]) }}"
                                                   class="px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-[11px] font-bold text-center transition shadow-2xs">
                                                    Perbaiki di Retur
                                                </a>
                                                @if ($canRebalance)
                                                    <button type="button"
                                                            onclick='openSingleCleanupDialog(@json($rowPreview))'
                                                            class="px-2 py-1 rounded-lg text-[11px] font-semibold text-slate-600 hover:text-emerald-700 hover:bg-emerald-50 transition cursor-pointer">
                                                        Rapikan saldo otomatis
                                                    </button>
                                                @endif
                                            @elseif ($canRebalance)
                                                <button type="button"
                                                        onclick='openSingleCleanupDialog(@json($rowPreview))'
                                                        class="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold text-center transition cursor-pointer shadow-2xs">
                                                    Rapikan Saldo
                                                </button>
                                            @endif
                                        @elseif ($g['classification'] === 'safe')
                                            @if ($canRebalance)
                                                <button type="button"
                                                        onclick='openSingleCleanupDialog(@json($rowPreview))'
                                                        class="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold text-center transition cursor-pointer shadow-2xs">
                                                    Rapikan Saldo
                                                </button>
                                            @endif
                                            @if ($canReviseStock)
                                                <a href="{{ route('supplies.revision.index', ['medicine_id' => $g['medicine_id'], 'target_mode' => $g['scope'] === 'batches' ? 'gudang' : 'pelayanan']) }}"
                                                   class="px-2 py-1 rounded-lg text-[11px] font-semibold text-slate-500 hover:text-indigo-700 hover:bg-indigo-50 transition">
                                                    Buka Revisi Stok
                                                </a>
                                            @endif
                                        @else
                                            @if ($canReviseStock)
                                                <a href="{{ route('supplies.revision.index', ['medicine_id' => $g['medicine_id'], 'target_mode' => $g['scope'] === 'batches' ? 'gudang' : 'pelayanan']) }}"
                                                   class="px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-bold text-center transition shadow-2xs">
                                                    Revisi Stok
                                                </a>
                                            @endif
                                            @if (!empty($g['has_return_deduction']) && !empty($canManagePurchaseReturns) && $primaryReturnNo)
                                                <a href="{{ route('finance.purchaseReturns.index', ['tab' => 'monitoring', 'branch' => $g['pharmacy_id'], 'search' => $primaryReturnNo]) }}"
                                                   class="px-2 py-1 rounded-lg text-[11px] font-semibold text-amber-700 hover:bg-amber-50 transition">
                                                    Cek {{ $primaryReturnNo }}
                                                </a>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-14 text-center text-slate-400 font-medium">
                                    Tidak ada stok batch minus pada filter ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($groups->total() > 0)
                <div class="px-4 py-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs bg-slate-50/40">
                    <div class="text-slate-500 font-medium">
                        Menampilkan <span class="font-bold text-slate-800">{{ $groups->firstItem() }}</span>–<span class="font-bold text-slate-800">{{ $groups->lastItem() }}</span>
                        dari <span class="font-bold text-slate-800">{{ $groups->total() }}</span> obat bermasalah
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

{{-- Dialog Konfirmasi Rapikan Batch (menggantikan window.confirm yang membingungkan) --}}
<dialog id="rebalanceConfirmDialog" class="neg-dialog" closedby="any" aria-labelledby="rebalanceDialogTitle">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50">
        <h1 id="rebalanceDialogTitle" class="text-sm font-bold text-slate-900">Konfirmasi Perapihan Saldo Batch</h1>
        <form method="dialog">
            <button type="submit" value="cancel" class="w-7 h-7 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200 flex items-center justify-center cursor-pointer" aria-label="Tutup">✕</button>
        </form>
    </div>

    <div class="p-5 space-y-3.5 text-xs text-slate-700">
        <div id="dialogItemHeader" class="p-3 rounded-xl bg-slate-50 border border-slate-200"></div>

        <p id="dialogSummaryLead" class="text-slate-600 leading-relaxed"></p>

        <div id="dialogPreviewBox" class="hidden border border-slate-200 rounded-xl overflow-hidden">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2 font-bold">Batch</th>
                        <th class="px-3 py-2 font-bold text-right">Sebelumnya</th>
                        <th class="px-3 py-2 font-bold text-right">Setelah Dirapikan</th>
                    </tr>
                </thead>
                <tbody id="dialogPreviewRows" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>

        <div id="dialogReturnNote" class="hidden p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[11px] leading-snug"></div>
        <div id="dialogErrorBanner" class="hidden p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-semibold"></div>
    </div>

    <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
        <form method="dialog">
            <button type="submit" value="cancel" autofocus class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold cursor-pointer">
                Batal
            </button>
        </form>
        <button type="button" id="btnConfirmRebalance" onclick="executeDialogCleanup()" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer">
            Ya, Rapikan Sekarang
        </button>
    </div>
</dialog>
@endsection

@section('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
    const rebalanceDialog = document.getElementById('rebalanceConfirmDialog');
    let pendingCleanupAction = null;

    if (rebalanceDialog && !('closedBy' in HTMLDialogElement.prototype)) {
        const isOutsideDialog = (e, dlg) => {
            const r = dlg.getBoundingClientRect();
            return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        };
        let pressedOutside = false;
        rebalanceDialog.addEventListener('pointerdown', (e) => {
            pressedOutside = isOutsideDialog(e, rebalanceDialog);
        });
        rebalanceDialog.addEventListener('pointerup', (e) => {
            if (pressedOutside && isOutsideDialog(e, rebalanceDialog)) {
                rebalanceDialog.close('');
            }
        });
    }

    if (rebalanceDialog) {
        rebalanceDialog.addEventListener('close', () => {
            rebalanceDialog.returnValue = '';
        });
    }

    function escapeText(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/[&<>"']/g, (m) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[m]));
    }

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

    window.openSingleCleanupDialog = function(item) {
        if (!rebalanceDialog || !item) return;
        pendingCleanupAction = { type: 'single', item };

        document.getElementById('rebalanceDialogTitle').textContent = 'Rapikan Saldo Batch';
        document.getElementById('dialogItemHeader').innerHTML = `
            <div class="font-bold text-slate-900">${escapeText(item.medicine_name)}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">${escapeText(item.pharmacy_name)} · ${escapeText(item.scope === 'batches' ? 'Gudang' : 'Pelayanan')}</div>
        `;
        document.getElementById('dialogSummaryLead').innerHTML =
            `Saldo batch minus akan ditutup menggunakan stok dari batch yang masih tersedia. Total stok obat tetap <b>${escapeText(item.total_stock)} ${escapeText(item.unit)}</b> (tidak menambah atau mengurangi stok fisik).`;

        const previewBox = document.getElementById('dialogPreviewBox');
        const previewRows = document.getElementById('dialogPreviewRows');
        const changes = Array.isArray(item.changes) ? item.changes : [];
        if (changes.length > 0) {
            previewRows.innerHTML = changes.map((c) => `
                <tr>
                    <td class="px-3 py-2 font-mono font-semibold text-slate-800">
                        ${escapeText(c.batch_name)}
                        <span class="block text-[10px] font-sans font-normal text-slate-400">ED ${escapeText(c.ed)}${c.etalase_name ? ' · ' + escapeText(c.etalase_name) : ''}</span>
                    </td>
                    <td class="px-3 py-2 text-right font-mono font-bold ${String(c.old).trim().startsWith('-') ? 'text-rose-600' : 'text-emerald-700'}">${escapeText(c.old)}</td>
                    <td class="px-3 py-2 text-right font-mono font-extrabold text-slate-900">${escapeText(c.new)}</td>
                </tr>
            `).join('');
            previewBox.classList.remove('hidden');
        } else {
            previewBox.classList.add('hidden');
            previewRows.innerHTML = '';
        }

        const returnNote = document.getElementById('dialogReturnNote');
        if (item.return_no) {
            returnNote.innerHTML = `<b>Catatan Retur (${escapeText(item.return_no)}):</b> Aksi ini merapikan saldo batch di stok saja. Jika ingin nomor batch di dokumen Retur Beli ikut berubah, klik tombol <b>Perbaiki di Retur</b> pada tabel.`;
            returnNote.classList.remove('hidden');
        } else {
            returnNote.classList.add('hidden');
            returnNote.innerHTML = '';
        }

        document.getElementById('dialogErrorBanner').classList.add('hidden');
        const btn = document.getElementById('btnConfirmRebalance');
        btn.disabled = false;
        btn.textContent = 'Ya, Rapikan Sekarang';

        rebalanceDialog.showModal();
    };

    window.openBulkCleanupDialog = function() {
        if (!rebalanceDialog) return;
        const count = {{ (int) ($summary['safe_groups'] ?? 0) }};
        pendingCleanupAction = { type: 'bulk' };

        document.getElementById('rebalanceDialogTitle').textContent = 'Rapikan Semua Batch yang Aman';
        document.getElementById('dialogItemHeader').innerHTML = `
            <div class="font-bold text-slate-900">${count} obat siap dirapikan otomatis</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Sesuai filter cabang &amp; lokasi yang sedang dipilih</div>
        `;
        document.getElementById('dialogSummaryLead').innerHTML =
            `Seluruh obat yang punya batch minus tetapi <b>stok fisiknya masih ada di batch lain (total &ge; 0)</b> akan disesuaikan otomatis. Obat yang stok totalnya kurang (&lt; 0) tidak akan tersentuh.`;

        document.getElementById('dialogPreviewBox').classList.add('hidden');
        document.getElementById('dialogPreviewRows').innerHTML = '';
        document.getElementById('dialogReturnNote').classList.add('hidden');
        document.getElementById('dialogErrorBanner').classList.add('hidden');

        const btn = document.getElementById('btnConfirmRebalance');
        btn.disabled = false;
        btn.textContent = `Ya, Rapikan ${count} Obat`;

        rebalanceDialog.showModal();
    };

    window.executeDialogCleanup = async function() {
        if (!pendingCleanupAction) return;
        const btn = document.getElementById('btnConfirmRebalance');
        const errBox = document.getElementById('dialogErrorBanner');
        errBox.classList.add('hidden');
        btn.disabled = true;
        btn.textContent = 'Memproses...';

        try {
            let url = '';
            let body = {};
            if (pendingCleanupAction.type === 'single') {
                url = '{{ route("supplies.negative.rebalance") }}';
                body = {
                    scope: pendingCleanupAction.item.scope,
                    pharmacy_id: pendingCleanupAction.item.pharmacy_id,
                    medicine_id: pendingCleanupAction.item.medicine_id,
                };
            } else {
                url = '{{ route("supplies.negative.rebalanceAll") }}';
                body = {
                    scope: '{{ $scope }}',
                    pharmacy_id: '{{ $selectedPharmacy }}',
                };
            }

            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(body),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                errBox.textContent = data.message || 'Gagal merapikan saldo batch.';
                errBox.classList.remove('hidden');
                btn.disabled = false;
                btn.textContent = 'Coba Lagi';
                return;
            }

            rebalanceDialog.close('confirmed');
            showNegativeFeedback(data.message || 'Saldo batch berhasil dirapikan.', true);
            setTimeout(() => window.location.reload(), 600);
        } catch (err) {
            errBox.textContent = 'Terjadi kesalahan jaringan saat memproses.';
            errBox.classList.remove('hidden');
            btn.disabled = false;
            btn.textContent = 'Coba Lagi';
        }
    };
</script>
@endsection

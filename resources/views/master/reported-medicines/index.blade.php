@extends('layouts.app')

@section('title', 'Master Pelaporan Obat')

@section('style')
    <link rel="stylesheet" href="{{ asset('templates/library/datatables/media/css/jquery.dataTables.min.css') }}">
    <link rel="stylesheet" href="{{ asset('templates/library/izitoast/dist/css/iziToast.min.css') }}">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        .select2-container .select2-selection--single {
            height: 42px !important;
            padding: 6px 10px !important;
            display: flex !important;
            align-items: center !important;
            border-radius: 0.75rem !important;
            border-color: #d1d5db !important;
        }

        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 38px !important;
            font-size: 13px !important;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 38px !important;
        }

        #table-reported tbody tr:hover {
            background-color: #f8fafc;
        }

        .btn-action-edit {
            display: inline-flex !important;
            align-items: center !important;
            gap: 4px !important;
            padding: 5px 10px !important;
            border-radius: 8px !important;
            background-color: #2563eb !important;
            color: #ffffff !important;
            font-size: 11px !important;
            font-weight: 700 !important;
            border: none !important;
            cursor: pointer !important;
            transition: all 0.15s ease !important;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08) !important;
            line-height: 1 !important;
        }

        .btn-action-edit:hover {
            background-color: #1d4ed8 !important;
            transform: translateY(-1px) !important;
        }

        .btn-action-delete {
            display: inline-flex !important;
            align-items: center !important;
            gap: 4px !important;
            padding: 5px 10px !important;
            border-radius: 8px !important;
            background-color: #e11d48 !important;
            color: #ffffff !important;
            font-size: 11px !important;
            font-weight: 700 !important;
            border: none !important;
            cursor: pointer !important;
            transition: all 0.15s ease !important;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08) !important;
            line-height: 1 !important;
        }

        .btn-action-delete:hover {
            background-color: #be123c !important;
            transform: translateY(-1px) !important;
        }

        .btn-submit-add {
            background-color: #2563eb !important;
            color: #ffffff !important;
            box-shadow: 0 1px 3px rgba(37, 99, 235, 0.2) !important;
        }

        .btn-submit-add:hover {
            background-color: #1d4ed8 !important;
        }

        .btn-download-export {
            background: linear-gradient(135deg, #059669, #0d9488) !important;
            color: #ffffff !important;
            box-shadow: 0 1px 3px rgba(5, 150, 105, 0.2) !important;
        }

        .btn-download-export:hover {
            background: linear-gradient(135deg, #047857, #0f766e) !important;
        }

        .badge-group {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 9999px;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.02em;
            text-transform: uppercase;
            line-height: 1.2;
        }

        .badge-group-narko {
            background-color: #ffe4e6;
            color: #be123c;
            border: 1px solid #fecdd3;
        }

        .badge-group-psiko {
            background-color: #e0e7ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
        }

        .badge-group-other {
            background-color: #f3f4f6;
            color: #4b5563;
            border: 1px solid #e5e7eb;
        }

        .group-tabs-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            margin-bottom: 16px;
        }

        .btn-group-tab {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border-radius: 12px;
            border: 1px solid #e5e7eb;
            background-color: #f9fafb;
            color: #4b5563;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .btn-group-tab:hover {
            background-color: #f3f4f6;
            color: #111827;
        }

        .btn-group-tab .tab-pill {
            padding: 1px 7px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 700;
            background-color: #e5e7eb;
            color: #374151;
        }

        .btn-group-tab.is-active[data-group="narkotika"] {
            background-color: #e11d48;
            border-color: #e11d48;
            color: #ffffff;
            box-shadow: 0 2px 4px rgba(225, 29, 72, 0.25);
        }

        .btn-group-tab.is-active[data-group="narkotika"] .tab-pill {
            background-color: rgba(255, 255, 255, 0.22);
            color: #ffffff;
        }

        .btn-group-tab.is-active[data-group="psikotropika"] {
            background-color: #4f46e5;
            border-color: #4f46e5;
            color: #ffffff;
            box-shadow: 0 2px 4px rgba(79, 70, 229, 0.25);
        }

        .btn-group-tab.is-active[data-group="psikotropika"] .tab-pill {
            background-color: rgba(255, 255, 255, 0.22);
            color: #ffffff;
        }

        .btn-group-tab.is-active[data-group="other"],
        .btn-group-tab.is-active[data-group="all"] {
            background-color: #1f2937;
            border-color: #1f2937;
            color: #ffffff;
            box-shadow: 0 2px 4px rgba(31, 41, 55, 0.2);
        }

        .btn-group-tab.is-active[data-group="other"] .tab-pill,
        .btn-group-tab.is-active[data-group="all"] .tab-pill {
            background-color: rgba(255, 255, 255, 0.2);
            color: #ffffff;
        }

        .btn-export-narko,
        .btn-export-psiko,
        .btn-export-other,
        .btn-export-all {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 9px 14px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 700;
            border: none;
            cursor: pointer;
            transition: all 0.15s ease;
            white-space: nowrap;
        }

        .btn-export-narko {
            background: linear-gradient(135deg, #e11d48, #be123c) !important;
            color: #ffffff !important;
            box-shadow: 0 1px 3px rgba(225, 29, 72, 0.25) !important;
        }

        .btn-export-narko:hover {
            background: linear-gradient(135deg, #be123c, #9f1239) !important;
        }

        .btn-export-psiko {
            background: linear-gradient(135deg, #4f46e5, #4338ca) !important;
            color: #ffffff !important;
            box-shadow: 0 1px 3px rgba(79, 70, 229, 0.25) !important;
        }

        .btn-export-psiko:hover {
            background: linear-gradient(135deg, #4338ca, #3730a3) !important;
        }

        .btn-export-other {
            background-color: #f3f4f6 !important;
            color: #374151 !important;
            border: 1px solid #d1d5db !important;
        }

        .btn-export-all {
            background-color: #ffffff !important;
            color: #374151 !important;
            border: 1px solid #d1d5db !important;
        }

        .btn-export-all:hover,
        .btn-export-other:hover {
            background-color: #f9fafb !important;
            border-color: #9ca3af !important;
        }
    </style>
@endsection

@section('content')
    <section class="section px-4">
        <div class="section-body">
            {{-- Header Title --}}
            <div
                class="mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4 bg-white p-5 rounded-2xl shadow-sm border border-gray-100">
                <div class="flex items-center gap-3">
                    <div
                        class="w-12 h-12 rounded-2xl bg-rose-50 border border-rose-100 flex items-center justify-center text-rose-600 shadow-sm">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-xl font-bold text-gray-800">Master Pelaporan Obat</h2>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">Kelola daftar obat yang wajib dilaporkan per cabang dan unduh
                            rekapitulasi transaksi dalam format Excel multi-sheet.</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="badge-group badge-group-narko" id="headerNarkoBadge">
                        Narkotika: {{ number_format($groupCounts['narkotika']) }}
                    </span>
                    <span class="badge-group badge-group-psiko" id="headerPsikoBadge">
                        Psikotropika: {{ number_format($groupCounts['psikotropika']) }}
                    </span>
                    <span class="text-xs text-gray-500">Total:</span>
                    <span id="totalBadge" class="px-3 py-1 bg-rose-500 text-white rounded-xl text-xs font-bold shadow-sm">
                        {{ number_format($totalReported) }} Obat
                    </span>
                </div>
            </div>

            {{-- Branch Selector Bar --}}
            <div class="mb-6 bg-white p-4 rounded-2xl shadow-sm border border-gray-100 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-blue-50 border border-blue-100 flex items-center justify-center text-blue-600 shadow-sm">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-gray-400">
                                {{ $canSwitch ? 'Pilih Cabang / Apotek' : 'Cabang / Apotek' }}
                            </span>
                            <span id="selectedBranchBadge" class="px-2 py-0.5 bg-blue-50 text-blue-700 rounded-lg text-[11px] font-bold border border-blue-100">
                                {{ $pharmacies->firstWhere('id', $selectedPharmacyId)->name ?? 'Cabang Terpilih' }}
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">
                            {{ $canSwitch ? 'Daftar obat wajib lapor dan stok pelaporan dihitung per masing-masing cabang.' : 'Menampilkan daftar obat wajib lapor dan stok pelaporan untuk cabang Anda.' }}
                        </p>
                    </div>
                </div>
                <div class="w-full sm:w-72">
                    @if ($canSwitch)
                        <select id="branchSelector" class="w-full px-3.5 py-2.5 text-xs font-semibold rounded-xl border border-blue-200 bg-blue-50/50 text-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-400">
                            @foreach ($pharmacies as $p)
                                <option value="{{ $p->id }}" {{ (int)$p->id === (int)$selectedPharmacyId ? 'selected' : '' }}>
                                    {{ $p->name }}
                                </option>
                            @endforeach
                        </select>
                    @else
                        <div class="w-full px-3.5 py-2.5 text-xs font-semibold rounded-xl border border-gray-200 bg-gray-50 text-gray-700 flex items-center justify-between shadow-xs">
                            <div class="flex items-center gap-2">
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                <span>{{ $pharmacies->firstWhere('id', $selectedPharmacyId)->name ?? 'Cabang Anda' }}</span>
                            </div>
                            <span class="text-[10px] uppercase font-bold text-gray-400 bg-gray-200 px-1.5 py-0.5 rounded">Terkunci</span>
                        </div>
                        <input type="hidden" id="branchSelector" value="{{ $selectedPharmacyId }}">
                    @endif
                </div>
            </div>

            {{-- Action Cards Grid: Add Medicine & Export Excel --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 mb-6">

                {{-- Card 1: Tambah Obat Wajib Lapor (Col 5) --}}
                <div
                    class="lg:col-span-5 bg-white p-5 rounded-2xl shadow-sm border border-gray-100 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center gap-2 mb-3 pb-2 border-b border-gray-100">
                            <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" stroke-width="2"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                            </svg>
                            <h3 class="font-bold text-sm text-gray-800">Tambah Obat Wajib Lapor</h3>
                        </div>

                        <form id="formAddReported">
                            <input type="hidden" name="pharmacy_id" id="addPharmacyId" value="{{ $selectedPharmacyId }}">
                            <div class="mb-3">
                                <label class="block text-xs font-semibold text-gray-700 mb-1">
                                    Cari & Pilih Obat <span class="text-red-500">*</span>
                                </label>
                                <select id="selectMedicine" name="medicine_id" class="w-full text-xs" style="width: 100%;">
                                    <option value="">-- Ketik nama / barcode / kode obat --</option>
                                </select>
                                <p class="text-[11px] text-gray-400 mt-1">Hanya menampilkan obat aktif yang belum masuk
                                    daftar pelaporan pada cabang terpilih.</p>
                            </div>

                            <div class="mb-3">
                                <label class="block text-xs font-semibold text-gray-700 mb-1">
                                    Catatan Tambahan (Opsional)
                                </label>
                                <input type="text" id="inputNotes" name="notes"
                                    placeholder="Misal: Wajib lapor bulanan SIPNAP Dinkes"
                                    class="w-full px-3.5 py-2 text-xs rounded-xl border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-200">
                            </div>

                            <button type="submit" id="btnSubmitAdd"
                                class="btn-submit-add w-full mt-2 py-2.5 px-4 rounded-xl text-white text-xs font-semibold transition-all flex items-center justify-center gap-2 shadow-sm">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                                <span>Tambahkan ke Daftar Pelaporan</span>
                            </button>
                        </form>
                    </div>
                </div>

                {{-- Card 2: Export Laporan Excel (Col 7) --}}
                <div
                    class="lg:col-span-7 bg-white p-5 rounded-2xl shadow-sm border border-gray-100 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-3 pb-2 border-b border-gray-100">
                            <div class="flex items-center gap-2">
                                <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <h3 class="font-bold text-sm text-gray-800">Export Laporan Excel (Multi-Tab per Obat)</h3>
                            </div>
                            <span
                                class="text-[11px] text-emerald-700 font-medium bg-emerald-50 px-2 py-0.5 rounded-lg border border-emerald-100">
                                Terpisah Narko &amp; Psiko
                            </span>
                        </div>

                        <form id="formExport" action="{{ route('reported-medicines.export') }}" method="GET"
                            target="_blank">
                            <input type="hidden" name="group" id="exportGroup" value="{{ $defaultGroup }}">
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-3">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Bulan Periode</label>
                                    <select name="month" id="exportMonth"
                                        class="w-full px-3 py-2 text-xs rounded-xl border border-gray-300 focus:outline-none focus:ring-2 focus:ring-emerald-200">
                                        @foreach ([
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ] as $mNum => $mName)
                                            <option value="{{ $mNum }}"
                                                {{ (int) date('n') === $mNum ? 'selected' : '' }}>
                                                {{ $mName }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tahun</label>
                                    <select name="year" id="exportYear"
                                        class="w-full px-3 py-2 text-xs rounded-xl border border-gray-300 focus:outline-none focus:ring-2 focus:ring-emerald-200">
                                        @php $currentYear = (int)date('Y'); @endphp
                                        @for ($y = $currentYear + 1; $y >= $currentYear - 3; $y--)
                                            <option value="{{ $y }}" {{ $y === $currentYear ? 'selected' : '' }}>
                                                {{ $y }}
                                            </option>
                                        @endfor
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Apotek / Cabang</label>
                                    @if ($canSwitch)
                                        <select name="pharmacy_id" id="exportPharmacy"
                                            class="w-full px-3 py-2 text-xs rounded-xl border border-gray-300 focus:outline-none focus:ring-2 focus:ring-emerald-200">
                                            @foreach ($pharmacies as $p)
                                                <option value="{{ $p->id }}" {{ (int)$p->id === (int)$selectedPharmacyId ? 'selected' : '' }}>
                                                    {{ $p->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @else
                                        <div class="w-full px-3 py-2 text-xs font-semibold rounded-xl border border-gray-200 bg-gray-50 text-gray-600 flex items-center justify-between">
                                            <span>{{ $pharmacies->firstWhere('id', $selectedPharmacyId)->name ?? 'Cabang Anda' }}</span>
                                            <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                        </div>
                                        <input type="hidden" name="pharmacy_id" id="exportPharmacy" value="{{ $selectedPharmacyId }}">
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-col gap-3 pt-1">
                                <p class="text-[11px] text-gray-500">
                                    <i class="fas fa-info-circle text-blue-500 me-1"></i> File Excel <strong>Narkotika</strong> dan <strong>Psikotropika</strong> diunduh terpisah dari transaksi kasir <strong>status selesai</strong>.
                                </p>
                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button" onclick="exportByGroup('narkotika')"
                                        class="btn-export-narko">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                        </svg>
                                        <span>Narkotika (<span id="exportCountNarko">{{ number_format($groupCounts['narkotika']) }}</span>) (.xlsx)</span>
                                    </button>
                                    <button type="button" onclick="exportByGroup('psikotropika')"
                                        class="btn-export-psiko">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                        </svg>
                                        <span>Psikotropika (<span id="exportCountPsiko">{{ number_format($groupCounts['psikotropika']) }}</span>) (.xlsx)</span>
                                    </button>
                                    <button type="button" id="btnExportOther" onclick="exportByGroup('other')"
                                        class="btn-export-other" style="{{ $groupCounts['other'] > 0 ? '' : 'display:none;' }}">
                                        <span>Lainnya (<span id="exportCountOther">{{ number_format($groupCounts['other']) }}</span>) (.xlsx)</span>
                                    </button>
                                    <button type="button" onclick="exportByGroup('all')"
                                        class="btn-export-all">
                                        <span>Semua (.xlsx)</span>
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

            </div>

            {{-- Main Data Table --}}
            <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                <div
                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4 pb-3 border-b border-gray-100">
                    <div>
                        <h3 class="font-bold text-base text-gray-800">Daftar Obat yang Wajib Dilaporkan</h3>
                        <p class="text-xs text-gray-500">Daftar obat dan file Excel kini dipisahkan berdasarkan golongan Narkotika dan Psikotropika untuk cabang terpilih.</p>
                    </div>
                    <div>
                        <button type="button" onclick="reloadTable()"
                            class="px-3 py-1.5 rounded-xl border border-gray-200 hover:bg-gray-50 text-gray-600 text-xs font-medium transition-all flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                            <span>Segarkan Tabel</span>
                        </button>
                    </div>
                </div>

                {{-- Tab Pemisah Golongan: Narkotika & Psikotropika --}}
                <div class="group-tabs-bar" id="groupTabsBar">
                    <button type="button" class="btn-group-tab {{ $defaultGroup === 'narkotika' ? 'is-active' : '' }}"
                        data-group="narkotika" onclick="selectGroupTab('narkotika')">
                        <span>Narkotika</span>
                        <span class="tab-pill" id="tabCountNarko">{{ number_format($groupCounts['narkotika']) }}</span>
                    </button>
                    <button type="button" class="btn-group-tab {{ $defaultGroup === 'psikotropika' ? 'is-active' : '' }}"
                        data-group="psikotropika" onclick="selectGroupTab('psikotropika')">
                        <span>Psikotropika</span>
                        <span class="tab-pill" id="tabCountPsiko">{{ number_format($groupCounts['psikotropika']) }}</span>
                    </button>
                    <button type="button" id="tabBtnOther"
                        class="btn-group-tab {{ $defaultGroup === 'other' ? 'is-active' : '' }}"
                        data-group="other" onclick="selectGroupTab('other')"
                        style="{{ $groupCounts['other'] > 0 ? '' : 'display:none;' }}">
                        <span>Lainnya</span>
                        <span class="tab-pill" id="tabCountOther">{{ number_format($groupCounts['other']) }}</span>
                    </button>
                    <button type="button" class="btn-group-tab {{ $defaultGroup === 'all' ? 'is-active' : '' }}"
                        data-group="all" onclick="selectGroupTab('all')">
                        <span>Semua</span>
                        <span class="tab-pill" id="tabCountAll">{{ number_format($groupCounts['all']) }}</span>
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table id="table-reported" class="min-w-full text-xs text-left text-gray-600">
                        <thead class="bg-gray-50 text-gray-700 uppercase font-semibold text-[11px]">
                            <tr>
                                <th class="px-4 py-3 text-center" style="width: 40px;">No</th>
                                <th class="px-4 py-3">Kode Obat</th>
                                <th class="px-4 py-3">Barcode</th>
                                <th class="px-4 py-3">Nama Obat</th>
                                <th class="px-4 py-3">Kategori</th>
                                <th class="px-4 py-3">Satuan</th>
                                <th class="px-4 py-3 text-center">Stok Cabang</th>
                                <th class="px-4 py-3">Catatan</th>
                                <th class="px-4 py-3">Ditambahkan Oleh</th>
                                <th class="px-4 py-3 text-center" style="width: 130px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100"></tbody>
                    </table>
                </div>
            </div>

            {{-- Modal Edit Catatan Pelaporan --}}
            <div id="modalEditReported"
                class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/40 backdrop-blur-sm hidden">
                <div class="bg-white w-full max-w-md rounded-2xl shadow-xl border border-gray-100 p-6 mx-4">
                    <div class="flex items-center justify-between pb-3 mb-4 border-b border-gray-100">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </div>
                            <h3 class="font-bold text-sm text-gray-800">Edit Catatan Pelaporan</h3>
                        </div>
                        <button type="button" onclick="closeEditModal()"
                            class="text-gray-400 hover:text-gray-600 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <form id="formEditReported">
                        <input type="hidden" id="editReportedId">
                        <div class="mb-3">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Obat</label>
                            <input type="text" id="editMedicineName" readonly
                                class="w-full px-3.5 py-2 text-xs rounded-xl border border-gray-200 bg-gray-50 text-gray-700 font-medium">
                        </div>
                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan / Keterangan
                                Pelaporan</label>
                            <textarea id="editNotes" rows="3"
                                class="w-full px-3.5 py-2 text-xs rounded-xl border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-200"
                                placeholder="Misal: Wajib lapor bulanan SIPNAP Dinkes"></textarea>
                        </div>
                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                            <button type="button" onclick="closeEditModal()"
                                class="px-4 py-2 text-xs font-semibold text-gray-600 hover:bg-gray-100 rounded-xl transition-all">Batal</button>
                            <button type="submit" id="btnSubmitEdit"
                                class="px-4 py-2 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-xl transition-all shadow-sm flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 13l4 4L19 7" />
                                </svg>
                                <span>Simpan Perubahan</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </section>
@endsection

@section('scripts')
    <script src="{{ asset('templates/library/datatables/media/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('templates/library/izitoast/dist/js/iziToast.min.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        let table;
        let activeGroup = '{{ $defaultGroup }}';

        function getSelectedBranchId() {
            return $('#branchSelector').val() || '{{ $selectedPharmacyId }}';
        }

        function formatCount(n) {
            return Number(n || 0).toLocaleString('id-ID');
        }

        function syncGroupCounts(counts) {
            if (!counts) return;
            $('#totalBadge').text(formatCount(counts.all) + ' Obat');
            $('#headerNarkoBadge').text('Narkotika: ' + formatCount(counts.narkotika));
            $('#headerPsikoBadge').text('Psikotropika: ' + formatCount(counts.psikotropika));
            $('#tabCountNarko').text(formatCount(counts.narkotika));
            $('#tabCountPsiko').text(formatCount(counts.psikotropika));
            $('#tabCountOther').text(formatCount(counts.other));
            $('#tabCountAll').text(formatCount(counts.all));
            $('#exportCountNarko').text(formatCount(counts.narkotika));
            $('#exportCountPsiko').text(formatCount(counts.psikotropika));
            $('#exportCountOther').text(formatCount(counts.other));

            const hasOther = Number(counts.other || 0) > 0;
            $('#tabBtnOther').toggle(hasOther);
            $('#btnExportOther').toggle(hasOther);
            if (!hasOther && activeGroup === 'other') {
                selectGroupTab('narkotika');
            }
        }

        function selectGroupTab(group) {
            activeGroup = group || 'narkotika';
            $('#groupTabsBar .btn-group-tab').removeClass('is-active');
            $(`#groupTabsBar .btn-group-tab[data-group="${activeGroup}"]`).addClass('is-active');
            if (table) {
                table.ajax.reload();
            }
        }

        function exportByGroup(group) {
            $('#exportGroup').val(group || 'all');
            document.getElementById('formExport').submit();
        }

        $(document).ready(function() {
            // Setup AJAX CSRF
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            // Initialize Select2 AJAX for Medicine Search (Scoped to Selected Branch)
            $('#selectMedicine').select2({
                placeholder: '-- Ketik nama / barcode / kode obat --',
                allowClear: true,
                ajax: {
                    url: "{{ route('reported-medicines.search') }}",
                    dataType: 'json',
                    delay: 250,
                    data: function(params) {
                        return {
                            q: params.term || '',
                            pharmacy_id: getSelectedBranchId()
                        };
                    },
                    processResults: function(data) {
                        return {
                            results: data.results
                        };
                    },
                    cache: true
                },
                minimumInputLength: 1
            });

            // Initialize DataTables (Scoped to Selected Branch & Active Group)
            table = $('#table-reported').DataTable({
                processing: true,
                serverSide: true,
                ajax: {
                    url: "{{ route('reported-medicines.index') }}",
                    data: function(d) {
                        d.pharmacy_id = getSelectedBranchId();
                        d.group = activeGroup;
                    }
                },
                columns: [{
                        data: 'DT_RowIndex',
                        name: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        className: 'text-center'
                    },
                    {
                        data: 'code',
                        name: 'medicine.code'
                    },
                    {
                        data: 'barcode',
                        name: 'medicine.barcode'
                    },
                    {
                        data: 'name',
                        name: 'medicine.name',
                        className: 'font-semibold text-gray-800'
                    },
                    {
                        data: 'category',
                        name: 'medicine.category.name'
                    },
                    {
                        data: 'unit',
                        name: 'medicine.unit'
                    },
                    {
                        data: 'stock',
                        name: 'stock',
                        orderable: false,
                        className: 'text-center font-bold text-gray-700'
                    },
                    {
                        data: 'notes',
                        name: 'notes'
                    },
                    {
                        data: 'added_by',
                        name: 'user.name'
                    },
                    {
                        data: 'action',
                        name: 'action',
                        orderable: false,
                        searchable: false,
                        className: 'text-center'
                    }
                ],
                order: [
                    [3, 'asc']
                ],
                language: {
                    search: "Cari di tabel:",
                    lengthMenu: "Tampilkan _MENU_ data",
                    info: "Menampilkan _START_ s/d _END_ dari _TOTAL_ obat",
                    infoEmpty: "Tidak ada obat terdaftar",
                    zeroRecords: "Tidak ada data obat yang cocok",
                    paginate: {
                        first: "Awal",
                        last: "Akhir",
                        next: "Lanjut",
                        previous: "Kembali"
                    }
                }
            });

            // Update Total & Group Badges dynamically on DataTable reload
            table.on('xhr.dt', function(e, settings, json, xhr) {
                if (json && json.group_counts) {
                    syncGroupCounts(json.group_counts);
                } else if (json && json.total_reported !== undefined) {
                    $('#totalBadge').text(formatCount(json.total_reported) + ' Obat');
                }
            });

            // Branch Selector Change Event
            $('#branchSelector').on('change', function() {
                const branchId = $(this).val();
                const branchText = $(this).find('option:selected').text().trim();

                $('#selectedBranchBadge').text(branchText);
                $('#addPharmacyId').val(branchId);
                $('#exportPharmacy').val(branchId);

                // Reset medicine dropdown selection
                $('#selectMedicine').val(null).trigger('change');

                // Reload DataTable
                table.ajax.reload();
            });

            // Sync Export dropdown if user changes it
            $('#exportPharmacy').on('change', function() {
                const branchId = $(this).val();
                if (branchId && branchId !== $('#branchSelector').val()) {
                    $('#branchSelector').val(branchId).trigger('change');
                }
            });

            // Submit Add Medicine Form (Per Branch)
            $('#formAddReported').on('submit', function(e) {
                e.preventDefault();
                const medId = $('#selectMedicine').val();
                if (!medId) {
                    iziToast.warning({
                        title: 'Peringatan',
                        message: 'Silakan pilih obat terlebih dahulu!',
                        position: 'topRight'
                    });
                    return;
                }

                const btn = $('#btnSubmitAdd');
                btn.prop('disabled', true).addClass('opacity-75');

                $.ajax({
                    url: "{{ route('reported-medicines.store') }}",
                    type: "POST",
                    data: {
                        medicine_id: medId,
                        pharmacy_id: getSelectedBranchId(),
                        notes: $('#inputNotes').val()
                    },
                    success: function(res) {
                        iziToast.success({
                            title: 'Berhasil',
                            message: res.message || 'Obat berhasil ditambahkan.',
                            position: 'topRight'
                        });
                        $('#selectMedicine').val(null).trigger('change');
                        $('#inputNotes').val('');
                        if (res.group && activeGroup !== 'all' && res.group !== activeGroup) {
                            selectGroupTab(res.group);
                        } else {
                            table.ajax.reload(null, false);
                        }
                    },
                    error: function(err) {
                        let msg = 'Gagal menambahkan obat.';
                        if (err.responseJSON && err.responseJSON.message) {
                            msg = err.responseJSON.message;
                        }
                        iziToast.error({
                            title: 'Gagal',
                            message: msg,
                            position: 'topRight'
                        });
                    },
                    complete: function() {
                        btn.prop('disabled', false).removeClass('opacity-75');
                    }
                });
            });

            // Submit Edit Medicine Form
            $('#formEditReported').on('submit', function(e) {
                e.preventDefault();
                const id = $('#editReportedId').val();
                const btn = $('#btnSubmitEdit');
                btn.prop('disabled', true).addClass('opacity-75');

                $.ajax({
                    url: `/reported-medicines/${id}`,
                    type: "POST",
                    data: {
                        _method: 'PUT',
                        notes: $('#editNotes').val()
                    },
                    success: function(res) {
                        iziToast.success({
                            title: 'Berhasil',
                            message: res.message ||
                                'Catatan pelaporan obat berhasil diperbarui.',
                            position: 'topRight'
                        });
                        closeEditModal();
                        table.ajax.reload(null, false);
                    },
                    error: function(err) {
                        let msg = 'Gagal memperbarui catatan.';
                        if (err.responseJSON && err.responseJSON.message) {
                            msg = err.responseJSON.message;
                        }
                        iziToast.error({
                            title: 'Gagal',
                            message: msg,
                            position: 'topRight'
                        });
                    },
                    complete: function() {
                        btn.prop('disabled', false).removeClass('opacity-75');
                    }
                });
            });
        });

        function reloadTable() {
            if (table) {
                table.ajax.reload();
            }
        }

        function openEditModal(id, name, notes) {
            $('#editReportedId').val(id);
            $('#editMedicineName').val(name);
            $('#editNotes').val(notes || '');
            $('#modalEditReported').removeClass('hidden');
        }

        function closeEditModal() {
            $('#modalEditReported').addClass('hidden');
            $('#editReportedId').val('');
            $('#editMedicineName').val('');
            $('#editNotes').val('');
        }

        function deleteReportedMedicine(id, name) {
            Swal.fire({
                title: 'Hapus dari Daftar?',
                html: `Apakah Anda yakin ingin menghapus obat <b>${name}</b> dari daftar pelaporan?<br><small class="text-muted">Obat tidak terhapus dari master obat, hanya dihilangkan dari pelaporan.</small>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#e11d48',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: `/reported-medicines/${id}`,
                        type: 'DELETE',
                        success: function(res) {
                            iziToast.success({
                                title: 'Berhasil',
                                message: res.message || 'Obat dihapus dari daftar pelaporan.',
                                position: 'topRight'
                            });
                            table.ajax.reload(null, false);
                        },
                        error: function(err) {
                            iziToast.error({
                                title: 'Gagal',
                                message: 'Terjadi kesalahan saat menghapus data.',
                                position: 'topRight'
                            });
                        }
                    });
                }
            });
        }
    </script>
@endsection

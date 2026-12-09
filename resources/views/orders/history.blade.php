@extends('layouts.app')

@section('title', 'History Perubahan Harga')

@section('style')
    <link rel="stylesheet" href="{{ asset('templates/library/izitoast/dist/css/iziToast.min.css') }}">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

    <style>
        /* ── DataTable chrome ── */
        .dataTables_wrapper .top {
            display: flex !important;
            justify-content: space-between !important;
            align-items: center !important;
            margin-bottom: 12px !important;
        }

        .dataTables_filter label {
            font-weight: 600 !important;
        }

        .dataTables_filter input {
            width: 260px !important;
            padding: 6px 10px !important;
            border-radius: 6px !important;
            border: 1px solid #d1d5db !important;
            outline: none !important;
        }

        .dataTables_length select {
            padding: 4px 23px !important;
            border-radius: 6px !important;
            border: 1px solid #d1d5db !important;
        }

        #historyTable thead th {
            background-color: #f8fafc !important;
            font-weight: 600 !important;
            font-size: 12px !important;
            text-transform: uppercase !important;
            border-bottom: 2px solid #e5e7eb !important;
            white-space: nowrap;
        }

        #historyTable tbody td {
            padding: 11px 10px !important;
            font-size: 13px !important;
            vertical-align: middle !important;
        }

        #historyTable tbody tr:hover {
            background-color: #f1f5f9 !important;
        }

        /* ── Price direction badges ── */
        .badge-up {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 2px 10px;
            background: #dcfce7;
            color: #166534;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .badge-down {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 2px 10px;
            background: #fee2e2;
            color: #991b1b;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .badge-same {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 2px 10px;
            background: #f3f4f6;
            color: #6b7280;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        /* ── Summary cards ── */
        .stat-card {
            background: #fff;
            border-radius: 16px;
            padding: 18px 22px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, .07);
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .stat-card .icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }

        .stat-card .label {
            font-size: 12px;
            color: #6b7280;
            font-weight: 500;
        }

        .stat-card .value {
            font-size: 22px;
            font-weight: 700;
            color: #111827;
            line-height: 1.2;
        }

        /* ── Search bar ── */
        .filter-input {
            width: 100%;
            height: 46px;
            border-radius: 10px;
            border: 1px solid #d1d5db;
            background: #fff;
            padding: 10px 14px;
            font-size: 13px;
            outline: none;
            transition: border-color .15s, box-shadow .15s;
        }

        .filter-input:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, .15);
        }

        .filter-input.date-input-clearable {
            padding-right: 32px;
        }

        .filter-input:disabled {
            background: #f8fafc;
            color: #475569;
            cursor: not-allowed;
        }

        .filter-label {
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 7px;
            letter-spacing: .01em;
        }

        .medicine-filter-shell {
            position: relative;
            display: flex;
            align-items: center;
        }

        .medicine-filter-shell .filter-input {
            height: 46px;
            padding-left: 42px;
            padding-right: 38px;
            border-color: #dbe3ef;
            border-radius: 12px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .03);
        }

        .medicine-filter-shell .filter-input:focus {
            border-color: #60a5fa;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, .12), 0 4px 12px rgba(15, 23, 42, .05);
        }

        .medicine-search-icon {
            position: absolute;
            left: 14px;
            width: 17px;
            height: 17px;
            color: #94a3b8;
            pointer-events: none;
        }

        .medicine-options-panel {
            top: calc(100% + 8px);
            overflow: hidden;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 16px 38px rgba(15, 23, 42, .16), 0 3px 8px rgba(15, 23, 42, .06);
        }

        .medicine-option {
            display: flex;
            align-items: center;
            gap: 12px;
            min-height: 62px;
            padding: 10px 14px;
            border-bottom: 1px solid #f1f5f9;
            transition: background-color .12s ease;
        }

        .medicine-option:last-child { border-bottom: 0; }
        .medicine-option:hover, .medicine-option.is-active { background: #eff6ff; }

        .medicine-option-mark {
            display: flex;
            width: 34px;
            height: 34px;
            flex: 0 0 34px;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: #eff6ff;
            color: #2563eb;
        }

        .medicine-option.is-active .medicine-option-mark { background: #dbeafe; }

        .medicine-option-copy { min-width: 0; flex: 1; }
        .medicine-option-name { overflow: hidden; color: #1e293b; font-size: 13px; font-weight: 650; text-overflow: ellipsis; white-space: nowrap; }
        .medicine-option-code { margin-top: 2px; color: #64748b; font-size: 11px; }
        .medicine-option-enter { color: #94a3b8; font-size: 11px; }

        /* ── Price value styling ── */
        .price-cell {
            white-space: nowrap;
            font-size: 12px;
            line-height: 1.45;
        }

        .price-old {
            font-weight: 600;
            color: #64748b;
            white-space: nowrap;
        }

        .price-new {
            font-weight: 700;
            color: #1d4ed8;
            white-space: nowrap;
        }

        .price-current {
            font-size: 12px;
            color: #6b7280;
        }

        /* Satu baris harga: tag + nominal + badge, tidak boleh pecah */
        .price-line {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }

        .price-line + .price-line { margin-top: 3px; }

        /* ── Tag pembeda HNA / HET ── */
        .price-tag {
            display: inline-flex;
            flex: 0 0 auto;
            align-items: center;
            padding: 0 4px;
            border-radius: 4px;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: .03em;
            line-height: 14px;
            white-space: nowrap;
        }

        .price-tag-hna {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .price-tag-het {
            background: #fef3c7;
            color: #b45309;
        }

        .price-het {
            font-size: 11px;
            font-weight: 700;
            color: #b45309;
            white-space: nowrap;
        }

        /* Badge arah di dalam tabel dibuat lebih ringkas */
        #historyTable tbody .badge-up,
        #historyTable tbody .badge-down,
        #historyTable tbody .badge-same {
            flex: 0 0 auto;
            padding: 0 6px;
            font-size: 10px;
            line-height: 16px;
            gap: 2px;
        }
    </style>
@endsection

@section('content')
    <section class="section px-4">
        <div class="section-body space-y-4">

            {{-- ─── Page header ─── --}}
            <div
                class="flex flex-col gap-4 p-5 bg-white border border-slate-200/80 rounded-xl shadow-sm md:flex-row md:items-center md:justify-between">

                <div class="flex items-center gap-3">
                    <div
                        class="flex items-center justify-center w-11 h-11 rounded-xl bg-blue-50 border border-blue-100 shrink-0">
                        <svg class="w-5 h-5 text-blue-600" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12h14M12 5l7 7-7 7"></path>
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-slate-800 leading-tight">History Perubahan Harga</h2>
                        <p class="text-xs text-slate-400">Riwayat perubahan HNA (Harga Netto Apotek) & HET (Harga Eceran Tertinggi) obat oleh Superadmin & Manager</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="btnExportExcel"
                        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition duration-150 shadow-sm shadow-emerald-200 cursor-pointer">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-white" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                            <path d="M14 3v4a1 1 0 0 0 1 1h4" />
                            <path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2z" />
                            <path d="M8 11h8v7h-8z" />
                            <path d="M8 15h8" />
                            <path d="M11 11v7" />
                        </svg>
                        Export Excel
                    </button>
                    <a href="{{ route('receiving.buyPriceHistory') }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition">
                        <svg class="w-4 h-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z" />
                        </svg>
                        Riwayat Harga Beli
                    </a>
                </div>

            </div>

            {{-- ─── Summary cards ─── --}}
            <div class=" hidden grid-cols-2 md:grid-cols-4 gap-3" id="summaryCards">
                <div class="stat-card">
                    <div class="icon" style="background:#eff6ff">📋</div>
                    <div>
                        <div class="label">Total Perubahan</div>
                        <div class="value" id="statTotal">–</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="icon" style="background:#dcfce7">📈</div>
                    <div>
                        <div class="label">Harga Naik</div>
                        <div class="value" id="statUp" style="color:#16a34a">–</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="icon" style="background:#fee2e2">📉</div>
                    <div>
                        <div class="label">Harga Turun</div>
                        <div class="value" id="statDown" style="color:#dc2626">–</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="icon" style="background:#fef9c3">🕐</div>
                    <div>
                        <div class="label">Perubahan Terakhir</div>
                        <div class="value text-sm" id="statLast" style="font-size:13px">–</div>
                    </div>
                </div>
            </div>

            {{-- ─── Filter bar ─── --}}
            <div class="bg-white border border-slate-200/80 rounded-2xl shadow-sm p-5 space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">

                    {{-- Medicine search --}}
                    <div class="lg:col-span-4 relative">
                        <div class="filter-label">Cari Obat</div>
                        <div class="medicine-filter-shell">
                            <svg class="medicine-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path></svg>
                            <input type="text" id="searchMedicine" class="filter-input" placeholder="Cari nama atau kode obat..."
                                autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="medicineOptions">
                        </div>
                        <input type="hidden" id="selectedMedicineId">
                        <div id="medicineOptions" class="medicine-options-panel hidden absolute z-30 w-full max-h-72 overflow-y-auto" role="listbox" aria-label="Pilihan obat"></div>
                    </div>

                    {{-- Cabang Apotek --}}
                    <div class="lg:col-span-2">
                        <div class="filter-label">Cabang Apotek</div>
                        <select id="filterPharmacy" class="filter-input" {{ $canSwitchBranch ? '' : 'disabled' }}>
                            @if ($canSwitchBranch)
                                <option value="all" {{ $defaultPharmacyFilter === 'all' ? 'selected' : '' }}>Semua Cabang</option>
                            @endif
                            @foreach ($pharmacies as $pharmacy)
                                <option value="{{ $pharmacy->id }}" {{ (string) $defaultPharmacyFilter === (string) $pharmacy->id ? 'selected' : '' }}>
                                    {{ $pharmacy->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Tanggal Dari --}}
                    <div class="lg:col-span-2">
                        <div class="filter-label">Dari Tanggal</div>
                        <div class="relative">
                            <input type="text" id="startDate" class="filter-input date-input-clearable cursor-pointer" placeholder="Dari tanggal..."
                                autocomplete="off">
                            <button type="button" id="btnClearStartDate" class="hidden absolute right-2 top-1/2 -translate-y-1/2 w-5 h-5 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-100 flex items-center justify-center text-xs font-bold" title="Hapus tanggal awal" aria-label="Hapus tanggal awal">×</button>
                        </div>
                    </div>

                    {{-- Tanggal Sampai --}}
                    <div class="lg:col-span-2">
                        <div class="filter-label">Sampai Tanggal</div>
                        <div class="relative">
                            <input type="text" id="endDate" class="filter-input date-input-clearable cursor-pointer" placeholder="Sampai tanggal..."
                                autocomplete="off">
                            <button type="button" id="btnClearEndDate" class="hidden absolute right-2 top-1/2 -translate-y-1/2 w-5 h-5 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-100 flex items-center justify-center text-xs font-bold" title="Hapus tanggal akhir" aria-label="Hapus tanggal akhir">×</button>
                        </div>
                    </div>

                    {{-- Jenis perubahan --}}
                    <div class="lg:col-span-2">
                        <div class="filter-label">Jenis Perubahan</div>
                        <select id="changeType" class="filter-input">
                            <option value="">Semua Perubahan</option>
                            <option value="naik">HNA / HET Naik</option>
                            <option value="hna">HNA Berubah</option>
                            <option value="het">HET Berubah</option>
                            <option value="het_only">Hanya HET Berubah</option>
                            <option value="both">HNA &amp; HET Berubah</option>
                        </select>
                    </div>

                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mr-1">Filter Cepat Tanggal:</span>
                        <button type="button" data-date-preset="all" class="date-preset-btn px-2.5 py-1 rounded-lg text-xs font-semibold border border-indigo-200 bg-indigo-50 text-indigo-700 transition">Semua</button>
                        <button type="button" data-date-preset="today" class="date-preset-btn px-2.5 py-1 rounded-lg text-xs font-semibold border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 transition">Hari Ini</button>
                        <button type="button" data-date-preset="7d" class="date-preset-btn px-2.5 py-1 rounded-lg text-xs font-semibold border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 transition">7 Hari Terakhir</button>
                        <button type="button" data-date-preset="month" class="date-preset-btn px-2.5 py-1 rounded-lg text-xs font-semibold border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 transition">Bulan Ini</button>
                    </div>
                    <button id="btnReset" type="button"
                        class="h-[36px] px-4 rounded-lg border border-gray-300 text-xs font-semibold text-gray-600 hover:bg-gray-50 transition">
                        Reset Filter
                    </button>
                </div>
            </div>

            {{-- ─── DataTable ─── --}}
            <div class="bg-white rounded-2xl shadow-sm p-5 overflow-x-auto">
                <table id="historyTable" class="w-full min-w-[1260px]">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Tanggal</th>
                            <th>Apotek Sumber Perubahan</th>
                            <th>PBF Pembelian</th>
                            <th>Kode Obat</th>
                            <th>Nama Obat</th>
                            <th>Satuan</th>
                            <th>Harga Lama</th>
                            <th>Harga Baru</th>
                            <th>Diubah Oleh</th>
                        </tr>
                    </thead>
                    <tbody class="text-[13px]"></tbody>
                </table>
            </div>

        </div>
    </section>
@endsection

@section('scripts')
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    <script src="{{ asset('templates/library/izitoast/dist/js/iziToast.min.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

    <script>
        // ════════════════════════════════════════
        // STATE
        // ════════════════════════════════════════
        let startDate = '';
        let endDate = '';
        let historyTable = null;
        let medicineLookupTimer = null;
        let activeMedicineOption = -1;

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, char => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
            }[char]));
        }

        function closeMedicineOptions() {
            document.getElementById('medicineOptions').classList.add('hidden');
            document.getElementById('searchMedicine').setAttribute('aria-expanded', 'false');
            activeMedicineOption = -1;
        }

        function setActiveMedicineOption(index) {
            const buttons = [...document.querySelectorAll('#medicineOptions .medicine-option')];
            if (!buttons.length) return;
            activeMedicineOption = (index + buttons.length) % buttons.length;
            buttons.forEach((button, i) => {
                const isActive = i === activeMedicineOption;
                button.classList.toggle('is-active', isActive);
                button.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
            buttons[activeMedicineOption].scrollIntoView({ block: 'nearest' });
        }

        function renderMedicineOptions(items) {
            const options = document.getElementById('medicineOptions');
            if (!items.length) {
                options.innerHTML = '<div class="px-4 py-5 text-center"><div class="text-sm font-semibold text-slate-700">Obat tidak ditemukan</div><div class="mt-1 text-xs text-slate-400">Coba kata kunci atau kode yang berbeda.</div></div>';
            } else {
                options.innerHTML = items.map(item => `
                    <button type="button" role="option" aria-selected="false" class="medicine-option w-full text-left" data-id="${escapeHtml(item.id)}" data-code="${escapeHtml(item.code)}" data-name="${escapeHtml(item.name)}">
                        <span class="medicine-option-mark"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 3h4v5.5l4.6 7.9A3 3 0 0 1 16 21H8a3 3 0 0 1-2.6-4.6L10 8.5V3Z"></path><path d="M9 14h6"></path></svg></span>
                        <span class="medicine-option-copy"><span class="medicine-option-name block">${escapeHtml(item.name)}</span><span class="medicine-option-code block">Kode ${escapeHtml(item.code || '-')}</span></span>
                        <span class="medicine-option-enter">Pilih ↵</span>
                    </button>`).join('');
            }
            options.classList.remove('hidden');
            document.getElementById('searchMedicine').setAttribute('aria-expanded', 'true');
            activeMedicineOption = -1;
        }

        function searchMasterMedicines(term) {
            clearTimeout(medicineLookupTimer);
            medicineLookupTimer = setTimeout(async () => {
                if (term.trim().length < 1) {
                    closeMedicineOptions();
                    return;
                }
                try {
                    const response = await axios.get("{{ route('receiving.revision.searchMasterMedicine') }}", {
                        params: { search: term.trim(), history_filter: 1 }
                    });
                    // Ignore a slower response if the user has typed a newer query.
                    if (document.getElementById('searchMedicine').value.trim() !== term.trim()) return;
                    renderMedicineOptions(response.data.data || []);
                } catch (error) {
                    closeMedicineOptions();
                }
            }, 250);
        }

        // ════════════════════════════════════════
        // SUMMARY CARDS  – computed from current
        // page data after every draw
        // ════════════════════════════════════════
        function updateSummaryCards() {
            const info = historyTable.page.info();
            document.getElementById('statTotal').textContent = info.recordsDisplay.toLocaleString('id-ID');

            // Count up/down from visible rows (HNA atau HET)
            let up = 0,
                down = 0,
                lastDate = '–';

            historyTable.rows({
                page: 'current'
            }).data().each(function(row) {
                const isUp = (row.direction && row.direction.includes('Naik')) || (row.het_direction && row.het_direction.includes('Naik'));
                const isDown = (row.direction && row.direction.includes('Turun')) || (row.het_direction && row.het_direction.includes('Turun'));
                if (isUp) {
                    up++;
                } else if (isDown) {
                    down++;
                }
            });

            document.getElementById('statUp').textContent = up;
            document.getElementById('statDown').textContent = down;

            // Last changed_at from first visible row
            const first = historyTable.row(0).data();
            if (first) lastDate = first.changed_at ?? '–';
            document.getElementById('statLast').textContent = lastDate;
        }

        const defaultPharmacyFilter = @json((string) $defaultPharmacyFilter);
        let startPicker = null;
        let endPicker = null;

        function toggleDateClearButtons() {
            const clearStartBtn = document.getElementById('btnClearStartDate');
            const clearEndBtn = document.getElementById('btnClearEndDate');
            if (clearStartBtn) clearStartBtn.classList.toggle('hidden', !startDate);
            if (clearEndBtn) clearEndBtn.classList.toggle('hidden', !endDate);
        }

        function setPresetHighlight(activePreset) {
            document.querySelectorAll('.date-preset-btn').forEach(btn => {
                const isActive = btn.dataset.datePreset === activePreset;
                btn.classList.toggle('border-indigo-200', isActive);
                btn.classList.toggle('bg-indigo-50', isActive);
                btn.classList.toggle('text-indigo-700', isActive);
                btn.classList.toggle('border-slate-200', !isActive);
                btn.classList.toggle('bg-white', !isActive);
                btn.classList.toggle('text-slate-600', !isActive);
            });
        }

        function formatLocalIsoDate(d) {
            const yr = d.getFullYear();
            const mo = String(d.getMonth() + 1).padStart(2, '0');
            const dy = String(d.getDate()).padStart(2, '0');
            return `${yr}-${mo}-${dy}`;
        }

        function applyDateRangeValues(fromVal, toVal, reload = true) {
            startDate = fromVal || '';
            endDate = toVal || '';

            if (startPicker) {
                if (startDate) {
                    startPicker.setDate(startDate, false, 'Y-m-d');
                } else {
                    startPicker.clear(false);
                }
                startPicker.set('maxDate', endDate || null);
            } else {
                const startEl = document.getElementById('startDate');
                if (startEl) startEl.value = startDate;
            }

            if (endPicker) {
                if (endDate) {
                    endPicker.setDate(endDate, false, 'Y-m-d');
                } else {
                    endPicker.clear(false);
                }
                endPicker.set('minDate', startDate || null);
            } else {
                const endEl = document.getElementById('endDate');
                if (endEl) endEl.value = endDate;
            }

            toggleDateClearButtons();

            if (reload && historyTable) {
                historyTable.ajax.reload(null, false);
            }
        }

        // ════════════════════════════════════════
        // DOM READY
        // ════════════════════════════════════════
        document.addEventListener('DOMContentLoaded', function() {

            // ── Start / End date pickers ──
            if (typeof flatpickr !== 'undefined') {
                startPicker = flatpickr('#startDate', {
                    dateFormat: 'Y-m-d',
                    altInput: true,
                    altFormat: 'd/m/Y',
                    allowInput: false,
                    onChange: function(selectedDates, dateStr) {
                        startDate = dateStr || '';
                        if (endPicker) endPicker.set('minDate', startDate || null);
                        toggleDateClearButtons();
                        setPresetHighlight(startDate || endDate ? 'custom' : 'all');
                        if (historyTable) historyTable.ajax.reload(null, false);
                    }
                });

                endPicker = flatpickr('#endDate', {
                    dateFormat: 'Y-m-d',
                    altInput: true,
                    altFormat: 'd/m/Y',
                    allowInput: false,
                    onChange: function(selectedDates, dateStr) {
                        endDate = dateStr || '';
                        if (startPicker) startPicker.set('maxDate', endDate || null);
                        toggleDateClearButtons();
                        setPresetHighlight(startDate || endDate ? 'custom' : 'all');
                        if (historyTable) historyTable.ajax.reload(null, false);
                    }
                });
            }

            document.getElementById('btnClearStartDate')?.addEventListener('click', function() {
                applyDateRangeValues('', endDate);
                setPresetHighlight(endDate ? 'custom' : 'all');
            });

            document.getElementById('btnClearEndDate')?.addEventListener('click', function() {
                applyDateRangeValues(startDate, '');
                setPresetHighlight(startDate ? 'custom' : 'all');
            });

            document.querySelectorAll('.date-preset-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const preset = this.dataset.datePreset;
                    const now = new Date();
                    const today = formatLocalIsoDate(now);

                    if (preset === 'today') {
                        applyDateRangeValues(today, today);
                    } else if (preset === '7d') {
                        const from = new Date(now);
                        from.setDate(from.getDate() - 6);
                        applyDateRangeValues(formatLocalIsoDate(from), today);
                    } else if (preset === 'month') {
                        const first = new Date(now.getFullYear(), now.getMonth(), 1);
                        applyDateRangeValues(formatLocalIsoDate(first), today);
                    } else {
                        applyDateRangeValues('', '');
                    }

                    setPresetHighlight(preset);
                });
            });

            // ── DataTable ──
            historyTable = $('#historyTable').DataTable({
                processing: true,
                serverSide: true,
                autoWidth: false,
                ajax: {
                    url: "{{ route('receiving.gethistory') }}",
                    data: function(d) {
                        d.medicine_id = document.getElementById('selectedMedicineId').value;
                        d.pharmacy_id = document.getElementById('filterPharmacy')?.value || '';
                        d.start_date = document.getElementById('startDate').value || startDate;
                        d.end_date = document.getElementById('endDate').value || endDate;
                        d.change_type = document.getElementById('changeType').value;
                    }
                },
                columns: [{
                        data: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        width: '40px'
                    },
                    {
                        data: 'changed_at',
                        width: '130px'
                    },
                    {
                        data: 'source_pharmacy',
                        orderable: false,
                        searchable: false,
                        defaultContent: 'Tidak tercatat'
                    },
                    {
                        data: 'purchase_pbf',
                        orderable: false,
                        searchable: false,
                        defaultContent: '<span class="text-slate-400">—</span>'
                    },
                    {
                        data: 'medicine_code',
                        orderable: false,
                        width: '110px'
                    },
                    {
                        data: 'medicine_name',
                        orderable: false
                    },
                    {
                        data: 'medicine_unit',
                        orderable: false,
                        width: '80px'
                    },
                    {
                        // Harga lama (sebelum diubah)
                        data: 'old_price_fmt',
                        width: '105px',
                        render: (data) => `<div class="price-cell"><span class="price-old">${data}</span></div>`,
                        orderable: false
                    },
                    {
                        // Harga baru (HNA) + info perubahan HET di bawahnya bila ada
                        data: 'new_price_fmt',
                        width: '215px',
                        render: (data, type, row) => {
                            const hnaBadge = row.direction && !row.direction.includes('badge-same') ? row.direction : '';
                            let html = `<div class="price-cell">
                                    <div class="price-line">
                                        <span class="price-tag price-tag-hna">HNA</span>
                                        <span class="price-new">${data}</span>
                                        ${hnaBadge}
                                    </div>`;

                            if (row.het_changed) {
                                const oldHet = row.old_het_price_fmt && row.old_het_price_fmt !== '-' ? row.old_het_price_fmt : null;
                                const hetBadge = row.het_direction && !row.het_direction.includes('badge-same') ? row.het_direction : '';
                                html += `<div class="price-line">
                                        <span class="price-tag price-tag-het">HET</span>
                                        <span class="price-het">${oldHet ? oldHet + ' → ' : ''}${row.new_het_price_fmt}</span>
                                        ${hetBadge}
                                    </div>`;
                            }

                            return html + '</div>';
                        },
                        orderable: false
                    },

                    {
                        data: 'changed_by',
                        orderable: false
                    },
                ],
                order: [
                    [1, 'desc']
                ], // newest first
                pageLength: 25,
                language: {
                    search: 'Cari:',
                    lengthMenu: 'Tampilkan _MENU_ data',
                    info: 'Menampilkan _START_–_END_ dari _TOTAL_ data',
                    infoEmpty: 'Tidak ada data',
                    emptyTable: 'Tidak ada riwayat harga ditemukan',
                    paginate: {
                        previous: '‹',
                        next: '›',
                    }
                },
                drawCallback: function() {
                    updateSummaryCards();
                }
            });

            // ── Medicine search and select ──
            document.getElementById('searchMedicine').addEventListener('input', function() {
                const hadSelection = !!document.getElementById('selectedMedicineId').value;
                document.getElementById('selectedMedicineId').value = '';
                if (hadSelection) historyTable.ajax.reload(null, false);
                searchMasterMedicines(this.value);
            });

            document.getElementById('searchMedicine').addEventListener('keydown', function(event) {
                const options = document.getElementById('medicineOptions');
                const isOpen = !options.classList.contains('hidden');
                const optionCount = options.querySelectorAll('.medicine-option').length;

                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    if (!isOpen || !optionCount) return;
                    event.preventDefault();
                    const step = event.key === 'ArrowDown' ? 1 : -1;
                    setActiveMedicineOption(activeMedicineOption === -1
                        ? (step === 1 ? 0 : optionCount - 1)
                        : activeMedicineOption + step);
                } else if (event.key === 'Enter' && isOpen && optionCount) {
                    event.preventDefault();
                    const index = activeMedicineOption === -1 ? 0 : activeMedicineOption;
                    options.querySelectorAll('.medicine-option')[index]?.click();
                } else if (event.key === 'Escape' && isOpen) {
                    event.preventDefault();
                    closeMedicineOptions();
                }
            });

            document.getElementById('medicineOptions').addEventListener('click', function(event) {
                const option = event.target.closest('.medicine-option');
                if (!option) return;
                document.getElementById('selectedMedicineId').value = option.dataset.id;
                document.getElementById('searchMedicine').value = `${option.dataset.code} - ${option.dataset.name}`;
                closeMedicineOptions();
                historyTable.ajax.reload(null, false);
            });

            document.addEventListener('click', function(event) {
                if (!event.target.closest('#searchMedicine') && !event.target.closest('#medicineOptions')) {
                    closeMedicineOptions();
                }
            });

            // ── Filter cabang apotek ──
            const filterPharmacyEl = document.getElementById('filterPharmacy');
            if (filterPharmacyEl) {
                filterPharmacyEl.addEventListener('change', function() {
                    historyTable.ajax.reload(null, false);
                });
            }

            // ── Jenis perubahan (HNA / HET) ──
            document.getElementById('changeType').addEventListener('change', function() {
                historyTable.ajax.reload(null, false);
            });

            // ── Export Excel button ──
            document.getElementById('btnExportExcel').addEventListener('click', function() {
                const params = new URLSearchParams();
                const medicineId = document.getElementById('selectedMedicineId').value;
                const pharmacyId = document.getElementById('filterPharmacy')?.value || '';
                const effectiveStart = document.getElementById('startDate').value || startDate;
                const effectiveEnd = document.getElementById('endDate').value || endDate;
                const changeType = document.getElementById('changeType').value;
                const globalSearch = (historyTable.search() || '').trim();
                const currentOrder = historyTable.order();
                const orderDir = Array.isArray(currentOrder) && currentOrder[0] && currentOrder[0][1]
                    ? currentOrder[0][1]
                    : 'desc';

                if (medicineId) params.append('medicine_id', medicineId);
                if (pharmacyId) params.append('pharmacy_id', pharmacyId);
                if (effectiveStart) params.append('start_date', effectiveStart);
                if (effectiveEnd) params.append('end_date', effectiveEnd);
                if (changeType) params.append('change_type', changeType);
                if (globalSearch) params.append('search', globalSearch);
                params.append('order_dir', orderDir);

                window.location.href = `{{ route('receiving.history.export') }}?${params.toString()}`;
            });

            // ── Reset button ──
            document.getElementById('btnReset').addEventListener('click', function() {
                document.getElementById('searchMedicine').value = '';
                document.getElementById('selectedMedicineId').value = '';
                closeMedicineOptions();
                document.getElementById('changeType').value = '';
                if (filterPharmacyEl && !filterPharmacyEl.disabled) {
                    filterPharmacyEl.value = defaultPharmacyFilter;
                }
                applyDateRangeValues('', '', false);
                setPresetHighlight('all');
                historyTable.ajax.reload(null, false);
            });

        });
    </script>
@endsection

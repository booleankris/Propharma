@extends('layouts.app')

@section('title', 'Data Retur')

@section('style')
    <link rel="stylesheet" href="{{ asset('templates/library/datatables/media/css/jquery.dataTables.min.css') }}">
    <link rel="stylesheet" href="{{ asset('templates/library/izitoast/dist/css/iziToast.min.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

    <style>
        /* ── DataTables overrides ── */
        .dataTables_wrapper .dataTables_filter {
            float: none !important;
            margin-bottom: 12px;
        }

        .dataTables_wrapper .dataTables_filter label {
            font-size: 13px;
            color: #6b7280;
        }

        .dataTables_wrapper .dataTables_filter input {
            margin-left: 8px;
            padding: 6px 10px;
            font-size: 12px;
            border-radius: 8px;
            border: 0.5px solid #d1d5db;
            outline: none;
            width: 200px;
        }

        .dataTables_wrapper .dataTables_filter input:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, .12);
        }

        .dataTables_wrapper .dataTables_info,
        .dataTables_wrapper .dataTables_length label {
            font-size: 12px;
            color: #9ca3af;
        }

        .dataTables_wrapper .dataTables_length select {
            font-size: 12px;
            padding: 4px 6px;
            border-radius: 6px;
            border: 0.5px solid #d1d5db;
        }

        .dataTables_wrapper .dataTables_paginate .paginate_button {
            font-size: 12px !important;
            padding: 4px 9px !important;
            border-radius: 6px !important;
            border: none !important;
        }

        .dataTables_wrapper .dataTables_paginate .paginate_button.current {
            background: #FEF3C7 !important;
            color: #92400E !important;
            border: none !important;
        }

        /* ── Table ── */
        #table-retur thead th {
            font-size: 11px !important;
            font-weight: 500 !important;
            text-transform: uppercase !important;
            color: #9ca3af !important;
            padding: 8px 10px !important;
            background: #fff !important;
            border-bottom: 0.5px solid #e5e7eb !important;
            white-space: nowrap;
        }

        #table-retur tbody td {
            font-size: 12px !important;
            padding: 9px 10px !important;
            vertical-align: middle !important;
            color: #111827;
            border-bottom: 0.5px solid #f3f4f6 !important;
        }

        #table-retur tbody tr {
            transition: background .1s;
        }

        #table-retur tbody tr:hover {
            background: #fffbeb !important;
        }

        .col-mono {
            font-family: ui-monospace, monospace;
            font-size: 11px !important;
            color: #6b7280 !important;
        }

        .col-price {
            text-align: right !important;
            font-weight: 500 !important;
        }

        .col-right {
            text-align: right !important;
        }

        /* ── Qty badge (amber for retur) ── */
        .qty-badge {
            display: inline-block;
            font-size: 11px;
            padding: 1px 7px;
            border-radius: 20px;
            background: #fef3c7;
            color: #92400e;
            font-weight: 500;
        }

        /* ── Retur badge on status ── */
        .retur-badge {
            display: inline-block;
            font-size: 10px;
            padding: 2px 8px;
            border-radius: 20px;
            background: #fee2e2;
            color: #991b1b;
            font-weight: 500;
            letter-spacing: .3px;
        }
    </style>
@endsection

@section('content')
    <section class="section px-4">
        <div class="section-body">
            <div class="bg-white border border-gray-100 rounded-xl p-5">

                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div class="flex items-center gap-2">
                        <h1 class="text-[14px] font-medium text-gray-800">Data Retur</h1>
                        <span class="retur-badge">Retur</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button id="btn-export-retur" type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700
                                   text-[12px] font-medium text-white transition-colors shadow-sm">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3" />
                            </svg>
                            Export Excel
                        </button>
                        <a href="{{ route('home') }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-200
                                   text-[12px] text-gray-500 hover:bg-gray-50 transition-colors">
                            <svg width="13" height="13" viewBox="0 0 16 16" fill="none" stroke="currentColor"
                                stroke-width="1.8" stroke-linecap="round">
                                <path d="M10 12L6 8l4-4" />
                            </svg>
                            Kembali
                        </a>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 mb-4">
                    <label for="retur-daterange" class="text-[12px] text-gray-500">Filter Tanggal:</label>
                    <input type="text" id="retur-daterange" placeholder="Pilih rentang tanggal" readonly
                        class="px-3 py-1.5 text-[12px] border border-gray-200 rounded-lg w-[210px] cursor-pointer
                               focus:outline-none focus:ring-2 focus:ring-amber-100 focus:border-amber-300">
                    <label for="retur-jenis" class="text-[12px] text-gray-500 ml-1">Jenis:</label>
                    <select id="retur-jenis"
                        class="px-3 py-1.5 text-[12px] border border-gray-200 rounded-lg bg-white
                               focus:outline-none focus:ring-2 focus:ring-amber-100 focus:border-amber-300">
                        <option value="">Semua Jenis</option>
                        <option value="penjualan">Retur Penjualan</option>
                        <option value="pembelian">Retur Pembelian</option>
                    </select>
                    <button id="btn-reset-filter" type="button"
                        class="hidden px-3 py-1.5 text-[12px] text-gray-500 border border-gray-200 rounded-lg
                               hover:bg-gray-50 transition-colors">
                        Reset
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table id="table-retur" class="w-full">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Tanggal</th>
                                <th>Jam</th>
                                <th>Kode Transaksi</th>
                                <th>Pasien</th>
                                <th>Obat</th>
                                <th>Jenis</th>
                                <th>Petugas</th>
                                <th class="col-right">Total Retur</th>
                                <th class="col-right">Total</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

            </div>
        </div>
    </section>
@endsection

@section('scripts')
    <script src="{{ asset('templates/library/datatables/media/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('templates/library/jquery-ui-dist/jquery-ui.min.js') }}"></script>
    <script src="{{ asset('templates/js/page/modules-datatables.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    <script src="{{ asset('templates/library/izitoast/dist/js/iziToast.min.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

    <script>
        $(function() {
            // Holds the active date range filter (Y-m-d, sent to backend)
            let selectedDates = {
                start: null,
                end: null
            };

            const table = $('#table-retur').DataTable({
                responsive: true,
                autoWidth: false,
                processing: true,
                serverSide: true,
                ajax: {
                    url: '{{ route('returdata.index') }}',
                    data: function(d) {
                        d.start_date = selectedDates.start;
                        d.end_date = selectedDates.end;
                        d.jenis = $('#retur-jenis').val() || '';
                    }
                },
                language: {
                    search: '',
                    searchPlaceholder: 'Cari kode, pasien, obat...'
                },
                order: [
                    [1, 'desc']
                ],
                columns: [{
                        data: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        className: 'col-mono'
                    },
                    {
                        data: 'date',
                        orderable: false,
                        searchable: false
                    },
                    {
                        data: 'time',
                        orderable: false,
                        searchable: false,
                        className: 'col-mono'
                    },
                    {
                        data: 'transaction_code',
                        className: 'col-mono'
                    },
                    {
                        data: 'patient_name'
                    },
                    {
                        data: 'medicine_name'
                    },
                    {
                        data: 'jenis'
                    },
                    {
                        data: 'actor_name',
                        render: val => val && val !== '-'
                            ? `<span class="inline-block text-[11px] font-medium px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700">${$('<div>').text(val).html()}</span>`
                            : '<span class="text-gray-400">-</span>'
                    },
                    {
                        data: 'qty_retur',
                        className: 'col-right',
                        orderable: false,
                        render: val => `<span class="qty-badge">${val}</span>`
                    },
                    {
                        data: 'total_formatted',
                        className: 'col-price',
                        orderable: false
                    },
                ],
            });

            function syncResetButton() {
                const hasFilter = !!(selectedDates.start || selectedDates.end || $('#retur-jenis').val());
                $('#btn-reset-filter').toggleClass('hidden', !hasFilter);
            }

            // ── Flatpickr range picker ──
            const fp = flatpickr('#retur-daterange', {
                mode: 'range',
                dateFormat: 'd/m/Y',
                onChange: function(dates) {
                    if (dates.length === 2) {
                        selectedDates.start = toBackendFormat(dates[0]);
                        selectedDates.end = toBackendFormat(dates[1]);
                        syncResetButton();
                        table.draw();
                    }
                },
                onClose: function(dates) {
                    if (dates.length === 1) {
                        selectedDates.start = toBackendFormat(dates[0]);
                        selectedDates.end = toBackendFormat(dates[0]);
                        syncResetButton();
                        table.draw();
                    }
                }
            });

            function toBackendFormat(date) {
                const y = date.getFullYear();
                const m = String(date.getMonth() + 1).padStart(2, '0');
                const d = String(date.getDate()).padStart(2, '0');
                return `${y}-${m}-${d}`;
            }

            $('#retur-jenis').on('change', function() {
                syncResetButton();
                table.draw();
            });

            $('#btn-reset-filter').on('click', function() {
                fp.clear();
                selectedDates.start = null;
                selectedDates.end = null;
                $('#retur-jenis').val('');
                syncResetButton();
                table.draw();
            });

            $('#btn-export-retur').on('click', function() {
                const url = new URL("{{ route('returdata.export') }}", window.location.origin);
                if (selectedDates.start) url.searchParams.set('start_date', selectedDates.start);
                if (selectedDates.end) url.searchParams.set('end_date', selectedDates.end);

                const jenis = $('#retur-jenis').val() || '';
                if (jenis) url.searchParams.set('jenis', jenis);

                const search = (table && typeof table.search === 'function') ? (table.search() || '').trim() : '';
                if (search) url.searchParams.set('search', search);

                if (typeof iziToast !== 'undefined') {
                    iziToast.info({
                        title: 'Mempersiapkan',
                        message: 'Mengunduh file Excel Data Retur...',
                        position: 'topRight',
                        timeout: 2000
                    });
                }

                window.location.href = url.toString();
            });
        });
    </script>
@endsection

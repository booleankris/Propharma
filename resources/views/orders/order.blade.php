@extends('layouts.app')

@section('title', 'Sales Data')

@section('style')
    <!-- CSS Libraries -->
    <link rel="stylesheet" href="{{ asset('templates/library/izitoast/dist/css/iziToast.min.css') }}">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

    <style>
        .dropdown-table {
            width: 100%;
            position: absolute;
            z-index: 999999;
            margin-top: 0;
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, .12);
            border: 1px solid #e5e7eb;
            max-height: 320px;
            overflow-y: auto;
            display: none;
            z-index: 9999;
        }

        .dropdown-table tbody tr.active {
            background-color: #dbeafe;
        }

        .dropdown-table table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 14px;
        }

        .dropdown-table thead th {
            position: sticky;
            top: 0;
            background: #f9fafb;
            color: #374151;
            font-weight: 600;
            padding: 10px 12px;
            border-bottom: 1px solid #e5e7eb;
            text-transform: uppercase;
            font-size: 12px;
            letter-spacing: .04em;
        }

        .dropdown-table tbody tr {
            transition: background-color .15s ease, transform .05s ease;
            cursor: pointer;
        }

        .dropdown-table tbody tr:hover {
            background-color: #f3f4f6;
        }

        .dropdown-table tbody tr:active {
            transform: scale(0.995);
        }

        .dropdown-table td {
            padding: 10px 12px;
            border-bottom: 1px solid #f1f5f9;
            color: #111827;
            vertical-align: middle;
        }

        .dropdown-table tbody tr:last-child td {
            border-bottom: none;
        }

        .dropdown-table td:first-child {
            width: 40px;
            color: #6b7280;
            font-size: 13px;
        }

        .dropdown-table td:nth-child(4) {
            font-weight: 600;
            color: #16a34a;
        }

        .dropdown-table td:last-child {
            color: #6b7280;
            font-size: 13px;
        }

        .dropdown-table .empty-row {
            text-align: center;
            padding: 16px;
            color: #9ca3af;
            font-style: italic;
        }


        .dataTables_wrapper .top {
            font-family: "Poppins";
            display: flex !important;
            justify-content: space-between !important;
            align-items: center !important;
            margin-bottom: 12px !important;
        }

        .dataTables_filter {
            display: block !important;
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

        .dataTables_length {
            display: block !important;
        }

        .dataTables_length select {
            padding: 4px 23px !important;
            border-radius: 6px !important;
            border: 1px solid #d1d5db !important;
        }


        #medicineTable thead th {
            background-color: #f8fafc !important;
            font-weight: 600 !important;
            font-size: 13px !important;
            text-transform: uppercase !important;
            border-bottom: 2px solid #e5e7eb !important;
        }


        #medicineTable tbody td {
            padding: 12px 10px !important;
            font-size: 14px !important;
            vertical-align: middle !important;
        }

        #medicineTable tbody tr:hover {
            background-color: #f1f5f9 !important;
        }

        #orderItemsTable tbody td {
            padding: 8px 12px !important;
            vertical-align: middle !important;
            border-bottom: 1px solid #f1f5f9 !important;
        }

        #orderItemsTable thead th {
            padding: 10px 12px !important;
            font-size: 11px !important;
            white-space: nowrap !important;
        }

        #orderItemsTable tbody tr:hover {
            background-color: #f8fafc !important;
        }

        #orderItemsTable tr.selected {
            background-color: #e0f2fe !important;
        }

        .dataTables_paginate .paginate_button {
            padding: 6px 12px !important;
            border-radius: 6px !important;
        }

        .text-end {
            text-align: right !important;
        }
    </style>
@endsection

@section('content')
    <section class="section px-4">
        <div class="section-body">

            <div
                class="relative w-full p-6 bg-white rounded-xl shadow-sm border border-gray-100 font-poppins text-[#1c1c1c]">

                <!-- HEADER & TOP INFO -->
                <div
                    class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6 pb-4 border-b border-gray-100">
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-2xl font-bold tracking-tight text-slate-800">Form Pemesanan</h1>
                            <span
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                <i class="fas fa-file-invoice text-[11px]"></i> {{ $order_code }}
                            </span>
                        </div>
                        <p class="text-sm text-gray-500 mt-1">Cari dan tambahkan obat ke dalam daftar pesanan Anda.</p>
                    </div>

                    <div class="flex items-center flex-wrap md:flex-nowrap gap-3 w-full md:w-auto">
                        @if (isset($otherDrafts) && $otherDrafts->count() > 0)
                            <div class="relative">
                                <select onchange="if(this.value) window.location.href=this.value;"
                                    class="rounded-lg border border-amber-300 bg-amber-50/80 text-amber-900 px-3 py-2 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-amber-400">
                                    <option value="" disabled selected>📁 {{ $otherDrafts->count() }} Draft Lain
                                    </option>
                                    @foreach ($otherDrafts as $draft)
                                        <option value="{{ route('orders.create', ['order_id' => $draft->id]) }}">
                                            {{ $draft->code }} ({{ $draft->date }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <a href="{{ route('orders.create', ['new' => 1]) }}"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition-all hover:shadow hover:-translate-y-0.5 focus:ring-2 focus:ring-emerald-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            <span>+ Pesanan Baru</span>
                        </a>

                        <div class="flex gap-2">
                            <div class="w-28">
                                <input type="text" id="returdate"
                                    class="w-full rounded-lg border border-gray-200 bg-gray-50 px-2.5 py-2 text-xs text-gray-600 cursor-not-allowed focus:outline-none text-center font-medium"
                                    value="{{ $now }}" readonly autocomplete="off">
                            </div>
                            <div class="w-36">
                                <input type="text" id="returnumber"
                                    class="w-full rounded-lg border border-gray-200 bg-gray-50 px-2.5 py-2 text-xs text-gray-700 font-bold cursor-not-allowed focus:outline-none text-center"
                                    value="{{ $order_code }}" readonly autocomplete="off">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- MAIN SEARCH BAR -->
                <div class="relative mb-6">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <svg class="h-5 w-5 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>

                    <input type="text" autofocus id="searchInput"
                        class="w-full py-[9px] px-[35px] rounded-lg border border-gray-300 bg-white text-[13px] focus:outline-none focus:ring-2 focus:ring-blue-200"
                        placeholder="Cari Obat..." oninput="searchMedicineData(this.value)" autocomplete="off">

                    <div id="searchDropdown" class="dropdown-table" style="display:none;">
                        <table class="table table-sm table-bordered mb-0">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Code</th>
                                    <th>Name Pelanggan</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                        </table>
                        <div id="tableScroll" style="max-height: 250px; overflow-y: auto;" onscroll="handleScroll()">
                            <table class="table table-sm table-bordered mb-0">
                                <tbody id="searchResults"></tbody>
                            </table>
                        </div>
                    </div>

                </div>

                <!-- FORM ENTRY -->
                <form method="post" action="{{ route('orders.addItemOrder') }}"
                    class="bg-gray-50/50 rounded-xl p-5 border border-gray-100">
                    @csrf

                    {{-- Row 1: Kode, Nama, Satuan --}}
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4 mb-4">
                        <div class="md:col-span-3">
                            <label class="block mb-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider">Kode
                                Obat</label>
                            <input id="medicine_code" readonly
                                class="w-full rounded-lg border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-gray-600 focus:outline-none"
                                placeholder="Kode Obat">
                        </div>
                        <div class="md:col-span-6">
                            <label class="block mb-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider">Nama
                                Obat</label>
                            <input id="medicine_name" readonly
                                class="w-full rounded-lg border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-gray-600 focus:outline-none"
                                placeholder="Nama Obat">
                        </div>
                        <div class="md:col-span-3">
                            <label
                                class="block mb-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider">Kemasan</label>
                            <input id="unit" readonly
                                class="w-full rounded-lg border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-gray-600 focus:outline-none"
                                placeholder="Kemasan">
                        </div>
                    </div>

                    {{-- Row 2: Utuh, QTY, Isi, Harga, Jumlah --}}
                    <div class="grid grid-cols-2 md:grid-cols-12 gap-4 mb-6">
                        <div class="md:col-span-2 flex flex-col justify-center">
                            <label
                                class="block mb-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider">Kemasan</label>
                            <label class="flex items-center gap-2 h-[42px] cursor-pointer">
                                <input type="checkbox" id="pack" name="is_active"
                                    class="h-5 w-5 rounded border-gray-300 text-blue-600 focus:ring-blue-500 transition-all cursor-pointer">
                                <span class="text-sm font-medium text-gray-700">Utuh</span>
                            </label>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block mb-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider">QTY
                                BPBA</label>
                            <input id="qty" type="number" name="qty" min="1" step="any"
                                class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-all"
                                placeholder="0" onkeyup="counttotal()">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block mb-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider">Isi
                                Obat</label>
                            <input id="content" readonly
                                class="w-full rounded-lg border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-gray-600 focus:outline-none"
                                placeholder="0">
                        </div>
                        <div class="md:col-span-3">
                            <label class="block mb-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider">Hrg
                                HNA <span id="box_price_info"
                                    class="text-[11px] text-blue-600 font-medium normal-case"></span></label>
                            <div class="relative">

                                <input id="item_price" readonly
                                    class="w-full rounded-lg border border-gray-200 bg-gray-50 pl-4 pr-4 py-2.5 text-sm text-gray-600 focus:outline-none"
                                    placeholder="0">
                            </div>
                        </div>
                        <div class="md:col-span-3">
                            <label
                                class="block mb-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider">Jumlah</label>
                            <div class="relative">

                                <input id="total_price" readonly name="total_price"
                                    class="w-full rounded-lg border border-gray-200 bg-gray-50 pl-4 pr-4 py-2.5 text-sm font-semibold text-gray-800 focus:outline-none"
                                    placeholder="0">
                            </div>
                        </div>
                    </div>

                    {{-- Divider --}}
                    <hr class="border-gray-200 my-5">

                    {{-- Row 3: Kreditur & Buttons --}}
                    <div class="flex flex-col md:flex-row md:items-end justify-between gap-6">

                        <div class="w-full flex flex-col gap-3">
                            {{-- Kreditur select --}}
                            <div>
                                <label
                                    class="block mb-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider">Kreditur</label>
                                <select id="creditor" name="creditor_id"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 cursor-pointer">
                                    <option value="">-- Pilih Kreditur --</option>
                                </select>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label
                                        class="block mb-1.5 text-xs font-semibold text-amber-700 uppercase tracking-wider flex items-center gap-1.5">
                                        <span class="inline-block w-2 h-2 rounded-full bg-amber-500"></span>
                                        Keterangan Barang (Master)
                                    </label>
                                    <textarea id="medicine_notes" readonly rows="2"
                                        class="w-full rounded-lg border border-amber-200 bg-amber-50/50 px-3 py-2 text-xs text-amber-900 cursor-not-allowed leading-relaxed font-mono"
                                        placeholder="Tidak ada keterangan pada master barang..."></textarea>
                                </div>

                                <div>
                                    <label
                                        class="block mb-1.5 text-xs font-semibold text-blue-700 uppercase tracking-wider flex items-center gap-1.5">
                                        <span class="inline-block w-2 h-2 rounded-full bg-blue-500"></span>
                                        Keterangan Pesanan (Opsional)
                                    </label>
                                    <textarea id="note" name="note" rows="2"
                                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 transition-all font-mono leading-relaxed"
                                        placeholder="Ketik catatan khusus untuk pesanan ini..."></textarea>
                                </div>
                            </div>

                            {{-- Pill editor (hidden by default) --}}
                            <div id="creditorPillEditor" class="w-full hidden">
                                <label
                                    class="block mb-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wider">Kelola
                                    Kreditur</label>
                                <div id="pillContainer"
                                    class="flex flex-wrap gap-2 mb-2 min-h-[42px] p-2 bg-white rounded-lg border border-dashed border-gray-300">
                                    <!-- Pills spawn here -->
                                </div>
                                <p id="creditorPickerHelp" class="mb-2 text-xs text-gray-500">
                                    Cari PBF yang sudah ada. Memilih hasil akan menautkan sekaligus memilihnya untuk item ini.
                                </p>
                                <div class="relative">
                                    <input id="creditorPillSearch" type="text" placeholder="Cari nama atau kode PBF..."
                                        class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                        autocomplete="off">
                                    <ul id="creditorPillDropdown"
                                        role="listbox" aria-label="Hasil pencarian kreditur"
                                        class="absolute z-[99999] mt-1 w-full rounded-xl border border-gray-200 bg-white shadow-xl max-h-48 overflow-y-auto hidden">
                                    </ul>
                                </div>
                            </div>
                        </div>


                    </div>
                    <div class="flex pt-5 flex-wrap md:flex-nowrap gap-3 w-full md:w-auto">
                        <button id="back" type="button"
                            class="inline-flex items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 shadow-sm transition-all hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-gray-200 w-full md:w-auto order-3 md:order-1">
                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                            </svg>
                            Kembali
                        </button>

                        <button onclick="openSmartOrder()" type="button"
                            class="inline-flex items-center justify-center gap-2 rounded-lg bg-purple-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-all hover:bg-purple-700 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-1 w-full md:w-auto order-2">
                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z" />
                            </svg>
                            Smart Order
                        </button>

                        <button onclick="submit_data()" type="button"
                            class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition-all hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1 w-full md:w-auto order-1 md:order-3">
                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            Tambahkan
                        </button>
                    </div>
                </form>
            </div>
            <div class="mt-3 relative w-full p-[24px] bg-[#ffffff] rounded-[22px]">
                <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
                    <div class="flex items-center gap-3 flex-wrap">
                        <button onclick="completeOrder()"
                            class="inline-flex items-center gap-2 rounded-lg btn-pharma !bg-blue-600 !shadow-[0_2px_6px_#2563eb] px-6 py-4 text-sm font-xl text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" class="w-5 h-5" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round">
                                <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z" />
                                <polyline points="17 21 17 13 7 13 7 21" />
                                <polyline points="7 3 7 8 15 8" />
                            </svg>
                            Simpan
                        </button>

                        <button onclick="printOrder()" id='printorder'
                            class="inline-flex items-center gap-2 rounded-lg btn-pharma !bg-gray-700 !shadow-[0_2px_6px_#374151] px-6 py-4 text-sm font-xl text-white hover:bg-gray-800 focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-2">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M6 9V4h12v5M6 18h12v-5H6v5zM6 14h12" />
                            </svg>
                            Cetak
                        </button>

                        <button onclick="printSPB()"
                            class="inline-flex items-center gap-2 rounded-lg  btn-pharma !bg-purple-600 !shadow-[0_2px_6px_#9333ea] px-6 py-4 text-sm font-xl text-white hover:bg-purple-700 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-2">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M7 3h10v18l-2-1-2 1-2-1-2 1-2-1V3z" />
                            </svg>
                            SPB
                        </button>

                        <button onclick="printSPBDotMatrix()"
                            class="inline-flex items-center gap-2 rounded-lg btn-pharma !bg-teal-600 !shadow-[0_2px_6px_#0d9488] px-6 py-4 text-sm font-xl text-white hover:bg-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M6 9V4h12v5M6 18h12v-5H6v5zM6 14h12" />
                            </svg>
                            SPB Dot Matrix
                        </button>
                    </div>

                    <!-- LIVE SEARCH BAR & ITEM STATS -->
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 mb-3">
                        <div class="relative flex-1 max-w-md">
                            <span
                                class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-slate-400">
                                <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-tabler icon-tabler-search" width="18" height="18" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none"/>
                                    <path d="M10 10m-7 0a7 7 0 1 0 14 0a7 7 0 1 0 -14 0" />
                                    <path d="M21 21l-6 -6" />
                                </svg>
                            </span>
                            <input type="text" id="orderSearchInput" placeholder="Cari nama atau kode obat..."
                                class="w-full pl-9 pr-8 py-2 text-xs sm:text-sm bg-white border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all placeholder:text-gray-400 shadow-sm">
                            <button type="button" id="clearOrderSearch"
                                class="hidden absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600">
                                <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-tabler icon-tabler-x" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none"/>
                                    <path d="M18 6l-12 12" />
                                    <path d="M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                        <div id="orderItemsCountBadge"
                            class="text-xs font-semibold text-slate-600 bg-slate-100 px-3 py-1.5 rounded-lg border border-slate-200 shrink-0 self-start sm:self-auto flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                            <span id="orderItemsCountText">Memuat data...</span>
                        </div>
                    </div>

                    <!-- SCROLLABLE TABLE WRAPPER -->
                    <div class="border border-gray-200 !w-full rounded-xl overflow-hidden bg-white shadow-sm mb-24">
                        <div class="max-h-[500px] overflow-y-auto overflow-x-auto relative">
                            <table id="orderItemsTable" class="w-full">
                                <thead
                                    class="sticky top-0 bg-slate-100/95 backdrop-blur-sm z-10 shadow-[0_1px_2px_rgba(0,0,0,0.06)]">
                                    <tr>
                                        <th
                                            class="py-3 px-3 text-left font-semibold text-slate-700 text-xs whitespace-nowrap">
                                            Nama Obat</th>
                                        <th
                                            class="py-3 px-3 text-left font-semibold text-slate-700 text-xs whitespace-nowrap">
                                            Pabrik</th>
                                        <th
                                            class="py-3 px-3 text-left font-semibold text-slate-700 text-xs whitespace-nowrap">
                                            Status PBF</th>
                                        <th
                                            class="py-3 px-3 text-left font-semibold text-slate-700 text-xs whitespace-nowrap">
                                            Diskon</th>
                                        <th
                                            class="py-3 px-3 text-left font-semibold text-slate-700 text-xs whitespace-nowrap">
                                            Satuan</th>
                                        <th
                                            class="py-3 px-3 text-left font-semibold text-slate-700 text-xs whitespace-nowrap">
                                            Harga</th>
                                        <th
                                            class="py-3 px-3 text-left font-semibold text-slate-700 text-xs whitespace-nowrap">
                                            Qty</th>
                                        <th
                                            class="py-3 px-3 text-left font-semibold text-slate-700 text-xs whitespace-nowrap">
                                            Sisa</th>
                                        <th
                                            class="py-3 px-3 text-left font-semibold text-slate-700 text-xs whitespace-nowrap">
                                            Keterangan</th>
                                        <th
                                            class="py-3 px-3 text-left font-semibold text-slate-700 text-xs whitespace-nowrap">
                                            Total</th>
                                    </tr>
                                </thead>
                                <tbody class="text-[11px] divide-y divide-gray-100"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="flex justify-end w-full shadow-[0_0_20px_rgba(0,0,0,0.2)] bg-white fixed left-0 bottom-0">
                        <div class="p-4 rounded-t-2xl gap-2 flex">
                            <div class="flex items-center">
                                <p class="font-bold pr-2 font-poppins">HARGA HNA</p>
                                <input id="d_price" readonly
                                    class="w-full rounded-lg border border-gray-300 px-4 py-2.5 text-[13px] focus:ring-2 focus:ring-blue-200"
                                    placeholder="Input">
                            </div>
                            <div class="flex items-center">
                                <p class="font-bold pr-2 font-poppins">PPN</p>
                                <input id="d_ppn" readonly
                                    class="w-full rounded-lg border border-gray-300 px-4 py-2.5 text-[13px] focus:ring-2 focus:ring-blue-200"
                                    placeholder="Input">
                            </div>
                            <div class="flex items-center">
                                <p class="font-bold pr-2 font-poppins">TOTAL</p>

                                <input id="d_total" readonly
                                    class="w-full rounded-lg border border-gray-300 px-4 py-2.5 text-[13px] focus:ring-2 focus:ring-blue-200"
                                    placeholder="Input">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
    </section>
    <div id="smartOrderModal" class="fixed inset-0 z-[9999] hidden">
        <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeSmartOrder()"></div>

        <div
            class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-[95%] max-w-6xl bg-white rounded-2xl shadow-2xl flex flex-col max-h-[90vh] border border-gray-100 overflow-hidden">
            
            <!-- Modal Header -->
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 bg-slate-50/70">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-purple-100 text-purple-600 flex items-center justify-center shadow-sm">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-900 tracking-tight">Smart Order</h3>
                        <p class="text-xs text-gray-500">Rekomendasi pesanan obat otomatis berdasarkan histori penjualan & pergerakan stok</p>
                    </div>
                </div>
                <button onclick="closeSmartOrder()"
                    class="w-8 h-8 rounded-lg flex items-center justify-center text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <!-- Filters Bar -->
            <div class="px-6 py-3.5 bg-white border-b border-gray-100 flex flex-wrap items-center gap-3">
                <div class="relative flex-1 min-w-[220px]">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </div>
                    <input type="text" id="smartSearch" placeholder="Cari nama obat atau kode..."
                        class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-200 text-xs font-medium text-gray-800 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 transition-all bg-gray-50/50 focus:bg-white">
                </div>

                <div class="relative min-w-[210px]">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    <input type="text" id="smartDateRange" placeholder="Rentang filter transaksi"
                        class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-200 text-xs font-medium text-gray-800 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 transition-all bg-gray-50/50 focus:bg-white cursor-pointer">
                </div>

                <div class="min-w-[190px]">
                    <select id="smartSortFilter"
                        class="w-full px-3 py-2 rounded-xl border border-gray-200 text-xs font-semibold text-gray-700 bg-gray-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 cursor-pointer transition-all">
                        <option value="name_asc" selected>Urutan: Abjad (A - Z)</option>
                        <option value="sold_desc">Urutan: Qty Terjual Terbanyak</option>
                        <option value="stock_asc">Urutan: Sisa Stok Paling Sedikit</option>
                    </select>
                </div>

                <!-- Export Actions -->
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" onclick="exportSmartOrder()" id="smartBtnExport" title="Export Smart Order Harian (sesuai filter rentang tanggal)"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 active:scale-95 text-white text-xs font-bold shadow-sm shadow-emerald-500/20 transition-all focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <span>Export Harian</span>
                    </button>

                    <button type="button" onclick="exportSmartOrderRecap()" id="smartBtnExportRecap" title="Export Smart Order Rekap (Per Pabrik & Penjualan 1-3 Bln)"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 active:scale-95 text-white text-xs font-bold shadow-sm shadow-indigo-500/20 transition-all focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <span>Export Rekap</span>
                    </button>
                </div>
            </div>

            <!-- Table Container (Responsive & Infinite Scroll) -->
            <div id="smartList" tabindex="0" role="region" aria-label="Tabel Rekomendasi Smart Order" class="flex-1 overflow-y-auto overflow-x-auto min-h-[300px] bg-slate-50/30">
                <table class="w-full border-collapse text-left text-xs min-w-[850px]">
                    <thead id="smartTableHead" class="sticky top-0 z-10 bg-slate-100/95 backdrop-blur-sm border-b border-gray-200 text-gray-600 uppercase font-semibold tracking-wider text-[11px]">
                        <tr>
                            <th scope="col" class="w-12 px-4 py-3 text-center">
                                <input type="checkbox" id="smartSelectAll" title="Pilih Semua di Tampilan Ini"
                                    class="h-4 w-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500 cursor-pointer">
                            </th>
                            <th scope="col" class="w-12 px-2 py-3 text-center">No.</th>
                            <th scope="col" class="px-4 py-3">Produk / Obat</th>
                            @if (!empty($isWarehouseStockScope))
                                <th scope="col" class="px-3 py-3 text-center bg-amber-100/70 text-amber-900 font-bold border-x border-amber-200 whitespace-nowrap">Stok Gudang</th>
                                <th scope="col" class="px-3 py-3 text-center bg-sky-100/70 text-sky-900 font-bold border-r border-sky-200 whitespace-nowrap">Stok Pelayanan</th>
                            @else
                                <th scope="col" class="px-3 py-3 text-center bg-slate-200/60 text-slate-800 font-bold border-x border-slate-200 whitespace-nowrap">Sisa Stok</th>
                            @endif
                            <th scope="col" class="px-3 py-3 text-center">Min. Stok</th>
                            <th scope="col" class="px-3 py-3 text-center bg-purple-50/60 text-purple-900 border-x border-purple-100">Jual (Rentang)</th>
                            <th scope="col" class="px-3 py-3 text-center bg-amber-50/60 text-amber-900">1 Bln (30 Hari)</th>
                            <th scope="col" class="px-3 py-3 text-center bg-emerald-50/60 text-emerald-900 border-r border-emerald-100">3 Bln (90 Hari)</th>
                            <th scope="col" class="w-28 px-4 py-3 text-center">Qty Pesan</th>
                        </tr>
                    </thead>
                    <tbody id="smartTableBody" class="divide-y divide-gray-100 bg-white">
                        <!-- Rows injected dynamically via JS -->
                    </tbody>
                </table>
                <div id="smartLoadingSpinner" class="hidden py-4 text-center text-gray-400 text-xs flex items-center justify-center gap-2">
                    <svg class="animate-spin h-4 w-4 text-purple-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>Memuat data obat...</span>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="flex items-center justify-between border-t border-gray-200 px-6 py-3.5 bg-slate-50/80">
                <div class="flex items-center gap-3">
                    <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-purple-50 border border-purple-100 text-purple-700 font-semibold text-xs shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-purple-600 animate-pulse"></span>
                        <span id="smartSelectedCount">0 obat dipilih</span>
                    </div>
                    <span class="text-[11px] text-gray-500 hidden sm:inline">Scroll ke bawah untuk memuat obat berikutnya</span>
                </div>

                <div class="flex items-center gap-3">
                    <button type="button" onclick="closeSmartOrder()"
                        class="rounded-xl px-4 py-2 text-xs font-semibold text-gray-600 transition hover:bg-gray-200 focus:outline-none">
                        Batal
                    </button>

                    <button type="button" onclick="exportSmartOrder()" id="smartBtnExportFooter" title="Export Smart Order Harian"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-bold text-emerald-700 shadow-sm transition hover:bg-emerald-100 hover:border-emerald-400 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <span>Export Harian</span>
                    </button>

                    <button type="button" onclick="exportSmartOrderRecap()" id="smartBtnExportRecapFooter" title="Export Smart Order Rekap"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-300 bg-indigo-50 px-3.5 py-2 text-xs font-bold text-indigo-700 shadow-sm transition hover:bg-indigo-100 hover:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <span>Export Rekap</span>
                    </button>

                    <button type="button" onclick="confirmSmartOrder()" id="smartBtnSubmit"
                        class="inline-flex items-center gap-2 rounded-xl bg-purple-600 px-5 py-2 text-xs font-bold text-white shadow-md shadow-purple-500/20 transition hover:bg-purple-700 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        Tambahkan ke Pesanan
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="{{ asset('templates/js/page/modules-datatables.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    <script src="{{ asset('templates/library/izitoast/dist/js/iziToast.min.js') }}"></script>
    <script src="https://unpkg.com/sweetalert/dist/sweetalert.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

    <script>
        let page = 1;
        let keyword = '';
        let loading = false;
        let hasMore = true;
        let activeIndex = -1;
        let selectedTransactionCode = null;
        let medicineTable = null;
        let medicineSelectedId = '';
        var ordercode = @json($order_code);
        var orderid = @json($order_id);
        let itemcode = '';
        let itemrawprice = 0;
        let itemprice = '';
        let itemcontent = '';
        let itemqty = '';
        let itemtotal = '';
        let total_transaction = '';
        let itempack = '0';
        var itemcreditor = '';
        let allSystemCreditors = []; // active creditors from GET /creditors/all
        let creditorsLoadPromise = null;
        let creditorSearchActiveIndex = -1;
        let medicineCreditors = []; // creditors currently linked to selected medicine
        let currentMedicineId = null;

        var pack = document.getElementById('pack');
        let selectedMedicinePackaging = '';
        let selectedMedicineUnit = '';

        function updateUnitDisplay() {
            const unitInput = document.getElementById('unit');
            if (!unitInput) return;
            if (pack && pack.checked) {
                unitInput.value = selectedMedicinePackaging || selectedMedicineUnit || '';
            } else {
                unitInput.value = selectedMedicineUnit || selectedMedicinePackaging || '';
            }
        }

        let orderItemsTable;
        let selectedRowData = null;
        let selectedRowIndex = null;
        let d_price = {{ $d_price }};
        let d_ppn = {{ $d_ppn }};
        let d_total = {{ $d_total }};
        let smartSelected = {}; // medicine_id -> { medicine, quantity }
        let smartPage = 1;
        let smartHasMore = true;
        let smartLoading = false;
        let smartRange;
        let smartIsWarehouse = @json((bool) ($isWarehouseStockScope ?? false));
        let isSubmitting = false;


        // Setting Initial Transaction Value
        $('#d_price').val(formatRupiah(d_price));
        $('#d_ppn').val(formatRupiah(d_ppn));
        $('#d_total').val(formatRupiah(d_total));


        $('#back').click(function() {
            window.location.href = "{{ route('receiving.index') }}";
        });
        // Datatable
        document.addEventListener('DOMContentLoaded', function() {
            orderItemsTable = $('#orderItemsTable').DataTable({
                processing: true,
                serverSide: true,
                order: [],
                ajax: {
                    url: "{{ route('orders.orderitems') }}",
                    data: function(d) {
                        d.order_id = orderid;
                        d.search_term = $('#orderSearchInput').val();
                    }
                },
                drawCallback: function(settings) {
                    const totalRecords = settings.json ? (settings.json.recordsFiltered ?? settings.json
                        .recordsTotal ?? 0) : 0;
                    $('#orderItemsCountText').text(totalRecords + ' Item Obat');
                },
                columns: [{
                        data: 'medicines.name',
                        name: 'medicines.name'
                    },
                    {
                        data: 'medicines.factory.name',
                        name: 'medicines.factory.name',
                        defaultContent: '-'

                    },
                    {
                        data: 'creditors',
                        name: 'creditors.name'
                    },
                    {
                        data: 'discount',
                        name: 'discount',
                        defaultContent: '0%',
                        orderable: false,
                        searchable: false
                    },
                    {
                        data: 'medicines.packaging',
                        name: 'medicines.packaging'
                    },
                    {
                        data: 'item_price',
                        name: 'item_price'
                    },
                    {
                        data: 'quantity',
                        name: 'quantity'
                    },
                    {
                        data: 'medicines.stock',
                        name: 'medicines.stock'
                    },
                    {
                        data: 'note',
                        name: 'note',
                        defaultContent: '-',
                        render: function(data, type, row) {
                            const orderNote = (data && String(data).trim() !== '' && data !== '-') ? String(data).trim() : null;
                            const medNote = (row.medicines && row.medicines.notes && String(row.medicines.notes).trim() !== '') ? String(row.medicines.notes).trim() : null;

                            if (!orderNote && !medNote) {
                                return '<span class="text-slate-300">-</span>';
                            }

                            let html = '<div class="flex flex-col gap-1 min-w-[150px] py-0.5">';

                            if (medNote) {
                                const escapedMed = $('<div>').text(medNote).html();
                                html += `
                                    <div class="flex items-start gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-50 text-amber-800 border border-amber-200 shrink-0 uppercase tracking-wide">Barang</span>
                                        <span class="text-[11px] leading-tight text-slate-600 font-mono whitespace-pre-line">${escapedMed}</span>
                                    </div>
                                `;
                            }

                            if (orderNote) {
                                const escapedOrder = $('<div>').text(orderNote).html();
                                html += `
                                    <div class="flex items-start gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-blue-50 text-blue-700 border border-blue-200 shrink-0 uppercase tracking-wide">Pesanan</span>
                                        <span class="text-[11px] leading-tight text-slate-800 font-semibold font-mono whitespace-pre-line">${escapedOrder}</span>
                                    </div>
                                `;
                            }

                            html += '</div>';
                            return html;
                        }
                    },
                    {
                        data: 'item_total',
                        name: 'item_total'
                    },
                ],
                paging: false,
                searching: false,
                info: false,
            });

            // Live Search Handler with debounce
            let orderSearchTimer;
            $('#orderSearchInput').on('keyup input', function() {
                const val = $(this).val();
                if (val.length > 0) {
                    $('#clearOrderSearch').removeClass('hidden');
                } else {
                    $('#clearOrderSearch').addClass('hidden');
                }
                clearTimeout(orderSearchTimer);
                orderSearchTimer = setTimeout(function() {
                    if (typeof orderItemsTable !== 'undefined' && orderItemsTable) {
                        orderItemsTable.ajax.reload(null, false);
                    }
                }, 250);
            });

            $('#clearOrderSearch').on('click', function() {
                $('#orderSearchInput').val('');
                $(this).addClass('hidden');
                if (typeof orderItemsTable !== 'undefined' && orderItemsTable) {
                    orderItemsTable.ajax.reload(null, false);
                }
            });
        });

        // Table click
        $('#orderItemsTable').on('click', 'tbody tr', function() {
            $('#orderItemsTable tbody tr').removeClass('selected');
            $(this).addClass('selected');

            selectedRowData = orderItemsTable.row(this).data();

            console.log('ROW SELECTED:', selectedRowData);
        });

        $('#orderItemsTable tbody').on('dblclick', 'tr', function() {
            const data = orderItemsTable.row(this).data();
            if (!data) return;

            selectedRowIndex = orderItemsTable.row(this).index();
            selectedRowData = data;

            itemcode = data.medicine_id;
            itemrawprice = parseFloat(data.medicines?.raw_price) || 0;
            itemcontent = parseFloat(data.medicines?.content) || 1;
            itemqty = data.quantity;

            selectedMedicinePackaging = data.medicines?.packaging ?? '';
            selectedMedicineUnit = data.medicines?.unit ?? '';

            // Fill inputs
            document.getElementById('medicine_name').value = data.medicines?.name ?? '';
            document.getElementById('content').value = data.medicines?.content ?? '';
            document.getElementById('item_price').value = formatRupiah(itemrawprice);
            document.getElementById('qty').value = data.quantity;
            document.getElementById('medicine_code').value = data.medicines?.code ?? '';
            document.getElementById('medicine_notes').value = data.medicines?.notes ?? '';
            document.getElementById('note').value = data.note ?? '';
            loadMedicineCreditors(data.medicine_id, data.creditor_code);

            if (data.pack == "1") {
                pack.checked = true;
                itempack = 1;
            } else {
                pack.checked = false;
                itempack = 0;
            }

            updateUnitDisplay();
            updateBoxPriceInfo();
            counttotal();
            document.getElementById('qty').focus();
        });

        document.getElementById('qty').addEventListener('keydown', function(e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const val = parseFloat(this.value) || 0;
            if (val <= 0) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'QTY Tidak Valid',
                        text: 'QTY BPBA harus lebih besar dari 0 (tidak boleh 0 atau kosong).',
                        confirmButtonColor: '#2563eb'
                    });
                } else {
                    alert('QTY BPBA harus lebih besar dari 0 (tidak boleh 0 atau kosong).');
                }
                this.focus();
                return;
            }
            document.getElementById('creditor').focus();
        });

        document.getElementById('qty').addEventListener('blur', function() {
            if (this.value !== '' && parseFloat(this.value) <= 0) {
                this.value = '';
                counttotal();
            }
        });

        document.getElementById('creditor').addEventListener('keydown', function(e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            document.getElementById('note').focus();
        });

        document.getElementById('note').addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                submit_data();
            }
        });

        function empyCreditorOption() {
            let select = $("#creditor");
            select.empty();
        }

        function submit_data() {
            if (isSubmitting) return;

            const qtyVal = parseFloat(document.getElementById('qty').value) || 0;
            if (qtyVal <= 0) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'QTY Tidak Valid',
                        text: 'QTY BPBA harus lebih besar dari 0 (tidak boleh 0 atau kosong).',
                        confirmButtonColor: '#2563eb'
                    });
                } else {
                    alert('QTY BPBA harus lebih besar dari 0 (tidak boleh 0 atau kosong).');
                }
                document.getElementById('qty').focus();
                return;
            }

            isSubmitting = true;

            if (selectedRowData) {
                updateItem();
            } else {
                addItem();
            }
        }

        function updateItem() {
            counttotal();
            syncMedicineCreditors().then(() => {

                axios.post("{{ route('orders.updateOrderItem') }}", {
                    order_id: selectedRowData.order_item_id,
                    creditor_code: document.getElementById('creditor')?.value ?? null,
                    medicine_id: selectedRowData.medicines.id,
                    pack: itempack,
                    price: itemprice,
                    quantity: itemqty,
                    total: itemtotal,
                    note: document.getElementById('note').value,
                }, {
                    headers: {
                        'X-CSRF-TOKEN': document
                            .querySelector('meta[name="csrf-token"]')
                            .content
                    }
                }).then(res => {
                    if (res.data.success) {
                        orderItemsTable.ajax.reload(null, false);
                        resetInputs();
                        selectedRowData = null;
                        selectedRowIndex = null;
                        let item = res.data.summary;
                        orderItemsTable.ajax.reload(null, false);
                        console.log(item.price);

                        d_price = item.price_item;
                        d_ppn = item.price_ppn
                        d_total = item.price_total;

                        $('#d_price').val(formatRupiah(d_price));
                        $('#d_ppn').val(formatRupiah(d_ppn));
                        $('#d_total').val(formatRupiah(d_total));
                    }
                }).catch(err => {
                    console.error(err);
                    console.log(err.response?.data);

                    alert('Update failed');
                }).finally(() => {
                    isSubmitting = false;
                });
            }).catch(err => {
                isSubmitting = false;
                console.error(err);
                alert('Gagal menyimpan kreditur!');
            });
        }

        document.addEventListener('keydown', function(e) {
            const isDeleteKey =
                e.key === 'Delete' ||
                e.key === 'Del' ||
                e.key === 'Backspace';

            if (!isDeleteKey) return;
            if (!selectedRowData) return;

            const tag = document.activeElement.tagName;
            if (tag === 'INPUT' || tag === 'TEXTAREA') return;

            e.preventDefault();

            const name = selectedRowData.medicines?.name ?? 'item';

            if (!confirm(`Hapus item "${name}" ?`)) return;

            axios.post("{{ route('orders.deleteOrderItem') }}", {
                id: selectedRowData.order_item_id
            }, {
                headers: {
                    'X-CSRF-TOKEN': document
                        .querySelector('meta[name="csrf-token"]')
                        .content
                }
            }).then(res => {
                if (res.data.success) {
                    orderItemsTable.ajax.reload(null, false);
                    selectedRowData = null;
                    selectedRowIndex = null;
                    let item = res.data.summary;
                    orderItemsTable.ajax.reload(null, false);
                    console.log(item.price);

                    d_price = item.price_item;
                    d_ppn = item.price_ppn
                    d_total = item.price_total;

                    $('#d_price').val(formatRupiah(d_price));
                    $('#d_ppn').val(formatRupiah(d_ppn));
                    $('#d_total').val(formatRupiah(d_total));
                }
            }).catch(err => {
                console.error(err);
                alert('Delete failed');
            });
        });



        function formatRupiah(value) {
            const number = Number(value) || 0;
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0
            }).format(number);
        }

        function searchMedicineData(value) {
            keyword = value.trim();
            page = 1;
            hasMore = true;
            activeIndex = -1;

            const tbody = document.getElementById('searchResults');
            tbody.innerHTML = '';
            resetInputs();

            if (keyword.length < 1) {
                document.getElementById('searchDropdown').style.display = 'none';
                return;
            }

            fetchData();
        }

        // Fetch   
        function fetchData() {
            if (loading || !hasMore) return;

            loading = true;

            fetch(`{{ route('orders.searchmedicine') }}?search=${keyword}&page=${page}&orderid=${orderid}`)
                .then(res => res.json())
                .then(res => {
                    const tbody = document.getElementById('searchResults');

                    if (page === 1 && res.data.length === 0) {
                        tbody.innerHTML =
                            `
                                                                                                                                                <tr>
                                                                                                                                                    <td colspan="4" class="text-center">No data found</td>
                                                                                                                                                </tr>`;
                        hasMore = false;
                        return;
                    }

                    res.data.forEach((item, index) => {
                        const tr = document.createElement('tr');
                        tr.tabIndex = 0;
                        tr.dataset.item = JSON.stringify(item);
                        tr._itemData = item;
                        tr.innerHTML = `
                            <td>${((page - 1) * res.per_page) + index + 1}</td>
                            <td>${item.name ?? ''}</td>
                        `;
                        tbody.appendChild(tr);
                    });

                    hasMore = res.current_page < res.last_page;
                    page++;

                    document.getElementById('searchDropdown').style.display = 'block';
                })
                .finally(() => loading = false);
        }

        // Scroll
        function handleScroll() {
            const container = document.getElementById('tableScroll');
            if (container.scrollTop + container.clientHeight >= container.scrollHeight - 5) {
                fetchData();
            }
        }

        // Nav
        document.addEventListener('keydown', function(e) {
            const dropdown = document.getElementById('searchDropdown');
            if (!dropdown || dropdown.offsetParent === null) return;

            const rows = document.querySelectorAll('#searchResults tr');
            if (!rows.length) return;

            // allow arrow navigation even when input is focused
            if (['ArrowDown', 'ArrowUp', 'Enter'].includes(e.key)) {
                e.preventDefault();
            }

            if (e.key === 'ArrowDown') {
                activeIndex = Math.min(activeIndex + 1, rows.length - 1);
                updateActiveRow(rows);
            }

            if (e.key === 'ArrowUp') {
                activeIndex = Math.max(activeIndex - 1, 0);
                updateActiveRow(rows);
            }

            if (e.key === 'Enter' && activeIndex >= 0) {
                selectRow(rows[activeIndex]);
            }
        });

        // Load medicine creditors


        function loadAllSystemCreditors() {
            if (creditorsLoadPromise) return creditorsLoadPromise;

            creditorsLoadPromise = axios.get("{{ route('creditors.all') }}")
                .then(res => {
                    allSystemCreditors = Array.isArray(res.data.creditors) ? res.data.creditors : [];
                    return allSystemCreditors;
                })
                .catch(err => {
                    creditorsLoadPromise = null;
                    console.error('Gagal memuat daftar kreditur:', err);
                    throw err;
                });

            return creditorsLoadPromise;
        }

        function loadMedicineCreditors(medicineId, preselectedCode = null) {
            currentMedicineId = medicineId;
            axios.get(`/orders/${medicineId}/creditors`)
                .then(res => {
                    if (res.data && res.data.medicine && res.data.medicine.notes) {
                        document.getElementById('medicine_notes').value = res.data.medicine.notes;
                    }
                    medicineCreditors = res.data.creditors;
                    renderPills();
                    renderCreditorSelect(preselectedCode);
                    document.getElementById('creditorPillEditor').classList.remove('hidden');
                })
                .catch(err => console.error(err));
        }

        function renderPills() {
            const container = document.getElementById('pillContainer');
            container.innerHTML = '';

            medicineCreditors.forEach(c => {
                const pill = document.createElement('span');
                pill.className =
                    'flex items-center gap-1 bg-blue-100 text-blue-800 text-[12px] font-medium px-2.5 py-1 rounded-full';
                pill.innerHTML =
                    `
                                                                                                                                ${c.name}
                                                                                                                                <span class="text-blue-600 font-semibold">${c.discount ?? 0}%</span>
                                                                                                                                <button type="button" data-code="${c.code}" class="ml-1 text-blue-500 hover:text-red-500 font-bold">&times;</button>
                                                                                                                            `;
                pill.querySelector('button').addEventListener('click', () => {
                    medicineCreditors = medicineCreditors.filter(x => x.code !== c.code);
                    renderPills();
                    renderCreditorSelect();
                });
                container.appendChild(pill);
            });
        }

        function renderCreditorSelect(preselectedCode = null) {
            const select = document.getElementById('creditor');
            select.innerHTML = '<option value="">--Pilih Kreditur--</option>';
            medicineCreditors.forEach(c => {
                const opt = new Option(c.name, c.code);
                select.appendChild(opt);
            });
            if (preselectedCode) select.value = preselectedCode;
        }

        function normalizeCreditorSearch(value) {
            return String(value ?? '').toLocaleLowerCase('id-ID').trim().replace(/\s+/g, ' ');
        }

        function showCreditorPickerMessage(message, isError = false) {
            const ul = document.getElementById('creditorPillDropdown');
            ul.innerHTML = '';
            const li = document.createElement('li');
            li.className = `px-4 py-3 text-sm ${isError ? 'text-red-600' : 'text-gray-500'}`;
            li.textContent = message;
            ul.appendChild(li);
            ul.classList.remove('hidden');
        }

        function chooseMedicineCreditor(creditor) {
            if (!creditor || !creditor.code) return;

            if (!medicineCreditors.some(item => String(item.code) === String(creditor.code))) {
                medicineCreditors.push({ ...creditor, discount: creditor.discount ?? 0 });
            }

            renderPills();
            renderCreditorSelect(creditor.code);
            document.getElementById('creditorPillSearch').value = '';
            document.getElementById('creditorPillDropdown').classList.add('hidden');
            document.getElementById('creditorPickerHelp').textContent =
                `${creditor.name} ditambahkan dan langsung dipilih. Klik “Tambahkan” untuk menyimpan item pemesanan.`;
            document.getElementById('creditor').focus();
        }

        function renderCreditorSearchResults(keyword) {
            const ul = document.getElementById('creditorPillDropdown');
            const normalizedKeyword = normalizeCreditorSearch(keyword);
            creditorSearchActiveIndex = -1;

            if (!normalizedKeyword) {
                ul.classList.add('hidden');
                return;
            }

            const linkedCodes = new Set(medicineCreditors.map(item => String(item.code)));
            const filtered = allSystemCreditors
                .filter(creditor => {
                    const name = normalizeCreditorSearch(creditor.name);
                    const code = normalizeCreditorSearch(creditor.code);
                    return (name.includes(normalizedKeyword) || code.includes(normalizedKeyword)) &&
                        !linkedCodes.has(String(creditor.code));
                })
                .sort((a, b) => {
                    const aName = normalizeCreditorSearch(a.name);
                    const bName = normalizeCreditorSearch(b.name);
                    const aStarts = aName.startsWith(normalizedKeyword) || normalizeCreditorSearch(a.code).startsWith(normalizedKeyword);
                    const bStarts = bName.startsWith(normalizedKeyword) || normalizeCreditorSearch(b.code).startsWith(normalizedKeyword);
                    return Number(bStarts) - Number(aStarts) || aName.localeCompare(bName, 'id');
                })
                .slice(0, 20);

            ul.innerHTML = '';
            if (!filtered.length) {
                showCreditorPickerMessage('Kreditur aktif tidak ditemukan. Periksa nama/kode atau statusnya di Data Kreditur.');
                return;
            }

            filtered.forEach((creditor, index) => {
                const li = document.createElement('li');
                li.className = 'cursor-pointer border-b border-gray-100 last:border-0 hover:bg-blue-50';
                li.setAttribute('role', 'option');
                li.dataset.index = index;

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left';

                const text = document.createElement('span');
                text.className = 'min-w-0';
                const name = document.createElement('span');
                name.className = 'block truncate text-sm font-medium text-gray-800';
                name.textContent = creditor.name;
                const code = document.createElement('span');
                code.className = 'block text-xs text-gray-500';
                code.textContent = creditor.code;
                text.append(name, code);

                const action = document.createElement('span');
                action.className = 'shrink-0 text-xs font-semibold text-blue-600';
                action.textContent = 'Tambah & pilih';
                button.append(text, action);
                button.addEventListener('mousedown', event => event.preventDefault());
                button.addEventListener('click', () => chooseMedicineCreditor(creditor));
                li.appendChild(button);
                ul.appendChild(li);
            });

            ul.classList.remove('hidden');
        }

        document.getElementById('creditorPillSearch').addEventListener('input', async function() {
            const keyword = this.value;
            if (!normalizeCreditorSearch(keyword)) {
                document.getElementById('creditorPillDropdown').classList.add('hidden');
                return;
            }

            showCreditorPickerMessage('Mencari kreditur aktif...');
            try {
                await loadAllSystemCreditors();
                // Respect the latest text in case the user typed while the list was loading.
                renderCreditorSearchResults(this.value);
            } catch (error) {
                showCreditorPickerMessage('Daftar kreditur gagal dimuat. Coba cari lagi.', true);
            }
        });

        document.getElementById('creditorPillSearch').addEventListener('keydown', function(event) {
            const ul = document.getElementById('creditorPillDropdown');
            const options = [...ul.querySelectorAll('[role="option"]')];
            if (ul.classList.contains('hidden') || !options.length) return;

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                creditorSearchActiveIndex = event.key === 'ArrowDown'
                    ? (creditorSearchActiveIndex + 1) % options.length
                    : (creditorSearchActiveIndex <= 0 ? options.length - 1 : creditorSearchActiveIndex - 1);
                options.forEach((option, index) => {
                    option.classList.toggle('bg-blue-50', index === creditorSearchActiveIndex);
                });
            } else if (event.key === 'Enter' && creditorSearchActiveIndex >= 0) {
                event.preventDefault();
                options[creditorSearchActiveIndex].querySelector('button')?.click();
            } else if (event.key === 'Escape') {
                ul.classList.add('hidden');
            }
        });

        document.getElementById('creditorPillSearch').addEventListener('blur', function() {
            setTimeout(() => document.getElementById('creditorPillDropdown').classList.add('hidden'), 150);
        });

        // ── Sync creditors to medicine master before add/update ───────────
        function syncMedicineCreditors() {
            if (!currentMedicineId) return Promise.resolve();
            return axios.put(`/ordercreditors/${currentMedicineId}/sync-creditors`, {
                creditors: medicineCreditors.map(c => ({
                    code: c.code,
                    discount: c.discount ?? 0
                }))
            }, {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            });
        }

        // ── Reset pill editor ─────────────────────────────────────────────
        function resetCreditorPills() {
            medicineCreditors = [];
            currentMedicineId = null;
            renderPills();
            document.getElementById('creditor').innerHTML = '<option value="">--Pilih Kreditur--</option>';
            document.getElementById('creditorPillSearch').value = '';
            document.getElementById('creditorPillDropdown').classList.add('hidden');
            document.getElementById('creditorPillEditor').classList.add('hidden');
        }

        function calculateReturTotal() {
            const oldQty = parseFloat(document.getElementById('old_qty').value) || 0;
            const returQty = parseFloat(document.getElementById('qty').value) || 0;

            // item_price may contain formatting, strip non-numeric
            const priceRaw = document.getElementById('item_price').value || '0';
            const itemPrice = parseFloat(priceRaw.replace(/[^\d.-]/g, '')) || 0;



            const total = (oldQty - returQty) * itemPrice;

            document.getElementById('total_retur').value = total.toFixed(0);
        }
        // Hover
        document.getElementById('searchResults').addEventListener('mouseover', function(e) {
            const row = e.target.closest('tr');
            if (!row) return;

            const rows = [...this.children];
            rows.forEach(r => r.classList.remove('active'));

            row.classList.add('active');
            activeIndex = rows.indexOf(row);
        });

        // Click
        document.getElementById('searchResults').addEventListener('click', function(e) {
            const row = e.target.closest('tr');
            if (row) {
                selectRow(row);
                e.stopPropagation();
            }
        });

        function updateBoxPriceInfo() {
            const boxInfo = document.getElementById('box_price_info');
            if (!boxInfo) return;
            if (pack.checked && itemcontent > 1 && itemrawprice > 0) {
                const boxPrice = itemrawprice * itemcontent;
                boxInfo.textContent = `(Hrg Box: ${formatRupiah(boxPrice)})`;
            } else {
                boxInfo.textContent = '';
            }
        }

        // Select
        function selectRow(row) {
            let item = row._itemData;
            if (!item && row.dataset.item) {
                try {
                    item = JSON.parse(row.dataset.item);
                } catch (e) {
                    console.error('Error parsing row item:', e);
                    return;
                }
            }
            if (!item) return;

            itemrawprice = parseFloat(item.raw_price) || 0;
            itemcontent = parseFloat(item.content) || 1;
            itemcreditor = item.creditors_id;
            itemcode = item.id;

            document.getElementById('medicine_code').value = item.code ?? '';
            document.getElementById('medicine_name').value = item.name ?? '';
            selectedMedicinePackaging = item.packaging ?? '';
            selectedMedicineUnit = item.unit ?? '';
            updateUnitDisplay();
            document.getElementById('content').value = item.content ?? '';
            document.getElementById('item_price').value = formatRupiah(itemrawprice);

            document.getElementById('searchDropdown').style.display = 'none';
            document.getElementById('searchInput').value = "";
            document.getElementById('creditor').value = "";

            // Auto-fill keterangan barang dari master obat
            document.getElementById('medicine_notes').value = item.notes ?? item.keterangan ?? '';
            document.getElementById('note').value = '';

            updateBoxPriceInfo();
            counttotal();

            document.getElementById('qty')?.focus();
            loadMedicineCreditors(item.id);
        }

        // Update
        function updateActiveRow(rows) {
            rows.forEach(r => r.classList.remove('active'));
            if (activeIndex >= 0) {
                rows[activeIndex].classList.add('active');
                rows[activeIndex].scrollIntoView({
                    block: 'nearest'
                });
            }
        }
        document.addEventListener('click', function(e) {
            const wrapper = document.getElementById('searchWrapper');
            if (!wrapper.contains(e.target)) {
                document.getElementById('searchDropdown').style.display = 'none';
            }
        }, true);

        pack.addEventListener('change', function() {
            if (this.checked) {
                itempack = 1;
            } else {
                itempack = 0;
            }

            updateUnitDisplay();
            updateBoxPriceInfo();
            counttotal();
        });

        pack.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                document.getElementById('qty').focus();
            }
        })

        function counttotal() {
            let qty = parseFloat(document.getElementById('qty').value) || 0;
            itemqty = qty;

            if (pack.checked) {
                itemprice = itemrawprice * itemcontent;
                itemtotal = qty * itemprice;
            } else {
                itemprice = itemrawprice;
                itemtotal = qty * itemprice;
            }
            document.getElementById('total_price').value = formatRupiah(itemtotal);
        }

        function resetInputs() {
            document.getElementById('medicine_code').value = '';
            document.getElementById('medicine_name').value = '';
            document.getElementById('unit').value = '';
            document.getElementById('qty').value = '';
            document.getElementById('content').value = '';
            document.getElementById('item_price').value = '';
            document.getElementById('total_price').value = '';
            document.getElementById('medicine_notes').value = '';
            document.getElementById('note').value = '';
            const isActive = document.getElementById('is_active');
            pack.checked = false;
            itempack = 0;

            if (isActive && isActive.checked) {
                isActive.checked = false;
            }

            // reset JS
            itemcode = '';
            itemrawprice = 0;
            itemprice = '';
            itemqty = '';
            itemcontent = 1;
            itemtotal = '';
            itemcreditor = null;
            selectedRowData = null;
            selectedMedicinePackaging = '';
            selectedMedicineUnit = '';
            updateBoxPriceInfo();
            document.getElementById('searchInput').focus();
            resetCreditorPills();

        }

        function addItem() {
            syncMedicineCreditors().then(() => {
                const payload = {
                    order_id: orderid,
                    medicine_id: itemcode,
                    creditor_code: document.getElementById('creditor').value ?? null,
                    pack: itempack,
                    price: itemprice,
                    quantity: itemqty,
                    total: itemtotal,
                    note: document.getElementById('note').value,
                };
                axios.post("{{ route('orders.addItemOrder') }}", payload, {
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                }).then(res => {
                    if (res.data.success) {
                        let item = res.data.summary;
                        orderItemsTable.ajax.reload(null, false);
                        d_price = item.price_item;
                        d_ppn = item.price_ppn;
                        d_total = item.price_total;
                        $('#d_price').val(formatRupiah(d_price));
                        $('#d_ppn').val(formatRupiah(d_ppn));
                        $('#d_total').val(formatRupiah(d_total));
                        resetInputs();
                        empyCreditorOption();
                    }
                }).catch(err => {
                    console.error(err);
                    empyCreditorOption();
                    alert('Isi Form Dengan Benar!');
                }).finally(() => {
                    isSubmitting = false;
                });
            }).catch(err => {
                isSubmitting = false;
                console.error(err);
                alert('Gagal menyimpan kreditur!');
            });
        }

        function completeOrder() {
            Swal.fire({
                title: 'Konfirmasi Simpan Pesanan',
                text: 'Apakah Anda yakin ingin menyimpan dan menyelesaikan pesanan ini?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#2563eb',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Simpan',
                cancelButtonText: 'Batal',
                reverseButtons: true
            }).then((result) => {
                if (!result.isConfirmed) return;

                Swal.fire({
                    title: 'Menyimpan...',
                    text: 'Sedang memproses pesanan...',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                axios.post("{{ route('orders.completeOrder') }}", {
                    order_id: orderid,
                }, {
                    headers: {
                        'X-CSRF-TOKEN': document
                            .querySelector('meta[name="csrf-token"]')
                            .content
                    }
                }).then(res => {
                    const data = res.data;

                    Swal.fire({
                        icon: data.status,
                        title: data.status === 'success' ? 'Berhasil' : 'Gagal',
                        text: data.message,
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#2563eb'
                    }).then(() => {
                        if (data.redirect) {
                            window.location.href = data.redirect;
                        } else {
                            orderItemsTable.ajax.reload(null, false);
                        }

                        resetInputs();
                        selectedRowData = null;
                        selectedRowIndex = null;
                    });
                }).catch(err => {
                    let message = 'Terjadi kesalahan sistem!';

                    if (err.response) {
                        if (err.response.status === 422) {
                            message = err.response.data.message;
                        } else if (err.response.data?.message) {
                            message = err.response.data.message;
                        }
                    }

                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: message,
                        confirmButtonColor: '#2563eb'
                    });
                });
            });
        }

        function validateOrderCreditorsBeforePrint() {
            if (typeof orderItemsTable === 'undefined' || !orderItemsTable) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: 'Tabel order belum dimuat!'
                });
                return false;
            }

            const data = orderItemsTable.rows().data().toArray();

            if (!data || data.length === 0) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Peringatan',
                    text: 'Tidak ada item obat dalam order ini untuk dicetak.'
                });
                return false;
            }

            const invalidItems = data.filter(item => {
                const code = item.creditor_code;
                const creditorName = item.creditors;
                return !code || String(code).trim() === '' || creditorName === 'Belum Dipilih' || !creditorName;
            });

            if (invalidItems.length > 0) {
                const itemNames = invalidItems.map(item => item.medicines?.name || 'Obat').join(', ');
                Swal.fire({
                    icon: 'warning',
                    title: 'PBF Belum Dipilih',
                    text: `Terdapat item obat yang PBF/Krediturnya belum dipilih (${itemNames}). Silakan pilih PBF terlebih dahulu sebelum mencetak.`
                });
                return false;
            }

            return true;
        }

        function printSPB() {
            if (!validateOrderCreditorsBeforePrint()) return;
            window.open(`/orders/${orderid}/printspb`, "_blank");
        }

        function printSPBDotMatrix() {
            if (!validateOrderCreditorsBeforePrint()) return;

            Swal.fire({
                title: 'Mengirim ke printer...',
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => Swal.showLoading()
            });

            fetch(`/orders/${orderid}/printspb-dotmatrix`, {
                    headers: {
                        'Accept': 'application/json'
                    }
                })
                .then(res => res.json())
                .then(data => {
                    if (data.error) {
                        Swal.fire('Gagal', data.error, 'error');
                    } else {
                        Swal.fire('Berhasil', data.message ?? 'SP berhasil dikirim.', 'success');
                    }
                })
                .catch(() => {
                    Swal.fire('Gagal', 'Terjadi kesalahan saat mengirim ke printer.', 'error');
                });
        }

        function printOrder() {
            if (typeof orderItemsTable === 'undefined' || !orderItemsTable) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: 'Tabel order belum dimuat!'
                });
                return;
            }

            const data = orderItemsTable.rows().data().toArray();
            if (!data || data.length === 0) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Peringatan',
                    text: 'Tidak ada item obat dalam order ini untuk dicetak.'
                });
                return;
            }

            const btn = document.getElementById('printorder');
            if (btn.disabled) return;

            btn.disabled = true;

            Swal.fire({
                title: 'Processing...',
                text: 'Sedang menyiapkan file Excel',
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => {
                    Swal.showLoading();
                    window.location.href = `/orders/printorder/${orderid}`;
                }
            });

            setTimeout(() => {
                Swal.close();
                btn.disabled = false;
            }, 4000);
        }

        // Smart Order
        let smartCurrentRowNumber = 0;

        function renderSmartStockHeaders(isWarehouse) {
            const headEl = document.getElementById('smartTableHead');
            if (!headEl) return;
            const tr = headEl.querySelector('tr');
            if (!tr) return;

            const existingStockCols = tr.querySelectorAll('th[data-smart-stock-col]');
            existingStockCols.forEach(el => el.remove());

            const thList = tr.querySelectorAll('th');
            const minStockTh = Array.from(thList).find(th => th.textContent.trim() === 'Min. Stok');
            const nonCustomThCount = thList.length;
            if (!minStockTh && nonCustomThCount < 4) return;

            // Remove initial Blade stock th before injecting synced headers
            Array.from(thList).forEach(th => {
                const label = th.textContent.trim();
                if (['Sisa Stok', 'Stok Gudang', 'Stok Pelayanan'].includes(label)) {
                    th.remove();
                }
            });

            if (isWarehouse) {
                const thGudang = document.createElement('th');
                thGudang.setAttribute('scope', 'col');
                thGudang.setAttribute('data-smart-stock-col', '1');
                thGudang.className = 'px-3 py-3 text-center bg-amber-100/70 text-amber-900 font-bold border-x border-amber-200 whitespace-nowrap';
                thGudang.textContent = 'Stok Gudang';

                const thPelayanan = document.createElement('th');
                thPelayanan.setAttribute('scope', 'col');
                thPelayanan.setAttribute('data-smart-stock-col', '1');
                thPelayanan.className = 'px-3 py-3 text-center bg-sky-100/70 text-sky-900 font-bold border-r border-sky-200 whitespace-nowrap';
                thPelayanan.textContent = 'Stok Pelayanan';

                tr.insertBefore(thGudang, minStockTh);
                tr.insertBefore(thPelayanan, minStockTh);
            } else {
                const thSisa = document.createElement('th');
                thSisa.setAttribute('scope', 'col');
                thSisa.setAttribute('data-smart-stock-col', '1');
                thSisa.className = 'px-3 py-3 text-center bg-slate-200/60 text-slate-800 font-bold border-x border-slate-200 whitespace-nowrap';
                thSisa.textContent = 'Sisa Stok';
                tr.insertBefore(thSisa, minStockTh);
            }
        }

        function openSmartOrder() {
            smartSelected = {};
            smartPage = 1;
            smartHasMore = true;
            smartCurrentRowNumber = 0;
            const tbody = document.getElementById('smartTableBody');
            if (tbody) tbody.innerHTML = '';
            document.getElementById('smartSearch').value = '';
            const selectAll = document.getElementById('smartSelectAll');
            if (selectAll) selectAll.checked = false;
            updateSmartSelectedCount();

            if (!smartRange) {
                const yesterday = new Date();
                yesterday.setDate(yesterday.getDate() - 1);

                smartRange = flatpickr('#smartDateRange', {
                    mode: 'range',
                    dateFormat: 'Y-m-d',
                    defaultDate: yesterday,
                    onClose: () => fetchSmartMedicines(true)
                });
            }

            document.getElementById('smartOrderModal').classList.remove('hidden');
            fetchSmartMedicines(true);
        }

        function closeSmartOrder() {
            document.getElementById('smartOrderModal').classList.add('hidden');
        }

        function exportSmartOrder() {
            const dates = smartRange ? smartRange.selectedDates : [];
            const sortFilter = document.getElementById('smartSortFilter')?.value || 'name_asc';
            const searchVal = document.getElementById('smartSearch')?.value || '';

            const params = new URLSearchParams({
                order_id: orderid,
                search: searchVal,
                sort: sortFilter,
                date_from: dates[0] ? flatpickr.formatDate(dates[0], 'Y-m-d') : '',
                date_to: dates[1] ? flatpickr.formatDate(dates[1], 'Y-m-d') : (dates[0] ? flatpickr.formatDate(dates[0], 'Y-m-d') : ''),
            });

            const btnExport1 = document.getElementById('smartBtnExport');
            const btnExport2 = document.getElementById('smartBtnExportFooter');
            const btns = [btnExport1, btnExport2].filter(Boolean);
            const origHtmls = btns.map(b => b.innerHTML);

            btns.forEach(b => {
                b.disabled = true;
                b.classList.add('opacity-75');
                b.innerHTML = `
                    <svg class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>Mengunduh...</span>
                `;
            });

            const downloadUrl = `{{ route('orders.smartMedicines.export') }}?${params.toString()}`;
            window.location.href = downloadUrl;

            setTimeout(() => {
                btns.forEach((b, idx) => {
                    b.disabled = false;
                    b.classList.remove('opacity-75');
                    b.innerHTML = origHtmls[idx];
                });
            }, 2500);
        }

        function exportSmartOrderRecap() {
            const dates = smartRange ? smartRange.selectedDates : [];
            const searchVal = document.getElementById('smartSearch')?.value || '';

            const params = new URLSearchParams({
                order_id: orderid,
                search: searchVal,
                date_from: dates[0] ? flatpickr.formatDate(dates[0], 'Y-m-d') : '',
                date_to: dates[1] ? flatpickr.formatDate(dates[1], 'Y-m-d') : (dates[0] ? flatpickr.formatDate(dates[0], 'Y-m-d') : ''),
            });

            const btnExport1 = document.getElementById('smartBtnExportRecap');
            const btnExport2 = document.getElementById('smartBtnExportRecapFooter');
            const btns = [btnExport1, btnExport2].filter(Boolean);
            const origHtmls = btns.map(b => b.innerHTML);

            btns.forEach(b => {
                b.disabled = true;
                b.classList.add('opacity-75');
                b.innerHTML = `
                    <svg class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>Mengunduh...</span>
                `;
            });

            const downloadUrl = `{{ route('orders.smartMedicines.exportRecap') }}?${params.toString()}`;
            window.location.href = downloadUrl;

            setTimeout(() => {
                btns.forEach((b, idx) => {
                    b.disabled = false;
                    b.classList.remove('opacity-75');
                    b.innerHTML = origHtmls[idx];
                });
            }, 2500);
        }

        document.getElementById('smartSearch').addEventListener('input', debounce(() => {
            fetchSmartMedicines(true);
        }, 300));

        document.getElementById('smartSortFilter').addEventListener('change', () => {
            fetchSmartMedicines(true);
        });

        document.getElementById('smartList').addEventListener('scroll', function() {
            if (this.scrollTop + this.clientHeight >= this.scrollHeight - 60) {
                fetchSmartMedicines(false);
            }
        });

        // Select All Handler
        const smartSelectAllEl = document.getElementById('smartSelectAll');
        if (smartSelectAllEl) {
            smartSelectAllEl.addEventListener('change', function() {
                const isChecked = this.checked;
                const rows = document.querySelectorAll('#smartTableBody tr[data-med-id]');
                rows.forEach(tr => {
                    const medId = tr.getAttribute('data-med-id');
                    const checkbox = tr.querySelector('.smart-checkbox');
                    const qtyInput = tr.querySelector('.smart-qty');
                    const packInput = tr.querySelector('.smart-pack');
                    const medData = tr._medData;

                    if (checkbox && qtyInput && packInput && medData) {
                        checkbox.checked = isChecked;
                        if (isChecked) {
                            qtyInput.classList.remove('opacity-40', 'bg-gray-100');
                            qtyInput.classList.add('bg-white', 'border-purple-300', 'ring-2', 'ring-purple-200');
                            qtyInput.removeAttribute('disabled');
                            packInput.disabled = false;
                            smartSelected[medId] = {
                                medicine: medData,
                                quantity: parseInt(qtyInput.value) || 1,
                                pack: packInput.checked
                            };
                            tr.classList.add('bg-purple-50/40');
                        } else {
                            qtyInput.classList.add('opacity-40', 'bg-gray-100');
                            qtyInput.classList.remove('bg-white', 'border-purple-300', 'ring-2', 'ring-purple-200');
                            qtyInput.setAttribute('disabled', 'disabled');
                            packInput.disabled = true;
                            delete smartSelected[medId];
                            tr.classList.remove('bg-purple-50/40');
                        }
                    }
                });
                updateSmartSelectedCount();
            });
        }

        function debounce(fn, delay) {
            let t;
            return (...args) => {
                clearTimeout(t);
                t = setTimeout(() => fn(...args), delay);
            };
        }

        function fetchSmartMedicines(reset) {
            if (smartLoading || (!reset && !smartHasMore)) return;
            smartLoading = true;

            const spinner = document.getElementById('smartLoadingSpinner');
            if (spinner) spinner.classList.remove('hidden');

            if (reset) {
                smartPage = 1;
                smartHasMore = true;
                smartCurrentRowNumber = 0;
                const tbody = document.getElementById('smartTableBody');
                if (tbody) tbody.innerHTML = '';
                const selectAll = document.getElementById('smartSelectAll');
                if (selectAll) selectAll.checked = false;
            }

            const dates = smartRange ? smartRange.selectedDates : [];
            const sortFilter = document.getElementById('smartSortFilter')?.value || 'name_asc';
            const params = new URLSearchParams({
                page: smartPage,
                order_id: orderid,
                search: document.getElementById('smartSearch').value,
                sort: sortFilter,
                date_from: dates[0] ? flatpickr.formatDate(dates[0], 'Y-m-d') : '',
                date_to: dates[1] ? flatpickr.formatDate(dates[1], 'Y-m-d') : (dates[0] ? flatpickr.formatDate(dates[0], 'Y-m-d') : ''),
            });

            axios.get(`{{ route('orders.smartMedicines') }}?${params}`)
                .then(res => {
                    const data = res.data;
                    const tbody = document.getElementById('smartTableBody');
                    if (typeof data.is_warehouse !== 'undefined') {
                        smartIsWarehouse = Boolean(data.is_warehouse);
                        renderSmartStockHeaders(smartIsWarehouse);
                    }
                    const colCount = smartIsWarehouse ? 10 : 9;

                    if (smartPage === 1 && (!data.data || data.data.length === 0)) {
                        tbody.innerHTML = `
                            <tr>
                                <td colspan="${colCount}" class="text-center py-12 text-gray-400">
                                    <div class="flex flex-col items-center justify-center gap-2">
                                        <svg class="w-8 h-8 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
                                        </svg>
                                        <span class="text-xs font-medium">Tidak ada data obat terjual pada rentang tanggal atau filter ini</span>
                                    </div>
                                </td>
                            </tr>
                        `;
                    }

                    if (data.data && data.data.length > 0) {
                        data.data.forEach(med => {
                            smartCurrentRowNumber++;
                            const isSelected = !!smartSelected[med.medicine_id];
                            const defaultQty = isSelected ? smartSelected[med.medicine_id].quantity : 1;
                            const isPackSelected = isSelected && !!smartSelected[med.medicine_id].pack;
                            const isWarehouseRow = typeof med.is_warehouse !== 'undefined' ? Boolean(med.is_warehouse) : smartIsWarehouse;
                            const storageStock = Number(med.storage_stock ?? 0) || 0;
                            const counterStock = Number(med.counter_stock ?? med.stocks ?? 0) || 0;
                            const effectiveTotalStock = isWarehouseRow ? (storageStock + counterStock) : counterStock;
                            const isLowStock = effectiveTotalStock <= (med.min_stock || 0);
                            const stockCellsHtml = isWarehouseRow
                                ? `
                                    <td class="px-3 py-3 text-center align-middle bg-amber-50/40 border-x border-amber-100">
                                        <span class="inline-flex items-center gap-1 font-bold px-2 py-1 rounded-md text-xs ${storageStock <= 0 ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-amber-100 text-amber-900 border border-amber-200'}">
                                            ${storageStock}
                                        </span>
                                    </td>
                                    <td class="px-3 py-3 text-center align-middle bg-sky-50/40 border-r border-sky-100">
                                        <span class="inline-flex items-center gap-1 font-bold px-2 py-1 rounded-md text-xs ${isLowStock ? 'bg-rose-50 text-rose-700 border border-rose-200 shadow-sm' : 'bg-sky-100 text-sky-900 border border-sky-200'}">
                                            ${counterStock}
                                            ${isLowStock ? '<span class="text-[10px] text-rose-500">⚠️</span>' : ''}
                                        </span>
                                    </td>
                                `
                                : `
                                    <td class="px-3 py-3 text-center align-middle bg-slate-50/70 border-x border-slate-100">
                                        <span class="inline-flex items-center gap-1 font-bold px-2 py-1 rounded-md text-xs ${isLowStock ? 'bg-rose-50 text-rose-700 border border-rose-200 shadow-sm' : 'bg-slate-100 text-gray-800'}">
                                            ${counterStock}
                                            ${isLowStock ? '<span class="text-[10px] text-rose-500">⚠️</span>' : ''}
                                        </span>
                                    </td>
                                `;

                            const tr = document.createElement('tr');
                            tr.setAttribute('data-med-id', med.medicine_id);
                            tr._medData = med;
                            tr.className = `border-b border-gray-100 hover:bg-purple-50/30 transition-colors ${isSelected ? 'bg-purple-50/40' : ''}`;

                            tr.innerHTML = `
                                <td class="px-4 py-3 text-center align-middle">
                                     <input type="checkbox" data-id="${med.medicine_id}" ${isSelected ? 'checked' : ''}
                                         class="smart-checkbox h-4 w-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500 cursor-pointer">
                                </td>
                                <td class="px-2 py-3 text-center font-mono text-gray-400 text-[11px] align-middle">
                                     ${smartCurrentRowNumber}
                                </td>
                                <td class="px-4 py-3 align-middle">
                                     <div class="font-bold text-gray-900 leading-snug">${med.name}</div>
                                     <div class="flex items-center gap-2 mt-0.5 text-[11px] text-gray-500 font-mono">
                                         <span class="bg-gray-100 px-1.5 py-0.5 rounded text-gray-600">${med.code || '-'}</span>
                                         <span>Kemasan: <strong class="text-gray-700 font-sans">${med.packaging ?? '-'}</strong></span>
                                     </div>
                                </td>
                                ${stockCellsHtml}
                                <td class="px-3 py-3 text-center align-middle font-medium text-gray-500">
                                     ${med.min_stock ?? 0}
                                </td>
                                <td class="px-3 py-3 text-center align-middle bg-purple-50/40 border-x border-purple-100/70">
                                     <span class="font-bold text-purple-700 text-xs">
                                         ${med.total_sold}
                                     </span>
                                </td>
                                <td class="px-3 py-3 text-center align-middle bg-amber-50/40">
                                     <span class="font-bold text-amber-800 text-xs">
                                         ${med.sold_1_month ?? 0}
                                     </span>
                                </td>
                                <td class="px-3 py-3 text-center align-middle bg-emerald-50/40 border-r border-emerald-100/70">
                                     <span class="font-bold text-emerald-800 text-xs">
                                         ${med.sold_3_months ?? 0}
                                     </span>
                                </td>
                                <td class="px-4 py-3 text-center align-middle">
                                     <input type="number" min="1" value="${defaultQty}" data-id="${med.medicine_id}"
                                         ${!isSelected ? 'disabled' : ''}
                                         class="smart-qty w-16 rounded-lg border text-center font-bold text-xs py-1.5 transition-all ${isSelected ? 'bg-white border-purple-300 ring-2 ring-purple-200 text-purple-900' : 'opacity-40 bg-gray-100 border-gray-200 text-gray-400'}">
                                     <label class="mt-1 flex items-center justify-center gap-1 text-[10px] font-semibold text-gray-600" title="${med.content > 1 ? `Harga utuh = harga satuan × ${med.content}` : 'Kemasan utuh'}">
                                         <input type="checkbox" data-id="${med.medicine_id}" ${isPackSelected ? 'checked' : ''} ${!isSelected ? 'disabled' : ''} class="smart-pack h-3.5 w-3.5 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                                         Utuh${med.content > 1 ? ` · 1 ${med.packaging || 'kemasan'} = ${med.content} ${med.unit || 'unit'}` : ''}
                                     </label>
                                </td>
                            `;

                            const checkbox = tr.querySelector('.smart-checkbox');
                            const qtyInput = tr.querySelector('.smart-qty');
                            const packInput = tr.querySelector('.smart-pack');

                            checkbox.addEventListener('change', function() {
                                if (this.checked) {
                                    qtyInput.classList.remove('opacity-40', 'bg-gray-100');
                                    qtyInput.classList.add('bg-white', 'border-purple-300', 'ring-2', 'ring-purple-200', 'text-purple-900');
                                    qtyInput.removeAttribute('disabled');
                                    packInput.disabled = false;
                                    smartSelected[med.medicine_id] = {
                                        medicine: med,
                                        quantity: parseInt(qtyInput.value) || 1,
                                        pack: packInput.checked
                                    };
                                    tr.classList.add('bg-purple-50/40');
                                } else {
                                    qtyInput.classList.add('opacity-40', 'bg-gray-100');
                                    qtyInput.classList.remove('bg-white', 'border-purple-300', 'ring-2', 'ring-purple-200', 'text-purple-900');
                                    qtyInput.setAttribute('disabled', 'disabled');
                                    packInput.disabled = true;
                                    delete smartSelected[med.medicine_id];
                                    tr.classList.remove('bg-purple-50/40');
                                }
                                updateSmartSelectedCount();
                            });

                            packInput.addEventListener('change', function() {
                                if (smartSelected[med.medicine_id]) {
                                    smartSelected[med.medicine_id].pack = this.checked;
                                }
                            });

                            qtyInput.addEventListener('input', function() {
                                if (smartSelected[med.medicine_id]) {
                                    smartSelected[med.medicine_id].quantity = Math.max(1, parseInt(this.value) || 1);
                                }
                            });

                            tbody.appendChild(tr);
                        });
                    }

                    smartHasMore = data.current_page < data.last_page;
                    smartPage++;
                })
                .catch(err => {
                    console.error(err);
                })
                .finally(() => {
                    smartLoading = false;
                    if (spinner) spinner.classList.add('hidden');
                });
        }

        function updateSmartSelectedCount() {
            const count = Object.keys(smartSelected).length;
            document.getElementById('smartSelectedCount').textContent = `${count} obat dipilih`;
            const submitBtn = document.getElementById('smartBtnSubmit');
            if (submitBtn) {
                submitBtn.disabled = (count === 0);
                if (count === 0) {
                    submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
                } else {
                    submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                }
            }
        }

        function confirmSmartOrder() {
            const rawItems = Object.values(smartSelected || {});
            const items = [];
            for (const s of rawItems) {
                if (!s || !s.medicine) continue;
                const medId = s.medicine.medicine_id || s.medicine.id;
                const qty = Math.max(1, parseInt(s.quantity) || 1);
                if (medId) {
                    items.push({
                        medicine_id: medId,
                        quantity: qty,
                        pack: !!s.pack
                    });
                }
            }

            if (!items.length) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Perhatian',
                        text: 'Silakan pilih minimal 1 obat untuk ditambahkan ke pesanan.',
                        timer: 2000,
                        showConfirmButton: false
                    });
                } else {
                    alert('Silakan pilih minimal 1 obat untuk ditambahkan ke pesanan.');
                }
                return;
            }

            const submitBtn = document.getElementById('smartBtnSubmit');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = `
                    <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    Menambahkan...
                `;
            }

            axios.post("{{ route('orders.addItemsBulk') }}", {
                order_id: orderid,
                items: items
            }, {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            }).then(res => {
                if (res.data && res.data.success) {
                    if (typeof orderItemsTable !== 'undefined' && orderItemsTable) {
                        orderItemsTable.ajax.reload(null, false);
                    }
                    if (res.data.summary) {
                        const item = res.data.summary;
                        d_price = item.price_item;
                        d_ppn = item.price_ppn;
                        d_total = item.price_total;
                        $('#d_price').val(formatRupiah(d_price));
                        $('#d_ppn').val(formatRupiah(d_ppn));
                        $('#d_total').val(formatRupiah(d_total));
                    }

                    if (typeof iziToast !== 'undefined') {
                        iziToast.success({
                            title: 'Berhasil',
                            message: `${items.length} obat berhasil ditambahkan ke daftar pesanan`,
                            position: 'topRight'
                        });
                    } else if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: `${items.length} obat berhasil ditambahkan ke daftar pesanan`,
                            timer: 2000,
                            showConfirmButton: false
                        });
                    } else {
                        alert(`${items.length} obat berhasil ditambahkan ke daftar pesanan`);
                    }

                    closeSmartOrder();
                } else {
                    const msg = (res.data && res.data.message) ? res.data.message : 'Gagal menambahkan item!';
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'error', title: 'Gagal Menambahkan Item', text: msg });
                    } else {
                        alert(msg);
                    }
                }
            }).catch(err => {
                console.error('Smart order bulk add error:', err);
                let msg = 'Gagal menambahkan item!';
                if (err.response && err.response.status === 419) {
                    msg = 'Sesi Anda telah berakhir (Page Expired). Silakan refresh halaman dan coba kembali.';
                } else if (err.response && err.response.data) {
                    if (err.response.data.message) {
                        msg = err.response.data.message;
                    }
                    if (err.response.data.errors) {
                        const errorDetails = Object.values(err.response.data.errors).flat().join('\n');
                        if (errorDetails) {
                            msg += '\n' + errorDetails;
                        }
                    }
                } else if (err.message) {
                    msg = err.message;
                }

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Menambahkan Item',
                        text: msg
                    });
                } else {
                    alert(msg);
                }
            }).finally(() => {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = `
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        Tambahkan ke Pesanan
                    `;
                }
            });
        }

        // =================== LIVE SYNC & HO REAL-TIME DETECTOR ===================
        let currentOrderHash = null;
        let isPollingSync = false;
        let knownHoItemsMap = {}; // item_id -> { creditor_name, updated_at }

        function pollOrderChanges() {
            if (isPollingSync || (typeof isSubmitting !== 'undefined' && isSubmitting)) return;

            // Do not reload table if edit modal or smart order modal is open to avoid interrupting active user edits
            const editModal = document.getElementById('editModal');
            if (editModal && !editModal.classList.contains('hidden')) return;

            const smartModal = document.getElementById('smartOrderModal');
            if (smartModal && !smartModal.classList.contains('hidden')) return;

            isPollingSync = true;

            axios.get("{{ route('orders.checkUpdates') }}", {
                    params: {
                        order_id: orderid,
                        last_hash: currentOrderHash
                    }
                })
                .then(res => {
                    if (res.data && res.data.success) {
                        const newHash = res.data.hash;
                        const hoItems = res.data.ho_items || [];

                        if (currentOrderHash !== null && res.data.changed) {
                            // Detect specific new changes made by HO
                            const newlyChangedHoMedicines = [];
                            hoItems.forEach(item => {
                                const prev = knownHoItemsMap[item.id];
                                if (!prev || prev.creditor_name !== item.creditor_name || prev.updated_at !==
                                    item.updated_at) {
                                    newlyChangedHoMedicines.push(
                                        `<b>${item.medicine_name}</b> &rarr; <span style="color:#4f46e5;font-weight:700;">${item.creditor_name}</span>`
                                    );
                                }
                            });

                            // Show toast notification if HO made changes
                            if (newlyChangedHoMedicines.length > 0) {
                                if (typeof iziToast !== 'undefined') {
                                    iziToast.info({
                                        title: '🔔 PBF Diperbarui oleh HO',
                                        message: newlyChangedHoMedicines.slice(0, 4).join('<br>') + (
                                            newlyChangedHoMedicines.length > 4 ?
                                            `<br><i>+${newlyChangedHoMedicines.length - 4} obat lainnya</i>` :
                                            ''),
                                        position: 'topRight',
                                        timeout: 8000,
                                        transitionIn: 'fadeInDown',
                                        transitionOut: 'fadeOutUp',
                                    });
                                }
                            }

                            // Reload table without resetting user scroll/page
                            if (typeof orderItemsTable !== 'undefined' && orderItemsTable) {
                                orderItemsTable.ajax.reload(null, false);
                            }

                            // Update summary values smoothly
                            if (res.data.summary) {
                                $('#d_price').val(formatRupiah(res.data.summary.price_item));
                                $('#d_ppn').val(formatRupiah(res.data.summary.price_ppn));
                                $('#d_total').val(formatRupiah(res.data.summary.price_total));
                            }
                        }

                        // Update known map and hash
                        currentOrderHash = newHash;
                        knownHoItemsMap = {};
                        hoItems.forEach(item => {
                            knownHoItemsMap[item.id] = {
                                creditor_name: item.creditor_name,
                                updated_at: item.updated_at
                            };
                        });
                    }
                })
                .catch(err => {
                    // Silently ignore background polling network errors
                    console.warn('Order sync polling:', err);
                })
                .finally(() => {
                    isPollingSync = false;
                });
        }

        function manualRefreshOrderItems() {
            if (typeof orderItemsTable !== 'undefined' && orderItemsTable) {
                orderItemsTable.ajax.reload(null, false);
            }
            pollOrderChanges();
            if (typeof iziToast !== 'undefined') {
                iziToast.success({
                    title: 'Disinkronkan',
                    message: 'Data order telah disinkronkan dengan server.',
                    position: 'topRight',
                    timeout: 2500
                });
            }
        }

        // Start live polling every 5 seconds
        setInterval(pollOrderChanges, 5000);
        setTimeout(pollOrderChanges, 1200);
    </script>


@endsection

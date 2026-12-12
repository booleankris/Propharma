@extends('layouts.app')

@section('title', 'Sales Data')

@section('style')
    <!-- CSS Libraries -->
    <link rel="stylesheet" href="{{ asset('templates/library/izitoast/dist/css/iziToast.min.css') }}">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

    <style>
        .select2-container .select2-selection--single {
            height: 46px !important;
            /* match your Tailwind input height */
            padding: 7px 10px !important;
            display: flex !important;
            align-items: center !important;
        }

        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 42px !important;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 42px !important;
        }

        .select2-selection__choice {
            background: #e5e7eb !important;
            border-radius: 6px !important;
            padding: 4px 8px !important;
            font-size: 13px;
        }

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
    <section class="section py-4 px-[18px] bg-gray-50 min-h-screen pb-28">
        <div class="mx-auto space-y-6">

            <!-- HEADER HALAMAN -->
            <div class="flex items-center justify-between bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                <div>
                    <h1 class="text-2xl font-bold uppercase font-poppins text-gray-800">Penerimaan Barang</h1>
                    @php
                        $currentOrderModel = isset($order_id) ? \App\Models\Order::with('order_items.incomingMovement.sourceItem.orders')->find($order_id) : null;
                        $hasMergedItems = $currentOrderModel && $currentOrderModel->order_items->contains(fn($item) => $item->incomingMovement !== null);
                    @endphp
                    @if(isset($order_id) && ($currentOrderModel?->is_consolidation || $hasMergedItems))
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 p-3 bg-amber-50 border border-amber-200 rounded-xl">
                            <div class="text-xs text-amber-800">
                                @if($currentOrderModel?->is_consolidation)
                                    <strong>BPBA Konsolidasi:</strong> Khusus penerimaan faktur fisik gabungan — bukan pesanan ulang ke PBF. Sisa pesanan tercatat di BPBA asal.
                                @else
                                    <strong>Faktur Gabungan:</strong> BPBA ini memuat item pesanan yang digabungkan dari BPBA lain untuk penerimaan satu faktur fisik.
                                @endif
                            </div>
                            @if (hasFeatureAccess('receiving.cancel_consolidation', 'HO|administrator|General Manager|manager|Manager|Koordinator|koordinator|operator|Operator|Gudang PMI'))
                                <button type="button" onclick="cancelConsolidation({{ $order_id }})" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-all">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                    Batalkan Pemindahan Item
                                </button>
                            @endif
                        </div>
                    @endif
                </div>
                <span
                    class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-blue-50 text-blue-700 border border-blue-100">
                    Penerimaan Baru
                </span>
            </div>

            <!-- BLOK 1: INFORMASI FAKTUR & SUPPLIER -->
            <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 space-y-4">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h2 class="text-base font-semibold text-gray-800 flex items-center gap-2">
                        <span
                            class="flex items-center justify-center w-6 h-6 rounded-full bg-blue-100 text-blue-600 text-xs font-bold">1</span>
                        Informasi Faktur & Supplier
                    </h2>
                    <span class="text-xs text-gray-400">* Wajib diisi sebelum konfirmasi item</span>
                </div>

                <!-- Grid Form Informasi Utama -->
                <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-5 gap-4">

                    <!-- Cari Kreditur -->
                    <div class="lg:col-span-2">
                        <label for="creditor" class="block text-xs font-semibold text-gray-700 mb-1">
                            Cari Kreditur <span class="text-red-500">*</span>
                        </label>
                        <select autofocus id="creditor" name="creditor_id"
                            class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all">
                            <option value="" required>---- Pilih Kreditur ----</option>
                            @foreach ($creditorOption as $creditor)
                                <option value="{{ $creditor->code }}" required>{{ $creditor->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Tanggal Terima (Readonly) -->
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 mb-1">Tanggal Terima</label>
                        <input type="text" id="returdate" readonly value="{{ $now }}" onkeyup="SearchBPBA(this.value)"
                            autocomplete="off"
                            class="w-full rounded-xl border border-gray-200 bg-gray-100 px-3.5 py-2.5 text-xs text-gray-500 cursor-not-allowed">
                    </div>

                    <!-- Nomor Terima (Readonly) -->
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 mb-1">Nomor Terima</label>
                        <input type="text" id="returnumber" name="receiving_number" readonly
                            value="(Otomatis saat simpan faktur)" autocomplete="off"
                            class="w-full rounded-xl border border-gray-200 bg-gray-100 px-3.5 py-2.5 text-xs text-gray-500 cursor-not-allowed font-mono italic">
                    </div>

                    <!-- Nomor BPBA -->
                    <div class="relative">
                        <label for="searchInput" class="block text-xs font-semibold text-gray-700 mb-1">Cari Nomor
                            BPBA</label>
                        <input type="text" id="searchInput" autofocus readonly placeholder="Cari Nomor BPBA..."
                            oninput="SearchBPBA(this.value)" autocomplete="off"
                            class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">

                        <!-- Search Dropdown Table -->
                        <div id="searchDropdown"
                            class="dropdown-table absolute left-0 top-full mt-1 w-full z-50 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden"
                            style="display:none;">
                            <table class="table table-sm table-bordered mb-0 w-full text-xs">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="p-2 border-b text-left">#</th>
                                        <th class="p-2 border-b text-left">Code</th>
                                    </tr>
                                </thead>
                            </table>
                            <div id="tableScroll" style="max-height: 200px; overflow-y: auto;" onscroll="handleScroll()">
                                <table class="table table-sm table-bordered mb-0 w-full text-xs">
                                    <tbody id="searchResults"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Nomor Faktur -->
                    <div>
                        <label for="invoice_number" class="block text-xs font-semibold text-gray-700 mb-1">Nomor Faktur
                            <span class="text-red-500">*</span></label>
                        <input id="invoice_number" name="invoice_number" type="text" value="" required
                            autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false"
                            placeholder="Nomor Faktur"
                            class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Tanggal Faktur -->
                    <div>
                        <label for="invoice_date" class="block text-xs font-semibold text-gray-700 mb-1">Tanggal
                            Faktur</label>
                        <input id="invoice_date" type="date" name="invoice_date"
                            value="{{ $transaction->invoice_date ? \Carbon\Carbon::createFromFormat('d/m/Y', $transaction->invoice_date)->format('Y-m-d') : \Carbon\Carbon::now()->format('Y-m-d') }}"
                            class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Jenis Bayar -->
                    <div>
                        <label for="invoice_payment" class="block text-xs font-semibold text-gray-700 mb-1">Jenis
                            Bayar</label>
                        <select id="invoice_payment" name="invoice_payment"
                            class="select2 w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="">-- Pilih --</option>
                            <option value="KREDIT">Kredit</option>
                            <option value="TUNAI">Tunai</option>
                            <option value="KONSINYASI">Konsinyasi</option>
                        </select>
                    </div>

                    <!-- Waktu Kredit (Hari) -->
                    <div>
                        <label for="invoice_times" class="block text-xs font-semibold text-gray-700 mb-1">Tempo
                            (Hari)</label>
                        <input id="invoice_times" type="number" value="{{ $transaction->invoice_times }}"
                            oninput="count_due()" name="invoice_times" placeholder="0"
                            class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Jatuh Tempo (Readonly) -->
                    <div>
                        <label for="invoice_due" class="block text-xs font-semibold text-gray-500 mb-1">Tgl Jatuh
                            Tempo</label>
                        <input id="invoice_due" name="invoice_due" readonly value="{{ $transaction->invoice_due }}"
                            placeholder="dd/mm/yyyy"
                            class="w-full rounded-xl border border-gray-200 bg-gray-100 px-3.5 py-2.5 text-xs text-gray-500 cursor-not-allowed">
                    </div>

                    <!-- Jenis PPN -->
                    <div>
                        <label for="invoice_ppn" class="block text-xs font-semibold text-gray-700 mb-1">Jenis PPN</label>
                        <select id="invoice_ppn" name="invoice_ppn"
                            disabled
                            class="w-full rounded-xl border border-gray-300 bg-gray-100 px-3.5 py-2.5 text-xs text-gray-500 cursor-not-allowed">
                            <option value="INCLUDE">Include</option>
                            <option value="EXCLUDE">Exclude</option>
                            <option value="TANPA">Tanpa</option>
                        </select>
                    </div>

                    <!-- Pilih Faktur untuk dicetak Penerimaan -->
                    <div>
                        <label for="print_faktur" class="block text-xs font-semibold text-gray-700 mb-1">Pilih Faktur</label>
                        <select id="print_faktur" name="print_faktur"
                            class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all">
                            <option value="">-- Pilih Faktur --</option>
                            @if(isset($allFakturs) && $allFakturs->count() > 0)
                                @foreach($allFakturs as $detail)
                                    <option value="{{ $detail->id }}" 
                                        data-creditor="{{ $detail->creditor_code }}"
                                        data-code="{{ $detail->receiving_details_code }}"
                                        data-invoice="{{ $detail->invoice_number }}">
                                        Faktur: {{ $detail->invoice_number ?: $detail->receiving_details_code }}
                                        ({{ $detail->receiving_details_code ?: ($detail->sp_code ?? 'Belum Disimpan') }})
                                    </option>
                                @endforeach
                            @endif
                        </select>
                    </div>

                    <!-- Cetak Penerimaan Faktur Ini -->
                    <div class="flex items-end">
                        <button type="button" onclick="printReceivingSelectedFaktur()"
                            class="inline-flex items-center gap-1.5 px-4 py-2.5 text-[12px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm transition-all duration-150">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            Cetak Penerimaan Faktur Ini
                        </button>
                    </div>

                </div>
            </div>

            <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 space-y-4">

                <!-- Baris Tombol Aksi & Pencarian Obat -->
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-4">
                    <h2 class="text-base font-semibold text-gray-800 flex items-center gap-2">
                        Pilih Item Yang Diterima
                    </h2>

                    <!-- Input Pencarian Nama / Kode Obat -->
                    <div class="relative w-full sm:w-72">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                        <input type="text" id="searchMedicineTableInput"
                            placeholder="Cari nama atau kode obat..."
                            oninput="filterOrderItemsTable(this.value)"
                            autocomplete="off"
                            class="w-full pl-9 pr-3.5 py-2 text-xs rounded-xl border border-gray-300 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all placeholder:text-gray-400">
                    </div>
                </div>

                <!-- Tabel Produk Responsive -->
                <div class="overflow-x-auto rounded-xl border border-gray-200">
                    <table id="orderItemsTable" class="w-full text-left text-xs text-gray-700">
                        <thead
                            class="bg-gray-50 text-[11px] uppercase font-semibold text-gray-600 border-b border-gray-200">
                            <tr>
                                <th class="px-4 py-3">Nama Obat</th>
                                <th class="px-3 py-3 text-center">QTY Beli</th>
                                <th class="px-3 py-3 text-center">QTY Diterima</th>
                                <th class="px-4 py-3 text-right">HNA</th>
                                <th class="px-4 py-3 text-right">Harga PPN</th>
                                <th class="px-3 py-3 text-center">Diskon</th>
                                <th class="px-3 py-3 text-center">Extra Diskon</th>
                                <th class="px-3 py-3 text-center">Diskon PBF</th>
                                <th class="px-4 py-3 text-right">Total</th>
                                <th class="px-3 py-3 text-center">Status</th>
                                <th class="px-3 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white text-[12px]">
                            <!-- Content via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- BLOK 2: INPUT ITEM OBAT (ZONA INPUT AKTIF) -->
            <div class="bg-blue-50/40 p-6 rounded-2xl shadow-sm border border-blue-200 space-y-4">
                <div class="flex items-center justify-between border-b border-blue-100 pb-3">
                    <h2 class="text-base font-semibold text-blue-900 flex items-center gap-2">
                        <span
                            class="flex items-center justify-center w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold">2</span>
                        Input Detail Item Obat
                    </h2>
                    <span class="text-xs bg-blue-100 text-blue-800 font-medium px-2.5 py-1 rounded-md">Isi parameter item
                        lalu klik Konfirmasi</span>
                </div>

                <form method="post" id="checkout_detail" action="{{ route('orders.addItemOrder') }}" class="space-y-4">
                    @csrf
                    <div class="hidden">
                        <input type="text" id="receiving_items_id">
                        <input type="text" id="receiving_details_id">
                    </div>

                    <!-- Sub-bagian A: Informasi Referensi Obat (Auto-filled / Readonly) -->
                    <div class="bg-white p-4 rounded-xl border border-blue-100 space-y-2">
                        <span class="text-[11px] font-bold tracking-wider uppercase text-gray-400">Data Referensi Obat
                            (Otomatis)</span>
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-7 gap-3">
                            <div class="col-span-1">
                                <label class="block text-[11px] text-gray-500 mb-1">Kode Obat</label>
                                <input id="medicine_code" type="text" readonly placeholder="-"
                                    class="w-full rounded-lg bg-gray-100 border border-gray-200 px-3 py-2 text-xs text-gray-600 font-mono">
                            </div>
                            <div class="col-span-2 sm:col-span-2 lg:col-span-2">
                                <label class="block text-[11px] text-gray-500 mb-1">Nama Obat</label>
                                <input id="medicine_name" type="text" readonly placeholder="Pilih obat dari daftar..."
                                    class="w-full rounded-lg bg-gray-100 border border-gray-200 px-3 py-2 text-xs text-gray-700 font-medium">
                            </div>
                            <div class="col-span-1">
                                <label class="block text-[11px] text-gray-500 mb-1">Satuan Diterima</label>
                                <input id="unit" type="text" readonly placeholder="-"
                                    class="w-full rounded-lg bg-gray-100 border border-gray-200 px-3 py-2 text-xs font-semibold text-blue-800">
                            </div>
                            <div class="col-span-1">
                                <label class="block text-[11px] text-gray-500 mb-1">Isi Obat</label>
                                <input id="content" type="text" readonly placeholder="-"
                                    class="w-full rounded-lg bg-gray-100 border border-gray-200 px-3 py-2 text-xs text-gray-600">
                            </div>
                            <div class="col-span-1">
                                <label class="block text-[11px] text-gray-500 mb-1">QTY Beli</label>
                                <input id="qty" type="number" readonly name="qty" placeholder="0" oninput="counttotal()"
                                    class="w-full rounded-lg bg-gray-100 border border-gray-200 px-3 py-2 text-xs text-gray-700 font-bold">
                            </div>
                            <div class="col-span-1">
                                <label class="block text-[11px] text-gray-500 mb-1">HET (Harga Tertinggi)</label>
                                <input id="medicine_het" type="text" readonly placeholder="Rp 0"
                                    class="w-full rounded-lg bg-gray-100 border border-gray-200 px-3 py-2 text-xs font-semibold text-emerald-700 cursor-not-allowed">
                            </div>
                        </div>
                    </div>

                    <!-- PENGINGAT SOP PERUBAHAN HARGA -->
                    <div class="bg-gradient-to-r from-amber-500/10 via-orange-500/10 to-amber-500/10 border-2 border-amber-400 p-3.5 rounded-xl shadow-xs">
                        <div class="flex items-start gap-3">
                            <div class="shrink-0 w-8 h-8 rounded-lg bg-amber-500 text-white flex items-center justify-center shadow-xs">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" />
                                </svg>
                            </div>
                            <div class="flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-xs font-extrabold text-amber-950 uppercase tracking-wide flex items-center gap-1.5">
                                        <span>Pengingat SOP: Wajib Lapor Jika Ada Perubahan Harga (HNA / Diskon / PPN)</span>
                                    </h3>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-black bg-red-600 text-white uppercase tracking-wider animate-pulse">
                                        Wajib Lapor
                                    </span>
                                </div>
                                <p class="mt-0.5 text-[11px] text-amber-900 leading-relaxed font-medium">
                                    Jika terdapat <strong class="text-red-700 font-bold">perubahan atau selisih harga</strong> pada faktur fisik yang Anda terima dibandingkan dengan harga di SP/Master Obat, petugas penerima <span class="bg-amber-200/90 px-1 py-0.5 rounded font-bold text-red-900 underline decoration-red-500">WAJIB SEGERA MELAPORKAN</span> ke Apoteker / Tim Pembelian agar penyesuaian harga jual & master data dapat langsung diperbarui!
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Sub-bagian B: Input Penerimaan Real (Active Fields) -->
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">

                        <!-- Kemasan -->
                        <div class="flex flex-col justify-end">
                            <label class="block text-xs font-semibold text-gray-700 mb-2">Kemasan Diterima</label>
                            <label
                                class="flex items-center gap-2 bg-white px-3 py-2 rounded-xl border border-gray-300 cursor-pointer hover:bg-gray-50 transition-colors">
                                <input type="checkbox" id="pack" name="is_active"
                                    class="h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer">
                                <span id="pack_label" class="text-xs font-medium text-gray-700 select-none">Utuh</span>
                            </label>
                        </div>

                        <!-- QTY Diterima -->
                        <div>
                            <label for="qty_received" id="qty_received_label" class="block text-xs font-semibold text-blue-900 mb-1">QTY Diterima
                                <span class="text-red-500">*</span></label>
                            <input id="qty_received" type="number" name="qty_received" placeholder="0"
                                oninput="counttotalreceived()"
                                class="w-full rounded-xl border border-blue-400 bg-white px-3.5 py-2.5 text-xs text-gray-900 font-bold focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>

                        <!-- Hrg HNA -->
                        <div>
                            <label for="item_price" class="block text-xs font-semibold text-blue-900 mb-1 flex items-center justify-between">
                                <span>Harga HNA <span id="box_price_info" class="text-[10px] text-blue-600 font-normal"></span> <span class="text-red-500">*</span></span>
                                <span id="het_price_badge" class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200 hidden"></span>
                            </label>
                            <input id="item_price" type="text" placeholder="Rp 0"
                                class="w-full rounded-xl border border-blue-400 bg-white px-3.5 py-2.5 text-xs text-gray-900 font-bold focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            
                            <!-- Dynamic Price Change Alert Badge -->
                            <div id="price_change_badge" class="hidden mt-1.5 p-2 rounded-xl bg-amber-50 border border-amber-300 shadow-xs">
                                <div class="flex items-center gap-1 font-bold text-amber-900 text-[10px]">
                                    <svg class="w-3.5 h-3.5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                    <span id="price_change_status">Harga Update!</span>
                                    <span id="price_diff_badge" class="ml-auto text-[9px] font-black px-1.5 py-0.5 rounded bg-amber-200 text-amber-900 border border-amber-300"></span>
                                </div>
                                <div class="mt-0.5 text-[9px] text-gray-600 leading-tight">
                                    Master: <span id="price_orig_val" class="font-semibold text-gray-800"></span> ➔ Input: <span id="price_curr_val" class="font-bold text-amber-900"></span>
                                </div>
                                <div class="mt-1 text-[9px] font-bold text-red-700 bg-red-100/70 p-1 rounded border border-red-200 leading-tight">
                                    ⚠️ WAJIB lapor ke Apoteker / Pengadaan!
                                </div>
                            </div>
                        </div>

                        <!-- Batch -->
                        <div>
                            <label for="batch" class="block text-xs font-semibold text-gray-700 mb-1">No. Batch <span
                                    class="text-red-500">*</span></label>
                            <input id="batch" name="batch" type="text" placeholder="Masukkan Batch"
                                class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>


                        <!-- Diskon -->
                        <div>
                            <label for="discount" class="block text-xs font-semibold text-gray-700 mb-1">Diskon
                                (%) <span id="discount_info" class="text-[10px] text-gray-500 font-normal"></span></label>
                            <input id="discount" value="0" type="number" placeholder="0"
                                class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>

                        <!-- Ekstra Diskon -->
                        <div>
                            <label for="extra_discount" class="block text-xs font-semibold text-gray-700 mb-1">Ex. Diskon
                                (%) <span id="extra_discount_info" class="text-[10px] text-gray-500 font-normal"></span></label>
                            <input id="extra_discount" value="0" type="number" required
                                class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>

                        <!-- Exp Date -->
                        <div>
                            <label for="expired_date" class="block text-xs font-semibold text-gray-700 mb-1">Exp Date
                                <span class="text-red-500">*</span></label>
                            <input id="expired_date" type="date" name="expired_date"
                                class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>

                        <!-- Status Barang -->
                        <div>
                            <label for="status" class="block text-xs font-semibold text-gray-700 mb-1">Status
                                Barang</label>
                            <input id="status" name="status" type="text" placeholder="Baik / Rusak"
                                class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-xs text-gray-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>

                        <!-- Total Price (Calculated) -->
                        <div class="col-span-2 sm:col-span-2">
                            <label class="block text-xs font-semibold text-gray-500 mb-1">Subtotal Item</label>
                            <input id="total_price" type="text" readonly name="total_price" placeholder="Rp 0"
                                class="w-full rounded-xl border border-gray-200 bg-gray-100 px-3.5 py-2.5 text-xs text-emerald-700 font-bold cursor-not-allowed">
                        </div>

                        <!-- Hidden Fields (Etalase & Lokasi) -->
                        <div class="hidden">
                            <select id="items" name="etalase" required class="select2">
                                <option value="">-- Pilih Etalase --</option>
                            </select>
                            <select name="location" id="location">
                                <option value="">-- Pilih Lokasi --</option>
                            </select>
                        </div>
                        <div class="col-span-2 sm:col-span-2 flex items-end gap-2">


                            <button onclick="addNewBatch()" type="button"
                                class="flex-1 inline-flex items-center justify-center gap-2 rounded-xl bg-[#2c3862] font-['Poppins'] px-4 py-2.5 text-xs font-semibold text-white shadow-sm hover:bg-blue-700 transition-all focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                    class="icon icon-tabler icons-tabler-outline icon-tabler-package-export">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                    <path d="M12 21l-8 -4.5v-9l8 -4.5l8 4.5v4.5" />
                                    <path d="M12 12l8 -4.5" />
                                    <path d="M12 12v9" />
                                    <path d="M12 12l-8 -4.5" />
                                    <path d="M15 18h7" />
                                    <path d="M19 15l3 3l-3 3" />
                                </svg>
                                Tambah Batch
                            </button>
                            <button onclick="resetInputs()" type="button" id="back"
                                class="flex-1 inline-flex items-center justify-center gap-2 rounded-xl text-center !text-[#000] bg-[#f6d448] px-4 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-300 transition-all">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                    class="icon icon-tabler icons-tabler-outline icon-tabler-restore">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                    <path d="M3.06 13a9 9 0 1 0 .49 -4.087" />
                                    <path d="M3 4.001v5h5" />
                                    <path d="M11 12a1 1 0 1 0 2 0a1 1 0 1 0 -2 0" />
                                </svg>
                                Reset
                            </button>
                        </div>
                    </div>
                    <!-- Tombol Aksi Form Item -->
                    <div class="col-span-2 sm:col-span-2 flex items-end gap-2">
                        <button onclick="addItem()" type="button" id="confirmItemBtn"
                            class="flex-1 inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-xs font-semibold text-white shadow-sm hover:bg-blue-700 transition-all focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:opacity-60 disabled:cursor-not-allowed">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            Konfirmasi Item
                        </button>

                    </div>
                </form>
            </div>
        </div>
        <div class="bg-blue-50/40 p-6 my-3 rounded-2xl shadow-sm border border-blue-200 space-y-4">
            <div class="flex items-center justify-between border-b border-blue-100 pb-3">
                <h2 class="text-base font-semibold text-blue-900 flex items-center gap-2">
                    <span
                        class="flex items-center justify-center w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold">3</span>
                    Finalisasi Penerimaan
                </h2>
                <span class="text-xs bg-blue-100 text-blue-800 font-medium px-2.5 py-1 rounded-md">Konfirmasi
                    Penerimaan</span>
            </div>
            <div class="flex flex-wrap py-3 px-2 items-center justify-between gap-3 border-b border-gray-100 pb-4">

                <div class="flex flex-wrap items-center gap-2">
                    <button onclick="saveOrder(this)" type="button" id="btnSaveDraft"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-blue-50 border border-blue-200 px-4 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100 transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" />
                        </svg>
                        <span>Simpan Draft</span>
                    </button>
                    <a href="{{ route('receiving.revision', $order_id) }}"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-amber-50 border border-amber-200 px-4 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100 transition-all">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                        Revisi Faktur
                    </a>
                    <button onclick="printReceiving()" type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-gray-50 border border-gray-200 px-4 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-100 transition-all">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                        </svg>
                        Cetak Penerimaan
                    </button>
                    @if(!empty($hasSavedBatches))
                    <a href="{{ route('orders.comparison', $ordersid ?? $id ?? request()->route('id')) }}" 
                        class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-50 border border-indigo-200 px-3.5 py-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 transition-all">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none"/>
                            <path d="M16 3l0 18" />
                            <path d="M18 18l-3 3l-3 -3" />
                            <path d="M8 21l0 -18" />
                            <path d="M10 6l-3 -3l-3 3" />
                        </svg>
                        Bandingkan
                    </a>
                    @endif
                    <button onclick="completeOrder()" type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-emerald-700 transition-all focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor">
                            <path
                                d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z" />
                        </svg>
                        Selesaikan Pesanan
                    </button>
                </div>
            </div>

        </div>

        <!-- FIXED BOTTOM BAR (TOTAL SUDAH DIBERSIHKAN) -->
        <div
            class="fixed right-0 bottom-0 md:w-[70%] w-full rounded-tl-2xl bg-white border-t border-gray-200 shadow-[0_-4px_20px_rgba(0,0,0,0.08)] z-40">
            <div class="max-w-7xl mx-auto px-6 py-3 flex flex-wrap items-center justify-between gap-4">
                <div class="text-xs text-gray-500 font-medium">
                    Ringkasan Transaksi Penerimaan
                </div>

                <div class="flex items-center gap-6">
                    <!-- HARGA HNA -->
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Harga (HNA):</span>
                        <input id="d_price" readonly placeholder="Rp 0"
                            class="w-32 rounded-lg bg-gray-50 border border-gray-200 px-3 py-1.5 text-xs text-gray-800 font-semibold text-right cursor-default focus:outline-none">
                    </div>

                    <!-- PPN -->
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-gray-500 uppercase">PPN:</span>
                        <input id="d_ppn" readonly placeholder="Rp 0"
                            class="w-32 rounded-lg bg-gray-50 border border-gray-200 px-3 py-1.5 text-xs text-gray-800 font-semibold text-right cursor-default focus:outline-none">
                    </div>

                    <!-- TOTAL GRAND -->
                    <div class="flex items-center gap-2 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-100">
                        <span class="text-xs font-bold text-emerald-800 uppercase">Total:</span>
                        <input id="d_total" readonly placeholder="Rp 0"
                            class="w-36 bg-transparent border-none text-sm text-emerald-700 font-extrabold text-right focus:outline-none cursor-default">
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@section('scripts')
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="{{ asset('templates/js/page/modules-datatables.js') }}"></script>
    <script src="{{ asset('templates/library/izitoast/dist/js/iziToast.min.js') }}"></script>
    <script src="https://unpkg.com/sweetalert/dist/sweetalert.min.js"></script>

    <script>
        let isEditMode = false;
        let page = 1;
        let keyword = '';
        let loading = false;
        let hasMore = true;
        let activeIndex = -1;
        let selectedTransactionCode = null;
        let medicineTable = null;
        let medicineSelectedId = '';
        var ordersid = @json($order_id ?? '');
        var orderscode = @json($order_code ?? '');
        var orderid = @json($receiving_id);
        var order_id = '';
        let itemcode = '';
        let itemrawprice = 0;
        let itemprice = '';
        let itemcontent = '';
        let itemqty = '';
        let itemtotal = '';
        let total_transaction = 0;
        let itempack = '0';
        let currentPackaging = 'BOX';
        let currentUnit = 'TAB';
        var itemcreditor = '';
        var order_items_id = 0;
        var receiving_id = @json($receiving_id);
        let d_price = {{ $d_price }};
        let d_ppn = {{ $d_ppn }};
        let d_total = {{ $d_total }};
        let draftFakturSummaries = @json($draftFakturSummaries ?? []);
        let total_received = '';
        let isAddingItem = false;
        let confirmedInvoiceWarningKey = '';
        let isInvoiceWarningDialogOpen = false;

        function getInvoiceWarningKey() {
            const cred = (document.getElementById('creditor')?.value || '').toString().trim().toUpperCase();
            const inv = (document.getElementById('invoice_number')?.value || '').toString().trim().toUpperCase();
            return inv ? `${cred}::${inv}` : '';
        }

        function escapeHtmlInvoice(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        async function ensureInvoiceNumberWarningConfirmed({ moveFocusOnProceed = false } = {}) {
            const invEl = document.getElementById('invoice_number');
            const dateEl = document.getElementById('invoice_date');
            const invRaw = (invEl ? invEl.value : '').trim();
            if (!invRaw) {
                if (moveFocusOnProceed && dateEl) dateEl.focus();
                return true;
            }

            const currentKey = getInvoiceWarningKey();
            if (confirmedInvoiceWarningKey && confirmedInvoiceWarningKey === currentKey) {
                if (moveFocusOnProceed && dateEl) dateEl.focus();
                return true;
            }

            if (isInvoiceWarningDialogOpen || (typeof Swal !== 'undefined' && Swal.isVisible())) {
                return false;
            }

            const credVal = (document.getElementById('creditor')?.value || '').toString().trim();
            const activeOrderId = (typeof ordersid !== 'undefined' && ordersid)
                ? ordersid
                : ((typeof order_id !== 'undefined' && order_id) ? order_id : '');

            try {
                const res = await axios.get("{{ route('receiving.checkInvoiceNumber') }}", {
                    params: {
                        invoice_number: invRaw,
                        creditor_code: credVal,
                        order_id: activeOrderId,
                        receiving_id: (typeof receiving_id !== 'undefined' && receiving_id) ? receiving_id : ''
                    }
                });

                const check = res.data || {};
                if (!check.has_warning) {
                    confirmedInvoiceWarningKey = currentKey;
                    if (moveFocusOnProceed && dateEl) dateEl.focus();
                    return true;
                }

                const warnings = Array.isArray(check.suspicious_reasons) ? check.suspicious_reasons.slice() : [];
                if (check.duplicate_match) {
                    const dup = check.duplicate_match;
                    const ntCode = dup.receiving_details_code || '-';
                    const orCode = dup.receiving_code ? ` (${dup.receiving_code})` : '';
                    const tgl = dup.invoice_date ? `, Tgl: ${escapeHtmlInvoice(dup.invoice_date)}` : '';
                    warnings.push(`Nomor faktur <strong>${escapeHtmlInvoice(invRaw)}</strong> sudah pernah tercatat di PBF & cabang ini pada penerimaan <strong>${escapeHtmlInvoice(ntCode + orCode)}</strong>${tgl}.`);
                }

                isInvoiceWarningDialogOpen = true;
                const result = await Swal.fire({
                    icon: 'warning',
                    title: 'Periksa Kembali Nomor Faktur',
                    html: `<div class="text-left text-xs leading-relaxed space-y-2 text-slate-700">
                        <ul class="list-disc pl-5 space-y-1 text-amber-800">${warnings.map(msg => `<li>${msg}</li>`).join('')}</ul>
                        <p class="text-[11px] text-slate-500 pt-1">Jika nomor faktur sudah benar sesuai dokumen fisik PBF, tekan <strong>Enter</strong> (atau klik <strong>Tetap Gunakan</strong>) untuk melanjutkan.</p>
                    </div>`,
                    showCancelButton: true,
                    confirmButtonText: 'Tetap Gunakan (Enter)',
                    cancelButtonText: 'Perbaiki Nomor',
                    confirmButtonColor: '#d97706',
                    cancelButtonColor: '#2563eb',
                    focusConfirm: true,
                    allowEnterKey: true,
                    returnFocus: false,
                });
                isInvoiceWarningDialogOpen = false;

                if (result.isConfirmed) {
                    confirmedInvoiceWarningKey = currentKey;
                    if (moveFocusOnProceed && dateEl) {
                        setTimeout(() => dateEl.focus(), 40);
                    }
                    return true;
                }

                setTimeout(() => {
                    if (invEl) {
                        invEl.focus();
                        invEl.select();
                    }
                }, 40);
                return false;
            } catch (e) {
                isInvoiceWarningDialogOpen = false;
                if (moveFocusOnProceed && dateEl) dateEl.focus();
                return true;
            }
        }

        function syncActiveDraftFakturSummary() {
            const credEl = document.getElementById('creditor');
            const invEl = document.getElementById('invoice_number');
            const cred = (credEl ? credEl.value : '').toString().trim().toUpperCase();
            const inv = (invEl ? invEl.value : '').toString().trim();
            let summary = { price_item: 0, price_ppn: 0, price_total: 0 };

            if (cred && inv) {
                const key = `${cred}||${inv}`;
                if (draftFakturSummaries && draftFakturSummaries[key]) {
                    summary = draftFakturSummaries[key];
                }
            } else if (cred) {
                const prefix = `${cred}||`;
                const matchingKey = Object.keys(draftFakturSummaries || {}).find(k => k.startsWith(prefix));
                if (matchingKey) {
                    summary = draftFakturSummaries[matchingKey];
                }
            } else {
                const allKeys = Object.keys(draftFakturSummaries || {});
                if (allKeys.length > 0) {
                    summary = draftFakturSummaries[allKeys[0]];
                }
            }

            $('#d_price').val(formatRupiah(summary.price_item || 0));
            $('#d_ppn').val(formatRupiah(summary.price_ppn || 0));
            $('#d_total').val(formatRupiah(summary.price_total || 0));
        }

        function updateBoxPriceInfo() {
            const boxInfo = document.getElementById('box_price_info');
            if (!boxInfo) return;
            if (pack.checked && itemcontent > 1 && itemrawprice > 0) {
                const boxPrice = itemrawprice * itemcontent;
                boxInfo.textContent = `(per ${currentPackaging || 'BOX'} @${itemcontent} ${currentUnit || 'TAB'})`;
            } else if (!pack.checked && itemcontent > 1 && itemrawprice > 0) {
                boxInfo.textContent = `(per ${currentUnit || 'TAB'})`;
            } else {
                boxInfo.textContent = '';
            }
        }

        function updatePackAndUnitUI() {
            const isPack = pack.checked;
            itempack = isPack ? 1 : 0;

            // 1. Update Unit input value (Satuan Terbesar vs Satuan Terkecil)
            const unitInput = document.getElementById('unit');
            if (unitInput) {
                unitInput.value = isPack ? (currentPackaging || 'BOX') : (currentUnit || 'TAB');
            }

            // 2. Update Label Checkbox Utuh / Eceran
            const packLabel = document.getElementById('pack_label');
            if (packLabel) {
                if (isPack) {
                    packLabel.textContent = `Utuh (${currentPackaging || 'BOX'})`;
                    packLabel.className = "text-xs font-semibold text-blue-700 select-none";
                } else {
                    packLabel.textContent = `Eceran (${currentUnit || 'TAB'})`;
                    packLabel.className = "text-xs font-medium text-amber-700 select-none";
                }
            }

            // 3. Update Label QTY Diterima
            const qtyReceivedLabel = document.getElementById('qty_received_label');
            if (qtyReceivedLabel) {
                const activeUnit = isPack ? (currentPackaging || 'BOX') : (currentUnit || 'TAB');
                qtyReceivedLabel.innerHTML = `QTY Diterima <span class="text-[10px] font-bold text-blue-600">(${activeUnit})</span> <span class="text-red-500">*</span>`;
            }

            // 4. Update Price
            if (isPack) {
                itemprice = itemcontent > 1 ? (itemrawprice * itemcontent) : itemrawprice;
            } else {
                itemprice = itemrawprice;
            }

            const priceInput = document.getElementById('item_price');
            if (priceInput) {
                priceInput.value = formatRupiah(itemprice);
            }

            updateBoxPriceInfo();
            counttotalreceived();
            checkPriceChange();
        }

        function checkPriceChange() {
            const badge = document.getElementById('price_change_badge');
            if (!badge) return;

            const baseMasterPrice = parseFloat(itemrawprice) || 0;
            if (baseMasterPrice <= 0) {
                badge.classList.add('hidden');
                return;
            }

            const isPack = typeof pack !== 'undefined' && pack.checked;
            const expectedPrice = (isPack && itemcontent > 1) ? (baseMasterPrice * itemcontent) : baseMasterPrice;
            const currentPrice = parseFloat(itemprice) || 0;

            if (currentPrice > 0 && Math.abs(currentPrice - expectedPrice) > 1) {
                const diff = currentPrice - expectedPrice;
                const isHigher = diff > 0;
                const diffText = (isHigher ? '+' : '-') + formatRupiah(Math.abs(diff));

                const statusEl = document.getElementById('price_change_status');
                if (statusEl) statusEl.textContent = isHigher ? 'Harga NAIK!' : 'Harga TURUN!';

                const diffBadge = document.getElementById('price_diff_badge');
                if (diffBadge) {
                    diffBadge.textContent = diffText;
                    diffBadge.className = isHigher 
                        ? 'ml-auto text-[9px] font-black px-1.5 py-0.5 rounded bg-red-100 text-red-800 border border-red-300'
                        : 'ml-auto text-[9px] font-black px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-300';
                }

                const origEl = document.getElementById('price_orig_val');
                if (origEl) origEl.textContent = formatRupiah(expectedPrice);

                const currEl = document.getElementById('price_curr_val');
                if (currEl) currEl.textContent = formatRupiah(currentPrice);

                badge.classList.remove('hidden');
            } else {
                badge.classList.add('hidden');
            }
        }
        // Setting Initial Transaction Value
        $('#d_price').val(formatRupiah(d_price));
        $('#d_ppn').val(formatRupiah(d_ppn));
        $('#d_total').val(formatRupiah(d_total));


        const qty_received = document.getElementById('qty_received');
        const expired_date = document.getElementById('expired_date');
        const discount = document.getElementById('discount');
        const itemlocation = document.getElementById('location');
        const itemstatus = document.getElementById('status');
        const etalase = document.getElementById('items');
        const batch = document.getElementById('batch');
        const extra_discount = document.getElementById('extra_discount');
        const invoice_payment = document.getElementById('invoice_payment');
        const invoice_number = document.getElementById('invoice_number');
        const invoice_date = document.getElementById('invoice_date');
        const invoice_times = document.getElementById('invoice_times');
        const invoice_due = document.getElementById('invoice_due');
        const invoice_ppn = document.getElementById('invoice_ppn');
        let supplierCreditTime = invoice_times.value || '';
        const receiving_items_id = document.getElementById('receiving_items_id');
        const receiving_details_id = document.getElementById('receiving_details_id');
        let date_now = "{{ \Carbon\Carbon::now()->format('Y-m-d') }}";

        const itemPriceInput = document.getElementById('item_price');
        itemPriceInput.addEventListener('keyup', function (e) {
            let rawVal = this.value.replace(/[^\d-]/g, '');
            itemprice = parseFloat(rawVal) || 0;
            this.value = formatRupiah(rawVal);
            counttotalreceived();
            checkPriceChange();
        });
        itemPriceInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                batch.focus();
            }
        });
        const discountInput = document.getElementById('discount');
        const extraDiscountInput = document.getElementById('extra_discount');

        function calculateVisualTotal() {
            let grossTotal = parseFloat(total_transaction) || 0;
            let discVal = parseFloat(discountInput.value.replace(',', '.')) || 0;
            let extraDiscVal = parseFloat(extraDiscountInput.value.replace(',', '.')) || 0;

            let nomDisc = discVal <= 100 && discVal > 0 ? (grossTotal * discVal / 100) : discVal;
            let nomExtraDisc = extraDiscVal <= 100 && extraDiscVal > 0 ? (grossTotal * extraDiscVal / 100) : extraDiscVal;

            let discInfo = document.getElementById('discount_info');
            let extraDiscInfo = document.getElementById('extra_discount_info');
            
            if (discInfo) {
                discInfo.textContent = discVal <= 100 && discVal > 0 ? `(Rp ${formatRupiah(nomDisc)})` : '';
            }
            if (extraDiscInfo) {
                extraDiscInfo.textContent = extraDiscVal <= 100 && extraDiscVal > 0 ? `(Rp ${formatRupiah(nomExtraDisc)})` : '';
            }

            // Total per baris = QTY * HNA - DISC; PPN ditotalkan terakhir pada ringkasan faktur.
            let finalSubtotal = Math.max(0, grossTotal - nomDisc - nomExtraDisc);

            document.getElementById('total_price').value = formatRupiah(finalSubtotal);
            return finalSubtotal;
        }

        function handleDiscount(inputElement) {
            calculateVisualTotal();
        }

        function addNewBatch() {
            isEditMode = false;
            document.getElementById('receiving_items_id').value = '';

            // Clear batch-specific fields only
            document.getElementById('qty_received').value = '';
            document.getElementById('batch').value = '';
            document.getElementById('discount').value = '0';
            document.getElementById('extra_discount').value = '0';
            document.getElementById('expired_date').value = '';
            document.getElementById('total_price').value = '';
            document.getElementById('status').value = '';

            // Keep medicine details filled
            document.getElementById('qty_received').focus();

            iziToast.info({
                title: 'Tambah Batch Baru',
                message: 'Siap memasukkan batch baru untuk obat ini',
                position: 'topRight'
            });
        }
        // Event listeners
        discountInput.addEventListener('input', () => handleDiscount(discountInput));
        extraDiscountInput.addEventListener('input', () => handleDiscount(extraDiscountInput));
        invoice_ppn.addEventListener('change', () => calculateVisualTotal());


        var pack = document.getElementById('pack');
        let orderItemsTable;
        let selectedRowData = null;
        let selectedRowIndex = null;
        let hasSavedDraft = {{ !empty($hasSavedBatches) ? 'true' : 'false' }};

        // Functions
        function resetInputs() {
            $('#searchWrapper')
                .find('input:not([type="hidden"]):not([readonly]):not([disabled])')
                .val('');

            $('#searchWrapper')
                .find('textarea:not([readonly]):not([disabled])')
                .val('');

            $('#searchWrapper')
                .find('select')
                .val('')
                .trigger('change');

            $('#searchWrapper')
                .find('input[type="checkbox"]')
                .prop('checked', false);

            $('#checkout_detail')
                .find('input[type="text"]')
                .val('')
                .trigger('change');

            $('#total_price').val('');
            $('#qty_received').val('');

            const hetInput = document.getElementById('medicine_het');
            if (hetInput) hetInput.value = '';
            const hetBadge = document.getElementById('het_price_badge');
            if (hetBadge) {
                hetBadge.textContent = '';
                hetBadge.classList.add('hidden');
            }

            const priceBadge = document.getElementById('price_change_badge');
            if (priceBadge) priceBadge.classList.add('hidden');

            $('#items').val(null).trigger('change');
            $('#location').val(null).trigger('change');
            $('#invoice_due').val('');

            document.getElementById('receiving_items_id').value = '';

            itemcode = null;
            itemprice = null;
            itemqty = null;
            itemcontent = null;
            document.getElementById('creditor').focus();
        }

        function printSPB() {
            window.open(`/orders/${ordersid}/printspb`, "_blank");
        }

        function printReceivingSelectedFaktur() {
            const selectedFaktur = $('#print_faktur').val();
            if (!selectedFaktur) {
                iziToast.warning({ title: 'Peringatan', message: 'Pilih faktur terlebih dahulu!', position: 'topRight' });
                return;
            }
            const printTarget = (typeof ordersid !== 'undefined' && ordersid) ? ordersid : receiving_id;
            if (!printTarget) {
                iziToast.warning({ title: 'Peringatan', message: 'Pilih order terlebih dahulu!', position: 'topRight' });
                return;
            }
            window.open(`/receiving/print/${printTarget}?faktur=${selectedFaktur}`, "_blank");
        }

        function clearActiveInvoiceInput() {
            const invEl = document.getElementById('invoice_number');
            if (invEl) {
                invEl.value = '';
                invEl.removeAttribute('aria-invalid');
            }
            confirmedInvoiceWarningKey = '';
            const detailsEl = document.getElementById('receiving_details_id');
            if (detailsEl) {
                detailsEl.value = '';
            }
            $('#print_faktur').val('');
            syncActiveDraftFakturSummary();
        }

        function filterPrintFakturByCreditor(selectedCreditor) {
            const $printFaktur = $('#print_faktur');
            $printFaktur.val('');
            $printFaktur.find('option').each(function () {
                if ($(this).val() === '') return;
                if (selectedCreditor && String($(this).attr('data-creditor') || '') === String(selectedCreditor)) {
                    $(this).removeAttr('disabled').show();
                } else {
                    $(this).attr('disabled', 'disabled').hide();
                }
            });
        }

        function rebuildPrintFakturOptions(fakturs) {
            const selectEl = document.getElementById('print_faktur');
            if (!selectEl) return;

            selectEl.innerHTML = '';
            const defaultOption = document.createElement('option');
            defaultOption.value = '';
            defaultOption.textContent = '-- Pilih Faktur --';
            selectEl.appendChild(defaultOption);

            (Array.isArray(fakturs) ? fakturs : []).forEach(detail => {
                const opt = document.createElement('option');
                opt.value = detail.id ?? '';
                opt.dataset.creditor = detail.creditor_code ?? '';
                opt.dataset.code = detail.receiving_details_code ?? '';
                opt.dataset.invoice = detail.invoice_number ?? '';
                const fakturLabel = detail.invoice_number || detail.receiving_details_code || '-';
                const refLabel = detail.receiving_details_code || detail.sp_code || 'Belum Disimpan';
                opt.textContent = `Faktur: ${fakturLabel} (${refLabel})`;
                selectEl.appendChild(opt);
            });

            filterPrintFakturByCreditor($('#creditor').val());
        }

        $('#creditor').on('change', function () {
            const selectedCreditor = $(this).val();
            filterPrintFakturByCreditor(selectedCreditor);
            clearActiveInvoiceInput();
        });

        $('#print_faktur').on('change', function () {
            syncActiveDraftFakturSummary();
        });

        function printReceivingFaktur(receivingDetailsId, creditorCode) {
            const printTarget = (typeof ordersid !== 'undefined' && ordersid) ? ordersid : receiving_id;
            if (!printTarget) {
                iziToast.warning({ title: 'Peringatan', message: 'Data order belum tersedia!', position: 'topRight' });
                return;
            }
            window.open(`/receiving/print/${printTarget}?faktur=${receivingDetailsId}`, "_blank");
        }

        function setSelect2AjaxValue(selector, id, text) {
            const $select = $(selector);

            if (!id) {
                $select.val(null).trigger("change");
                return;
            }

            if ($select.find("option[value='" + id + "']").length) {
                $select.val(id).trigger("change");
            } else {
                const option = new Option(text, id, true, true);
                $select.append(option).trigger("change");
            }
        }
        document.addEventListener('DOMContentLoaded', function () {
            const factorDateInput = document.getElementById('invoice_date');
            // if (factorDateInput && !factorDateInput.value) {
            //     const today = new Date();
            //     const year = today.getFullYear();
            //     const month = String(today.getMonth() + 1).padStart(2, '0'); // Months are 0-indexed
            //     const day = String(today.getDate()).padStart(2, '0');
            //     console.log(day);
            //     factorDateInput.value = `${year}-${month}-${day}`;
            // }

            $('#invoice_payment').select2({
                placeholder: 'Pilih Pembayaran...',
                allowClear: true,
            });
            $("#location").select2({
                placeholder: "Cari Lokasi...",
                allowClear: true,
                ajax: {
                    url: "{{ route('locations.select') }}",
                    dataType: "json",
                    delay: 250,
                    data: params => ({
                        q: params.term
                    }),
                    processResults: data => ({
                        results: data.map(item => ({
                            id: item.id,
                            text: item.name
                        }))
                    }),
                    cache: true
                }
            });
            $("#items").select2({
                placeholder: "Cari Lokasi...",
                allowClear: true,
                ajax: {
                    url: "{{ route('items.select') }}",
                    dataType: "json",
                    delay: 250,
                    data: params => ({
                        q: params.term
                    }),
                    processResults: data => ({
                        results: data.map(item => ({
                            id: item.id,
                            text: item.name
                        }))
                    }),
                    cache: true
                }
            });
            // DATATABLE INIT
            orderItemsTable = $('#orderItemsTable').DataTable({
                processing: true,
                serverSide: true,
                deferLoading: 0,
                ajax: {
                    url: "{{ route('receiving.getorderitems') }}",
                    data: function (d) {
                        d.order_id = ordersid;
                        d.creditor_code = $('#creditor').val();
                        d.search_medicine = $('#searchMedicineTableInput').val();
                    }
                },
                columns: [{
                    data: 'medicines.name',
                    defaultContent: '-',
                    render: function (data, type, row) {
                        const name = data || '-';
                        const het = parseFloat(row.het_price ?? row.medicines?.het_price) || 0;
                        if (het > 0) {
                            return `<div><div class="font-medium text-gray-900">${name}</div><div class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 rounded mt-0.5">HET: ${formatRupiah(het)}</div></div>`;
                        }
                        return `<span class="font-medium text-gray-900">${name}</span>`;
                    }
                },
                {
                    data: 'quantity',
                    defaultContent: '0'
                },
                {
                    data: 'qty_received',
                    defaultContent: '0'
                },
                {
                    data: 'price',
                    defaultContent: 'Rp 0'
                },
                {
                    data: 'price_ppn',
                    defaultContent: 'Rp 0'
                },
                {
                    data: 'receiving_items.discount',
                    defaultContent: '0'
                },
                {
                    data: 'receiving_items.extra_discount',
                    defaultContent: '0'
                },
                {
                    data: 'creditor_discount',
                    defaultContent: '0%'
                },
             
                {
                    data: 'total',
                    defaultContent: 'Rp 0'
                },
                {
                    data: null,
                    defaultContent: '-',
                    render: function (data, type, row) {
                        if (!row.receiving_items || !row.receiving_items.id) {
                            return '<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium bg-gray-100 text-gray-600 border border-gray-200">⚪ Belum Diterima</span>';
                        }
                        if (row.receiving_items.batches_id != null) {
                            return '<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">🟢 Masuk Stok (Terkunci)</span>';
                        }
                        return '<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">🟡 Belum Disimpan</span>';
                    }
                },
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    defaultContent: '',
                    render: function (data, type, row) {
                        if (!row.receiving_items || !row.receiving_items.id) {
                            return '-';
                        }
                        const saved = row.receiving_items.batches_id != null;
                        let html = '';
                        if (row.receiving_items.receiving_details_id) {
                            html += `<button type="button" onclick="printReceivingFaktur(${row.receiving_items.receiving_details_id}, '${row.creditor_code}')" class="inline-flex items-center justify-center gap-1 px-2.5 py-1.5 text-[10px] font-semibold text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-lg hover:bg-indigo-100 transition-all w-[100px]" title="Cetak Penerimaan Faktur Ini"><svg xmlns='http://www.w3.org/2000/svg' class='w-3.5 h-3.5 shrink-0' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><path d='M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z'/></svg>Penerimaan</button>`;
                        }
                        if (saved) {
                            html += `<a href="/orders/${ordersid}/revision" class="inline-flex items-center justify-center gap-1 px-2.5 py-1.5 text-[10px] font-semibold text-sky-700 bg-sky-50 border border-sky-200 rounded-lg hover:bg-sky-100 transition-all w-[70px]" title="Revisi Faktur"><svg xmlns='http://www.w3.org/2000/svg' class='w-3.5 h-3.5 shrink-0' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2'><path d='M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'/></svg>Revisi</a>`;
                        } else {
                            html += `<button type="button" onclick="deleteDraftItem(${row.receiving_items.id}, false)" class="inline-flex items-center justify-center gap-1 px-2.5 py-1.5 text-[10px] font-semibold text-rose-700 bg-rose-50 border border-rose-200 rounded-lg hover:bg-rose-100 transition-all w-[70px]" title="Hapus Item"><svg xmlns='http://www.w3.org/2000/svg' class='w-3.5 h-3.5 shrink-0' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><path d='M3 6h18'/><path d='M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2'/><path d='M10 11v6'/><path d='M14 11v6'/></svg>Hapus</button>`;
                        }
                        return `<div class="flex flex-row gap-1 w-full min-w-[80px]">${html}</div>`;
                    }
                },
                ],
                paging: false,
                searching: false,
                info: false,
                language: {
                    emptyTable: "Silakan pilih kreditur terlebih dahulu",
                }
            });

            // Load Datatable
            loadItems(ordersid);


            qty_received.addEventListener('keyup', function (e) {

                if (e.key === 'Enter') {
                    batch.focus();
                }

                const qtyOrder = parseFloat(document.getElementById('qty').value) || 0;
                let value = parseFloat(this.value) || 0;

                if (value > qtyOrder) {
                    this.value = qtyOrder;
                    counttotal();
                }

                if (value < 0) {
                    this.value = 0;
                }
            });

        });
        $('#orderItemsTable').on('click', 'tbody tr', function () {
            $('#orderItemsTable tbody tr').removeClass('selected');
            $(this).addClass('selected');

            selectedRowData = orderItemsTable.row(this).data();
            order_items_id = selectedRowData.id;
            order_id = selectedRowData.order_id;
            
            if (selectedRowData.receiving_items && selectedRowData.receiving_items.receiving_details_id) {
                $('#print_faktur').val(selectedRowData.receiving_items.receiving_details_id);
            }
        });

        $('#orderItemsTable tbody').on('dblclick', 'tr', function () {
            const data = orderItemsTable.row(this).data();
            if (!data) return;

            // KUNCI ITEM JIKA SUDAH MASUK STOK
            if (data.receiving_items && data.receiving_items.batches_id != null) {
                iziToast.warning({
                    title: 'Item Terkunci di Stok',
                    message: 'Item ini sudah masuk ke stok fisik. Gunakan tombol "Revisi Faktur" untuk mengubah data.',
                    position: 'topRight',
                    timeout: 4000
                });
                return;
            }

            isEditMode = !!data.receiving_items?.id;

            // Correctly map IDs without duplicating overwrites
            document.getElementById('receiving_items_id').value = data.receiving_items?.id ?? '';
            document.getElementById('receiving_details_id').value = data.receiving_items?.receiving_details_id ??
                '';

            itemcode = data.medicine_id;
            itemrawprice = parseFloat(data.medicines?.raw_price) || 0;
            itemcontent = parseFloat(data.medicines?.content) || 1;
            itemqty = data.quantity;

            currentPackaging = (data.medicines?.packaging && data.medicines.packaging.trim() !== '') ? data.medicines.packaging.trim() : 'BOX';
            currentUnit = (data.medicines?.unit && data.medicines.unit.trim() !== '') ? data.medicines.unit.trim() : 'TAB';
            if (currentPackaging.toLowerCase() === currentUnit.toLowerCase() && itemcontent > 1) {
                currentPackaging = 'BOX';
            }

            // Safely map medicine data
            document.getElementById('medicine_name').value = data.medicines?.name ?? '';
            document.getElementById('content').value = data.medicines?.content ?? '';
            document.getElementById('medicine_code').value = data.medicines?.code ?? '';

            const hetVal = parseFloat(data.het_price ?? data.medicines?.het_price) || 0;
            const hetInput = document.getElementById('medicine_het');
            if (hetInput) {
                hetInput.value = hetVal > 0 ? formatRupiah(hetVal) : '-';
            }
            const hetBadge = document.getElementById('het_price_badge');
            if (hetBadge) {
                if (hetVal > 0) {
                    hetBadge.textContent = `HET: ${formatRupiah(hetVal)}`;
                    hetBadge.classList.remove('hidden');
                } else {
                    hetBadge.textContent = '';
                    hetBadge.classList.add('hidden');
                }
            }

            document.getElementById('qty').value = data.quantity ?? 0;
            document.getElementById('qty_received').value = data.receiving_items?.qty_received ?? '';

            document.getElementById('total_price').value = data.total ?? '';

            document.getElementById('batch').value = data.receiving_items?.batch ?? '';
            document.getElementById('discount').value = data.receiving_items?.discount ?? (data.pbf_discount_raw ?? 0);
            document.getElementById('extra_discount').value = data.receiving_items?.extra_discount ?? 0;
            document.getElementById('status').value = data.receiving_items?.status ?? '';
            document.getElementById('expired_date').value = data.receiving_items?.expired_date ?? '';

            setSelect2AjaxValue("#location", data.receiving_items?.locations?.id, data.receiving_items?.locations
                ?.name);
            setSelect2AjaxValue("#items", data.receiving_items?.etalases?.id, data.receiving_items?.etalases?.name);

            // Default mengikuti hasil pemesanan di order.blade.php (orders.order_items.pack)
            const orderPack = (data.pack == "1" || data.pack === 1 || data.pack === true);
            pack.checked = orderPack;
            itempack = orderPack ? 1 : 0;

            if (data.receiving_items && data.receiving_items.raw_price) {
                itemprice = parseFloat(data.receiving_items.raw_price) || 0;
                document.getElementById('item_price').value = formatRupiah(itemprice);

                const unitInput = document.getElementById('unit');
                if (unitInput) {
                    unitInput.value = orderPack ? (currentPackaging || 'BOX') : (currentUnit || 'TAB');
                }
                const packLabel = document.getElementById('pack_label');
                if (packLabel) {
                    if (orderPack) {
                        packLabel.textContent = `Utuh (${currentPackaging || 'BOX'})`;
                        packLabel.className = "text-xs font-semibold text-blue-700 select-none";
                    } else {
                        packLabel.textContent = `Eceran (${currentUnit || 'TAB'})`;
                        packLabel.className = "text-xs font-medium text-amber-700 select-none";
                    }
                }
                const qtyReceivedLabel = document.getElementById('qty_received_label');
                if (qtyReceivedLabel) {
                    const activeUnit = orderPack ? (currentPackaging || 'BOX') : (currentUnit || 'TAB');
                    qtyReceivedLabel.innerHTML = `QTY Diterima <span class="text-[10px] font-bold text-blue-600">(${activeUnit})</span> <span class="text-red-500">*</span>`;
                }
                updateBoxPriceInfo();
                counttotalreceived();
                checkPriceChange();
            } else {
                updatePackAndUnitUI();
            }

            // Only fire the Axios request if a detail_id actually exists
            const detail_id = data.receiving_items?.receiving_details_id;
            if (detail_id) {
                axios.get('/searchreceivingdetails', {
                    params: {
                        detail_id: detail_id
                    }
                })
                    .then(function (response) {
                        invoice_number.value = response.data.query?.invoice_number || '';
                        invoice_number.removeAttribute('aria-invalid');
                        supplierCreditTime = response.data.query?.invoice_times || response.data.creditor
                            ?.credit_time || '';
                        invoice_times.value = supplierCreditTime;
                        $('#invoice_payment').val(response.data.query?.invoice_payment || '').trigger('change');
                        invoice_date.value = response.data.query?.invoice_date ?? invoice_date.value;
                        document.getElementById('invoice_ppn').value = response.data.query?.invoice_ppn
                            ?.trim() || response.data.creditor?.ppn_type?.trim() || 'TANPA';
                        syncPaymentTerms();
                        calculateVisualTotal();
                        syncActiveDraftFakturSummary();
                    })
                    .catch(console.error);
            }

            updateBoxPriceInfo();
            // Recalculate gross total and update visual total
            counttotalreceived();
            checkPriceChange();
            document.getElementById('qty_received').focus();
        });
        document.getElementById('qty').addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();

            if (selectedRowData) {
                updateItem();
            } else {
                addItem();
            }
        });

        // Creditor select
        $('#creditor').on('change', function () {
            console.log(document.getElementById('invoice_ppn'));

            let creditor = $(this).val();
            if (creditor) {
                axios.get('/searchselectcreditors', {
                    params: {
                        creditor_code: creditor,
                        orderid: ordersid
                    }
                })
                    .then(function (response) {
                        console.log(response);
                        // console.log(invoice_times);
                        // console.log(response.data.creditor.credit_time);

                        // invoice_times.value = 30;

                        // console.log(invoice_times.value);

                        supplierCreditTime = response.data.query?.invoice_times || response.data.creditor
                            ?.credit_time || '';
                        invoice_times.value = supplierCreditTime;
                        $('#invoice_payment')
                            .val(response.data.query?.invoice_payment || '')
                            .trigger('change');
                        invoice_date.value = response.data.query?.invoice_date ?? invoice_date.value;

                        const ppn =
                            response.data.query?.invoice_ppn?.trim() ||
                            response.data.creditor?.ppn_type?.trim() ||
                            'TANPA';

                        document.getElementById('invoice_ppn').value = ppn;

                        syncPaymentTerms();
                        calculateVisualTotal();
                        // invoice_number.value = response.data.query?.invoice_number || '';

                    })
                    .catch(function (error) {
                        console.error(error);
                    });
                $('#invoice_payment').select2('open');
                orderItemsTable.ajax.reload();
            } else {
                orderItemsTable.clear().draw();
            }
        });
        // function updateItem() {
        //     const qty = parseInt(document.getElementById('qty').value);
        //     const total = qty * itemprice;
        //     axios.post("{{ route('orders.updateOrderItem') }}", {
        //         order_id: selectedRowData.order_item_id,
        //         medicine_id: selectedRowData.medicines.id,
        //         pack: itempack,
        //         price: itemprice,
        //         quantity: itemqty,
        //         total: itemtotal,
        //     }, {
        //         headers: {
        //             'X-CSRF-TOKEN': document
        //                 .querySelector('meta[name="csrf-token"]')
        //                 .content
        //         }
        //     }).then(res => {
        //         if (res.data.success) {
        //             orderItemsTable.ajax.reload(null, false);
        //             resetInputs();
        //             selectedRowData = null;
        //             selectedRowIndex = null;
        //         }
        //     }).catch(err => {
        //         console.error(err);
        //         alert('Update failed');
        //     });
        // }

        document.addEventListener('keydown', function (e) {
            const isDeleteKey =
                e.key === 'Delete' ||
                e.key === 'Del' ||
                e.key === 'Backspace';

            if (!isDeleteKey) return;
            if (!selectedRowData) return;

            // prevent deleting while typing
            const tag = document.activeElement.tagName;
            if (tag === 'INPUT' || tag === 'TEXTAREA') return;

            e.preventDefault();

            const receivingItem = selectedRowData.receiving_items;
            if (!receivingItem || !receivingItem.id) return;

            deleteDraftItem(receivingItem.id, receivingItem.batches_id != null);
        });

        function deleteDraftItem(id, saved) {
            if (saved) {
                iziToast.warning({
                    title: 'Tidak Bisa Dihapus',
                    message: 'Barang sudah diterima dan disimpan',
                    position: 'topRight'
                });
                return;
            }

            if (!confirm('Hapus item ini ?')) return;

            axios.delete("{{ route('receiving.deleteDraftItem', ['id' => '__ID__']) }}".replace('__ID__', id), {
                headers: {
                    'X-CSRF-TOKEN': document
                        .querySelector('meta[name="csrf-token"]')
                        .content
                }
            }).then(res => {
                if (res.data.success) {
                    iziToast.success({
                        title: 'Berhasil',
                        message: res.data.message ?? 'Item berhasil dihapus',
                        position: 'topRight'
                    });
                    if (res.data.draft_summaries) {
                        draftFakturSummaries = res.data.draft_summaries;
                    }
                    if (res.data.summary) {
                        $('#d_price').val(formatRupiah(res.data.summary.price_item));
                        $('#d_ppn').val(formatRupiah(res.data.summary.price_ppn));
                        $('#d_total').val(formatRupiah(res.data.summary.price_total));
                    } else {
                        syncActiveDraftFakturSummary();
                    }
                    orderItemsTable.ajax.reload(null, false);
                    selectedRowData = null;
                    selectedRowIndex = null;
                }
            }).catch(err => {
                const message = err.response?.data?.message ?? 'Gagal menghapus item';
                iziToast.error({
                    title: 'Gagal',
                    message: message,
                    position: 'topRight'
                });
            });
        }



        function formatRupiah(value) {
            const number = Number(value) || 0;
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0
            }).format(number);
        }

        function SearchBPBA(value) {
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

            fetch(`{{ route('receiving.searchbpba') }}?search=${keyword}&page=${page}`)
                .then(res => res.json())
                .then(res => {
                    const tbody = document.getElementById('searchResults');

                    if (page === 1 && res.data.length === 0) {
                        tbody.innerHTML = `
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
                            <td>${item.code ?? ''}</td>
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
        document.addEventListener('keydown', function (e) {
            const dropdown = document.getElementById('searchDropdown');
            if (!dropdown || dropdown.offsetParent === null) return;

            const rows = document.querySelectorAll('#searchResults tr');
            if (!rows.length) return;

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
        document.getElementById('searchResults').addEventListener('mouseover', function (e) {
            const row = e.target.closest('tr');
            if (!row) return;

            const rows = [...this.children];
            rows.forEach(r => r.classList.remove('active'));

            row.classList.add('active');
            activeIndex = rows.indexOf(row);
        });

        // Click
        document.getElementById('searchResults').addEventListener('click', function (e) {
            const row = e.target.closest('tr');
            if (row) {
                selectRow(row);
                e.stopPropagation();
            }
        });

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

            document.getElementById('invoice_number').focus();
            ordersid = item.code;
            loadItems(ordersid);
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
        document.addEventListener('click', function (e) {
            const wrapper = document.getElementById('searchWrapper');
            if (wrapper && !wrapper.contains(e.target)) {
                document.getElementById('searchDropdown').style.display = 'none';
            }
        }, true);

        pack.addEventListener('change', function () {
            updatePackAndUnitUI();
        });

        pack.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                document.getElementById('qty_received').focus();
            }
        });
        invoice_ppn.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                addItem();
            }
        });

        function counttotal() {
            counttotalreceived();
        }

        function counttotalreceived() {
            let qty = parseFloat(document.getElementById('qty_received').value) || 0;
            itemqty = qty;

            const qtyOrder = parseFloat(document.getElementById('qty').value) || 0;
            if (qty == qtyOrder) {
                itemstatus.value = "Diterima Lengkap"
            } else if (qty < qtyOrder) {
                itemstatus.value = "Diterima Kurang";
            }

            if (qty == 0) {
                itemstatus.value = "Tidak Diterima";
            }

            const priceInput = document.getElementById('item_price');
            if (priceInput && priceInput.value) {
                itemprice = parseFloat(priceInput.value.replace(/[^\d-]/g, '')) || 0;
            } else {
                itemprice = pack.checked ? (itemrawprice * itemcontent) : itemrawprice;
            }

            itemtotal = qty * itemprice;
            total_transaction = itemtotal;
            calculateVisualTotal();
        }

        async function addItem() {
            if (isAddingItem) return;

            if (!receiving_id) {
                iziToast.warning({
                    title: 'Peringatan',
                    message: 'ID Penerimaan tidak ditemukan. Silakan muat ulang halaman!',
                    position: 'topRight'
                });
                return;
            }

            if (!(invoice_number.value || '').trim()) {
                invoice_number.setAttribute('aria-invalid', 'true');
                iziToast.warning({
                    title: 'Peringatan',
                    message: 'Nomor Faktur wajib diisi terlebih dahulu!',
                    position: 'topRight'
                });
                invoice_number.focus();
                return;
            }
            invoice_number.removeAttribute('aria-invalid');

            const invoiceConfirmed = await ensureInvoiceNumberWarningConfirmed({ moveFocusOnProceed: false });
            if (!invoiceConfirmed) {
                return;
            }

            isAddingItem = true;

            const confirmBtn = document.getElementById('confirmItemBtn');
            const btnOriginal = confirmBtn ? confirmBtn.innerHTML : '';
            if (confirmBtn) {
                confirmBtn.disabled = true;
                confirmBtn.innerHTML = `<svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Menyimpan...`;
            }

            let finalItemTotal = calculateVisualTotal();
            const isCash = (invoice_payment.value || '').trim().toUpperCase() === 'TUNAI';
            if (isCash) {
                invoice_times.value = '0';
                if (!invoice_due.value && invoice_date.value) {
                    invoice_due.value = invoice_date.value;
                }
            }
            const payload = {
                creditor_code: creditor.value,
                receiving_items_id: document.getElementById('receiving_items_id').value,
                receiving_id: receiving_id,
                order_items_id: order_items_id,
                order_id: order_id,
                pack: pack.checked ? 1 : 0,
                qty_received: qty_received.value,
                raw_price: itemprice,
                discount: discount.value,
                extra_discount: extra_discount.value,
                expired_date: expired_date.value,
                batch: batch.value,
                location: itemlocation.value,
                etalase: etalase.value,
                status: itemstatus.value,
                total: finalItemTotal,
                invoice_payment: invoice_payment.value,
                invoice_number: invoice_number.value,
                invoice_date: invoice_date.value,
                invoice_times: isCash ? 0 : (invoice_times.value || 0),
                invoice_due: isCash ? (invoice_due.value || invoice_date.value || '') : invoice_due.value,
                invoice_ppn: invoice_ppn.value,
            };

            console.log('Sending receiving_items_id:', payload.receiving_items_id);

            let priceHasChanged = false;
            const baseMasterPrice = parseFloat(itemrawprice) || 0;
            const expectedPrice = (pack && pack.checked && itemcontent > 1) ? (baseMasterPrice * itemcontent) : baseMasterPrice;
            const currentPrice = parseFloat(itemprice) || 0;
            if (baseMasterPrice > 0 && currentPrice > 0 && Math.abs(currentPrice - expectedPrice) > 1) {
                priceHasChanged = true;
            }

            axios.post("{{ route('receiving.addreceivingitem') }}", payload, {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            })
                .then(res => {
                    if (res.data.success) {
                        iziToast.success({
                            title: 'Berhasil',
                            message: res.message ?? 'Item Berhasil Disimpan!',
                            position: 'topRight'
                        });

                        if (priceHasChanged) {
                            iziToast.warning({
                                title: '📢 PENGINGAT: HARGA UPDATE!',
                                message: 'Item disimpan dengan harga yang berbeda dari Master/SP. <b>Petugas WAJIB MELAPORKAN perubahan harga ini ke Apoteker / Tim Pengadaan!</b>',
                                position: 'topCenter',
                                timeout: 7000
                            });
                        }

                        if (res.data.draft_summaries) {
                            draftFakturSummaries = res.data.draft_summaries;
                        }
                        let item = res.data.summary;
                        $('#d_price').val(formatRupiah(item.price_item));
                        $('#d_ppn').val(formatRupiah(item.price_ppn));
                        $('#d_total').val(formatRupiah(item.price_total));

                        orderItemsTable.ajax.reload(null, false);

                        isEditMode = false;
                        // Don't reset — keep medicine selected so user can add more batches easily
                        document.getElementById('receiving_items_id').value = '';
                        document.getElementById('qty_received').value = '';
                        document.getElementById('batch').value = '';
                        document.getElementById('expired_date').value = '';
                        document.getElementById('qty_received').focus();
                    }
                })
                .catch(err => {
                    let message = 'Data gagal disimpan';
                    if (err.response) {
                        if (err.response.data.errors) {
                            message = Object.values(err.response.data.errors)
                                .map(e => e[0])
                                .join('<br>');
                        }
                        if (err.response.data.message) {
                            message = err.response.data.message;
                        }
                    }
                    iziToast.error({
                        title: 'Gagal',
                        message: message,
                        position: 'topRight'
                    });
                })
                .finally(() => {
                    isAddingItem = false;
                    if (confirmBtn) {
                        confirmBtn.disabled = false;
                        confirmBtn.innerHTML = btnOriginal;
                    }
                });
        }
        // NEW: "Simpan" button — posts items to batches, status → 2
        let isSavingOrder = false;
        function saveOrder(btnElement) {
            if (isSavingOrder) return;

            if (!receiving_id) {
                iziToast.warning({
                    title: 'Peringatan',
                    message: 'ID Penerimaan tidak ditemukan!',
                    position: 'topRight'
                });
                return;
            }

            isSavingOrder = true;
            const btn = btnElement ? $(btnElement) : $('#btnSaveDraft');
            const originalHtml = btn.html();
            btn.prop('disabled', true).html('<svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-blue-700 inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> <span>Menyimpan...</span>');

            axios.post("{{ route('receiving.saveOrder') }}", {
                receivingid: receiving_id,
                orderid: ordersid,
            }, {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            })
                .then(res => {
                    if (res.data.success) {
                        hasSavedDraft = true;
                        iziToast.success({
                            title: 'Berhasil',
                            message: res.data.message ?? 'Item Tersimpan',
                            position: 'topRight'
                        });

                        orderItemsTable.ajax.reload(null, false);
                        resetInputs();
                        draftFakturSummaries = {};
                        if (Array.isArray(res.data.all_fakturs)) {
                            rebuildPrintFakturOptions(res.data.all_fakturs);
                        }
                        clearActiveInvoiceInput();
                        $('#d_price').val(formatRupiah(0));
                        $('#d_ppn').val(formatRupiah(0));
                        $('#d_total').val(formatRupiah(0));
                        selectedRowData = null;
                        selectedRowIndex = null;
                    }
                })
                .catch(err => {
                    let message = 'Gagal menyimpan';
                    if (err.response?.data?.message) {
                        message = err.response.data.message;
                    }
                    iziToast.error({
                        title: 'Gagal',
                        message: message,
                        position: 'topRight'
                    });
                })
                .finally(() => {
                    isSavingOrder = false;
                    btn.prop('disabled', false).html(originalHtml);
                });
        }

        // UPDATED: "Selesaikan Pesanan" button — now just locks (status → 3)
        function completeOrder() {
            if (!receiving_id) {
                iziToast.warning({
                    title: 'Peringatan',
                    message: 'ID Penerimaan tidak ditemukan!',
                    position: 'topRight'
                });
                return;
            }

            if (!ordersid) {
                iziToast.warning({
                    title: 'Peringatan',
                    message: 'ID Pesanan tidak ditemukan!',
                    position: 'topRight'
                });
                return;
            }

            Swal.fire({
                title: 'Selesaikan Penerimaan Pesanan?',
                text: 'Pastikan seluruh faktur dan barang sudah diperiksa dengan benar. Setelah diselesaikan, data penerimaan ini akan dikunci.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#059669',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Selesaikan',
                cancelButtonText: 'Batal',
                reverseButtons: true
            }).then((result) => {
                if (!result.isConfirmed) return;

                Swal.fire({
                    title: 'Menyelesaikan...',
                    text: 'Sedang memproses penyelesaian penerimaan...',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                axios.post("{{ route('receiving.completeOrder') }}", {
                    receivingid: receiving_id,
                    orderid: ordersid,
                }, {
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                })
                    .then(res => {
                        if (res.data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Berhasil',
                                text: res.data.message ?? 'Pesanan Berhasil Diselesaikan',
                                confirmButtonColor: '#059669',
                                confirmButtonText: 'OK'
                            }).then(() => {
                                window.location.href = "{{ route('receiving.index') }}";
                            });
                        }
                    })
                    .catch(err => {
                        let message = 'Gagal menyelesaikan pesanan';
                        if (err.response?.data?.message) {
                            message = err.response.data.message;
                        }
                        Swal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: message,
                            confirmButtonColor: '#059669'
                        });
                    });
            });
        }

        // Helper: disable inputs when order is locked (status = 3)
        function disableFormForLockedOrder() {
            const inputs = document.querySelectorAll(
                '#searchWrapper input, #searchWrapper select, #searchWrapper textarea, #checkout_detail input');
            inputs.forEach(input => {
                input.disabled = true;
            });

            // Disable buttons
            const addBtn = document.querySelector('[onclick="addItem()"]');
            if (addBtn) addBtn.disabled = true;
            const saveBtn = document.getElementById('btnSaveDraft') || document.querySelector('[onclick*="saveOrder"]');
            if (saveBtn) saveBtn.disabled = true;
        }

        let searchMedicineTableTimeout = null;
        function filterOrderItemsTable(keyword) {
            clearTimeout(searchMedicineTableTimeout);
            searchMedicineTableTimeout = setTimeout(() => {
                if (orderItemsTable) {
                    orderItemsTable.ajax.reload(null, false);
                }
            }, 250);
        }

        let itemsTable;

        function loadItems(transactionId) {

            if (!orderItemsTable) {
                console.warn('DataTable belum siap');
                return;
            }

            ordersid = transactionId;

            document.getElementById('searchDropdown').style.display = 'none';
            document.getElementById('searchInput').value = orderscode;


            orderItemsTable.ajax.reload(null, false);
        }


        // Count Due
        function count_due() {

            if ((invoice_payment.value || '').trim().toUpperCase() === 'TUNAI') {
                invoice_times.value = '0';
                invoice_due.value = invoice_date.value || '';
                return;
            }

            const days = parseInt(invoice_times.value);
            const baseDateValue = invoice_date.value;

            if (isNaN(days) || days < 0 || !baseDateValue) {
                invoice_due.value = '';
                return;
            }

            const dueDate = new Date(baseDateValue);
            dueDate.setDate(dueDate.getDate() + days);

            const yyyy = dueDate.getFullYear();
            const mm = String(dueDate.getMonth() + 1).padStart(2, '0');
            const dd = String(dueDate.getDate()).padStart(2, '0');

            invoice_due.value = `${yyyy}-${mm}-${dd}`;
        }

        function syncPaymentTerms() {
            const isCash = (invoice_payment.value || '').trim().toUpperCase() === 'TUNAI';
            if (isCash) {
                if (!invoice_times.disabled && invoice_times.value !== '0') {
                    supplierCreditTime = invoice_times.value;
                }
                invoice_times.value = '0';
                invoice_times.disabled = true;
                invoice_times.classList.add('bg-gray-100', 'text-gray-500', 'cursor-not-allowed');
                count_due();
            } else {
                if (invoice_times.disabled) {
                    invoice_times.value = supplierCreditTime;
                }
                invoice_times.disabled = false;
                invoice_times.classList.remove('bg-gray-100', 'text-gray-500', 'cursor-not-allowed');
                count_due();
            }
        }

        $('#invoice_payment').on('change select2:select select2:clear', syncPaymentTerms);
        invoice_date.addEventListener('change', count_due);
        invoice_times.addEventListener('input', () => {
            if ((invoice_payment.value || '').trim().toUpperCase() !== 'TUNAI') {
                supplierCreditTime = invoice_times.value;
                count_due();
            }
        });
        // // Count Items Left
        // function count_itemsleft() {
        //     const qtyOrder = parseFloat(document.getElementById('qty').value) || 0;
        //     const input = document.getElementById('qty_received');
        //     let value = parseFloat(input.value) || 0;

        //     if (value > qtyOrder) {
        //         input.value = qtyOrder;
        //     }

        //     if (value < 0) {
        //         input.value = 0;
        //     }
        // }

        // ENTER REDIRECTION AND SUBMIT
        document.getElementById('qty_received').addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                itemPriceInput.focus();
            }
            const qtyOrder = parseFloat(document.getElementById('qty').value) || 0;
            const input = document.getElementById('qty_received');
            let value = parseFloat(input.value) || 0;

            if (value > qtyOrder) {
                input.value = qtyOrder;
                counttotal();
            }

            if (value < 0) {
                input.value = 0;
            }
        });

        $("#invoice_payment").on("select2:select", () => {
            setTimeout(() => $("#invoice_number").focus(), 100);
        });

        $("#items").on("select2:select", () => {
            setTimeout(() => $("#location").focus(), 100);
        });

        $("#location").on("select2:select", () => {
            setTimeout(() => $("#status").focus(), 100);
        });
        discount.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                etalase.focus();
            }
        });
        etalase.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                itemlocation.focus();
            }
        });
        itemlocation.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                itemstatus.focus();
            }
        });
        itemstatus.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                e.preventDefault();
                addItem();
            }
        });
        invoice_number.addEventListener('input', function () {
            this.removeAttribute('aria-invalid');
            confirmedInvoiceWarningKey = '';
            syncActiveDraftFakturSummary();
        });
        invoice_number.addEventListener('change', syncActiveDraftFakturSummary);
        invoice_number.addEventListener('blur', function () {
            if (!isInvoiceWarningDialogOpen && !(typeof Swal !== 'undefined' && Swal.isVisible())) {
                ensureInvoiceNumberWarningConfirmed({ moveFocusOnProceed: false });
            }
        });
        invoice_number.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                e.preventDefault();
                setTimeout(() => {
                    ensureInvoiceNumberWarningConfirmed({ moveFocusOnProceed: true });
                }, 20);
            }
        });
        invoice_date.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                invoice_times.focus();
            }
        });
        invoice_times.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                document.getElementById('print_faktur').focus();
            }
        });
        batch.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                discount.focus();
            }
        });
        discount.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                extra_discount.focus();
            }
        });
        extra_discount.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                expired_date.focus();
            }
        });
        expired_date.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                itemstatus.focus();
            }
        });
        etalase.addEventListener('keydown', function (e) {
            if (e.key == 'Enter') {
                location.focus();
            }
        });

        function printReceiving() {
            if (!receiving_id) {
                iziToast.error({
                    title: 'Error',
                    message: 'Data penerimaan belum ada',
                    position: 'topRight'
                });
                return;
            }

            // Validasi ketat: Cegah cetak jika belum ada faktur/barang yang di "Simpan Draft"
            if (!hasSavedDraft) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Peringatan',
                    text: 'Belum ada faktur atau barang yang di "Simpan Draft". Silakan klik tombol "Simpan Draft" terlebih dahulu sebelum mencetak.',
                    confirmButtonColor: '#2563eb',
                    confirmButtonText: 'Mengerti'
                });
                return;
            }

            const printTarget = (typeof ordersid !== 'undefined' && ordersid) ? ordersid : receiving_id;
            const url = `/receiving/print/${printTarget}`;
            window.open(url, '_blank');
        }

        async function cancelConsolidation(orderId) {
            const result = await Swal.fire({
                title: 'Batalkan Pemindahan Item?',
                text: 'Kuantitas pesanan yang digabungkan akan dikembalikan ke BPBA asal.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Ya, Batalkan',
                cancelButtonText: 'Kembali'
            });

            if (!result.isConfirmed) return;

            try {
                const response = await fetch('{{ route('orders-tracking.cancel-consolidation') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ order_id: orderId })
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || (data.errors ? Object.values(data.errors).flat().join(' ') : 'Gagal membatalkan konsolidasi.'));

                await Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: data.message,
                    confirmButtonColor: '#2563eb'
                });
                window.location.href = data.redirect || '{{ route('orders-tracking.index') }}';
            } catch (error) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: error.message,
                    confirmButtonColor: '#2563eb'
                });
            }
        }
    </script>


@endsection

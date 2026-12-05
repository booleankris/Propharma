@extends('layouts.app')

@section('title', 'Master Data Pasien')

@section('style')
    <link rel="stylesheet" href="{{ asset('templates/library/datatables/media/css/jquery.dataTables.min.css') }}">
    <link rel="stylesheet" href="{{ asset('templates/library/izitoast/dist/css/iziToast.min.css') }}">

    <style>
        .ui-page {
            --ui-text: #0f172a;
            --ui-text-muted: #64748b;
            --ui-text-soft: #94a3b8;
            --ui-border: #e2e8f0;
            --ui-border-strong: #cbd5e1;
            --ui-surface: #ffffff;
            --ui-surface-muted: #f8fafc;
            --ui-accent: #0f172a;
            --ui-primary: #0284c7;
        }

        .ui-card {
            background: var(--ui-surface);
            border: 1px solid var(--ui-border);
            border-radius: 18px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
        }

        /* Header & Actions */
        .ui-header {
            display: flex;
            flex-direction: column;
            gap: 14px;
            padding: 18px 22px;
            margin-bottom: 16px;
        }

        .ui-header-main {
            display: flex;
            align-items: center;
            gap: 14px;
            min-width: 0;
        }

        .ui-icon-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 46px;
            height: 46px;
            flex-shrink: 0;
            border: 1px solid #bae6fd;
            border-radius: 14px;
            background: #f0f9ff;
            color: #0284c7;
        }

        .ui-title {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            line-height: 1.25;
            color: var(--ui-text);
            letter-spacing: -0.01em;
        }

        .ui-subtitle {
            margin: 3px 0 0;
            font-size: 12.5px;
            line-height: 1.45;
            color: var(--ui-text-muted);
        }

        .ui-header-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        /* Buttons */
        .ui-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            height: 38px;
            padding: 0 14px;
            border-radius: 11px;
            border: 1px solid transparent;
            font-size: 12.5px;
            font-weight: 600;
            line-height: 1;
            white-space: nowrap;
            text-decoration: none;
            cursor: pointer;
            transition: background-color .15s ease, border-color .15s ease, color .15s ease, transform .1s ease;
        }

        .ui-btn:focus-visible {
            outline: 2px solid #0284c7;
            outline-offset: 2px;
        }

        .ui-btn:disabled {
            opacity: .5;
            cursor: not-allowed;
        }

        .ui-btn--primary {
            background: var(--ui-accent);
            border-color: var(--ui-accent);
            color: #ffffff;
        }

        .ui-btn--primary:hover:not(:disabled) {
            background: #1e293b;
            border-color: #1e293b;
        }

        .ui-btn--secondary {
            background: var(--ui-surface);
            border-color: var(--ui-border);
            color: #334155;
        }

        .ui-btn--secondary:hover:not(:disabled) {
            background: var(--ui-surface-muted);
            border-color: var(--ui-border-strong);
            color: var(--ui-text);
        }

        .ui-btn--danger {
            background: var(--ui-surface);
            border-color: var(--ui-border);
            color: #64748b;
        }

        .ui-btn--danger:hover:not(:disabled) {
            background: #fef2f2;
            border-color: #fecaca;
            color: #dc2626;
        }

        /* Export partial compatibility override */
        .ui-header-actions a[href*="export"] {
            margin-left: 0 !important;
            height: 38px;
            border-radius: 11px;
            padding: 0 14px;
        }

        /* KPI Strip */
        .ui-kpi-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }

        .ui-kpi-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 14px 16px;
            background: var(--ui-surface);
            border: 1px solid var(--ui-border);
            border-radius: 15px;
            text-align: left;
            transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease;
        }

        button.ui-kpi-card {
            cursor: pointer;
        }

        button.ui-kpi-card:hover {
            border-color: var(--ui-border-strong);
            background: #fcfdff;
        }

        button.ui-kpi-card.is-active {
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, .1);
        }

        .ui-kpi-label {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--ui-text-muted);
        }

        .ui-kpi-value {
            margin-top: 3px;
            font-size: 20px;
            font-weight: 700;
            line-height: 1.15;
            color: var(--ui-text);
            font-variant-numeric: tabular-nums;
        }

        .ui-kpi-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 10px;
            flex-shrink: 0;
        }

        /* Split Grid */
        .ui-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 18px;
            align-items: start;
        }

        /* Toolbar & Filters */
        .ui-toolbar {
            display: flex;
            flex-direction: column;
            gap: 12px;
            padding: 16px 20px;
            border-bottom: 1px solid #f1f5f9;
        }

        .ui-toolbar-top {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .ui-toolbar-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        .ui-segmented {
            display: inline-flex;
            padding: 3px;
            background: #f1f5f9;
            border: 1px solid var(--ui-border);
            border-radius: 11px;
            gap: 2px;
        }

        .ui-seg-btn {
            border: 0;
            background: transparent;
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            transition: all .15s ease;
        }

        .ui-seg-btn:hover {
            color: var(--ui-text);
        }

        .ui-seg-btn.is-active {
            background: #ffffff;
            color: var(--ui-text);
            box-shadow: 0 1px 2px rgba(15, 23, 42, .08);
        }

        .ui-search-wrap {
            position: relative;
            flex: 1 1 220px;
            min-width: 200px;
        }

        .ui-search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            width: 15px;
            height: 15px;
            transform: translateY(-50%);
            color: var(--ui-text-soft);
            pointer-events: none;
        }

        .ui-search-clear {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            width: 24px;
            height: 24px;
            border-radius: 999px;
            border: 0;
            background: #e2e8f0;
            color: #475569;
            display: none;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 12px;
        }

        .ui-search-clear.is-visible {
            display: inline-flex;
        }

        /* Table */
        .ui-table-scroll {
            overflow-x: auto;
            max-width: 100%;
        }

        .ui-table-scroll:focus-visible {
            outline: 2px solid #0284c7;
            outline-offset: -2px;
        }

        #table-data {
            width: 100% !important;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 13px;
            color: #334155;
        }

        #table-data thead th {
            position: sticky;
            top: 0;
            z-index: 1;
            padding: 11px 14px;
            background: #f8fafc;
            border-bottom: 1px solid var(--ui-border);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: var(--ui-text-muted);
            white-space: nowrap;
        }

        #table-data tbody td {
            padding: 12px 14px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        #table-data tbody tr {
            cursor: pointer;
            transition: background-color .12s ease;
        }

        #table-data tbody tr:hover {
            background: #f8fafc;
        }

        #table-data tbody tr.is-selected {
            background: #eff6ff !important;
        }

        #table-data tbody tr.is-selected td:first-child {
            box-shadow: inset 3px 0 0 #0284c7;
        }

        /* Status & Cell Pills */
        .ui-status-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 600;
            border: 1px solid transparent;
            cursor: pointer;
            transition: transform .1s ease, filter .15s ease;
            white-space: nowrap;
        }

        .ui-status-btn:hover {
            filter: brightness(0.96);
        }

        .ui-status-btn.is-active {
            background: #ecfdf5;
            color: #047857;
            border-color: #a7f3d0;
        }

        .ui-status-btn.is-inactive {
            background: #fff1f2;
            color: #be123c;
            border-color: #fecdd3;
        }

        .ui-status-dot {
            width: 6px;
            height: 6px;
            border-radius: 999px;
            background: currentColor;
        }

        .ui-avatar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: #f1f5f9;
            color: #334155;
            font-size: 11.5px;
            font-weight: 700;
            flex-shrink: 0;
            border: 1px solid #e2e8f0;
        }

        .ui-code-badge {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 7px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 11px;
            font-weight: 600;
            color: #334155;
        }

        .ui-icon-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            border-radius: 9px;
            border: 1px solid var(--ui-border);
            background: #ffffff;
            color: #64748b;
            cursor: pointer;
            transition: all .15s ease;
        }

        .ui-icon-btn:hover {
            background: #f8fafc;
            border-color: var(--ui-border-strong);
            color: var(--ui-text);
        }

        .ui-icon-btn--danger:hover {
            background: #fef2f2;
            border-color: #fecaca;
            color: #dc2626;
        }

        /* Form Inputs */
        .ui-card-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 16px 20px;
            border-bottom: 1px solid #f1f5f9;
        }

        .ui-card-title {
            margin: 0;
            font-size: 14px;
            font-weight: 700;
            color: var(--ui-text);
        }

        .ui-card-subtitle {
            margin: 2px 0 0;
            font-size: 12px;
            color: var(--ui-text-muted);
        }

        .ui-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 999px;
            border: 1px solid var(--ui-border);
            background: #f8fafc;
            font-size: 11px;
            font-weight: 600;
            color: #475569;
            white-space: nowrap;
        }

        .ui-badge--edit {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #0369a1;
        }

        .ui-label {
            display: block;
            margin-bottom: 5px;
            font-size: 12px;
            font-weight: 600;
            color: #334155;
        }

        .ui-input,
        .ui-textarea {
            width: 100%;
            padding: 0 12px;
            border: 1px solid var(--ui-border);
            border-radius: 11px;
            background: var(--ui-surface);
            font-size: 13px;
            color: var(--ui-text);
            transition: border-color .15s ease, box-shadow .15s ease;
        }

        .ui-input {
            height: 38px;
        }

        .ui-textarea {
            padding: 9px 12px;
            min-height: 68px;
            resize: vertical;
        }

        .ui-input:focus-visible,
        .ui-textarea:focus-visible {
            outline: none;
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, .14);
        }

        :is(.ui-input:user-invalid, .ui-input.user-invalid-fallback, .ui-textarea:user-invalid, .ui-textarea.user-invalid-fallback) {
            border-color: #dc2626;
            background: #fef2f2;
        }

        /* Segmented status radio */
        .ui-radio-group {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
        }

        .ui-radio-card {
            position: relative;
        }

        .ui-radio-card input {
            position: absolute;
            clip-path: inset(50%);
            width: 1px;
            height: 1px;
            overflow: hidden;
        }

        .ui-radio-label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 38px;
            border: 1px solid var(--ui-border);
            border-radius: 11px;
            background: #f8fafc;
            font-size: 12.5px;
            font-weight: 600;
            color: #64748b;
            cursor: pointer;
            transition: all .15s ease;
        }

        .ui-radio-card input:focus-visible + .ui-radio-label {
            outline: 2px solid #0284c7;
            outline-offset: 2px;
        }

        .ui-radio-card input[value="1"]:checked + .ui-radio-label {
            background: #ecfdf5;
            border-color: #6ee7b7;
            color: #047857;
        }

        .ui-radio-card input[value="0"]:checked + .ui-radio-label {
            background: #fff1f2;
            border-color: #fda4af;
            color: #be123c;
        }

        /* DataTables footer */
        #table-data_wrapper .dt-bottom {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 14px 20px;
            border-top: 1px solid #f1f5f9;
        }

        #table-data_wrapper .dataTables_info {
            padding: 0 !important;
            font-size: 12px;
            color: var(--ui-text-muted);
        }

        #table-data_wrapper .dataTables_paginate {
            padding: 0 !important;
        }

        #table-data_wrapper .dataTables_paginate .paginate_button {
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            min-width: 30px;
            margin-left: 4px !important;
            padding: 4px 10px !important;
            border: 1px solid var(--ui-border) !important;
            border-radius: 9px !important;
            background: #ffffff !important;
            color: #475569 !important;
            font-size: 12px !important;
            font-weight: 600;
            cursor: pointer;
        }

        #table-data_wrapper .dataTables_paginate .paginate_button.current,
        #table-data_wrapper .dataTables_paginate .paginate_button.current:hover {
            background: var(--ui-accent) !important;
            border-color: var(--ui-accent) !important;
            color: #ffffff !important;
        }

        #table-data_wrapper .dataTables_paginate .paginate_button.disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .visually-hidden {
            position: absolute !important;
            clip-path: inset(50%) !important;
            overflow: hidden !important;
            width: 1px !important;
            height: 1px !important;
            margin: -1px !important;
            padding: 0 !important;
            border: 0 !important;
            white-space: nowrap !important;
        }

        @media (min-width: 768px) {
            .ui-header {
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
            }

            .ui-kpi-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        @media (min-width: 1024px) {
            .ui-grid {
                grid-template-columns: minmax(0, 1.85fr) minmax(320px, 1fr);
            }

            .ui-sticky-form {
                position: sticky;
                top: 18px;
            }
        }
    </style>
@endsection

@section('content')
    <section class="section px-4 pb-8 ui-page">
        <div class="section-body">

            {{-- Header --}}
            <div class="ui-card ui-header">
                <div class="ui-header-main">
                    <div class="ui-icon-box" aria-hidden="true">
                        <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <div>
                        <h1 class="ui-title">Master Data Pasien</h1>
                        <p class="ui-subtitle">
                            Kelola direktori pasien, status aktif, nomor kontak, serta pantau riwayat transaksi pasien.
                        </p>
                    </div>
                </div>
                <div class="ui-header-actions">
                    <a href="{{ route('master.patient-transactions.index') }}" class="ui-btn ui-btn--secondary">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                        Kunjungan Pasien
                    </a>
                    <a href="{{ route('master.patient-medicine-cards.index') }}" class="ui-btn ui-btn--secondary">
                        Kartu Obat
                    </a>
                    @include('master.partials.export-button', ['type' => 'patients'])
                </div>
            </div>

            {{-- KPI Summary --}}
            <div class="ui-kpi-grid" aria-label="Ringkasan Data Pasien">
                <button type="button" class="ui-kpi-card is-active" data-filter-status="all" aria-pressed="true">
                    <div>
                        <div class="ui-kpi-label">Total Pasien</div>
                        <div id="kpiTotal" class="ui-kpi-value">{{ number_format($summary['total'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                    <span class="ui-kpi-pill bg-slate-100 text-slate-600" aria-hidden="true">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                    </span>
                </button>

                <button type="button" class="ui-kpi-card" data-filter-status="1" aria-pressed="false">
                    <div>
                        <div class="ui-kpi-label">Pasien Aktif</div>
                        <div id="kpiActive" class="ui-kpi-value text-emerald-700">{{ number_format($summary['active'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                    <span class="ui-kpi-pill bg-emerald-50 text-emerald-600" aria-hidden="true">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </span>
                </button>

                <button type="button" class="ui-kpi-card" data-filter-status="0" aria-pressed="false">
                    <div>
                        <div class="ui-kpi-label">Non-Aktif</div>
                        <div id="kpiInactive" class="ui-kpi-value text-rose-700">{{ number_format($summary['inactive'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                    <span class="ui-kpi-pill bg-rose-50 text-rose-600" aria-hidden="true">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                        </svg>
                    </span>
                </button>

                <div class="ui-kpi-card">
                    <div>
                        <div class="ui-kpi-label">Memiliki Transaksi</div>
                        <div id="kpiWithTx" class="ui-kpi-value text-sky-700">{{ number_format($summary['with_tx'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                    <span class="ui-kpi-pill bg-sky-50 text-sky-600" aria-hidden="true">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                    </span>
                </div>
            </div>

            {{-- Main Content --}}
            <div class="ui-grid">

                {{-- Table Card --}}
                <div class="ui-card overflow-hidden">
                    <search class="ui-toolbar" aria-label="Filter dan pencarian pasien">
                        <div class="ui-toolbar-top">
                            <div>
                                <h2 id="patient-table-heading" class="ui-card-title">Daftar Pasien</h2>
                                <p class="ui-card-subtitle">Klik baris pasien untuk mengubah data di panel sebelah kanan.</p>
                            </div>
                            <span id="rowBadge" class="ui-badge">0 data</span>
                        </div>

                        <div class="ui-toolbar-controls">
                            <div class="ui-segmented" role="group" aria-label="Filter status pasien">
                                <button type="button" class="ui-seg-btn is-active" data-status-pill="all">Semua</button>
                                <button type="button" class="ui-seg-btn" data-status-pill="1">Aktif</button>
                                <button type="button" class="ui-seg-btn" data-status-pill="0">Non-Aktif</button>
                            </div>

                            <div class="ui-search-wrap">
                                <label for="searchInput" class="visually-hidden">Cari nama, kode, telepon, atau kota pasien</label>
                                <svg class="ui-search-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                                </svg>
                                <input id="searchInput" type="search" class="ui-input" style="padding-left: 34px; padding-right: 32px;"
                                    placeholder="Cari nama, kode, HP, atau kota..." autocomplete="off" autocorrect="off"
                                    autocapitalize="none" spellcheck="false">
                                <button type="button" id="clearSearch" class="ui-search-clear" aria-label="Bersihkan pencarian">&times;</button>
                            </div>

                            <div class="flex items-center gap-1.5 text-xs text-slate-500">
                                <label for="pageLengthSelect" class="font-medium">Tampil</label>
                                <select id="pageLengthSelect" class="ui-input" style="width: auto; height: 34px; padding: 0 10px;">
                                    <option value="10">10</option>
                                    <option value="25" selected>25</option>
                                    <option value="50">50</option>
                                    <option value="100">100</option>
                                </select>
                            </div>
                        </div>
                    </search>

                    <div class="ui-table-scroll" tabindex="0" role="region" aria-labelledby="patient-table-heading">
                        <table id="table-data">
                            <thead>
                                <tr>
                                    <th style="width: 48px; text-align: center;">#</th>
                                    <th style="width: 96px;">Kode</th>
                                    <th>Pasien</th>
                                    <th>Kontak &amp; Alamat</th>
                                    <th style="width: 98px; text-align: center;">Kunjungan</th>
                                    <th style="width: 112px; text-align: center;">Status</th>
                                    <th style="width: 88px; text-align: center;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

                {{-- Form Card --}}
                <div class="ui-card ui-sticky-form overflow-hidden">
                    <div class="ui-card-head">
                        <div>
                            <h2 id="formTitle" class="ui-card-title">Tambah Pasien Baru</h2>
                            <p id="formSubtitle" class="ui-card-subtitle">Kode pasien dibuat otomatis saat disimpan.</p>
                        </div>
                        <span id="modeBadge" class="ui-badge">Baru</span>
                    </div>

                    <div id="editContextBanner" class="hidden mx-5 mt-4 rounded-xl border border-sky-200 bg-sky-50/70 p-3 text-xs text-slate-700">
                        <div class="flex items-center justify-between gap-2">
                            <span id="editContextTitle" class="font-semibold text-sky-900"></span>
                            <span id="editContextTx" class="rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-sky-700 border border-sky-200"></span>
                        </div>
                        <p id="editContextNote" class="mt-1 text-[11px] text-slate-500"></p>
                    </div>

                    <div id="formErrorBox" role="alert" class="hidden mx-5 mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700"></div>

                    <form id="patientForm" action="{{ route('patients.store') }}" method="POST" class="p-5 space-y-3.5" aria-labelledby="formTitle" autocomplete="off">
                        @csrf
                        <input type="hidden" id="patient_id" name="id">

                        <div>
                            <label for="codePreview" class="ui-label">Kode Pasien</label>
                            <input type="text" id="codePreview" class="ui-input bg-slate-50 text-slate-500 font-mono" value="Otomatis (PT...)" readonly>
                        </div>

                        <div>
                            <label for="name" class="ui-label">Nama Lengkap <span class="text-rose-500" aria-hidden="true">*</span></label>
                            <input type="text" id="name" name="name" class="ui-input" required maxlength="255"
                                placeholder="Contoh: Ny. Siti Aminah" autocomplete="name" enterkeyhint="next"
                                data-error="name-error">
                            <div id="name-error" class="hidden mt-1 text-[11px] text-rose-600">Nama pasien wajib diisi.</div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="phone" class="ui-label">No. Telepon / WA</label>
                                <input type="tel" id="phone" name="phone" class="ui-input" maxlength="50"
                                    inputmode="tel" autocomplete="tel" autocorrect="off" autocapitalize="none"
                                    placeholder="0812xxxxxxxx" enterkeyhint="next">
                            </div>
                            <div>
                                <label for="birth" class="ui-label">Tanggal Lahir</label>
                                <input type="date" id="birth" name="birth" class="ui-input" autocomplete="bday" enterkeyhint="next">
                                <p id="agePreview" class="mt-1 text-[11px] text-slate-400">Opsional, dipakai hitung usia.</p>
                            </div>
                        </div>

                        <div>
                            <label for="city" class="ui-label">Kota / Kabupaten</label>
                            <input type="text" id="city" name="city" class="ui-input" maxlength="100"
                                autocomplete="address-level2" placeholder="Contoh: Samarinda" enterkeyhint="next">
                        </div>

                        <div>
                            <label for="address" class="ui-label">Alamat Lengkap</label>
                            <textarea id="address" name="address" rows="2" class="ui-textarea" maxlength="255"
                                autocomplete="street-address" placeholder="Nama jalan, nomor rumah, RT/RW..."></textarea>
                        </div>

                        <fieldset class="pt-1">
                            <legend class="ui-label">Status Pasien</legend>
                            <div class="ui-radio-group">
                                <div class="ui-radio-card">
                                    <input type="radio" id="status_active" name="status" value="1" checked>
                                    <label for="status_active" class="ui-radio-label">
                                        <span class="ui-status-dot bg-emerald-500"></span>
                                        Aktif
                                    </label>
                                </div>
                                <div class="ui-radio-card">
                                    <input type="radio" id="status_inactive" name="status" value="0">
                                    <label for="status_inactive" class="ui-radio-label">
                                        <span class="ui-status-dot bg-rose-500"></span>
                                        Non-Aktif
                                    </label>
                                </div>
                            </div>
                        </fieldset>

                        <div class="pt-3 border-t border-slate-100 space-y-2">
                            <button type="submit" id="submitBtn" class="ui-btn ui-btn--primary w-full">
                                <span id="submitLabel">Simpan Pasien</span>
                            </button>

                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" id="cancelEditBtn" class="ui-btn ui-btn--secondary">Batal</button>
                                <button type="button" id="deleteBtn" class="ui-btn ui-btn--danger" disabled>Hapus</button>
                            </div>
                        </div>

                        <p class="text-[11px] text-slate-400 text-center pt-1">
                            Tekan <kbd class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[10px]">Esc</kbd> untuk reset form
                        </p>
                    </form>
                </div>

            </div>
        </div>
    </section>
@endsection

@section('scripts')
    <script src="{{ asset('templates/library/datatables/media/js/jquery.dataTables.min.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    <script src="{{ asset('templates/library/izitoast/dist/js/iziToast.min.js') }}"></script>
    <script src="https://unpkg.com/sweetalert/dist/sweetalert.min.js"></script>

    <script>
        let tableData;
        let currentStatusFilter = 'all';
        let selectedPatient = null;

        const form = document.getElementById('patientForm');
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const routes = {
            index: @json(route('patients.index')),
            store: @json(route('patients.store')),
            base: @json(url('patients')),
        };

        function escapeHtml(value) {
            if (value === null || value === undefined) return '';
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function cleanField(value) {
            if (value === null || value === undefined) return '';
            const trimmed = String(value).trim();
            return trimmed === '-' ? '' : trimmed;
        }

        function initials(name) {
            const cleaned = cleanField(name).replace(/^(tn|ny|nn|an|by)\.?\s+/i, '');
            const parts = cleaned.split(/\s+/).filter(Boolean);
            if (!parts.length) return 'PS';
            if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
            return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
        }

        function formatBirthMeta(rawBirth) {
            const val = cleanField(rawBirth);
            if (!val) return { dateText: '', ageText: '' };

            const match = val.match(/^(\d{4})-(\d{2})-(\d{2})/);
            if (!match) {
                return { dateText: val, ageText: '' };
            }

            const y = Number(match[1]);
            const m = Number(match[2]);
            const d = Number(match[3]);
            const dt = new Date(y, m - 1, d);
            if (Number.isNaN(dt.getTime())) {
                return { dateText: val, ageText: '' };
            }

            const now = new Date();
            let age = now.getFullYear() - y;
            const mDiff = now.getMonth() - (m - 1);
            if (mDiff < 0 || (mDiff === 0 && now.getDate() < d)) {
                age--;
            }

            const formatted = dt.toLocaleDateString('id-ID', {
                day: '2-digit',
                month: 'short',
                year: 'numeric'
            });

            return {
                dateText: formatted,
                ageText: age >= 0 && age <= 120 ? age + ' th' : ''
            };
        }

        function toast(type, message) {
            iziToast[type]({
                title: type === 'success' ? 'Berhasil' : (type === 'warning' ? 'Perhatian' : 'Gagal'),
                message: message,
                position: 'topRight',
                timeout: 3200,
                progressBar: true,
            });
        }

        function updateKpis(summary) {
            if (!summary) return;
            $('#kpiTotal').text(Number(summary.total || 0).toLocaleString('id-ID'));
            $('#kpiActive').text(Number(summary.active || 0).toLocaleString('id-ID'));
            $('#kpiInactive').text(Number(summary.inactive || 0).toLocaleString('id-ID'));
            $('#kpiWithTx').text(Number(summary.with_tx || 0).toLocaleString('id-ID'));
        }

        function setStatusFilter(status) {
            currentStatusFilter = String(status);

            document.querySelectorAll('[data-status-pill]').forEach((btn) => {
                btn.classList.toggle('is-active', btn.dataset.statusPill === currentStatusFilter);
            });

            document.querySelectorAll('[data-filter-status]').forEach((card) => {
                const active = card.dataset.filterStatus === currentStatusFilter;
                card.classList.toggle('is-active', active);
                card.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            tableData.ajax.reload();
        }

        function updateAgePreview() {
            const val = document.getElementById('birth').value;
            const meta = formatBirthMeta(val);
            document.getElementById('agePreview').textContent = meta.ageText
                ? `Usia perkiraan: ${meta.ageText} (${meta.dateText})`
                : 'Opsional, dipakai hitung usia.';
        }

        function showFormErrors(messages) {
            const box = document.getElementById('formErrorBox');
            if (!messages || !messages.length) {
                box.classList.add('hidden');
                box.innerHTML = '';
                return;
            }
            box.innerHTML = messages.map((m) => `<div>&bull; ${escapeHtml(m)}</div>`).join('');
            box.classList.remove('hidden');
        }

        function fillForm(row) {
            selectedPatient = row;
            showFormErrors([]);

            $('#patient_id').val(row.id);
            $('#codePreview').val(row.code || '-');
            $('#name').val(cleanField(row.name));
            $('#phone').val(cleanField(row.phone));
            $('#city').val(cleanField(row.city));
            $('#address').val(cleanField(row.address));

            const rawBirth = cleanField(row.birth);
            const isoMatch = rawBirth.match(/^(\d{4}-\d{2}-\d{2})/);
            $('#birth').val(isoMatch ? isoMatch[1] : '');
            updateAgePreview();

            const statusVal = Number(row.status) === 1 ? '1' : '0';
            document.getElementById(statusVal === '1' ? 'status_active' : 'status_inactive').checked = true;

            $('#formTitle').text('Ubah Data Pasien');
            $('#formSubtitle').text('Perbarui profil atau status aktif pasien.');
            $('#modeBadge').text('Mode Ubah • ' + (row.code || '')).addClass('ui-badge--edit');
            $('#submitLabel').text('Simpan Perubahan');

            const txCount = Number(row.tx_count || 0);
            const banner = document.getElementById('editContextBanner');
            document.getElementById('editContextTitle').textContent = cleanField(row.name);
            document.getElementById('editContextTx').textContent = txCount > 0 ? `${txCount} transaksi` : 'Belum ada transaksi';
            document.getElementById('editContextNote').textContent = txCount > 0
                ? 'Pasien memiliki riwayat transaksi; hapus dinonaktifkan, gunakan status Non-Aktif.'
                : 'Pasien belum memiliki transaksi dan dapat dihapus permanen bila perlu.';
            banner.classList.remove('hidden');

            const delBtn = document.getElementById('deleteBtn');
            delBtn.disabled = false;
            delBtn.title = txCount > 0 ? 'Pasien memiliki riwayat transaksi' : 'Hapus data pasien';

            $('#name').trigger('focus');
        }

        function resetForm() {
            selectedPatient = null;
            form.reset();
            showFormErrors([]);

            $('#patient_id').val('');
            $('#codePreview').val('Otomatis (PT...)');
            document.getElementById('status_active').checked = true;
            updateAgePreview();

            $('#formTitle').text('Tambah Pasien Baru');
            $('#formSubtitle').text('Kode pasien dibuat otomatis saat disimpan.');
            $('#modeBadge').text('Baru').removeClass('ui-badge--edit');
            $('#submitLabel').text('Simpan Pasien');
            document.getElementById('editContextBanner').classList.add('hidden');
            document.getElementById('deleteBtn').disabled = true;

            $('#table-data tbody tr').removeClass('is-selected');
        }

        function toggleStatus(id) {
            axios.patch(`${routes.base}/${id}/toggle-status`, {}, {
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                }
            }).then((res) => {
                toast('success', res.data.message || 'Status diperbarui.');
                if (selectedPatient && Number(selectedPatient.id) === Number(id)) {
                    const nextStatus = Number(res.data.status) === 1 ? '1' : '0';
                    document.getElementById(nextStatus === '1' ? 'status_active' : 'status_inactive').checked = true;
                    selectedPatient.status = Number(res.data.status);
                }
                tableData.ajax.reload(null, false);
            }).catch((err) => {
                toast('error', err.response?.data?.message || 'Gagal mengubah status pasien.');
            });
        }

        function deletePatient(id, name = '') {
            if (!id) return;

            swal({
                title: 'Hapus data pasien?',
                text: name ? `Pasien "${name}" akan dihapus permanen.` : 'Data pasien yang dihapus tidak dapat dikembalikan.',
                icon: 'warning',
                buttons: ['Batal', 'Ya, Hapus'],
                dangerMode: true,
            }).then((confirmed) => {
                if (!confirmed) return;

                axios.delete(`${routes.base}/${id}`, {
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    }
                }).then((res) => {
                    toast('success', res.data.message || 'Data pasien dihapus.');
                    if (selectedPatient && Number(selectedPatient.id) === Number(id)) {
                        resetForm();
                    }
                    tableData.ajax.reload(null, false);
                }).catch((err) => {
                    const msg = err.response?.data?.message || 'Gagal menghapus data pasien.';
                    if (err.response?.status === 422) {
                        swal('Tidak Dapat Dihapus', msg, 'info');
                    } else {
                        toast('error', msg);
                    }
                });
            });
        }

        window.delete_data = function(id) {
            deletePatient(id);
        };

        $(function () {
            tableData = $('#table-data').DataTable({
                processing: true,
                serverSide: true,
                searching: true,
                pageLength: 25,
                dom: '<"dt-top"t><"dt-bottom"ip>',
                ajax: {
                    url: routes.index,
                    data: function (d) {
                        d.status_filter = currentStatusFilter;
                    }
                },
                columns: [
                    {
                        data: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        className: 'text-center text-slate-400 font-medium',
                    },
                    {
                        data: 'code',
                        name: 'patients.code',
                        render: function (data) {
                            return `<span class="ui-code-badge">${escapeHtml(cleanField(data) || '—')}</span>`;
                        }
                    },
                    {
                        data: 'name',
                        name: 'patients.name',
                        render: function (data, type, row) {
                            const safeName = escapeHtml(cleanField(data) || 'Tanpa Nama');
                            const init = escapeHtml(initials(data));
                            const birthMeta = formatBirthMeta(row.birth);
                            const birthLine = birthMeta.dateText
                                ? `<div class="mt-0.5 text-[11px] text-slate-500">${escapeHtml(birthMeta.dateText)}${birthMeta.ageText ? ' <span class="text-sky-700 font-semibold">(' + escapeHtml(birthMeta.ageText) + ')</span>' : ''}</div>`
                                : '<div class="mt-0.5 text-[11px] text-slate-400">Tgl lahir belum diisi</div>';

                            return `
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="ui-avatar" aria-hidden="true">${init}</span>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-900 truncate max-w-[230px]" title="${safeName}">${safeName}</div>
                                        ${birthLine}
                                    </div>
                                </div>
                            `;
                        }
                    },
                    {
                        data: 'phone',
                        name: 'patients.phone',
                        orderable: false,
                        render: function (data, type, row) {
                            const phone = cleanField(row.phone);
                            const city = cleanField(row.city);
                            const address = cleanField(row.address);

                            const phoneBadge = phone
                                ? `<span class="inline-flex items-center gap-1 rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">${escapeHtml(phone)}</span>`
                                : '<span class="text-[11px] text-slate-400">No. HP belum ada</span>';

                            const locText = [city, address].filter(Boolean).join(' — ');
                            const locHtml = locText
                                ? `<div class="mt-1 text-[11.5px] text-slate-500 truncate max-w-[250px]" title="${escapeHtml(locText)}">${escapeHtml(locText)}</div>`
                                : '<div class="mt-1 text-[11px] text-slate-400">—</div>';

                            return `<div>${phoneBadge}${locHtml}</div>`;
                        }
                    },
                    {
                        data: 'tx_count',
                        name: 'tx_count',
                        searchable: false,
                        className: 'text-center',
                        render: function (data) {
                            const count = Number(data || 0);
                            if (count > 0) {
                                return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-50 text-sky-700 border border-sky-200 tabular-nums">${count.toLocaleString('id-ID')}x</span>`;
                            }
                            return '<span class="text-[11px] text-slate-400">Belum ada</span>';
                        }
                    },
                    {
                        data: 'status',
                        name: 'patients.status',
                        searchable: false,
                        className: 'text-center',
                        render: function (data, type, row) {
                            const active = Number(data) === 1;
                            return `
                                <button type="button"
                                    class="ui-status-btn js-toggle-status ${active ? 'is-active' : 'is-inactive'}"
                                    data-id="${Number(row.id)}"
                                    title="Klik untuk ubah status pasien">
                                    <span class="ui-status-dot"></span>
                                    ${active ? 'Aktif' : 'Non-Aktif'}
                                </button>
                            `;
                        }
                    },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        className: 'text-center',
                        render: function (data, type, row) {
                            return `
                                <div class="inline-flex items-center justify-center gap-1.5">
                                    <button type="button" class="ui-icon-btn js-row-edit" title="Edit pasien" aria-label="Edit ${escapeHtml(row.name)}">
                                        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </button>
                                    <button type="button" class="ui-icon-btn ui-icon-btn--danger js-row-delete" title="Hapus pasien" aria-label="Hapus ${escapeHtml(row.name)}">
                                        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            `;
                        }
                    }
                ],
                order: [],
                language: {
                    info: 'Menampilkan _START_–_END_ dari _TOTAL_ pasien',
                    infoEmpty: 'Belum ada data pasien',
                    infoFiltered: '(disaring dari _MAX_ total)',
                    zeroRecords: 'Tidak ada pasien yang cocok dengan filter',
                    processing: 'Memuat data pasien...',
                    paginate: {
                        first: 'Awal',
                        last: 'Akhir',
                        next: 'Lanjut',
                        previous: 'Kembali'
                    }
                }
            });

            tableData.on('xhr.dt', function (e, settings, json) {
                if (!json) return;
                $('#rowBadge').text((Number(json.recordsFiltered || 0)).toLocaleString('id-ID') + ' data');
                updateKpis(json.summary);
            });

            // Re-apply row highlight after redraw
            tableData.on('draw.dt', function () {
                if (!selectedPatient) return;
                $('#table-data tbody tr').each(function () {
                    const d = tableData.row(this).data();
                    if (d && Number(d.id) === Number(selectedPatient.id)) {
                        $(this).addClass('is-selected');
                    }
                });
            });

            // Search input with debounce
            let searchTimer = null;
            const searchInput = document.getElementById('searchInput');
            const clearSearchBtn = document.getElementById('clearSearch');

            searchInput.addEventListener('input', function () {
                const val = this.value;
                clearSearchBtn.classList.toggle('is-visible', val.length > 0);
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => {
                    tableData.search(val).draw();
                }, 260);
            });

            clearSearchBtn.addEventListener('click', function () {
                searchInput.value = '';
                clearSearchBtn.classList.remove('is-visible');
                tableData.search('').draw();
                searchInput.focus();
            });

            $('#pageLengthSelect').on('change', function () {
                tableData.page.len(Number(this.value || 25)).draw();
            });

            // Status filter clicks (toolbar pills + KPI cards)
            document.querySelectorAll('[data-status-pill]').forEach((btn) => {
                btn.addEventListener('click', () => setStatusFilter(btn.dataset.statusPill));
            });

            document.querySelectorAll('[data-filter-status]').forEach((card) => {
                card.addEventListener('click', () => setStatusFilter(card.dataset.filterStatus));
            });

            // Row clicks & inline buttons
            $('#table-data tbody').on('click', '.js-toggle-status', function (e) {
                e.stopPropagation();
                toggleStatus($(this).data('id'));
            });

            $('#table-data tbody').on('click', '.js-row-delete', function (e) {
                e.stopPropagation();
                const row = tableData.row($(this).closest('tr')).data();
                if (row) deletePatient(row.id, cleanField(row.name));
            });

            $('#table-data tbody').on('click', 'tr', function (e) {
                if ($(e.target).closest('button, a').length && !$(e.target).closest('.js-row-edit').length) {
                    return;
                }
                const row = tableData.row(this).data();
                if (!row) return;
                $('#table-data tbody tr').removeClass('is-selected');
                $(this).addClass('is-selected');
                fillForm(row);
            });

            // Form interactions
            document.getElementById('birth').addEventListener('change', updateAgePreview);
            document.getElementById('cancelEditBtn').addEventListener('click', resetForm);
            document.getElementById('deleteBtn').addEventListener('click', function () {
                if (selectedPatient) {
                    deletePatient(selectedPatient.id, cleanField(selectedPatient.name));
                }
            });

            // Non-intrusive client validation state fallback + IME-safe Enter handling
            const nameInput = document.getElementById('name');
            nameInput.addEventListener('blur', function () {
                const invalid = !this.value.trim();
                this.classList.toggle('user-invalid-fallback', invalid);
                this.setAttribute('aria-invalid', invalid ? 'true' : 'false');
                document.getElementById('name-error').classList.toggle('hidden', !invalid);
            });
            nameInput.addEventListener('input', function () {
                if (this.value.trim()) {
                    this.classList.remove('user-invalid-fallback');
                    this.setAttribute('aria-invalid', 'false');
                    document.getElementById('name-error').classList.add('hidden');
                }
            });

            const navOrder = ['name', 'phone', 'birth', 'city', 'address'];
            navOrder.forEach((id, idx) => {
                const el = document.getElementById(id);
                if (!el || el.tagName === 'TEXTAREA') return;
                el.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' && !e.isComposing) {
                        e.preventDefault();
                        const nextId = navOrder[idx + 1];
                        if (nextId) document.getElementById(nextId)?.focus();
                    }
                });
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && selectedPatient) {
                    resetForm();
                } else if ((e.metaKey || e.ctrlKey) && e.key === 'Enter' && !e.isComposing) {
                    if (form.contains(document.activeElement)) {
                        e.preventDefault();
                        form.requestSubmit();
                    }
                }
            });

            form.addEventListener('submit', function (e) {
                e.preventDefault();
                showFormErrors([]);

                if (!nameInput.value.trim()) {
                    nameInput.classList.add('user-invalid-fallback');
                    nameInput.setAttribute('aria-invalid', 'true');
                    document.getElementById('name-error').classList.remove('hidden');
                    nameInput.focus();
                    return;
                }

                const submitBtn = document.getElementById('submitBtn');
                if (submitBtn.disabled) return;

                const id = document.getElementById('patient_id').value;
                const url = id ? `${routes.base}/${id}` : routes.store;
                const formData = new FormData(form);
                if (id) {
                    formData.append('_method', 'PUT');
                }

                submitBtn.disabled = true;
                document.getElementById('submitLabel').textContent = 'Menyimpan...';

                axios.post(url, formData, {
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    }
                }).then((res) => {
                    toast('success', res.data.message || 'Data pasien berhasil disimpan.');
                    resetForm();
                    tableData.ajax.reload(null, false);
                }).catch((err) => {
                    if (err.response?.status === 422 && err.response.data?.errors) {
                        const msgs = Object.values(err.response.data.errors).flat();
                        showFormErrors(msgs);
                        toast('error', msgs[0] || 'Periksa kembali isian formulir.');
                    } else {
                        const msg = err.response?.data?.message || 'Gagal menyimpan data pasien.';
                        showFormErrors([msg]);
                        toast('error', msg);
                    }
                }).finally(() => {
                    submitBtn.disabled = false;
                    document.getElementById('submitLabel').textContent =
                        document.getElementById('patient_id').value ? 'Simpan Perubahan' : 'Simpan Pasien';
                });
            });
        });
    </script>
@endsection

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

        .ui-btn--warning-soft {
            background: #fffbeb;
            border-color: #fde68a;
            color: #b45309;
        }

        .ui-btn--warning-soft:hover:not(:disabled) {
            background: #fef3c7;
            border-color: #fcd34d;
        }

        .ui-btn--indigo-soft {
            background: #eef2ff;
            border-color: #c7d2fe;
            color: #4338ca;
        }

        .ui-btn--indigo-soft:hover:not(:disabled) {
            background: #e0e7ff;
            border-color: #a5b4fc;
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

        /* Native <dialog> modal with top-layer scroll containment */
        dialog.ui-dialog {
            margin: auto;
            padding: 0;
            border: 1px solid var(--ui-border);
            border-radius: 20px;
            width: min(94vw, 880px);
            max-height: 88vh;
            background: #ffffff;
            color: var(--ui-text);
            box-shadow: 0 25px 50px -12px rgba(15, 23, 42, .25);
        }

        dialog.ui-dialog[open] {
            display: flex;
            flex-direction: column;
        }

        dialog.ui-dialog:modal {
            overscroll-behavior: contain;
        }

        dialog.ui-dialog::backdrop {
            background: rgba(15, 23, 42, .55);
            backdrop-filter: blur(2px);
            overflow: hidden;
            overscroll-behavior: contain;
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
                    <button type="button" id="btnOpenDuplicates" class="ui-btn ui-btn--warning-soft">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                        </svg>
                        Gabung Duplikat
                    </button>
                    <button type="button" id="btnOpenManualMerge" class="ui-btn ui-btn--indigo-soft">
                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        Gabung Pasien
                    </button>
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

                    <div id="bulkPatientBar" class="hidden flex flex-wrap items-center justify-between gap-2.5 px-5 py-3 bg-indigo-50/80 border-b border-indigo-200">
                        <div class="flex items-center gap-2 text-xs text-indigo-950">
                            <span id="bulkPatientCount" class="inline-flex items-center justify-center px-2 py-0.5 rounded-md bg-indigo-600 text-white font-bold tabular-nums">0</span>
                            <span class="font-semibold">pasien terpilih</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" id="btnBulkMergePatients" class="ui-btn ui-btn--primary" style="height: 32px; padding: 0 12px; font-size: 12px; background: #4f46e5; border-color: #4f46e5;">
                                Gabung ke 1 Pasien
                            </button>
                            <button type="button" id="btnBulkActivatePatients" class="ui-btn ui-btn--secondary" style="height: 32px; padding: 0 11px; font-size: 12px; color: #047857; border-color: #a7f3d0; background: #ecfdf5;">
                                Aktifkan
                            </button>
                            <button type="button" id="btnBulkDeactivatePatients" class="ui-btn ui-btn--secondary" style="height: 32px; padding: 0 11px; font-size: 12px; color: #be123c; border-color: #fecdd3; background: #fff1f2;">
                                Non-Aktifkan
                            </button>
                            <button type="button" id="btnBulkClearPatients" class="ui-btn ui-btn--secondary" style="height: 32px; padding: 0 11px; font-size: 12px;">
                                Batal Pilih
                            </button>
                        </div>
                    </div>

                    <div class="ui-table-scroll" tabindex="0" role="region" aria-labelledby="patient-table-heading">
                        <table id="table-data">
                            <thead>
                                <tr>
                                    <th style="width: 38px; text-align: center;">
                                        <input type="checkbox" id="selectAllPatients" class="rounded border-slate-300 text-indigo-600 cursor-pointer" title="Pilih semua pasien di halaman ini" aria-label="Pilih semua pasien di halaman ini">
                                    </th>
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

    {{-- Native Dialog: Gabung Duplikat Otomatis --}}
    <dialog id="dupModal" class="ui-dialog" closedby="any" aria-labelledby="dupModalTitle">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-4">
            <div>
                <h2 id="dupModalTitle" class="text-base font-bold text-slate-900">Gabung Data Pasien Duplikat</h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Pilih pasien tujuan (utama) untuk memindahkan riwayat transaksi, melengkapi data kosong, lalu menghapus duplikat.
                </p>
            </div>
            <button type="button" id="btnCloseDupModal" class="ui-icon-btn" aria-label="Tutup dialog" autofocus>
                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-slate-100 bg-slate-50/70 px-6 py-3">
            <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-[240px]">
                <input id="dupSearchInput" type="search" class="ui-input" style="max-width: 260px; height: 32px; font-size: 12px;"
                    placeholder="Filter nama / kode / No. HP (mis. NELLY)..." autocomplete="off">
                <div id="dupSummary" class="text-xs font-medium text-slate-600">Memindai duplikat...</div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="btnRefreshDuplicates" class="ui-btn ui-btn--secondary" style="height: 32px; padding: 0 11px; font-size: 12px;">
                    Pindai Ulang
                </button>
                <button type="button" id="btnMergeAllExact" class="hidden ui-btn ui-btn--primary" style="height: 32px; padding: 0 12px; font-size: 12px; background: #059669; border-color: #059669;">
                    Gabung Semua EXACT
                </button>
            </div>
        </div>

        <div id="dupModalBody" class="flex-1 overflow-y-auto px-6 py-4 space-y-4"></div>

        <div class="flex items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-6 py-3">
            <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                <input type="checkbox" id="dupActivateCanonical" checked class="rounded border-slate-300 text-emerald-600">
                <span>Otomatis aktifkan pasien tujuan (Aktif) setelah digabung</span>
            </label>
            <button type="button" id="btnCloseDupFooter" class="ui-btn ui-btn--secondary">Tutup</button>
        </div>
    </dialog>

    {{-- Native Dialog: Gabung Pasien Manual & Pindah Transaksi --}}
    <dialog id="manualMergeModal" class="ui-dialog" closedby="any" aria-labelledby="manualMergeTitle">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-4">
            <div>
                <h2 id="manualMergeTitle" class="text-base font-bold text-slate-900">Gabung Data Pasien Manual</h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Pindahkan seluruh riwayat transaksi dari 1 atau beberapa pasien duplikat ke 1 pasien tujuan, lalu hapus data duplikatnya.
                </p>
            </div>
            <button type="button" id="btnCloseManualModal" class="ui-icon-btn" aria-label="Tutup dialog" autofocus>
                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="px-6 py-3 border-b border-slate-100 bg-slate-50/70 space-y-2">
            <label for="manualMergeSearchInput" class="block text-xs font-semibold text-slate-700">Cari &amp; Tambahkan Pasien (Sumber atau Pasien Tujuan)</label>
            <div class="flex items-center gap-2">
                <input id="manualMergeSearchInput" type="search" class="ui-input" style="height: 36px; font-size: 12.5px;"
                    placeholder="Ketik nama, kode, atau No. HP (mis. NELLY) untuk menambah pasien..." autocomplete="off">
            </div>
            <div id="manualMergeSearchResults" class="hidden max-h-44 overflow-y-auto rounded-xl border border-slate-200 bg-white divide-y divide-slate-100"></div>
        </div>

        <div class="flex-1 overflow-y-auto px-6 py-4 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div class="text-xs font-bold text-slate-800 uppercase tracking-wide">
                    Daftar Pasien yang Akan Digabung (<span id="manualMergeMemberCount">0</span>)
                </div>
                <span class="text-[11px] text-slate-500">Pilih 1 radio <strong>Pasien Tujuan</strong> (yang lain akan dipindahkan transaksinya &amp; dihapus)</span>
            </div>

            <div id="manualMergeMembers" class="space-y-2"></div>

            <div id="manualMergeSummaryBox" class="hidden rounded-xl border border-indigo-200 bg-indigo-50/70 p-3.5 text-xs text-indigo-950 space-y-1.5"></div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-6 py-3">
            <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                <input type="checkbox" id="manualActivateCanonical" checked class="rounded border-slate-300 text-emerald-600">
                <span>Otomatis aktifkan Pasien Tujuan (status = Aktif)</span>
            </label>
            <div class="flex items-center gap-2">
                <button type="button" id="btnCloseManualFooter" class="ui-btn ui-btn--secondary">Batal</button>
                <button type="button" id="btnExecuteManualMerge" disabled class="ui-btn ui-btn--primary" style="background: #4f46e5; border-color: #4f46e5;">
                    Gabungkan &amp; Pindahkan Transaksi
                </button>
            </div>
        </div>
    </dialog>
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
        let dupGroups = [];
        const selectedPatientMap = new Map();
        const manualMergeMap = new Map();
        let manualCanonicalId = null;

        const form = document.getElementById('patientForm');
        const dupDialog = document.getElementById('dupModal');
        const manualMergeDialog = document.getElementById('manualMergeModal');
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const routes = {
            index: @json(route('patients.index')),
            store: @json(route('patients.store')),
            base: @json(url('patients')),
            duplicates: @json(route('patients.duplicates')),
            mergeDuplicates: @json(route('patients.mergeDuplicates')),
            mergeSearch: @json(route('patients.mergeSearch')),
            bulkStatus: @json(route('patients.bulkStatus')),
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
                        data: null,
                        orderable: false,
                        searchable: false,
                        className: 'text-center',
                        render: function (data, type, row) {
                            const idStr = String(row.id);
                            const checked = selectedPatientMap.has(idStr) ? 'checked' : '';
                            return `<input type="checkbox" class="js-patient-checkbox rounded border-slate-300 text-indigo-600 cursor-pointer" data-id="${idStr}" ${checked} aria-label="Pilih ${escapeHtml(row.name)}">`;
                        }
                    },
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

            // Re-apply row highlight & checkbox state after redraw
            tableData.on('draw.dt', function () {
                syncSelectAllPatientsState();
                if (!selectedPatient) return;
                $('#table-data tbody tr').each(function () {
                    const d = tableData.row(this).data();
                    if (d && Number(d.id) === Number(selectedPatient.id)) {
                        $(this).addClass('is-selected');
                    }
                });
            });

            // ── Bulk Selection & Merge Helpers ───────────────────────────────
            function normalizePatientRecord(row) {
                return {
                    id: Number(row.id),
                    code: cleanField(row.code) || '—',
                    name: cleanField(row.name) || 'Tanpa Nama',
                    phone: cleanField(row.phone),
                    city: cleanField(row.city),
                    address: cleanField(row.address),
                    status: Number(row.status) === 1 ? 1 : 0,
                    tx_count: Number(row.tx_count || 0),
                };
            }

            function updateBulkPatientBar() {
                const bar = document.getElementById('bulkPatientBar');
                const cnt = document.getElementById('bulkPatientCount');
                if (!bar) return;
                const total = selectedPatientMap.size;
                bar.classList.toggle('hidden', total === 0);
                if (cnt) cnt.textContent = String(total);
            }

            function syncSelectAllPatientsState() {
                const master = document.getElementById('selectAllPatients');
                if (!master) return;
                const cbs = Array.from(document.querySelectorAll('.js-patient-checkbox'));
                if (!cbs.length) {
                    master.checked = false;
                    master.indeterminate = false;
                    return;
                }
                const checkedCount = cbs.filter((cb) => cb.checked).length;
                master.checked = checkedCount === cbs.length;
                master.indeterminate = checkedCount > 0 && checkedCount < cbs.length;
            }

            function clearPatientSelections() {
                selectedPatientMap.clear();
                document.querySelectorAll('.js-patient-checkbox').forEach((cb) => {
                    cb.checked = false;
                });
                updateBulkPatientBar();
                syncSelectAllPatientsState();
            }

            $('#table-data tbody').on('click', '.js-patient-checkbox', function (e) {
                e.stopPropagation();
            });

            $('#table-data tbody').on('change', '.js-patient-checkbox', function () {
                const idStr = String(this.dataset.id || '');
                const tr = $(this).closest('tr');
                const row = tableData.row(tr).data();
                if (this.checked && row) {
                    if (!selectedPatientMap.has(idStr) && selectedPatientMap.size >= 200) {
                        this.checked = false;
                        toast('warning', 'Maksimal 200 pasien dapat dipilih sekaligus.');
                        return;
                    }
                    selectedPatientMap.set(idStr, normalizePatientRecord(row));
                } else {
                    selectedPatientMap.delete(idStr);
                }
                updateBulkPatientBar();
                syncSelectAllPatientsState();
            });

            document.getElementById('selectAllPatients').addEventListener('change', function () {
                const shouldCheck = this.checked;
                const cbs = Array.from(document.querySelectorAll('.js-patient-checkbox'));
                for (const cb of cbs) {
                    const idStr = String(cb.dataset.id || '');
                    const row = tableData.row($(cb).closest('tr')).data();
                    if (shouldCheck && !selectedPatientMap.has(idStr) && selectedPatientMap.size >= 200) {
                        cb.checked = false;
                        toast('warning', 'Maksimal 200 pasien dapat dipilih sekaligus.');
                        break;
                    }
                    cb.checked = shouldCheck;
                    if (shouldCheck && row) {
                        selectedPatientMap.set(idStr, normalizePatientRecord(row));
                    } else {
                        selectedPatientMap.delete(idStr);
                    }
                }
                updateBulkPatientBar();
                syncSelectAllPatientsState();
            });

            document.getElementById('btnBulkClearPatients').addEventListener('click', clearPatientSelections);

            function submitBulkPatientStatus(nextStatus) {
                const ids = Array.from(selectedPatientMap.keys()).map(Number).filter(Boolean);
                if (!ids.length) return;
                const label = Number(nextStatus) === 1 ? 'aktifkan' : 'nonaktifkan';

                swal({
                    title: `${Number(nextStatus) === 1 ? 'Aktifkan' : 'Non-Aktifkan'} ${ids.length} pasien?`,
                    text: `Status ${ids.length} pasien terpilih akan diubah menjadi ${Number(nextStatus) === 1 ? 'Aktif' : 'Non-Aktif'}.`,
                    icon: 'warning',
                    buttons: ['Batal', `Ya, ${label}`],
                }).then((confirmed) => {
                    if (!confirmed) return;
                    axios.post(routes.bulkStatus, {
                        patient_ids: ids,
                        status: Number(nextStatus)
                    }, {
                        headers: { 'X-CSRF-TOKEN': csrfToken }
                    }).then((res) => {
                        toast('success', res.data.message || 'Status pasien diperbarui.');
                        clearPatientSelections();
                        updateKpis(res.data.summary);
                        tableData.ajax.reload(null, false);
                    }).catch((err) => {
                        toast('error', err.response?.data?.message || 'Gagal memperbarui status pasien.');
                    });
                });
            }

            document.getElementById('btnBulkActivatePatients').addEventListener('click', () => submitBulkPatientStatus(1));
            document.getElementById('btnBulkDeactivatePatients').addEventListener('click', () => submitBulkPatientStatus(0));

            // ── Light-dismiss helper for native dialogs ─────────────────────
            function attachLightDismiss(dialogEl) {
                if (!dialogEl || ('closedBy' in HTMLDialogElement.prototype)) return;
                let pressedOutside = false;
                const isOutside = (e) => {
                    const r = dialogEl.getBoundingClientRect();
                    return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
                };
                dialogEl.addEventListener('pointerdown', (e) => { pressedOutside = isOutside(e); });
                dialogEl.addEventListener('pointerup', (e) => {
                    if (pressedOutside && isOutside(e)) dialogEl.close();
                });
            }
            attachLightDismiss(dupDialog);
            attachLightDismiss(manualMergeDialog);

            // ── Auto Duplicate Scanner & Merge Modal ─────────────────────────
            let dupSearchTimer = null;
            function openDuplicatesModal() {
                if (!dupDialog.open) dupDialog.showModal();
                loadDuplicates();
            }

            function loadDuplicates() {
                const body = document.getElementById('dupModalBody');
                const summary = document.getElementById('dupSummary');
                const btnAllExact = document.getElementById('btnMergeAllExact');
                const q = document.getElementById('dupSearchInput')?.value?.trim() || '';

                summary.textContent = 'Memindai duplikat...';
                btnAllExact.classList.add('hidden');
                body.innerHTML = '<div class="py-10 text-center text-xs text-slate-400">Memuat daftar pasien duplikat...</div>';

                axios.get(routes.duplicates, { params: q ? { q } : {} })
                    .then((res) => {
                        dupGroups = res.data.groups || [];
                        renderDuplicateGroups(res.data);
                    })
                    .catch(() => {
                        body.innerHTML = '<div class="py-10 text-center text-xs text-rose-600">Gagal memuat data duplikat. Silakan coba lagi.</div>';
                        summary.textContent = 'Terjadi kesalahan saat memindai.';
                    });
            }

            function renderDuplicateGroups(meta = {}) {
                const body = document.getElementById('dupModalBody');
                const summary = document.getElementById('dupSummary');
                const btnAllExact = document.getElementById('btnMergeAllExact');

                if (!dupGroups.length) {
                    summary.textContent = 'Bersih — 0 grup duplikat cocok.';
                    btnAllExact.classList.add('hidden');
                    body.innerHTML = `
                        <div class="py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">Tidak ditemukan pasien duplikat</p>
                            <p class="mt-1 text-xs text-slate-400">Coba kata kunci filter lain atau gunakan tombol <strong>Gabung Pasien</strong> untuk gabung manual.</p>
                        </div>
                    `;
                    return;
                }

                const exactCount = dupGroups.filter((g) => g.type === 'EXACT').length;
                const fuzzyCount = dupGroups.filter((g) => g.type === 'FUZZY').length;
                const truncText = meta.truncated ? ` (menampilkan ${dupGroups.length} dari ${meta.total_groups} grup — gunakan filter untuk menyaring)` : '';
                summary.innerHTML = `Ditemukan <strong>${dupGroups.length}</strong> grup `
                    + `(<span class="text-emerald-700 font-semibold">${exactCount} exact</span>, `
                    + `<span class="text-amber-700 font-semibold">${fuzzyCount} mirip</span>)${escapeHtml(truncText)}.`;

                if (exactCount > 0) {
                    btnAllExact.textContent = `Gabung Semua EXACT (${exactCount} Grup)`;
                    btnAllExact.classList.remove('hidden');
                } else {
                    btnAllExact.classList.add('hidden');
                }

                body.innerHTML = dupGroups.map((g, gIdx) => {
                    const isExact = g.type === 'EXACT';
                    const badgeClass = isExact
                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                        : 'bg-amber-50 text-amber-700 border-amber-200';
                    const badgeLabel = isExact ? 'EXACT (PASTI SAMA)' : 'MIRIP (PERLU REVIEW)';

                    const rows = g.members.map((m) => {
                        const checked = Number(m.id) === Number(g.canonical.id) ? 'checked' : '';
                        const safeName = escapeHtml(cleanField(m.name) || 'Tanpa Nama');
                        const safeCode = escapeHtml(cleanField(m.code) || '-');
                        const safePhone = escapeHtml(cleanField(m.phone));
                        const safeAddress = escapeHtml([cleanField(m.city), cleanField(m.address)].filter(Boolean).join(' — '));
                        const txCount = Number(m.tx_count || 0);
                        const isActive = Number(m.status) === 1;

                        return `
                            <label class="flex items-start gap-3 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 cursor-pointer hover:bg-slate-50 transition">
                                <input type="radio" name="canon_${gIdx}" value="${Number(m.id)}" ${checked} class="mt-1 accent-indigo-600">
                                <div class="flex-1 min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="ui-code-badge">${safeCode}</span>
                                        <span class="text-xs font-bold text-slate-900">${safeName}</span>
                                        <span class="rounded-full px-2 py-0.5 text-[10.5px] font-semibold border ${isActive ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'}">${isActive ? 'Aktif' : 'Non-Aktif'}</span>
                                        ${txCount > 0 ? `<span class="rounded-full bg-sky-50 px-2 py-0.5 text-[10.5px] font-semibold text-sky-700 border border-sky-200">${txCount} kunjungan</span>` : '<span class="text-[10.5px] text-slate-400">0 kunjungan</span>'}
                                    </div>
                                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] text-slate-500">
                                        ${safePhone ? `<span>HP: <strong class="text-slate-700">${safePhone}</strong></span>` : ''}
                                        ${safeAddress ? `<span>Alamat: ${safeAddress}</span>` : ''}
                                    </div>
                                </div>
                            </label>
                        `;
                    }).join('');

                    return `
                        <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${badgeClass}">${badgeLabel}</span>
                                    <span class="text-xs font-medium text-slate-500">${g.members.length} entri</span>
                                </div>
                                <button type="button"
                                    class="ui-btn ui-btn--primary js-merge-single"
                                    data-gidx="${gIdx}"
                                    style="height: 32px; padding: 0 12px; font-size: 12px; background: #4f46e5; border-color: #4f46e5;">
                                    Gabung Grup Ini
                                </button>
                            </div>
                            <div class="space-y-2">${rows}</div>
                        </div>
                    `;
                }).join('');
            }

            document.getElementById('btnOpenDuplicates').addEventListener('click', openDuplicatesModal);
            document.getElementById('btnRefreshDuplicates').addEventListener('click', loadDuplicates);
            document.getElementById('btnCloseDupModal').addEventListener('click', () => dupDialog.close());
            document.getElementById('btnCloseDupFooter').addEventListener('click', () => dupDialog.close());
            document.getElementById('dupSearchInput').addEventListener('input', function () {
                clearTimeout(dupSearchTimer);
                dupSearchTimer = setTimeout(loadDuplicates, 300);
            });

            document.getElementById('dupModalBody').addEventListener('click', function (e) {
                const mergeBtn = e.target.closest('.js-merge-single');
                if (!mergeBtn) return;

                const gIdx = Number(mergeBtn.dataset.gidx);
                const group = dupGroups[gIdx];
                if (!group) return;

                const checkedRadio = document.querySelector(`input[name="canon_${gIdx}"]:checked`);
                const canonicalId = Number(checkedRadio ? checkedRadio.value : group.canonical.id);
                const canonicalMember = group.members.find((m) => Number(m.id) === canonicalId) || group.canonical;
                const duplicateIds = group.members.map((m) => Number(m.id)).filter((id) => id !== canonicalId);
                const activateCanonical = document.getElementById('dupActivateCanonical')?.checked ?? true;

                swal({
                    title: 'Gabungkan grup pasien?',
                    text: `${duplicateIds.length} pasien duplikat akan dipindahkan transaksinya ke "${cleanField(canonicalMember.name)}" lalu dihapus.`,
                    icon: 'warning',
                    buttons: ['Batal', 'Ya, Gabungkan'],
                }).then((confirmed) => {
                    if (!confirmed) return;

                    mergeBtn.disabled = true;
                    mergeBtn.textContent = 'Menggabungkan...';

                    axios.post(routes.mergeDuplicates, {
                        canonical_id: canonicalId,
                        duplicate_ids: duplicateIds,
                        activate_canonical: activateCanonical ? 1 : 0,
                    }, {
                        headers: { 'X-CSRF-TOKEN': csrfToken }
                    }).then((res) => {
                        toast('success', res.data.message || 'Pasien duplikat berhasil digabungkan.');
                        duplicateIds.forEach((id) => selectedPatientMap.delete(String(id)));
                        updateBulkPatientBar();
                        dupGroups.splice(gIdx, 1);
                        renderDuplicateGroups();
                        updateKpis(res.data.summary);
                        tableData.ajax.reload(null, false);
                    }).catch((err) => {
                        toast('error', err.response?.data?.message || 'Gagal menggabungkan data duplikat.');
                        mergeBtn.disabled = false;
                        mergeBtn.textContent = 'Gabung Grup Ini';
                    });
                });
            });

            document.getElementById('btnMergeAllExact').addEventListener('click', function () {
                const exactGroups = dupGroups.filter((g) => g.type === 'EXACT');
                if (!exactGroups.length) return;
                const activateCanonical = document.getElementById('dupActivateCanonical')?.checked ?? true;

                swal({
                    title: `Gabung semua ${exactGroups.length} grup EXACT?`,
                    text: 'Seluruh grup duplikat identik akan digabung ke pasien utama & transaksi dipindahkan.',
                    icon: 'warning',
                    buttons: ['Batal', 'Ya, Gabung Semua'],
                }).then(async (confirmed) => {
                    if (!confirmed) return;

                    const btn = document.getElementById('btnMergeAllExact');
                    btn.disabled = true;
                    btn.textContent = 'Memproses...';

                    let successCount = 0;
                    for (const group of exactGroups) {
                        const gIdx = dupGroups.indexOf(group);
                        const checked = document.querySelector(`input[name="canon_${gIdx}"]:checked`);
                        const canonicalId = Number(checked ? checked.value : group.canonical.id);
                        const duplicateIds = group.members.map((m) => Number(m.id)).filter((id) => id !== canonicalId);

                        try {
                            await axios.post(routes.mergeDuplicates, {
                                canonical_id: canonicalId,
                                duplicate_ids: duplicateIds,
                                activate_canonical: activateCanonical ? 1 : 0,
                            }, {
                                headers: { 'X-CSRF-TOKEN': csrfToken }
                            });
                            duplicateIds.forEach((id) => selectedPatientMap.delete(String(id)));
                            successCount++;
                        } catch (err) {
                            // Continue remaining groups
                        }
                    }

                    btn.disabled = false;
                    updateBulkPatientBar();
                    toast('success', `${successCount} grup duplikat EXACT berhasil digabungkan.`);
                    loadDuplicates();
                    tableData.ajax.reload(null, false);
                });
            });

            // ── Manual Patient Merge Modal ───────────────────────────────────
            let manualSearchTimer = null;
            function openManualMergeModal(seedFromSelection = false) {
                manualMergeMap.clear();
                manualCanonicalId = null;
                document.getElementById('manualMergeSearchInput').value = '';
                document.getElementById('manualMergeSearchResults').classList.add('hidden');
                document.getElementById('manualMergeSearchResults').innerHTML = '';

                if (seedFromSelection) {
                    selectedPatientMap.forEach((rec) => {
                        manualMergeMap.set(String(rec.id), { ...rec });
                    });
                } else if (selectedPatient) {
                    const rec = normalizePatientRecord(selectedPatient);
                    manualMergeMap.set(String(rec.id), rec);
                }

                // Pilih default pasien tujuan: aktif lebih dulu, lalu kunjungan terbanyak
                const sorted = Array.from(manualMergeMap.values()).sort((a, b) => {
                    if (b.status !== a.status) return b.status - a.status;
                    if (b.tx_count !== a.tx_count) return b.tx_count - a.tx_count;
                    return a.id - b.id;
                });
                manualCanonicalId = sorted[0]?.id || null;

                renderManualMergeState();
                if (!manualMergeDialog.open) manualMergeDialog.showModal();
            }

            function renderManualMergeState() {
                const container = document.getElementById('manualMergeMembers');
                const countEl = document.getElementById('manualMergeMemberCount');
                const summaryEl = document.getElementById('manualMergeSummaryBox');
                const execBtn = document.getElementById('btnExecuteManualMerge');

                const members = Array.from(manualMergeMap.values());
                countEl.textContent = String(members.length);

                if (!members.length) {
                    container.innerHTML = `
                        <div class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-xs text-slate-400">
                            Belum ada pasien di daftar. Cari pasien lewat kotak pencarian di atas untuk menambahkan pasien duplikat &amp; pasien tujuan.
                        </div>
                    `;
                    summaryEl.classList.add('hidden');
                    execBtn.disabled = true;
                    return;
                }

                if (!manualCanonicalId || !manualMergeMap.has(String(manualCanonicalId))) {
                    manualCanonicalId = members[0].id;
                }

                container.innerHTML = members.map((m) => {
                    const isCanon = Number(m.id) === Number(manualCanonicalId);
                    const safeName = escapeHtml(m.name);
                    const safeCode = escapeHtml(m.code || '—');
                    const safePhone = escapeHtml(m.phone);
                    const safeAddr = escapeHtml([m.city, m.address].filter(Boolean).join(' — '));
                    const isActive = Number(m.status) === 1;

                    return `
                        <div class="flex items-start gap-3 rounded-xl border px-3.5 py-2.5 ${isCanon ? 'border-indigo-300 bg-indigo-50/60' : 'border-slate-200 bg-white'}">
                            <input type="radio" name="manual_canonical_id" value="${m.id}" ${isCanon ? 'checked' : ''} class="mt-1 accent-indigo-600 cursor-pointer js-manual-canon-radio" title="Jadikan Pasien Tujuan">
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="ui-code-badge">${safeCode}</span>
                                    <span class="text-xs font-bold text-slate-900">${safeName}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold border ${isCanon ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-amber-50 text-amber-800 border-amber-200'}">
                                        ${isCanon ? 'PASIEN TUJUAN (SIMPAN)' : 'DUPLIKAT (PINDAH & HAPUS)'}
                                    </span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold border ${isActive ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'}">
                                        ${isActive ? 'Aktif' : 'Non-Aktif'}
                                    </span>
                                    <span class="rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-700 border border-sky-200">${m.tx_count} kunjungan</span>
                                </div>
                                <div class="mt-1 flex flex-wrap gap-x-3 text-[11px] text-slate-500">
                                    ${safePhone ? `<span>HP: ${safePhone}</span>` : ''}
                                    ${safeAddr ? `<span>${safeAddr}</span>` : ''}
                                </div>
                            </div>
                            <button type="button" class="ui-icon-btn js-manual-remove" data-id="${m.id}" title="Keluarkan dari daftar" aria-label="Keluarkan ${safeName}">
                                &times;
                            </button>
                        </div>
                    `;
                }).join('');

                const canon = manualMergeMap.get(String(manualCanonicalId));
                const duplicates = members.filter((m) => Number(m.id) !== Number(manualCanonicalId));
                const movedTx = duplicates.reduce((sum, m) => sum + Number(m.tx_count || 0), 0);

                if (duplicates.length > 0 && canon) {
                    summaryEl.classList.remove('hidden');
                    summaryEl.innerHTML = `
                        <div><strong>Ringkasan Gabung:</strong> Sebanyak <strong>${duplicates.length}</strong> pasien duplikat akan digabung ke <strong>${escapeHtml(canon.name)}</strong> (${escapeHtml(canon.code)}).</div>
                        <div>Total <strong>${movedTx} kunjungan/transaksi</strong> dari duplikat akan dipindahkan ke pasien tujuan (total akhir menjadi <strong>${Number(canon.tx_count || 0) + movedTx} transaksi</strong>), lalu data duplikat dihapus permanen.</div>
                    `;
                    execBtn.disabled = false;
                } else {
                    summaryEl.classList.remove('hidden');
                    summaryEl.innerHTML = '<div class="text-amber-800">Tambahkan minimal <strong>1 pasien lagi</strong> (gunakan pencarian di atas) untuk digabungkan.</div>';
                    execBtn.disabled = true;
                }
            }

            function runManualMergeSearch() {
                const q = document.getElementById('manualMergeSearchInput').value.trim();
                const box = document.getElementById('manualMergeSearchResults');
                if (!q) {
                    box.classList.add('hidden');
                    box.innerHTML = '';
                    return;
                }
                const excludeIds = Array.from(manualMergeMap.keys());
                axios.get(routes.mergeSearch, { params: { q, exclude_ids: excludeIds } })
                    .then((res) => {
                        const list = res.data.data || [];
                        if (!list.length) {
                            box.innerHTML = '<div class="px-3 py-2.5 text-xs text-slate-400">Tidak ada pasien lain yang cocok.</div>';
                            box.classList.remove('hidden');
                            return;
                        }
                        box.innerHTML = list.map((raw) => {
                            const p = normalizePatientRecord(raw);
                            const payloadJson = escapeHtml(JSON.stringify(p));
                            return `
                                <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs hover:bg-slate-50">
                                    <div class="min-w-0">
                                        <span class="ui-code-badge">${escapeHtml(p.code)}</span>
                                        <span class="font-semibold text-slate-800 ml-1">${escapeHtml(p.name)}</span>
                                        <span class="text-[11px] text-slate-500 ml-1">(${p.tx_count} kunj • ${p.status === 1 ? 'Aktif' : 'Non-Aktif'}${p.phone ? ' • ' + escapeHtml(p.phone) : ''})</span>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button type="button" class="ui-btn ui-btn--secondary js-manual-add-dup" data-patient="${payloadJson}" style="height: 26px; padding: 0 9px; font-size: 11px;">+ Duplikat</button>
                                        <button type="button" class="ui-btn ui-btn--indigo-soft js-manual-add-canon" data-patient="${payloadJson}" style="height: 26px; padding: 0 9px; font-size: 11px;">Jadikan Tujuan</button>
                                    </div>
                                </div>
                            `;
                        }).join('');
                        box.classList.remove('hidden');
                    });
            }

            document.getElementById('btnOpenManualMerge').addEventListener('click', () => openManualMergeModal(selectedPatientMap.size > 0));
            document.getElementById('btnBulkMergePatients').addEventListener('click', () => openManualMergeModal(true));
            document.getElementById('btnCloseManualModal').addEventListener('click', () => manualMergeDialog.close());
            document.getElementById('btnCloseManualFooter').addEventListener('click', () => manualMergeDialog.close());

            document.getElementById('manualMergeSearchInput').addEventListener('input', function () {
                clearTimeout(manualSearchTimer);
                manualSearchTimer = setTimeout(runManualMergeSearch, 250);
            });

            document.getElementById('manualMergeSearchResults').addEventListener('click', function (e) {
                const addDup = e.target.closest('.js-manual-add-dup');
                const addCanon = e.target.closest('.js-manual-add-canon');
                const btn = addDup || addCanon;
                if (!btn) return;
                try {
                    const rec = JSON.parse(btn.dataset.patient);
                    manualMergeMap.set(String(rec.id), rec);
                    if (addCanon || !manualCanonicalId) {
                        manualCanonicalId = Number(rec.id);
                    }
                    renderManualMergeState();
                    runManualMergeSearch();
                } catch (_) {}
            });

            document.getElementById('manualMergeMembers').addEventListener('change', function (e) {
                if (e.target.classList.contains('js-manual-canon-radio')) {
                    manualCanonicalId = Number(e.target.value);
                    renderManualMergeState();
                }
            });

            document.getElementById('manualMergeMembers').addEventListener('click', function (e) {
                const rm = e.target.closest('.js-manual-remove');
                if (!rm) return;
                const idStr = String(rm.dataset.id || '');
                manualMergeMap.delete(idStr);
                if (Number(manualCanonicalId) === Number(idStr)) {
                    manualCanonicalId = null;
                }
                renderManualMergeState();
                if (document.getElementById('manualMergeSearchInput').value.trim()) {
                    runManualMergeSearch();
                }
            });

            document.getElementById('btnExecuteManualMerge').addEventListener('click', function () {
                const members = Array.from(manualMergeMap.values());
                const canon = manualMergeMap.get(String(manualCanonicalId));
                const dupIds = members.map((m) => Number(m.id)).filter((id) => id !== Number(manualCanonicalId));
                if (!canon || !dupIds.length) return;

                const activateCanonical = document.getElementById('manualActivateCanonical')?.checked ?? true;
                swal({
                    title: `Gabungkan ${dupIds.length} pasien ke ${canon.name}?`,
                    text: 'Seluruh transaksi pasien duplikat akan dipindahkan ke pasien tujuan dan data duplikat dihapus.',
                    icon: 'warning',
                    buttons: ['Batal', 'Ya, Gabungkan'],
                }).then((confirmed) => {
                    if (!confirmed) return;

                    const btn = document.getElementById('btnExecuteManualMerge');
                    btn.disabled = true;
                    btn.textContent = 'Memproses...';

                    axios.post(routes.mergeDuplicates, {
                        canonical_id: canon.id,
                        duplicate_ids: dupIds,
                        activate_canonical: activateCanonical ? 1 : 0,
                    }, {
                        headers: { 'X-CSRF-TOKEN': csrfToken }
                    }).then((res) => {
                        toast('success', res.data.message || 'Pasien berhasil digabungkan.');
                        dupIds.forEach((id) => selectedPatientMap.delete(String(id)));
                        if (selectedPatient && dupIds.includes(Number(selectedPatient.id))) {
                            resetForm();
                        }
                        manualMergeDialog.close();
                        updateBulkPatientBar();
                        updateKpis(res.data.summary);
                        tableData.ajax.reload(null, false);
                    }).catch((err) => {
                        toast('error', err.response?.data?.message || 'Gagal menggabungkan pasien.');
                    }).finally(() => {
                        btn.disabled = false;
                        btn.textContent = 'Gabungkan & Pindahkan Transaksi';
                    });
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
                    if (res.data.warning && res.data.warning_message) {
                        toast('warning', res.data.warning_message);
                    }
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

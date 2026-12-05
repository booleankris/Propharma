@extends('layouts.app')

@section('title', 'Master Data Dokter')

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
            --ui-primary: #4f46e5;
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
            border: 1px solid #c7d2fe;
            border-radius: 14px;
            background: #eef2ff;
            color: #4f46e5;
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
            transition: background-color .15s ease, border-color .15s ease, color .15s ease;
        }

        .ui-btn:focus-visible {
            outline: 2px solid #4f46e5;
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

        /* Export button alignment */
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
            border-color: #4f46e5;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, .1);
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
            flex: 1 1 200px;
            min-width: 190px;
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
            outline: 2px solid #4f46e5;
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
            background: #eef2ff !important;
        }

        #table-data tbody tr.is-selected td:first-child {
            box-shadow: inset 3px 0 0 #4f46e5;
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
            transition: filter .15s ease;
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
            background: #eef2ff;
            color: #4338ca;
            font-size: 11.5px;
            font-weight: 700;
            flex-shrink: 0;
            border: 1px solid #c7d2fe;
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
            background: #eef2ff;
            border-color: #c7d2fe;
            color: #4338ca;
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
            min-height: 66px;
            resize: vertical;
        }

        .ui-input:focus-visible,
        .ui-textarea:focus-visible {
            outline: none;
            border-color: #4f46e5;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, .14);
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
            outline: 2px solid #4f46e5;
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
                grid-template-columns: minmax(0, 1.85fr) minmax(330px, 1fr);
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
                                d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <h1 class="ui-title">Master Data Dokter</h1>
                        <p class="ui-subtitle">
                            Kelola direktori dokter per cabang, status aktif, cegah entri ganda, dan gabung data duplikat dengan aman.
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
                    <a href="{{ route('doctor-services.index') }}" class="ui-btn ui-btn--secondary">
                        Master Jasa
                    </a>
                    @include('master.partials.export-button', ['type' => 'doctors'])
                </div>
            </div>

            {{-- KPI Summary --}}
            <div class="ui-kpi-grid" aria-label="Ringkasan Data Dokter">
                <button type="button" class="ui-kpi-card is-active" data-filter-status="all" aria-pressed="true">
                    <div>
                        <div class="ui-kpi-label">Total Dokter</div>
                        <div id="kpiTotal" class="ui-kpi-value">{{ number_format($summary['total'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                    <span class="ui-kpi-pill bg-indigo-50 text-indigo-600" aria-hidden="true">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </span>
                </button>

                <button type="button" class="ui-kpi-card" data-filter-status="1" aria-pressed="false">
                    <div>
                        <div class="ui-kpi-label">Dokter Aktif</div>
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
                        <div class="ui-kpi-label">Dokter Bertransaksi</div>
                        <div id="kpiWithTx" class="ui-kpi-value text-sky-700">{{ number_format($summary['with_tx'] ?? 0, 0, ',', '.') }}</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">{{ $summary['pharmacies_count'] ?? 0 }} cabang terdaftar</div>
                    </div>
                    <span class="ui-kpi-pill bg-sky-50 text-sky-600" aria-hidden="true">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                    </span>
                </div>
            </div>

            {{-- Main Content --}}
            <div class="ui-grid">

                {{-- Table Card --}}
                <div class="ui-card overflow-hidden">
                    <search class="ui-toolbar" aria-label="Filter dan pencarian dokter">
                        <div class="ui-toolbar-top">
                            <div>
                                <h2 id="doctor-table-heading" class="ui-card-title">Daftar Dokter</h2>
                                <p class="ui-card-subtitle">Klik baris dokter untuk mengubah data atau klik status untuk aktif/non-aktif cepat.</p>
                            </div>
                            <span id="rowBadge" class="ui-badge">0 data</span>
                        </div>

                        <div class="ui-toolbar-controls">
                            <div class="ui-segmented" role="group" aria-label="Filter status dokter">
                                <button type="button" class="ui-seg-btn is-active" data-status-pill="all">Semua</button>
                                <button type="button" class="ui-seg-btn" data-status-pill="1">Aktif</button>
                                <button type="button" class="ui-seg-btn" data-status-pill="0">Non-Aktif</button>
                            </div>

                            <div class="min-w-[175px]">
                                <label for="filterPharmacy" class="visually-hidden">Filter Cabang Apotek</label>
                                <select id="filterPharmacy" class="ui-input" style="height: 36px; font-size: 12.5px;">
                                    <option value="">Semua Cabang Apotek</option>
                                    @foreach ($pharmacies as $pharmacy)
                                        <option value="{{ $pharmacy->id }}">{{ $pharmacy->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="ui-search-wrap">
                                <label for="searchInput" class="visually-hidden">Cari nama, kode, spesialis, atau kota dokter</label>
                                <svg class="ui-search-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                                </svg>
                                <input id="searchInput" type="search" class="ui-input" style="height: 36px; padding-left: 34px; padding-right: 32px;"
                                    placeholder="Cari nama, kode, spesialis..." autocomplete="off" autocorrect="off"
                                    autocapitalize="none" spellcheck="false">
                                <button type="button" id="clearSearch" class="ui-search-clear" aria-label="Bersihkan pencarian">&times;</button>
                            </div>

                            <div class="flex items-center gap-1.5 text-xs text-slate-500">
                                <label for="pageLengthSelect" class="font-medium">Tampil</label>
                                <select id="pageLengthSelect" class="ui-input" style="width: auto; height: 36px; padding: 0 10px;">
                                    <option value="10">10</option>
                                    <option value="25" selected>25</option>
                                    <option value="50">50</option>
                                    <option value="100">100</option>
                                </select>
                            </div>
                        </div>
                    </search>

                    <div class="ui-table-scroll" tabindex="0" role="region" aria-labelledby="doctor-table-heading">
                        <table id="table-data">
                            <thead>
                                <tr>
                                    <th style="width: 48px; text-align: center;">#</th>
                                    <th style="width: 94px;">Kode</th>
                                    <th>Dokter &amp; Spesialis</th>
                                    <th style="width: 145px;">Cabang</th>
                                    <th>Kontak &amp; Alamat</th>
                                    <th style="width: 96px; text-align: center;">Transaksi</th>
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
                            <h2 id="formTitle" class="ui-card-title">Tambah Dokter Baru</h2>
                            <p id="formSubtitle" class="ui-card-subtitle">Kode dokter dibuat otomatis saat disimpan.</p>
                        </div>
                        <span id="modeBadge" class="ui-badge">Baru</span>
                    </div>

                    <div id="editContextBanner" class="hidden mx-5 mt-4 rounded-xl border border-indigo-200 bg-indigo-50/70 p-3 text-xs text-slate-700">
                        <div class="flex items-center justify-between gap-2">
                            <span id="editContextTitle" class="font-semibold text-indigo-900"></span>
                            <span id="editContextTx" class="rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-indigo-700 border border-indigo-200"></span>
                        </div>
                        <p id="editContextNote" class="mt-1 text-[11px] text-slate-500"></p>
                    </div>

                    <div id="formErrorBox" role="alert" class="hidden mx-5 mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700"></div>

                    <form id="doctorForm" action="{{ route('doctors.store') }}" method="POST" class="p-5 space-y-3.5" aria-labelledby="formTitle" autocomplete="off">
                        @csrf
                        <input type="hidden" id="doctor_id" name="id">

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="codePreview" class="ui-label">Kode Dokter</label>
                                <input type="text" id="codePreview" class="ui-input bg-slate-50 text-slate-500 font-mono" value="Otomatis (DR...)" readonly>
                            </div>

                            <div>
                                <label for="pharmacy_id" class="ui-label">Cabang Apotek <span class="text-rose-500" aria-hidden="true">*</span></label>
                                <select id="pharmacy_id" name="pharmacy_id" class="ui-input" required data-error="pharmacy-error">
                                    <option value="">-- Pilih Cabang --</option>
                                    @foreach ($pharmacies as $pharmacy)
                                        <option value="{{ $pharmacy->id }}" @if($pharmacies->count() === 1) selected @endif>{{ $pharmacy->name }}</option>
                                    @endforeach
                                </select>
                                <div id="pharmacy-error" class="hidden mt-1 text-[11px] text-rose-600">Pilih cabang terlebih dahulu.</div>
                            </div>
                        </div>

                        <div>
                            <label for="name" class="ui-label">Nama Dokter &amp; Gelar <span class="text-rose-500" aria-hidden="true">*</span></label>
                            <input type="text" id="name" name="name" class="ui-input" required maxlength="255"
                                placeholder="Contoh: dr. Rizky Pratama, Sp.PD" autocomplete="name" enterkeyhint="next"
                                data-error="name-error">
                            <p class="mt-1 text-[11px] text-slate-400">Nama yang mirip/sama persis akan dicek otomatis terhadap duplikat.</p>
                            <div id="name-error" class="hidden mt-1 text-[11px] text-rose-600">Nama dokter wajib diisi.</div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="specialist" class="ui-label">Spesialis</label>
                                <input type="text" id="specialist" name="specialist" class="ui-input" maxlength="255"
                                    placeholder="Umum, Sp.A, Sp.PD..." enterkeyhint="next">
                            </div>

                            @if (!empty($hasPractice))
                                <div>
                                    <label for="practice" class="ui-label">Tempat Praktik</label>
                                    <input type="text" id="practice" name="practice" class="ui-input" maxlength="255"
                                        placeholder="RSUD, Klinik, Praktik Mandiri" enterkeyhint="next">
                                </div>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="phone" class="ui-label">No. Telepon</label>
                                <input type="tel" id="phone" name="phone" class="ui-input" maxlength="50"
                                    inputmode="tel" autocomplete="tel" autocorrect="off" autocapitalize="none"
                                    placeholder="0812xxxxxxxx" enterkeyhint="next">
                            </div>
                            <div>
                                <label for="city" class="ui-label">Kota / Kabupaten</label>
                                <input type="text" id="city" name="city" class="ui-input" maxlength="100"
                                    autocomplete="address-level2" placeholder="Contoh: Samarinda" enterkeyhint="next">
                            </div>
                        </div>

                        <div>
                            <label for="address" class="ui-label">Alamat</label>
                            <textarea id="address" name="address" rows="2" class="ui-textarea" maxlength="255"
                                autocomplete="street-address" placeholder="Alamat praktik atau domisili..."></textarea>
                        </div>

                        <fieldset class="pt-1">
                            <legend class="ui-label">Status Dokter</legend>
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
                                <span id="submitLabel">Simpan Dokter</span>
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

    {{-- Native Dialog: Gabung Duplikat Dokter --}}
    <dialog id="dupModal" class="ui-dialog" closedby="any" aria-labelledby="dupModalTitle">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-4">
            <div>
                <h2 id="dupModalTitle" class="text-base font-bold text-slate-900">Gabung Data Dokter Duplikat</h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Pilih dokter utama untuk menyimpan riwayat transaksi dan melengkapi info dari entri duplikat.
                </p>
            </div>
            <button type="button" id="btnCloseDupModal" class="ui-icon-btn" aria-label="Tutup dialog" autofocus>
                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50/70 px-6 py-3">
            <div id="dupSummary" class="text-xs font-medium text-slate-600">Memindai duplikat...</div>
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

        <div class="flex items-center justify-end border-t border-slate-200 bg-slate-50 px-6 py-3">
            <button type="button" id="btnCloseDupFooter" class="ui-btn ui-btn--secondary">Tutup</button>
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
        let selectedDoctor = null;
        let dupGroups = [];

        const form = document.getElementById('doctorForm');
        const dupDialog = document.getElementById('dupModal');
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const defaultPharmacyId = @json($pharmacies->count() === 1 ? (string) $pharmacies->first()->id : '');
        const hasPracticeField = @json(!empty($hasPractice));

        const routes = {
            index: @json(route('doctors.index')),
            store: @json(route('doctors.store')),
            base: @json(url('doctors')),
            duplicates: @json(route('doctors.duplicates')),
            mergeDuplicates: @json(route('doctors.mergeDuplicates')),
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
            const cleaned = cleanField(name).replace(/^(prof|drg|drh|dr|bidan|h|hj)\.?\s+/i, '');
            const parts = cleaned.split(/[\s,]+/).filter(Boolean);
            if (!parts.length) return 'DR';
            if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
            return (parts[0][0] + parts[1][0]).toUpperCase();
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
            selectedDoctor = row;
            showFormErrors([]);

            $('#doctor_id').val(row.id);
            $('#codePreview').val(row.code || '-');
            $('#pharmacy_id').val(row.pharmacy_id ? String(row.pharmacy_id) : '');
            $('#name').val(cleanField(row.name));
            $('#specialist').val(cleanField(row.specialist));
            if (hasPracticeField) {
                $('#practice').val(cleanField(row.practice));
            }
            $('#phone').val(cleanField(row.phone));
            $('#city').val(cleanField(row.city));
            $('#address').val(cleanField(row.address));

            const statusVal = Number(row.status) === 1 ? '1' : '0';
            document.getElementById(statusVal === '1' ? 'status_active' : 'status_inactive').checked = true;

            $('#formTitle').text('Ubah Data Dokter');
            $('#formSubtitle').text('Perbarui profil, cabang, atau status aktif dokter.');
            $('#modeBadge').text('Mode Ubah • ' + (row.code || '')).addClass('ui-badge--edit');
            $('#submitLabel').text('Simpan Perubahan');

            const txCount = Number(row.tx_count || 0);
            const banner = document.getElementById('editContextBanner');
            document.getElementById('editContextTitle').textContent = cleanField(row.name);
            document.getElementById('editContextTx').textContent = txCount > 0 ? `${txCount} transaksi` : 'Belum ada transaksi';
            document.getElementById('editContextNote').textContent = txCount > 0
                ? 'Dokter masih dirujuk transaksi; penghapusan diblokir, gunakan status Non-Aktif.'
                : 'Dokter belum dipakai transaksi dan dapat dihapus permanen bila perlu.';
            banner.classList.remove('hidden');

            document.getElementById('deleteBtn').disabled = false;
            $('#name').trigger('focus');
        }

        function resetForm() {
            selectedDoctor = null;
            form.reset();
            showFormErrors([]);

            $('#doctor_id').val('');
            $('#codePreview').val('Otomatis (DR...)');
            $('#pharmacy_id').val(defaultPharmacyId);
            document.getElementById('status_active').checked = true;

            $('#formTitle').text('Tambah Dokter Baru');
            $('#formSubtitle').text('Kode dokter dibuat otomatis saat disimpan.');
            $('#modeBadge').text('Baru').removeClass('ui-badge--edit');
            $('#submitLabel').text('Simpan Dokter');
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
                toast('success', res.data.message || 'Status dokter diperbarui.');
                if (selectedDoctor && Number(selectedDoctor.id) === Number(id)) {
                    const nextStatus = Number(res.data.status) === 1 ? '1' : '0';
                    document.getElementById(nextStatus === '1' ? 'status_active' : 'status_inactive').checked = true;
                    selectedDoctor.status = Number(res.data.status);
                }
                tableData.ajax.reload(null, false);
            }).catch((err) => {
                toast('error', err.response?.data?.message || 'Gagal mengubah status dokter.');
            });
        }

        function deleteDoctor(id, name = '') {
            if (!id) return;

            swal({
                title: 'Hapus data dokter?',
                text: name ? `Dokter "${name}" akan dihapus permanen.` : 'Data dokter yang dihapus tidak dapat dikembalikan.',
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
                    toast('success', res.data.message || 'Data dokter berhasil dihapus.');
                    if (selectedDoctor && Number(selectedDoctor.id) === Number(id)) {
                        resetForm();
                    }
                    tableData.ajax.reload(null, false);
                }).catch((err) => {
                    const msg = err.response?.data?.message || 'Gagal menghapus data dokter.';
                    if (err.response?.status === 422) {
                        swal('Tidak Dapat Dihapus', msg, 'info');
                    } else {
                        toast('error', msg);
                    }
                });
            });
        }

        window.delete_data = function (id) {
            deleteDoctor(id);
        };

        // Light-dismiss fallback for Safari / browsers without HTMLDialogElement.closedBy
        if (dupDialog && !('closedBy' in HTMLDialogElement.prototype)) {
            let pressedOutside = false;
            const isOutside = (e) => {
                const r = dupDialog.getBoundingClientRect();
                return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
            };
            dupDialog.addEventListener('pointerdown', (e) => {
                pressedOutside = isOutside(e);
            });
            dupDialog.addEventListener('pointerup', (e) => {
                if (pressedOutside && isOutside(e)) dupDialog.close();
            });
        }

        function openDuplicatesModal() {
            if (!dupDialog.open) {
                dupDialog.showModal();
            }
            loadDuplicates();
        }

        function loadDuplicates() {
            const body = document.getElementById('dupModalBody');
            const summary = document.getElementById('dupSummary');
            const btnAllExact = document.getElementById('btnMergeAllExact');

            summary.textContent = 'Memindai data duplikat...';
            btnAllExact.classList.add('hidden');
            body.innerHTML = '<div class="py-10 text-center text-xs text-slate-400">Memuat daftar dokter duplikat...</div>';

            axios.get(routes.duplicates)
                .then((res) => {
                    dupGroups = res.data.groups || [];
                    renderDuplicateGroups();
                })
                .catch(() => {
                    body.innerHTML = '<div class="py-10 text-center text-xs text-rose-600">Gagal memuat data duplikat. Silakan coba lagi.</div>';
                    summary.textContent = 'Terjadi kesalahan saat memindai.';
                });
        }

        function renderDuplicateGroups() {
            const body = document.getElementById('dupModalBody');
            const summary = document.getElementById('dupSummary');
            const btnAllExact = document.getElementById('btnMergeAllExact');

            if (!dupGroups.length) {
                summary.textContent = 'Bersih — 0 grup duplikat terdeteksi.';
                btnAllExact.classList.add('hidden');
                body.innerHTML = `
                    <div class="py-12 text-center">
                        <p class="text-sm font-semibold text-slate-700">Tidak ditemukan dokter duplikat</p>
                        <p class="mt-1 text-xs text-slate-400">Seluruh nama dokter di master data sudah unik.</p>
                    </div>
                `;
                return;
            }

            const exactCount = dupGroups.filter((g) => g.type === 'EXACT').length;
            const fuzzyCount = dupGroups.filter((g) => g.type === 'FUZZY').length;
            summary.innerHTML = `Ditemukan <strong>${dupGroups.length}</strong> grup duplikat `
                + `(<span class="text-emerald-700 font-semibold">${exactCount} exact</span>, `
                + `<span class="text-amber-700 font-semibold">${fuzzyCount} mirip/fuzzy</span>).`;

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
                    const safeName = escapeHtml(cleanField(m.name));
                    const safeCode = escapeHtml(cleanField(m.code) || '-');
                    const safeSpec = escapeHtml(cleanField(m.specialist) || 'Umum/Kosong');
                    const safeBranch = escapeHtml(cleanField(m.pharmacy_name) || '-');
                    const safePhone = escapeHtml(cleanField(m.phone));
                    const safePractice = escapeHtml(cleanField(m.practice));
                    const txCount = Number(m.tx_count || 0);

                    return `
                        <label class="flex items-start gap-3 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 cursor-pointer hover:bg-slate-50 transition">
                            <input type="radio" name="canon_${gIdx}" value="${Number(m.id)}" ${checked} class="mt-1 accent-indigo-600">
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="ui-code-badge">${safeCode}</span>
                                    <span class="text-xs font-bold text-slate-900">${safeName}</span>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10.5px] font-semibold text-slate-600">${safeBranch}</span>
                                    ${txCount > 0 ? `<span class="rounded-full bg-sky-50 px-2 py-0.5 text-[10.5px] font-semibold text-sky-700 border border-sky-200">${txCount} transaksi</span>` : ''}
                                </div>
                                <div class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] text-slate-500">
                                    <span>Spesialis: <strong class="text-slate-700">${safeSpec}</strong></span>
                                    ${safePractice ? `<span>Praktik: ${safePractice}</span>` : ''}
                                    ${safePhone ? `<span>Telp: ${safePhone}</span>` : ''}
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
                                <span class="text-xs font-medium text-slate-500">${g.members.length} entri ditemukan</span>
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
                        d.pharmacy_id = $('#filterPharmacy').val();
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
                        name: 'doctors.code',
                        render: function (data) {
                            return `<span class="ui-code-badge">${escapeHtml(cleanField(data) || '—')}</span>`;
                        }
                    },
                    {
                        data: 'name',
                        name: 'doctors.name',
                        render: function (data, type, row) {
                            const safeName = escapeHtml(cleanField(data) || 'Tanpa Nama');
                            const init = escapeHtml(initials(data));
                            const specialist = cleanField(row.specialist);
                            const practice = cleanField(row.practice);

                            const specChip = specialist
                                ? `<span class="inline-flex items-center rounded-md bg-indigo-50 px-1.5 py-0.5 text-[10.5px] font-semibold text-indigo-700 border border-indigo-100">${escapeHtml(specialist)}</span>`
                                : '<span class="text-[11px] text-slate-400">Spesialis umum</span>';

                            const practiceHtml = practice
                                ? `<span class="text-[11px] text-slate-500">&bull; ${escapeHtml(practice)}</span>`
                                : '';

                            return `
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="ui-avatar" aria-hidden="true">${init}</span>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-900 truncate max-w-[230px]" title="${safeName}">${safeName}</div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-1.5">${specChip}${practiceHtml}</div>
                                    </div>
                                </div>
                            `;
                        }
                    },
                    {
                        data: 'pharmacy_name',
                        name: 'pharmacy_name',
                        render: function (data) {
                            const branch = cleanField(data);
                            if (!branch) return '<span class="text-[11px] text-slate-400">—</span>';
                            return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200">${escapeHtml(branch)}</span>`;
                        }
                    },
                    {
                        data: 'phone',
                        name: 'doctors.phone',
                        orderable: false,
                        render: function (data, type, row) {
                            const phone = cleanField(row.phone);
                            const city = cleanField(row.city);
                            const address = cleanField(row.address);

                            const phoneBadge = phone
                                ? `<span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">${escapeHtml(phone)}</span>`
                                : '<span class="text-[11px] text-slate-400">Telp belum ada</span>';

                            const loc = [city, address].filter(Boolean).join(' — ');
                            const locHtml = loc
                                ? `<div class="mt-1 text-[11.5px] text-slate-500 truncate max-w-[230px]" title="${escapeHtml(loc)}">${escapeHtml(loc)}</div>`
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
                        name: 'doctors.status',
                        searchable: false,
                        className: 'text-center',
                        render: function (data, type, row) {
                            const active = Number(data) === 1;
                            return `
                                <button type="button"
                                    class="ui-status-btn js-toggle-status ${active ? 'is-active' : 'is-inactive'}"
                                    data-id="${Number(row.id)}"
                                    title="Klik untuk ubah status dokter">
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
                                    <button type="button" class="ui-icon-btn js-row-edit" title="Edit dokter" aria-label="Edit ${escapeHtml(row.name)}">
                                        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </button>
                                    <button type="button" class="ui-icon-btn ui-icon-btn--danger js-row-delete" title="Hapus dokter" aria-label="Hapus ${escapeHtml(row.name)}">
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
                    info: 'Menampilkan _START_–_END_ dari _TOTAL_ dokter',
                    infoEmpty: 'Belum ada data dokter',
                    infoFiltered: '(disaring dari _MAX_ total)',
                    zeroRecords: 'Tidak ada dokter yang cocok dengan filter',
                    processing: 'Memuat data dokter...',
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

            tableData.on('draw.dt', function () {
                if (!selectedDoctor) return;
                $('#table-data tbody tr').each(function () {
                    const d = tableData.row(this).data();
                    if (d && Number(d.id) === Number(selectedDoctor.id)) {
                        $(this).addClass('is-selected');
                    }
                });
            });

            // Search input & filter listeners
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

            $('#filterPharmacy').on('change', function () {
                tableData.ajax.reload();
            });

            $('#pageLengthSelect').on('change', function () {
                tableData.page.len(Number(this.value || 25)).draw();
            });

            document.querySelectorAll('[data-status-pill]').forEach((btn) => {
                btn.addEventListener('click', () => setStatusFilter(btn.dataset.statusPill));
            });

            document.querySelectorAll('[data-filter-status]').forEach((card) => {
                card.addEventListener('click', () => setStatusFilter(card.dataset.filterStatus));
            });

            // Table interactions
            $('#table-data tbody').on('click', '.js-toggle-status', function (e) {
                e.stopPropagation();
                toggleStatus($(this).data('id'));
            });

            $('#table-data tbody').on('click', '.js-row-delete', function (e) {
                e.stopPropagation();
                const row = tableData.row($(this).closest('tr')).data();
                if (row) deleteDoctor(row.id, cleanField(row.name));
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

            // Duplicate modal controls
            document.getElementById('btnOpenDuplicates').addEventListener('click', openDuplicatesModal);
            document.getElementById('btnRefreshDuplicates').addEventListener('click', loadDuplicates);
            document.getElementById('btnCloseDupModal').addEventListener('click', () => dupDialog.close());
            document.getElementById('btnCloseDupFooter').addEventListener('click', () => dupDialog.close());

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

                swal({
                    title: 'Gabungkan grup dokter?',
                    text: `${duplicateIds.length} entri duplikat akan digabung ke "${cleanField(canonicalMember.name)}". Semua transaksi akan dipindahkan.`,
                    icon: 'warning',
                    buttons: ['Batal', 'Ya, Gabungkan'],
                }).then((confirmed) => {
                    if (!confirmed) return;

                    mergeBtn.disabled = true;
                    mergeBtn.textContent = 'Menggabungkan...';

                    axios.post(routes.mergeDuplicates, {
                        canonical_id: canonicalId,
                        duplicate_ids: duplicateIds
                    }, {
                        headers: { 'X-CSRF-TOKEN': csrfToken }
                    }).then((res) => {
                        toast('success', res.data.message || 'Dokter duplikat berhasil digabungkan.');
                        dupGroups.splice(gIdx, 1);
                        renderDuplicateGroups();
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

                swal({
                    title: `Gabung semua ${exactGroups.length} grup EXACT?`,
                    text: 'Seluruh grup duplikat identik akan digabung ke dokter utama dengan riwayat transaksi terbanyak.',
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
                                duplicate_ids: duplicateIds
                            }, {
                                headers: { 'X-CSRF-TOKEN': csrfToken }
                            });
                            successCount++;
                        } catch (err) {
                            // Continue processing remaining groups
                        }
                    }

                    btn.disabled = false;
                    toast('success', `${successCount} grup duplikat EXACT berhasil digabungkan.`);
                    loadDuplicates();
                    tableData.ajax.reload(null, false);
                });
            });

            // Form interactions
            document.getElementById('cancelEditBtn').addEventListener('click', resetForm);
            document.getElementById('deleteBtn').addEventListener('click', function () {
                if (selectedDoctor) {
                    deleteDoctor(selectedDoctor.id, cleanField(selectedDoctor.name));
                }
            });

            // Client validation feedback after blur/submit + IME-safe Enter nav
            const nameInput = document.getElementById('name');
            const pharmacySelect = document.getElementById('pharmacy_id');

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

            pharmacySelect.addEventListener('change', function () {
                const invalid = !this.value;
                this.classList.toggle('user-invalid-fallback', invalid);
                this.setAttribute('aria-invalid', invalid ? 'true' : 'false');
                document.getElementById('pharmacy-error').classList.toggle('hidden', !invalid);
            });

            const navOrder = hasPracticeField
                ? ['pharmacy_id', 'name', 'specialist', 'practice', 'phone', 'city', 'address']
                : ['pharmacy_id', 'name', 'specialist', 'phone', 'city', 'address'];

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
                if (e.key === 'Escape' && selectedDoctor && !dupDialog.open) {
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

                if (!pharmacySelect.value) {
                    pharmacySelect.classList.add('user-invalid-fallback');
                    pharmacySelect.setAttribute('aria-invalid', 'true');
                    document.getElementById('pharmacy-error').classList.remove('hidden');
                    pharmacySelect.focus();
                    return;
                }

                if (!nameInput.value.trim()) {
                    nameInput.classList.add('user-invalid-fallback');
                    nameInput.setAttribute('aria-invalid', 'true');
                    document.getElementById('name-error').classList.remove('hidden');
                    nameInput.focus();
                    return;
                }

                const submitBtn = document.getElementById('submitBtn');
                if (submitBtn.disabled) return;

                const id = document.getElementById('doctor_id').value;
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
                    toast('success', res.data.message || 'Data dokter berhasil disimpan.');
                    resetForm();
                    tableData.ajax.reload(null, false);
                }).catch((err) => {
                    if (err.response?.status === 422 && err.response.data?.errors) {
                        const msgs = Object.values(err.response.data.errors).flat();
                        showFormErrors(msgs);
                        toast('error', msgs[0] || 'Periksa kembali isian formulir.');
                    } else {
                        const msg = err.response?.data?.message || 'Gagal menyimpan data dokter.';
                        showFormErrors([msg]);
                        toast('error', msg);
                    }
                }).finally(() => {
                    submitBtn.disabled = false;
                    document.getElementById('submitLabel').textContent =
                        document.getElementById('doctor_id').value ? 'Simpan Perubahan' : 'Simpan Dokter';
                });
            });
        });
    </script>
@endsection

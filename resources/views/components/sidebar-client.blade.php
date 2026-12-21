<style>
    /* Chrome, Safari, Opera */
    .sidebar-nav::-webkit-scrollbar {
        display: none;
    }

    .modal-show {
        opacity: 1;
        transform: translate(-50%, -50%) scale(1);
    }

    .modal-hide {
        opacity: 0;
        transform: translate(-50%, -50%) scale(0.9);
        pointer-events: none;
    }

    .modal-transition {
        transition: all 0.25s ease-out;
    }

    .reportModalContent {
        max-height: 70vh;
        overflow-y: scroll;
    }

    @keyframes fadeIn {
        from {
            opacity: 0;
            transform: translateY(10px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .animate-fadeIn {
        animation: fadeIn 0.25s ease-out;
    }

    /* ── Sidebar ── */
    .sidebar {
        width: 240px;
        min-height: 100vh;
        background: linear-gradient(32deg, #022859, #387fdd);
        display: flex;
        flex-direction: column;
        position: fixed;
        left: 0;
        top: 0;
        bottom: 0;
        z-index: 100;
        transition: transform 0.3s ease;
    }

    /* ── Sahabat Finance Executive Card ── */
    .finance-wrap {
        padding: 10px 12px 6px;
    }

    .finance-btn {
        position: relative;
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 9px 12px;
        border-radius: 14px;
        background: linear-gradient(135deg, #fcd34d 0%, #f59e0b 55%, #d97706 100%);
        box-shadow: 0 4px 16px -2px rgba(245, 158, 11, 0.45), inset 0 1px 1px rgba(255, 255, 255, 0.7);
        border: 1px solid rgba(254, 240, 138, 0.75);
        text-decoration: none;
        overflow: hidden;
        cursor: pointer;
        transition: all 0.24s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .finance-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px -2px rgba(245, 158, 11, 0.6), inset 0 1px 1px rgba(255, 255, 255, 0.85);
        filter: brightness(1.03);
    }

    .finance-btn:active {
        transform: translateY(0);
        box-shadow: 0 2px 10px rgba(245, 158, 11, 0.4);
    }

    .finance-btn.active {
        outline: 2px solid #fef08a;
        outline-offset: 2px;
        box-shadow: 0 6px 20px rgba(245, 158, 11, 0.65);
    }

    /* Ambient Shimmer Light Effect */
    .finance-btn::after {
        content: '';
        position: absolute;
        top: -50%;
        left: -60%;
        width: 40%;
        height: 200%;
        background: linear-gradient(to right,
                rgba(255, 255, 255, 0) 0%,
                rgba(255, 255, 255, 0.4) 50%,
                rgba(255, 255, 255, 0) 100%);
        transform: rotate(25deg);
        pointer-events: none;
        animation: financeShimmer 4.5s infinite ease-in-out;
    }

    @keyframes financeShimmer {

        0%,
        70% {
            left: -60%;
        }

        100% {
            left: 140%;
        }
    }

    .finance-icon-box {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        background: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        box-shadow: 0 2px 8px rgba(180, 83, 9, 0.22);
        color: #d97706;
        transition: transform 0.2s ease;
    }

    .finance-btn:hover .finance-icon-box {
        transform: scale(1.08) rotate(-4deg);
    }

    .finance-content {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
    }

    .finance-title-row {
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .finance-title {
        font-size: 12.5px;
        font-weight: 800;
        color: #78350f;
        letter-spacing: -0.01em;
        white-space: nowrap;
        line-height: 1.2;
    }

    .finance-badge {
        font-size: 8.5px;
        font-weight: 800;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        padding: 1px 4.5px;
        border-radius: 5px;
        background: rgba(120, 53, 15, 0.12);
        color: #78350f;
        border: 1px solid rgba(120, 53, 15, 0.18);
        line-height: 1.1;
    }

    .finance-sub {
        font-size: 10px;
        font-weight: 600;
        color: #92400e;
        opacity: 0.92;
        margin-top: 1px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .finance-arrow {
        width: 22px;
        height: 22px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.35);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        color: #78350f;
        transition: all 0.2s ease;
    }

    .finance-btn:hover .finance-arrow {
        transform: translateX(3px);
        background: rgba(255, 255, 255, 0.55);
        color: #451a03;
    }

    .sidebar-brand {
        padding: 24px 24px 20px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.07);
    }

    .brand-logo {
        width: 43px;
        height: 43px;
        padding: 5px;
        background: #ffff;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .brand-name {
        font-size: 12px;
        color: #fff;
        letter-spacing: 0.02em;
    }

    .brand-sub {
        font-size: 11px;
        color: #64748b;
        font-weight: 500;
        letter-spacing: 0.05em;
        text-transform: uppercase;
    }

    .sidebar-nav {
        padding: 0 12px 20px;
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 2px;
        overflow-y: auto;
    }

    .nav-section-title {
        font-size: 10px;
        font-weight: 700;
        letter-spacing: 0.12em;
        text-transform: uppercase;
        color: #afd0ff;
        padding: 8px 12px 6px;
        margin-top: 8px;
    }

    .nav-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 12px;
        border-radius: 10px;
        color: #fff;
        font-size: 13.5px;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.18s ease;
        text-decoration: none;
    }

    .nav-item:hover {
        background: rgba(97, 150, 192, 0.12);
        color: #93c5fd;
    }

    .nav-item.active {
        background: rgba(97, 150, 192, 0.18);
        color: #60a5fa;
    }

    .nav-item svg {
        flex-shrink: 0;
    }

    .sidebar-footer {
        padding: 16px 12px;
        border-top: 1px solid rgba(255, 255, 255, 0.06);
    }

    .user-chip {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 12px;
        border-radius: 10px;
        background: rgba(255, 255, 255, 0.04);
    }

    .avatar {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        background: linear-gradient(135deg, #6196c0, #3b82f6);
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 13px;
        color: white;
        flex-shrink: 0;
    }

    /* ── Topbar ── */
    main {
        margin-left: 240px;
        min-height: 100vh;
        display: flex;
        flex-direction: column;
    }

    .navbar-positions {
        margin-left: 240px;
    }

    .topbar {
        background: #fff;
        border-bottom: 1px solid #e2e8f0;
        padding: 0 32px;
        height: 64px;
        display: flex;
        align-items: center;
        position: sticky;
        top: 0;
        z-index: 990;
    }

    .topbar-date {
        font-size: 13px;
        color: #64748b;
        font-weight: 500;
    }

    .topbar-right {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .topbar-btn {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        border: 1.5px solid #e2e8f0;
        background: transparent;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        color: #64748b;
        transition: all 0.18s;
    }

    .topbar-btn:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
        color: #374151;
    }

    /* Hamburger — hidden on desktop */
    .hamburger-btn {
        display: none;
        width: 38px;
        height: 38px;
        border-radius: 10px;
        border: 1.5px solid #e2e8f0;
        background: transparent;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        color: #64748b;
    }

    /* Sidebar overlay (mobile) */
    .sidebar-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.45);
        z-index: 99;
    }

    /* ── Topbar Notification Trigger (Clean & Clear Alert State) ── */
    .notif-trigger-btn {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 40px;
        height: 38px;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #64748b;
        cursor: pointer;
        overflow: visible;
        transition: background 150ms ease, border-color 150ms ease, color 150ms ease;
    }

    .notif-bell-svg {
        width: 17px;
        height: 17px;
        flex-shrink: 0;
    }

    .notif-trigger-btn.has-alert-critical .notif-bell-svg,
    .notif-trigger-btn.has-alert-warning .notif-bell-svg {
        transform: translate(-1px, 2px);
    }

    .notif-trigger-btn:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
        color: #0f172a;
    }

    .notif-trigger-btn:focus-visible,
    .notif-tab:focus-visible,
    .notif-cat-tab:focus-visible,
    .notif-icon-btn:focus-visible,
    .notif-close:focus-visible {
        outline: 2px solid #2563eb;
        outline-offset: 2px;
    }

    .notif-trigger-btn.has-alert-critical {
        background: #fef2f2;
        border-color: #fecaca;
        color: #dc2626;
    }

    .notif-trigger-btn.has-alert-critical:hover {
        background: #fee2e2;
        border-color: #fca5a5;
    }

    .notif-trigger-btn.has-alert-warning {
        background: #fffbeb;
        border-color: #fde68a;
        color: #d97706;
    }

    .notif-trigger-btn.has-alert-warning:hover {
        background: #fef3c7;
        border-color: #fcd34d;
    }

    .notif-bell-count {
        position: absolute;
        top: -6px;
        right: -7px;
        min-width: 17px;
        height: 16px;
        padding: 0 4px;
        border-radius: 9999px;
        background: #dc2626;
        color: #ffffff;
        font-size: 9.5px;
        font-weight: 700;
        line-height: 13px;
        text-align: center;
        border: 1.5px solid #ffffff;
        font-variant-numeric: tabular-nums;
        pointer-events: none;
    }

    .notif-trigger-btn.has-alert-warning .notif-bell-count {
        background: #d97706;
    }

    @media (prefers-reduced-motion: no-preference) {
        .notif-overlay:not(.hidden) {
            animation: notif-pop-in 140ms ease-out both;
        }
    }

    @keyframes notif-pop-in {
        from {
            opacity: 0;
            transform: translateY(-4px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* ── Notification panel ── */
    .notif-overlay {
        position: fixed;
        top: 66px;
        right: 16px;
        width: 416px;
        max-width: calc(100vw - 24px);
        z-index: 9995;
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 14px 32px -8px rgba(15, 23, 42, 0.16);
        overflow: hidden;
        transform-origin: top right;
    }

    .notif-header {
        padding: 12px 14px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        background: #ffffff;
    }

    .notif-title {
        font-size: 13.5px;
        font-weight: 700;
        color: #0f172a;
    }

    .notif-active-badge {
        font-size: 10px;
        font-weight: 600;
        padding: 2px 8px;
        border-radius: 9999px;
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
        white-space: nowrap;
    }

    .notif-active-badge.badge-all {
        background: #ecfdf5;
        color: #047857;
        border-color: #a7f3d0;
    }

    .notif-icon-btn {
        background: none;
        border: none;
        cursor: pointer;
        color: #64748b;
        padding: 5px;
        border-radius: 7px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background 150ms ease, color 150ms ease;
    }

    .notif-icon-btn:hover {
        background: #f1f5f9;
        color: #0f172a;
    }

    .notif-close {
        background: none;
        border: none;
        cursor: pointer;
        color: #94a3b8;
        font-size: 19px;
        line-height: 1;
        padding: 2px 6px;
        border-radius: 7px;
        transition: background 150ms ease, color 150ms ease;
    }

    .notif-close:hover {
        background: #f1f5f9;
        color: #0f172a;
    }

    /* Accessible Category Tabs (non-color underline indicator) */
    .notif-cat-tablist {
        display: flex;
        align-items: stretch;
        gap: 4px;
        padding: 0 12px;
        background: #ffffff;
        border-bottom: 1px solid #e2e8f0;
    }

    .notif-cat-tab {
        position: relative;
        flex: 1 1 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        padding: 9px 4px;
        border: 0;
        background: transparent;
        color: #64748b;
        font-size: 11.5px;
        font-weight: 600;
        cursor: pointer;
        white-space: nowrap;
        transition: color 150ms ease;
    }

    .notif-cat-tab:hover {
        color: #0f172a;
    }

    .notif-cat-tab[aria-selected="true"] {
        color: #0f172a;
    }

    .notif-cat-tab[aria-selected="true"]::after {
        content: "";
        position: absolute;
        inset: auto 8px 0;
        border-block-end: 2px solid #dc2626;
    }

    .notif-cat-count {
        font-size: 10px;
        font-weight: 700;
        padding: 1px 6px;
        border-radius: 9999px;
        background: #f1f5f9;
        color: #475569;
        font-variant-numeric: tabular-nums;
    }

    .notif-cat-tab[aria-selected="true"] .notif-cat-count {
        background: #fee2e2;
        color: #b91c1c;
    }

    /* Branch filter tabs */
    .notif-tabs-bar {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        background: #f8fafc;
        border-bottom: 1px solid #f1f5f9;
        overflow-x: auto;
        scroll-snap-type: x proximity;
        scrollbar-width: none;
        -webkit-overflow-scrolling: touch;
    }

    .notif-tabs-bar::-webkit-scrollbar {
        display: none;
    }

    .notif-tab {
        flex: none;
        scroll-snap-align: start;
        white-space: nowrap;
        font-size: 11px;
        font-weight: 600;
        padding: 3.5px 9px;
        border-radius: 9999px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #64748b;
        cursor: pointer;
        transition: background 150ms ease, color 150ms ease, border-color 150ms ease;
        user-select: none;
    }

    .notif-tab:hover {
        background: #f1f5f9;
        color: #1e293b;
        border-color: #cbd5e1;
    }

    .notif-tab.active {
        background: #1e293b;
        color: #ffffff;
        border-color: #1e293b;
    }

    .notif-branch-pill {
        display: inline-flex;
        align-items: center;
        font-size: 9.5px;
        font-weight: 600;
        padding: 1.5px 6px;
        border-radius: 5px;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        line-height: 1.2;
    }

    .notif-list {
        max-height: 380px;
        overflow-y: auto;
        overscroll-behavior: contain;
    }

    .notif-item {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 10px 14px;
        border-bottom: 1px solid #f1f5f9;
        transition: background 150ms ease;
    }

    .notif-item:hover {
        background: #f8fafc;
    }

    .notif-item:last-child {
        border-bottom: none;
    }

    .notif-dot {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        margin-top: 1px;
    }

    .notif-dot.dot-critical {
        background: #fef2f2;
        color: #dc2626;
    }

    .notif-dot.dot-warning {
        background: #fffbeb;
        color: #d97706;
    }

    .notif-name {
        font-size: 12.5px;
        font-weight: 600;
        color: #0f172a;
        line-height: 1.3;
        overflow: hidden;
        text-overflow: ellipsis;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
    }

    .notif-badge {
        display: inline-flex;
        align-items: center;
        font-size: 9.5px;
        font-weight: 700;
        padding: 1.5px 6px;
        border-radius: 5px;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }

    .notif-badge.badge-critical {
        background: #fef2f2;
        color: #b91c1c;
    }

    .notif-badge.badge-warning {
        background: #fffbeb;
        color: #b45309;
    }

    .notif-metric-box {
        text-align: right;
        flex-shrink: 0;
        font-variant-numeric: tabular-nums;
    }

    .notif-metric-main {
        font-size: 12px;
        font-weight: 700;
        line-height: 1.25;
        white-space: nowrap;
    }

    .notif-metric-main.is-critical {
        color: #dc2626;
    }

    .notif-metric-main.is-warning {
        color: #d97706;
    }

    .notif-metric-sub {
        font-size: 10px;
        color: #64748b;
        margin-top: 2px;
        white-space: nowrap;
    }

    .notif-footer-meta {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 5px;
        margin-top: 4px;
        font-size: 10.5px;
        color: #64748b;
    }

    .notif-code-chip {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 10px;
        color: #475569;
        background: #f1f5f9;
        padding: 1px 5px;
        border-radius: 4px;
    }

    .notif-panel-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 9px 14px;
        background: #f8fafc;
        border-top: 1px solid #f1f5f9;
        font-size: 11px;
    }

    .notif-footer-link {
        font-weight: 600;
        color: #2563eb;
        text-decoration: none;
    }

    .notif-footer-link:hover {
        text-decoration: underline;
    }

    .notif-export-btn {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 9px;
        border-radius: 7px;
        border: 1px solid #a7f3d0;
        background: #ecfdf5;
        color: #047857;
        font-size: 11px;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
        transition: background 150ms ease, border-color 150ms ease, color 150ms ease, opacity 150ms ease;
    }

    .notif-export-btn:hover {
        background: #d1fae5;
        border-color: #6ee7b7;
        color: #065f46;
    }

    .notif-export-btn:focus-visible {
        outline: 2px solid #059669;
        outline-offset: 2px;
    }

    .notif-export-btn:disabled {
        opacity: 0.65;
        cursor: wait;
    }

    .notif-empty {
        padding: 28px 18px;
        text-align: center;
        color: #64748b;
        font-size: 12.5px;
    }

    /* ── Mobile ── */
    @media (max-width: 768px) {
        .sidebar {
            transform: translateX(-100%);
        }

        .sidebar.open {
            transform: translateX(0);
        }

        .sidebar-overlay.open {
            display: block;
        }

        main {
            margin-left: 0;
        }

        .navbar-positions {
            margin-left: 0;
        }

        .hamburger-btn {
            display: flex;
        }

        .topbar {
            padding: 0 16px;
        }

        .topbar-date {
            display: none;
        }

        .notif-overlay {
            position: fixed;
            top: 68px;
            right: 8px;
            left: 8px;
            width: auto;
        }

        /* Bottom-sheet modals on mobile */
        .modal-hide,
        .modal-show {
            top: auto !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 0 !important;
            transform: none !important;
            width: 100% !important;
            max-width: 100% !important;
            border-radius: 24px 24px 0 0 !important;
            max-height: 85vh;
            overflow-y: auto;
        }

        .modal-hide {
            transform: translateY(100%) !important;
            opacity: 0;
        }

        .modal-show {
            transform: translateY(0) !important;
            opacity: 1;
        }
    }

    .select2-container .select2-selection--single {
        height: 41px !important;
    }

    .select2-container {
        z-index: 20 !important;
    }

    .select2-container.select2-container--open {
        z-index: 9999999 !important;
    }

    .select2-container .select2-selection--single .select2-selection__rendered {
        display: block;
        padding: 6px 18px !important;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
</style>

{{-- Sidebar overlay (mobile tap to close) --}}
<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

<div class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div style="display:flex; align-items:center; gap:12px; margin-bottom:4px;">
            <div class="brand-logo">
                <img src="{{ asset('img/sahabat-main.png') }}" alt="">
            </div>
            <div>
                @php
                    $pharmacy =
                        \App\Models\Pharmacies::where('id', getActivePharmacyId())->first() ?? auth()->user()->pharmacy;
                    $brandName = $pharmacy ? $pharmacy->name : 'SAHABAT PMI';
                @endphp
                <div class="brand-name font-poppins">{{ $brandName }}</div>
                <div class="brand-sub"></div>
            </div>
        </div>
    </div>
    {{-- Sahabat Finance Button (Khusus Finance, General Manager, & HO / Permission finance.manage) --}}
    @if (hasFeatureAccess('finance.manage', 'Finance|General Manager|administrator|HO'))
        <div class="finance-wrap">
            <a href="{{ route('finance.index') }}"
                class="finance-btn {{ request()->is('finance*') || request()->is('pareto*') ? 'active' : '' }}"
                title="Sahabat Finance - Analisis Pareto & Profit">
                <div class="finance-icon-box">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                        <path d="M3 3v18h18" />
                        <path d="M3 6h18" />
                        <path d="M3 8c10 0 8 9 18 9" />
                    </svg>
                </div>
                <div class="finance-content">
                    <div class="finance-title-row">
                        <span class="finance-title">Sahabat Finance</span>
                    </div>
                    <span class="finance-sub">Akun, Pengeluaran, &amp; Profit</span>
                </div>

            </a>
        </div>
    @endif
    <div class="sidebar-nav">
        <div class="nav-section-title">Menu Utama</div>

        <a href="{{ url('dashboard') }}" class="nav-item {{ request()->is('dashboard') ? 'active' : '' }}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="3" width="7" height="7" />
                <rect x="14" y="3" width="7" height="7" />
                <rect x="14" y="14" width="7" height="7" />
                <rect x="3" y="14" width="7" height="7" />
            </svg>
            Dashboard
        </a>

        @if (!isWarehousePharmacy() && hasFeatureAccess('sales.pos', 'General Manager|Kasir|HO|administrator|manager|Manager|Koordinator|koordinator|Online|Online Grab|Online Shopee|Digital|UMKM|operator|Operator|Finance'))
            <a href="{{ url('transaction/upds') }}"
                class="nav-item {{ request()->is('transaction/*') ? 'active' : '' }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z" />
                    <line x1="3" y1="6" x2="21" y2="6" />
                    <path d="M16 10a4 4 0 0 1-8 0" />
                </svg>
                Penjualan
            </a>
        @endif

        @if (canAccessPurchasing())
            <a href="{{ route('receiving.index') }}"
                class="nav-item {{ (request()->is('receiving*') || request()->is('receive/*')) && !request()->is('receiving/rincian*') && !request()->is('orders/*/rincian*') ? 'active' : '' }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="9" cy="21" r="1" />
                    <circle cx="20" cy="21" r="1" />
                    <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" />
                </svg>
                Pembelian
            </a>
            <a href="{{ route('receiving.rincian') }}"
                class="nav-item {{ request()->is('*rincian*') ? 'active' : '' }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                    <polyline points="14 2 14 8 20 8" />
                    <line x1="16" y1="13" x2="8" y2="13" />
                    <line x1="16" y1="17" x2="8" y2="17" />
                    <polyline points="10 9 9 9 8 9" />
                </svg>
                Rincian
            </a>
        @endif

        @if (!isOnlineRole())
            @if (hasFeatureAccess(['supplies.view', 'supplies.opname', 'supplies.revision', 'supplies.warehouse_stock'], 'General Manager|Kasir|Gudang PMI|HO|administrator|manager|Manager|Koordinator|koordinator|operator|Operator|UMKM|Finance'))
                <a onclick="openModal('logModal')" class="nav-item {{ request()->is('inventory*') ? 'active' : '' }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path
                            d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96" />
                        <line x1="12" y1="22.08" x2="12" y2="12" />
                    </svg>
                    Persediaan
                </a>
            @endif
        @endif

        @if (hasFeatureAccess('transfers.manage', 'General Manager|Kasir|Gudang PMI|HO|administrator|manager|Manager|Koordinator|koordinator|Online|Online Grab|Online Shopee|Digital|UMKM|operator|Operator|Finance'))
            <a width="16" height="16" onclick="openModal('transfersModal')"
                class="nav-item {{ request()->is('transfers*') || request()->is('inventory*') ? 'active' : '' }}">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-transfer">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                    <path d="M20 10h-16l5.5 -6" />
                    <path d="M4 14h16l-5.5 6" />
                </svg>
                Mutasi
            </a>
        @endif


        <div class="nav-section-title">Statistik</div>

        @if (!isWarehousePharmacy() && hasFeatureAccess(['sales.data', 'sales.retur', 'sales.reject'], 'General Manager|Kasir|HO|administrator|manager|Manager|Koordinator|koordinator|Online|Online Grab|Online Shopee|Digital|UMKM|operator|Operator|Finance'))
            <a onclick="openModal('salesModal')" class="nav-item {{ request()->is('sales*') ? 'active' : '' }}"
                style="cursor:pointer;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="12" y1="20" x2="12" y2="10" />
                    <line x1="18" y1="20" x2="18" y2="4" />
                    <line x1="6" y1="20" x2="6" y2="16" />
                    <polyline points="1 20 23 20" />
                </svg>
                Data Penjualan
            </a>
        @endif

        @if (canAccessPurchasing())
            <a onclick="openModal('receivingModal')"
                class="nav-item {{ request()->is('purchase*') ? 'active' : '' }}" style="cursor:pointer;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="1" y="3" width="15" height="13" rx="2" />
                    <path d="M16 8h4l4 5v4h-8V8z" />
                    <circle cx="5.5" cy="18.5" r="2.5" />
                    <circle cx="18.5" cy="18.5" r="2.5" />
                </svg>
                Data Pembelian
            </a>
        @endif

        @if (hasFeatureAccess('patients.manage', 'HO|operator|Operator|administrator|Koordinator|koordinator|General Manager'))
            <a href="{{ route('patients.index') }}" class="nav-item {{ request()->is('patients*') ? 'active' : '' }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                    <circle cx="12" cy="7" r="4"></circle>
                </svg>
                Data Pasien
            </a>

            <a href="{{ route('master.patient-transactions.index') }}"
                class="nav-item {{ request()->is('master/patient-transactions*') ? 'active' : '' }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path
                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                    </path>
                </svg>
                Kunjungan Pasien
            </a>

            <a href="{{ route('master.patient-medicine-cards.index') }}"
                class="nav-item {{ request()->is('master/patient-medicine-cards*') ? 'active' : '' }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2" />
                    <rect x="9" y="3" width="6" height="4" rx="1" />
                    <path d="M9 14l2 2 4-4" />
                </svg>
                Kartu Obat Pasien
            </a>
        @endif

        <div class="nav-section-title">Pusat Laporan & Export</div>

        @if (!isOnlineRole() && hasFeatureAccess('reports.export_center', 'General Manager|Kasir|Gudang PMI|HO|administrator|manager|Manager|Koordinator|koordinator|UMKM|operator|Operator|Finance'))
            <a onclick="openModal('exportCenterModal')" class="nav-item"
                style="cursor:pointer; background: rgba(56, 189, 248, 0.1); border-left: 3px solid #38bdf8;">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round"
                    class="icon icon-tabler icons-tabler-outline icon-tabler-file-spreadsheet text-sky-400">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                    <path d="M14 3v4a1 1 0 0 0 1 1h4" />
                    <path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2z" />
                    <path d="M8 11h8v7h-8z" />
                    <path d="M8 15h8" />
                    <path d="M11 11v7" />
                </svg>
                <span style="font-weight:600; color:#fff;">Pusat Export</span>
                {{-- <span
                    style="margin-left:auto; font-size:9px; font-weight:700; background:rgba(56,189,248,0.25); color:#7dd3fc; padding:2px 6px; border-radius:4px; text-transform:uppercase;">Laporan
                    Kefarmasian</span> --}}
            </a>
        @endif

        @if (!isWarehousePharmacy() && (isOnlineRole() || hasFeatureAccess('reports.export_center', 'General Manager|Kasir|HO|administrator|manager|Manager|Koordinator|koordinator|Online|Online Grab|Online Shopee|Digital|UMKM|operator|Operator|Finance')))
            <a onclick="openModal('reportModal')" class="nav-item" style="cursor:pointer;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                    <polyline points="14 2 14 8 20 8" />
                    <line x1="16" y1="13" x2="8" y2="13" />
                    <line x1="16" y1="17" x2="8" y2="17" />
                </svg>
                Laporan Penjualan
            </a>
        @endif

        @if (canAccessPurchasing() && hasFeatureAccess('reports.export_center', 'General Manager|Kasir|Gudang PMI|HO|administrator|manager|Manager|Koordinator|koordinator|UMKM|operator|Operator|Finance'))
            <a onclick="openModal('orderReportModal')" class="nav-item" style="cursor:pointer;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z" />
                    <line x1="3" y1="6" x2="21" y2="6" />
                    <path d="M16 10a4 4 0 01-8 0" />
                </svg>
                Laporan Pembelian
            </a>
        @endif

        @if (hasFeatureAccess('reports.pareto', 'Finance|General Manager|administrator|HO|Koordinator|koordinator'))
            @if (!isWarehousePharmacy() && !isOnlineRole())
                <a href="{{ route('pareto.index') }}" class="nav-item {{ request()->is('pareto*') ? 'active' : '' }}"
                    style="cursor:pointer;">

                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-chart-sankey">
                        <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                        <path d="M3 3v18h18" />
                        <path d="M3 6h18" />
                        <path d="M3 8c10 0 8 9 18 9" />
                    </svg>
                    Pareto
                </a>
            @endif
        @endif

        @if (hasFeatureAccess('reports.special_medicines', 'General Manager|Koordinator|koordinator|manager|Manager|administrator'))
            <a href="{{ route('reported-medicines.index') }}"
                class="nav-item {{ request()->is('reported-medicines*') ? 'active' : '' }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path
                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Pelaporan Obat
            </a>
        @endif

        @if (hasFeatureAccess('ho.analytics', 'HO|administrator'))
            <div class="nav-section-title">Head Office (HO)</div>

            <a href="{{ route('ho.analytics') }}" class="nav-item {{ request()->is('ho/analytics*') ? 'active' : '' }}"
                style="background: linear-gradient(135deg, rgba(99, 102, 241, 0.15) 0%, rgba(139, 92, 246, 0.15) 100%); border-left: 3px solid #6366f1;">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round"
                    class="icon icon-tabler icons-tabler-outline icon-tabler-presentation-analytics text-indigo-400">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                    <path d="M9 12v-4" />
                    <path d="M15 12v-2" />
                    <path d="M12 12v-1" />
                    <path d="M3 4h18" />
                    <path d="M4 4v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-10" />
                    <path d="M12 16v4" />
                    <path d="M9 20h6" />
                </svg>
                <span style="font-weight: 700; color: #fff;">Executive Analytics</span>
                <span
                    style="margin-left:auto; font-size:9px; font-weight:800; background:rgba(99,102,241,0.3); color:#a5b4fc; padding:2px 6px; border-radius:4px; text-transform:uppercase;">HO</span>
            </a>
        @endif

        @if (hasFeatureAccess('master.data', 'HO|operator|Operator|administrator|Koordinator|koordinator|General Manager'))
            <div class="nav-section-title">Master Data</div>

            <a onclick="openModal('masterModal')" class="nav-item" style="cursor:pointer;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <ellipse cx="12" cy="5" rx="9" ry="3" />
                    <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3" />
                    <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5" />
                </svg>
                Master Data
            </a>
        @endif

        @if (hasFeatureAccess(['manager.access', 'users.manage', 'roles.manage', 'pharmacies.manage'], 'General Manager|manager|Manager|administrator'))
            <div class="nav-section-title">Manager Access</div>

            <a onclick="openModal('managerAccessModal')"
                class="nav-item {{ request()->routeIs('general-manager.*') ? 'active' : '' }}" style="cursor:pointer;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                    <path d="M9 12l2 2 4-4" />
                </svg>
                Manager Access
            </a>
        @endif

        <div class="nav-section-title">Akun</div>

        <a href="{{ url('profile') }}" class="nav-item {{ request()->is('profile*') ? 'active' : '' }}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                <circle cx="9" cy="7" r="4" />
            </svg>
            Profil
        </a>

        @if (hasFeatureAccess('reports.staff_stats', 'General Manager|administrator'))
            <a href="{{ url('staff-stats') }}" class="nav-item {{ request()->is('staff-stats*') ? 'active' : '' }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                    <circle cx="9" cy="7" r="4" />
                </svg>
                Statistik Kasir
            </a>
        @endif

        <a href="{{ route('logout') }}"
            onclick="event.preventDefault(); document.getElementById('logout-form').submit();" class="nav-item"
            style="color:#f87171;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                <polyline points="16 17 21 12 16 7" />
                <line x1="21" y1="12" x2="9" y2="12" />
            </svg>
            Keluar
        </a>

        <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display:none;">
            @csrf
        </form>
    </div>

    <div class="sidebar-footer">
        <div class="user-chip">
            <div class="avatar">{{ strtoupper(substr(Auth::user()->name, 0, 2)) }}</div>
            <div>
                <div style="font-size:13px; font-weight:600; color:#e2e8f0;">{{ Auth::user()->name }}</div>
                <div style="font-size:11px; color:#64748b;">{{ auth()->user()->getRoleNames()->first() }}</div>
            </div>
        </div>
    </div>
</div>

{{-- Topbar --}}
<div class="navbar-positions">
    <div class="topbar justify-between md:justify-end">
        <button class="hamburger-btn" onclick="toggleSidebar()" aria-label="Toggle menu">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round">
                <line x1="3" y1="6" x2="21" y2="6" />
                <line x1="3" y1="12" x2="21" y2="12" />
                <line x1="3" y1="18" x2="21" y2="18" />
            </svg>
        </button>

        <div class="topbar-right flex items-center gap-4">

            @if (hasFeatureAccess('branch.switch_and_filter', 'HO|General Manager|Koordinator|koordinator|administrator'))
                <!-- Pharmacy Selector -->
                <div class="flex items-center gap-2">
                    <form action="{{ route('pharmacy.switch') }}" method="POST" class="m-0 flex items-center gap-2">
                        @csrf
                        <select name="pharmacy_id" onchange="this.form.submit()"
                            class="text-xs sm:text-sm w-[110px] sm:w-auto border-gray-200 rounded-lg focus:ring-violet-500 focus:border-violet-500 font-medium text-gray-700 py-1.5 pl-2 pr-6 sm:pl-3 sm:pr-8 text-ellipsis overflow-hidden">
                            @php
                                $branches = \App\Models\Pharmacies::whereIn('id', [1, 9, 2, 3, 4, 5])
                                    ->orderByRaw('CASE id WHEN 1 THEN 1 WHEN 9 THEN 2 WHEN 2 THEN 3 WHEN 3 THEN 4 WHEN 4 THEN 5 WHEN 5 THEN 6 ELSE 7 END')
                                    ->get();
                                $activeId = getActivePharmacyId();
                            @endphp
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" {{ $activeId == $branch->id ? 'selected' : '' }}>
                                    {{ $branch->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                </div>

                <div class="hidden sm:block h-5 w-px bg-gray-200"></div>
            @endif

            <!-- Tanggal -->
            <div class="hidden sm:block topbar-date text-sm font-medium text-gray-600">
                {{ \Carbon\Carbon::now()->locale('id')->isoFormat('dddd, D MMMM YYYY') }}
            </div>

            <!-- Garis Pemisah (Opsional, agar terlihat lebih rapi) -->
            <div class="hidden sm:block h-5 w-px bg-gray-200"></div>

            <!-- Tombol Notifikasi Stok & ED -->
            <div class="flex items-center">
                <button id="notif-bell-btn" type="button" class="notif-trigger-btn"
                    onclick="toggleModal('notif-modal'); loadStockNotifications();"
                    title="Notifikasi Stok Rendah & Dekat ED" aria-label="Notifikasi stok rendah dan dekat kedaluwarsa"
                    aria-haspopup="dialog" aria-controls="notif-modal">
                    <svg class="notif-bell-svg" width="18" height="18" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"
                        aria-hidden="true">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9" />
                        <path d="M13.73 21a2 2 0 0 1-3.46 0" />
                    </svg>
                    <span id="notif-bell-count" class="notif-bell-count hidden" aria-live="polite"></span>
                </button>
            </div>

            <!-- Tombol Akhiri Shift -->
            <a href="http://127.0.0.1:8000/logout"
                onclick="event.preventDefault(); document.getElementById('logout-form').submit();"
                class="inline-flex items-center gap-2 border-[1px] rounded-lg bg-red-50 px-4 py-2 text-sm font-semibold text-red-600 shadow-sm transition-all hover:bg-red-100 hover:text-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-1">

                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                    <polyline points="16 17 21 12 16 7"></polyline>
                    <line x1="21" y1="12" x2="9" y2="12"></line>
                </svg>
                Akhiri Shift
            </a>
        </div>
    </div>
</div>

{{-- Modal backdrop --}}
<div id="modalBackdrop" class="hidden fixed inset-0 bg-black bg-opacity-40 z-[9998]"></div>



{{-- Orders Report Modal --}}
{{-- Orders Report Modal --}}
<div id="orderReportModal"
    class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
    md:w-[62%] w-[800px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">

    {{-- Header --}}
    <div class="bg-slate-800 px-6 py-5 flex items-center justify-between">
        <div>
            <p class="text-slate-400 text-xs font-semibold tracking-widest uppercase mb-1">Manajemen Sistem</p>
            <h2 class="text-white text-xl font-semibold">Laporan Pembelian</h2>
        </div>
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 bg-white/10 rounded-2xl flex items-center justify-center">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="white"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z" />
                    <line x1="3" y1="6" x2="21" y2="6" />
                    <path d="M16 10a4 4 0 01-8 0" />
                </svg>
            </div>
            <button
                class="closeModal w-10 h-10 bg-white/10 hover:bg-white/20 rounded-2xl flex items-center justify-center transition">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="white"
                    stroke-width="2.5">
                    <line x1="18" y1="6" x2="6" y2="18" />
                    <line x1="6" y1="6" x2="18" y2="18" />
                </svg>
            </button>
        </div>
    </div>

    {{-- Scrollable content --}}
    <div class="max-h-[75vh] overflow-y-auto">
        <div id="orderReportContent" class="px-5 py-5 space-y-5">

            {{-- Report type grid --}}
            <div>
                <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Jenis Laporan</p>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-2" id="order-report-grid">

                    <button onclick="selectOrderReport(this)" data-active="true"
                        class="order-report-btn flex items-center gap-3 p-3 rounded-2xl border border-violet-200 bg-violet-50 text-left transition-all">
                        <div class="w-8 h-8 rounded-xl bg-violet-100 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#7c3aed"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="7" height="7" />
                                <rect x="14" y="3" width="7" height="7" />
                                <rect x="3" y="14" width="7" height="7" />
                                <rect x="14" y="14" width="7" height="7" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-violet-700">Pembelian</span>
                    </button>

                    <button onclick="selectOrderReport(this)"
                        class="order-report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-emerald-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#059669"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2V9M9 21H5a2 2 0 01-2-2V9m0 0h18" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Pembelian Faktur</span>
                    </button>

                    <button onclick="selectOrderReport(this)"
                        class="order-report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-indigo-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#4f46e5"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="5" width="20" height="14" rx="2" />
                                <line x1="2" y1="10" x2="22" y2="10" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Kredit</span>
                    </button>

                    <button onclick="selectOrderReport(this)"
                        class="order-report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-amber-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#d97706"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
                                <polyline points="3.27 6.96 12 12.01 20.73 6.96" />
                                <line x1="12" y1="22.08" x2="12" y2="12" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Konsinyasi</span>
                    </button>

                    <button onclick="selectOrderReport(this)"
                        class="order-report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-blue-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#2563eb"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="5" width="20" height="14" rx="2" />
                                <line x1="2" y1="10" x2="22" y2="10" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Tunai</span>
                    </button>

                    <button onclick="selectOrderReport(this)"
                        class="order-report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-rose-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#e11d48"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10" />
                                <polyline points="12 6 12 12 16 14" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Jatuh Tempo</span>
                    </button>

                </div>
            </div>

            <div class="h-px bg-slate-100"></div>

            {{-- Date range --}}
            <div>
                <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Rentang Tanggal</p>
                <div class="flex items-center gap-2">
                    <input type="text" value="{{ \Carbon\Carbon::now()->format('Y-m-d') }}" id="order_start_date"
                        autocomplete="off"
                        class="flatpickr-date flex-1 text-sm border border-slate-200 rounded-xl px-3 py-2 text-slate-700 bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300 cursor-pointer" />
                    <span class="text-slate-400 text-sm font-medium">—</span>
                    <input type="text" value="{{ \Carbon\Carbon::now()->format('Y-m-d') }}" id="order_end_date"
                        autocomplete="off"
                        class="flatpickr-date flex-1 text-sm border border-slate-200 rounded-xl px-3 py-2 text-slate-700 bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300 cursor-pointer" />
                </div>
            </div>

            <div class="h-px bg-slate-100"></div>

            {{-- Conditional filters --}}
            <div id="order_type_filter" style="display:none;">
                <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Filter Tipe</p>
                <div class="flex gap-2">
                    <div data-value="rekap" onclick="selectOrderOption(this)"
                        class="order-opt flex items-center gap-4 p-2 px-3 flex-1 rounded-2xl border-2 border-blue-400 bg-blue-50 cursor-pointer transition-all duration-200 hover:-translate-y-0.5">
                        <div
                            class="order-icon-box w-7 h-7 rounded-xl flex items-center justify-center shrink-0 bg-blue-400 transition-all duration-200">
                            <svg class="order-icon-svg text-white" width="14" height="14" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                <polyline points="14 2 14 8 20 8" />
                                <line x1="16" y1="13" x2="8" y2="13" />
                                <line x1="16" y1="17" x2="8" y2="17" />
                            </svg>
                        </div>
                        <div>
                            <p class="order-opt-title text-[12px] font-semibold tracking-tight text-blue-900 m-0">Rekap
                            </p>
                            <p class="order-opt-desc text-[9px] text-blue-500 m-0 mt-0.5">Hasil perhitungan keseluruhan
                            </p>
                        </div>
                    </div>
                    <div data-value="detail" onclick="selectOrderOption(this)"
                        class="order-opt flex items-center gap-4 p-2 px-3 flex-1 rounded-2xl border-2 border-gray-200 bg-white cursor-pointer transition-all duration-200 hover:-translate-y-0.5">
                        <div
                            class="order-icon-box w-7 h-7 rounded-xl flex items-center justify-center shrink-0 bg-gray-100 transition-all duration-200">
                            <svg class="order-icon-svg text-gray-400" width="14" height="14"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="11" cy="11" r="8" />
                                <line x1="21" y1="21" x2="16.65" y2="16.65" />
                                <line x1="11" y1="8" x2="11" y2="14" />
                                <line x1="8" y1="11" x2="14" y2="11" />
                            </svg>
                        </div>
                        <div>
                            <p class="order-opt-title text-[12px] font-semibold tracking-tight text-gray-800 m-0">
                                Detail</p>
                            <p class="order-opt-desc text-[9px] text-gray-400 m-0 mt-0.5">Menampilkan seluruh data</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Payment type filter for Pembelian Faktur --}}
            <div id="order_payment_type_filter" style="display:none;">
                <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Tipe Pembayaran</p>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    <button type="button" data-value="Semua" onclick="selectOrderPaymentOption(this)"
                        class="order-payment-opt flex items-center justify-center py-2.5 px-3 rounded-2xl border-2 border-emerald-500 bg-emerald-50 text-emerald-800 font-semibold text-xs transition-all duration-200 hover:-translate-y-0.5">
                        Semua
                    </button>
                    <button type="button" data-value="Kredit" onclick="selectOrderPaymentOption(this)"
                        class="order-payment-opt flex items-center justify-center py-2.5 px-3 rounded-2xl border-2 border-gray-200 bg-white text-gray-700 font-semibold text-xs transition-all duration-200 hover:-translate-y-0.5 hover:border-slate-300">
                        Kredit
                    </button>
                    <button type="button" data-value="Tunai" onclick="selectOrderPaymentOption(this)"
                        class="order-payment-opt flex items-center justify-center py-2.5 px-3 rounded-2xl border-2 border-gray-200 bg-white text-gray-700 font-semibold text-xs transition-all duration-200 hover:-translate-y-0.5 hover:border-slate-300">
                        Tunai
                    </button>
                    <button type="button" data-value="Konsinyasi" onclick="selectOrderPaymentOption(this)"
                        class="order-payment-opt flex items-center justify-center py-2.5 px-3 rounded-2xl border-2 border-gray-200 bg-white text-gray-700 font-semibold text-xs transition-all duration-200 hover:-translate-y-0.5 hover:border-slate-300">
                        Konsinyasi
                    </button>
                </div>
            </div>

            {{-- Supplier/Creditor select --}}
            <div id="order_supplier_select" style="display:none;">
                @php
                    $getcreditor = \Illuminate\Support\Facades\Cache::remember('sidebar_creditors', 3600, function () {
                        return \App\Models\Creditor::select('code', 'name')->orderBy('name')->get();
                    });
                @endphp
                <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Pilih PBF / Kreditur</p>
                <select id="order_supplier" name="order_supplier" class="w-full select2-order-supplier">
                    <option value="">Semua PBF / Kreditur</option>
                    @foreach ($getcreditor as $creditor)
                        <option value="{{ $creditor->code }}">{{ $creditor->name }} ({{ $creditor->code }})</option>
                    @endforeach
                </select>
            </div>

        </div>
    </div>

    {{-- Footer submit — outside scroll area, always visible --}}
    <div class="mb-5 mx-5 grid grid-cols-2 gap-3">
        <button onclick="getOrderReport('preview')"
            class="group w-full flex items-center justify-center gap-2 bg-slate-100 hover:bg-slate-200 active:scale-[0.98] text-slate-700 text-sm font-semibold py-3 rounded-2xl transition-all duration-200 border border-slate-200/60">
            <svg class="w-4 h-4 text-slate-500 transition-transform duration-200 group-hover:scale-110"
                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                stroke-linejoin="round">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                <circle cx="12" cy="12" r="3"></circle>
            </svg>
            Preview
        </button>
        <button onclick="getOrderReport('download')"
            class="group w-full flex items-center justify-center gap-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 shadow-md shadow-emerald-600/20 hover:shadow-lg hover:shadow-emerald-600/30 active:scale-[0.98] text-white text-sm font-semibold py-3 rounded-2xl transition-all duration-200">
            <svg class="w-4 h-4 transition-transform duration-200 group-hover:translate-y-0.5" viewBox="0 0 24 24"
                fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"
                stroke-linejoin="round">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                <polyline points="7 10 12 15 17 10"></polyline>
                <line x1="12" y1="15" x2="12" y2="3"></line>
            </svg>
            <span>Download</span>
        </button>
    </div>
</div>


{{-- Report Modal --}}
<div id="reportModal"
    class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
    w-[92%] max-w-[880px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">
    <div class="bg-slate-800 px-6 py-5 flex items-center justify-between">
        <div>
            <p class="text-slate-400 text-xs font-semibold tracking-widest uppercase mb-1">Manajemen Sistem</p>
            <h2 class="text-white text-xl font-semibold" id="reporttitle">Laporan Penjualan</h2>
        </div>
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 bg-white/10 rounded-2xl flex items-center justify-center">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="white"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                    <polyline points="14,2 14,8 20,8" />
                    <line x1="16" y1="13" x2="8" y2="13" />
                    <line x1="16" y1="17" x2="8" y2="17" />
                </svg>
            </div>
            <button
                class="closeModal w-10 h-10 bg-white/10 hover:bg-white/20 rounded-2xl flex items-center justify-center transition">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="white"
                    stroke-width="2.5">
                    <line x1="18" y1="6" x2="6" y2="18" />
                    <line x1="6" y1="6" x2="18" y2="18" />
                </svg>
            </button>
        </div>
    </div>

    {{-- Modal Body with Scroll --}}
    <div class="max-h-[75vh] overflow-y-auto">
        <div id="reportcontent" class="px-5 py-5 space-y-5">
            <div>
                <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Jenis Laporan</p>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-2" id="report-grid">

                    <button onclick="selectReport(this)" data-active="true"
                        class="report-btn flex items-center gap-3 p-3 rounded-2xl border border-violet-200 bg-violet-50 text-left transition-all">
                        <div class="w-8 h-8 rounded-xl bg-violet-100 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#7c3aed"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="7" height="7" />
                                <rect x="14" y="3" width="7" height="7" />
                                <rect x="3" y="14" width="7" height="7" />
                                <rect x="14" y="14" width="7" height="7" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-violet-700">LIPH</span>
                    </button>

                    <button onclick="selectReport(this)"
                        class="report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-emerald-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#059669"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2V9M9 21H5a2 2 0 01-2-2V9m0 0h18" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Obat</span>
                    </button>

                    <button onclick="selectReport(this)"
                        class="report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-amber-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#d97706"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="3" />
                                <path
                                    d="M12 1v4M12 19v4M4.22 4.22l2.83 2.83M16.95 16.95l2.83 2.83M1 12h4M19 12h4M4.22 19.78l2.83-2.83M16.95 7.05l2.83-2.83" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Golongan</span>
                    </button>

                    <button onclick="selectReport(this)"
                        class="report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-orange-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#ea580c"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 7h2l2 9h10l2-9h2M3 7l1-4h16l1 4M9 16v2m6-2v2" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Pabrik</span>
                    </button>

                    <button onclick="selectReport(this)"
                        class="report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-pink-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#db2777"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2" />
                                <circle cx="12" cy="7" r="4" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Dokter</span>
                    </button>

                    <button onclick="selectReport(this)"
                        class="report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-sky-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#0284c7"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="M9 12h6M9 16h6M17 2H7a2 2 0 00-2 2v18l3-3 2 3 2-3 2 3 2-3 3 3V4a2 2 0 00-2-2z" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Daftar Resep</span>
                    </button>

                    <button onclick="selectReport(this)"
                        class="report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-teal-50 flex items-center justify-center flex-shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#0d9488"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="1 4 1 10 7 10" />
                                <path d="M3.51 15a9 9 0 102.13-9.36L1 10" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Retur Jual</span>
                    </button>

                    <button onclick="selectReport(this)"
                        class="report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-indigo-50 flex items-center justify-center flex-shrink-0">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#4f46e5"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                <path d="M3 21l18 0" />
                                <path d="M3 10l18 0" />
                                <path d="M5 6l7 -3l7 3" />
                                <path d="M4 10l0 11" />
                                <path d="M20 10l0 11" />
                                <path d="M8 14l0 3" />
                                <path d="M12 14l0 3" />
                                <path d="M16 14l0 3" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Pembayaran</span>
                    </button>

                    <button onclick="selectReport(this)"
                        class="report-btn flex items-center gap-3 p-3 rounded-2xl border border-slate-100 bg-slate-50 text-left transition-all hover:border-slate-200 hover:bg-white">
                        <div class="w-8 h-8 rounded-xl bg-cyan-50 flex items-center justify-center flex-shrink-0">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#0891b2"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 19V5M4 19h17M8 15l3-4 3 2 5-7" />
                                <circle cx="19" cy="6" r="1" />
                            </svg>
                        </div>
                        <span class="text-sm font-semibold text-slate-600">Monitoring Penjualan</span>
                    </button>

                </div>
            </div>

            <div class="h-px bg-slate-100"></div>

            <div id="date_range_filter">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 m-0">Rentang Tanggal</p>
                    <div id="quick_date_presets" class="flex items-center gap-1">
                        <button type="button" onclick="setQuickDateRange('1_month')"
                            class="text-[11px] px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 font-medium transition">1
                            Bulan</button>
                        <button type="button" onclick="setQuickDateRange('3_months')"
                            class="text-[11px] px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 font-medium transition">3
                            Bulan</button>
                        <button type="button" onclick="setQuickDateRange('6_months')"
                            class="text-[11px] px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 font-medium transition">6
                            Bulan</button>
                        <button type="button" onclick="setQuickDateRange('this_year')"
                            class="text-[11px] px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 font-medium transition">Tahun
                            Ini</button>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <input type="text" value="{{ \Carbon\Carbon::now()->format('Y-m-d') }}" id="sales_start_date"
                        name="start_date" autocomplete="off"
                        class="flatpickr-date flex-1 text-sm border border-slate-200 rounded-xl px-3 py-2 text-slate-700 bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300 cursor-pointer" />
                    <span class="text-slate-400 text-sm font-medium">—</span>
                    <input type="text" value="{{ \Carbon\Carbon::now()->format('Y-m-d') }}" id="sales_end_date"
                        name="end_date" autocomplete="off"
                        class="flatpickr-date flex-1 text-sm border border-slate-200 rounded-xl px-3 py-2 text-slate-700 bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300 cursor-pointer" />
                </div>
            </div>

            <div id="month_year_filter" style="display:none">
                <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Periode Laporan</p>
                <div class="grid grid-cols-2 gap-3">
                    <label class="text-xs font-medium text-slate-500">Bulan
                        <select id="sales_month"
                            class="mt-1 w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 text-slate-700 bg-slate-50 focus:outline-none focus:ring-2 focus:ring-violet-200">
                            @foreach ([1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'] as $monthNumber => $monthName)
                                <option value="{{ $monthNumber }}" @selected(now()->month === $monthNumber)>{{ $monthName }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-xs font-medium text-slate-500">Tahun
                        <input id="sales_year" type="number" min="2000" max="2100"
                            value="{{ now()->year }}"
                            class="mt-1 w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 text-slate-700 bg-slate-50 focus:outline-none focus:ring-2 focus:ring-violet-200" />
                    </label>
                </div>
            </div>

            <div class="h-px bg-slate-100"></div>

            <div>
                <div id="date_filter">
                    <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Filter Shift</p>
                    <div class="flex gap-2 mb-3">
                        <button onclick="setFilter('semua', this)" id="btn-semua"
                            class="flex-1 flex items-center gap-2 px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 text-sm font-semibold transition-all">
                            <span class="w-3.5 h-3.5 rounded-full border-2 border-slate-300 flex-shrink-0"></span>
                            Semua
                        </button>
                        <button onclick="setFilter('shift', this)" id="btn-shift"
                            class="flex-1 flex items-center gap-2 px-3 py-2.5 rounded-xl border border-slate-800 bg-slate-800 text-white text-sm font-semibold transition-all">
                            <span class="w-3.5 h-3.5 rounded-full border-2 border-slate-300 flex-shrink-0"></span>
                            Per Shift
                        </button>
                        <button onclick="setFilter('online', this)" id="btn-online"
                            class="flex-1 flex items-center gap-2 px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 text-sm font-semibold transition-all">
                            <span class="w-3.5 h-3.5 rounded-full border-2 border-slate-300 flex-shrink-0"></span>
                            Online
                        </button>
                    </div>
                </div>
                @php
                    $getshift = \Illuminate\Support\Facades\Cache::remember('sidebar_shifts', 3600, function () {
                        $shifts = \App\Models\Shifts::where('status', 1)->select('id', 'name')->get();
                        return $shifts->isNotEmpty() ? $shifts : \App\Models\Shifts::select('id', 'name')->get();
                    });
                @endphp
                <div id="shift-select">
                    <select id="shift" name="shift"
                        class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2 text-slate-700 bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300 pr-8">
                        <option value="">Semua Shift</option>
                        @foreach ($getshift as $shift)
                            <option value="{{ $shift->id }}">{{ $shift->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="type_filter" style="display:none;">
                    <div class="py-2 w-full">
                        <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Filter Tipe</p>
                        <div class="flex gap-2">
                            <div data-value="rekap" onclick="selectOption(this)"
                                class="opt flex items-center gap-4 p-2.5 px-3 flex-1 rounded-2xl border-2 border-blue-400 bg-blue-50 cursor-pointer transition-all duration-200 hover:-translate-y-0.5">
                                <div
                                    class="icon-box w-7 h-7 rounded-xl flex items-center justify-center shrink-0 bg-blue-400 transition-all duration-200">
                                    <svg class="icon-svg text-white" width="14" height="14"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                        stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                        <polyline points="14 2 14 8 20 8" />
                                        <line x1="16" y1="13" x2="8" y2="13" />
                                        <line x1="16" y1="17" x2="8" y2="17" />
                                        <polyline points="10 9 9 9 8 9" />
                                    </svg>
                                </div>
                                <div>
                                    <p class="opt-title text-[12px] font-semibold tracking-tight text-blue-900 m-0">
                                        Rekap
                                    </p>
                                    <p class="opt-desc text-[9px] text-blue-500 m-0 mt-0.5">Hasil Perhitungan
                                        Keseluruhan
                                    </p>
                                </div>
                            </div>

                            <div data-value="rekap_bulanan" id="opt-rekap-bulanan" onclick="selectOption(this)"
                                class="opt flex items-center gap-4 p-2.5 px-3 flex-1 rounded-2xl border-2 border-gray-200 bg-white cursor-pointer transition-all duration-200 hover:-translate-y-0.5 hover:border-gray-300 hover:bg-gray-50">
                                <div
                                    class="icon-box w-7 h-7 rounded-xl flex items-center justify-center shrink-0 bg-gray-100 transition-all duration-200">
                                    <svg class="icon-svg text-gray-400" width="14" height="14"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                        stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="4" width="18" height="18" rx="2"
                                            ry="2" />
                                        <line x1="16" y1="2" x2="16" y2="6" />
                                        <line x1="8" y1="2" x2="8" y2="6" />
                                        <line x1="3" y1="10" x2="21" y2="10" />
                                    </svg>
                                </div>
                                <div>
                                    <p class="opt-title text-[12px] font-semibold tracking-tight text-gray-800 m-0">
                                        Per Bulan
                                    </p>
                                    <p class="opt-desc text-[9px] text-gray-400 m-0 mt-0.5">Rekap Bulanan + Sisa Stok
                                    </p>
                                </div>
                            </div>

                            <div data-value="detail" onclick="selectOption(this)"
                                class="opt flex items-center gap-4 p-2.5 px-3 flex-1 rounded-2xl border-2 border-gray-200 bg-white cursor-pointer transition-all duration-200 hover:-translate-y-0.5 hover:border-gray-300 hover:bg-gray-50">
                                <div
                                    class="icon-box w-7 h-7 rounded-xl flex items-center justify-center shrink-0 bg-gray-100 transition-all duration-200">
                                    <svg class="icon-svg text-gray-400" width="14" height="14"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <circle cx="11" cy="11" r="8" />
                                        <line x1="21" y1="21" x2="16.65" y2="16.65" />
                                        <line x1="11" y1="8" x2="11" y2="14" />
                                        <line x1="8" y1="11" x2="14" y2="11" />
                                    </svg>
                                </div>
                                <div>
                                    <p class="opt-title text-[12px] font-semibold tracking-tight text-gray-800 m-0">
                                        Detail
                                    </p>
                                    <p class="opt-desc text-[9px] text-gray-400 m-0 mt-0.5">Menampilkan Seluruh Data
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="factory-select" style="display:none;" class="mt-3">
                    @php
                        $getfactory = \Illuminate\Support\Facades\Cache::remember(
                            'sidebar_factories',
                            3600,
                            function () {
                                return \App\Models\Factory::select('id', 'name')->orderBy('name')->get();
                            },
                        );
                    @endphp
                    <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Pilih Pabrik</p>
                    <select id="factory" name="factory" class="w-full select2-factory">
                        <option></option>
                        @foreach ($getfactory as $factory)
                            <option value="{{ $factory->id }}">{{ $factory->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div id="doctor-select" style="display:none;" class="mt-3">
                    @php
                        $getdoctor = \Illuminate\Support\Facades\Cache::remember('sidebar_doctors', 3600, function () {
                            return \App\Models\Doctors::select('id', 'name')->orderBy('name')->get();
                        });
                    @endphp
                    <p class="text-xs font-semibold tracking-widest uppercase text-slate-400 mb-3">Pilih Dokter</p>
                    <select id="doctor" name="doctor" class="w-full py-3 select2-doctor">
                        <option></option>
                        @foreach ($getdoctor as $doctor)
                            <option value="{{ $doctor->id }}">{{ $doctor->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            {{-- Submit Report --}}
        </div>
    </div>
    <div class="mb-5 mx-5 grid grid-cols-2 gap-3">
        <button onclick="getReport('preview')"
            class="group w-full flex items-center justify-center gap-2 bg-slate-100 hover:bg-slate-200 active:scale-[0.98] text-slate-700 text-sm font-semibold py-3 rounded-2xl transition-all duration-200 border border-slate-200/60">
            <svg class="w-4 h-4 text-slate-500 transition-transform duration-200 group-hover:scale-110"
                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                <circle cx="12" cy="12" r="3"></circle>
            </svg>
            Preview
        </button>
        <button onclick="getReport('download')"
            class="group w-full flex items-center justify-center gap-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 shadow-md shadow-emerald-600/20 hover:shadow-lg hover:shadow-emerald-600/30 active:scale-[0.98] text-white text-sm font-semibold py-3 rounded-2xl transition-all duration-200">
            <svg class="w-4 h-4 transition-transform duration-200 group-hover:translate-y-0.5" viewBox="0 0 24 24"
                fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"
                stroke-linejoin="round">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                <polyline points="7 10 12 15 17 10"></polyline>
                <line x1="12" y1="15" x2="12" y2="3"></line>
            </svg>
            <span>Download</span>
        </button>
    </div>
</div>

@if (hasFeatureAccess('master.data', 'HO|operator|Operator|administrator|Koordinator|koordinator|General Manager'))
    {{-- Master Modal --}}
    <div id="masterModal"
        class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
    w-[92%] max-w-[480px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">
        <div class="relative bg-gradient-to-br from-[#4a90d9] via-[#6196c0] to-[#3a7bd5] px-6 pt-6 pb-8">
            <div class="absolute top-0 right-0 w-32 h-32 bg-white/10 rounded-full -translate-y-1/2 translate-x-1/2"></div>
            <div class="absolute bottom-0 left-4 w-16 h-16 bg-white/10 rounded-full translate-y-1/2"></div>
            <div class="relative flex items-center justify-between">
                <div>
                    <p class="text-blue-100 text-xs font-medium tracking-widest uppercase mb-1">Manajemen Sistem</p>
                    <h2 class="text-2xl font-bold text-white">Master Data</h2>
                </div>
                <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center backdrop-blur-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-white" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                    </svg>
                </div>
            </div>
        </div>
        <div class="px-5 py-5 max-h-[60vh] overflow-y-auto">
            <div class="grid grid-cols-2 gap-3">
                <a href="{{ route('medicines.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-blue-50   hover:bg-blue-500   border border-blue-100   hover:border-blue-500   transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-blue-100   group-hover:bg-blue-400   flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-blue-500   group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-blue-700   group-hover:text-white transition-colors">Master
                        Obat</span>
                </a>
                <a href="{{ route('debtors.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-emerald-50 hover:bg-emerald-500 border border-emerald-100 hover:border-emerald-500 transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-emerald-100 group-hover:bg-emerald-400 flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-emerald-500 group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-emerald-700 group-hover:text-white transition-colors">Master
                        Debitur</span>
                </a>
                <a href="{{ route('categories.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-violet-50  hover:bg-violet-500  border border-violet-100  hover:border-violet-500  transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-violet-100  group-hover:bg-violet-400  flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-violet-500  group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-violet-700  group-hover:text-white transition-colors">Kategori
                        Obat</span>
                </a>
                <a href="{{ route('creditors.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-amber-50  hover:bg-amber-500  border border-amber-100  hover:border-amber-500  transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-amber-100  group-hover:bg-amber-400  flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-amber-500  group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-amber-700  group-hover:text-white transition-colors">Master
                        Kreditur</span>
                </a>
                <a href="{{ route('compositions.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-cyan-50   hover:bg-cyan-500   border border-cyan-100   hover:border-cyan-500   transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-cyan-100   group-hover:bg-cyan-400   flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-cyan-500   group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-cyan-700   group-hover:text-white transition-colors">Master
                        Komposisi</span>
                </a>
                <a href="{{ route('doctors.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-rose-50   hover:bg-rose-500   border border-rose-100   hover:border-rose-500   transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-rose-100   group-hover:bg-rose-400   flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-rose-500   group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-rose-700   group-hover:text-white transition-colors">Master
                        Dokter</span>
                </a>
                <a href="{{ route('factories.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-orange-50  hover:bg-orange-500  border border-orange-100  hover:border-orange-500  transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-orange-100  group-hover:bg-orange-400  flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-orange-500  group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M3 7h2l2 9h10l2-9h2M3 7l1-4h16l1 4M9 16v2m6-2v2" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-orange-700  group-hover:text-white transition-colors">Master
                        Pabrik</span>
                </a>
                <a href="{{ route('parameters.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-indigo-50  hover:bg-indigo-500  border border-indigo-100  hover:border-indigo-500  transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-indigo-100  group-hover:bg-indigo-400  flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-indigo-500  group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-indigo-700  group-hover:text-white transition-colors">Master
                        Parameter</span>
                </a>
                <a href="{{ route('locations.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-pink-50   hover:bg-pink-500   border border-pink-100   hover:border-pink-500   transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-pink-100   group-hover:bg-pink-400   flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-pink-500   group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-pink-700   group-hover:text-white transition-colors">Master
                        Lokasi</span>
                </a>
                <a href="{{ route('doctor-services.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-teal-50   hover:bg-teal-500   border border-teal-100   hover:border-teal-500   transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-teal-100   group-hover:bg-teal-400   flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-teal-600   group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-teal-700   group-hover:text-white transition-colors">Master
                        Jasa</span>
                </a>
                <a href="{{ route('items.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-lime-50 hover:bg-lime-500 border border-lime-100 hover:border-lime-500 transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-lime-100 group-hover:bg-lime-400 flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-lime-600 group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-lime-700 group-hover:text-white transition-colors">Master
                        Etalase</span>
                </a>
                @if (hasFeatureAccess('reports.special_medicines', 'General Manager|Koordinator|koordinator|manager|Manager|administrator'))
                    <a href="{{ route('reported-medicines.index') }}"
                        class="group flex items-center gap-3 p-3.5 rounded-2xl bg-rose-50 hover:bg-rose-500 border border-rose-100 hover:border-rose-500 transition-all duration-200 hover:-translate-y-0.5">
                        <div
                            class="w-9 h-9 rounded-xl bg-rose-100 group-hover:bg-rose-400 flex items-center justify-center flex-shrink-0 transition-colors">
                            <svg class="w-5 h-5 text-rose-600 group-hover:text-white transition-colors" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </div>
                        <div class="flex flex-col">
                            <span
                                class="text-sm font-semibold text-rose-700 group-hover:text-white transition-colors">Pelaporan
                                Obat</span>
                        </div>
                    </a>
                @endif
            </div>
            <button
                class="closeModal mt-5 w-full py-2.5 flex items-center justify-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-600 font-semibold rounded-2xl transition-all">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
                Tutup
            </button>
        </div>
    </div>
@endif

@if (hasFeatureAccess(['manager.access', 'users.manage', 'roles.manage', 'pharmacies.manage'], 'General Manager|manager|Manager|administrator'))
    {{-- Manager Access Modal --}}
    <div id="managerAccessModal"
        class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
        w-[92%] max-w-[480px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">
        <div class="relative bg-gradient-to-br from-indigo-600 via-blue-600 to-sky-600 px-6 pt-6 pb-8">
            <div class="absolute top-0 right-0 w-32 h-32 bg-white/10 rounded-full -translate-y-1/2 translate-x-1/2"></div>
            <div class="absolute bottom-0 left-4 w-16 h-16 bg-white/10 rounded-full translate-y-1/2"></div>
            <div class="relative flex items-center justify-between">
                <div>
                    <p class="text-blue-100 text-xs font-medium tracking-widest uppercase mb-1">Kontrol &amp; Otoritas</p>
                    <h2 class="text-2xl font-bold text-white">Manager Access</h2>
                </div>
                <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center backdrop-blur-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-white" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                    </svg>
                </div>
            </div>
        </div>
        <div class="px-5 py-5 max-h-[65vh] overflow-y-auto">
            <div class="grid grid-cols-1 gap-3">
                <a href="{{ route('general-manager.users.roles.index', ['tab' => 'users']) }}"
                    class="group flex items-center gap-3.5 p-3.5 rounded-2xl bg-blue-50 hover:bg-blue-600 border border-blue-100 hover:border-blue-600 transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-10 h-10 rounded-xl bg-blue-100 group-hover:bg-blue-500 flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-blue-600 group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-bold text-blue-800 group-hover:text-white transition-colors">Manajemen
                            User</div>
                        <div class="text-[11px] text-blue-600/80 group-hover:text-blue-100 transition-colors">Kelola akun,
                            PIN, cabang &amp; atur role users</div>
                    </div>
                </a>

                <a href="{{ route('general-manager.users.roles.index', ['tab' => 'roles']) }}"
                    class="group flex items-center gap-3.5 p-3.5 rounded-2xl bg-indigo-50 hover:bg-indigo-600 border border-indigo-100 hover:border-indigo-600 transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-10 h-10 rounded-xl bg-indigo-100 group-hover:bg-indigo-500 flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-indigo-600 group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-bold text-indigo-800 group-hover:text-white transition-colors">Manajemen
                            Role</div>
                        <div class="text-[11px] text-indigo-600/80 group-hover:text-indigo-100 transition-colors">Kelola
                            level jabatan &amp; hak akses permission</div>
                    </div>
                </a>

                <a href="{{ route('general-manager.users.roles.index', ['tab' => 'pharmacies']) }}"
                    class="group flex items-center gap-3.5 p-3.5 rounded-2xl bg-emerald-50 hover:bg-emerald-600 border border-emerald-100 hover:border-emerald-600 transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-10 h-10 rounded-xl bg-emerald-100 group-hover:bg-emerald-500 flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-emerald-600 group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-bold text-emerald-800 group-hover:text-white transition-colors">Manajemen
                            Apotek</div>
                        <div class="text-[11px] text-emerald-600/80 group-hover:text-emerald-100 transition-colors">Kelola
                            data cabang apotek, izin SIA/SIPA &amp; status</div>
                    </div>
                </a>
            </div>
            <button
                class="closeModal mt-5 w-full py-2.5 flex items-center justify-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-600 font-semibold rounded-2xl transition-all">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
                Tutup
            </button>
        </div>
    </div>
@endif

{{-- Persediaan Modal --}}
<div id="logModal"
    class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
    w-[92%] max-w-[480px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">
    <div class="relative bg-gradient-to-br from-[#4a90d9] via-[#6196c0] to-[#3a7bd5] px-6 pt-6 pb-8">
        <div class="absolute top-0 right-0 w-32 h-32 bg-white/10 rounded-full -translate-y-1/2 translate-x-1/2"></div>
        <div class="absolute bottom-0 left-4 w-16 h-16 bg-white/10 rounded-full translate-y-1/2"></div>
        <div class="relative flex items-center justify-between">
            <div>
                <p class="text-blue-100 text-xs font-medium tracking-widest uppercase mb-1">Manajemen Sistem</p>
                <h2 class="text-2xl font-bold text-white">Persediaan</h2>
            </div>
            <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center backdrop-blur-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-white" fill="none"
                    viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
                </svg>
            </div>
        </div>
    </div>
    <div class="px-5 py-6 max-h-[60vh] overflow-y-auto">
        <div class="grid grid-cols-2 gap-3">

            <a href="{{ route('supplies.index') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-blue-50 hover:bg-blue-500 border border-blue-100 hover:border-blue-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-blue-100 group-hover:bg-blue-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-blue-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3 10h18M3 14h18M10 3v18M14 3v18M3 6a3 3 0 013-3h12a3 3 0 013 3v12a3 3 0 01-3 3H6a3 3 0 01-3-3V6z" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-blue-700 group-hover:text-white transition-colors">Kartu
                    Stok</span>
            </a>

            @if (!isWarehousePharmacy())
                <a href="{{ route('supplies.stockDetail') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-green-50 hover:bg-green-500 border border-green-100 hover:border-green-500 transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-green-100 group-hover:bg-green-400 flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-green-600 group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-green-700 group-hover:text-white transition-colors">Stok
                        Pelayanan</span>
                </a>
            @endif

            @if (canAccessWarehouseStock())
                <a href="{{ route('supplies.storage') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-purple-50 hover:bg-purple-500 border border-purple-100 hover:border-purple-500 transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-purple-100 group-hover:bg-purple-400 flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-purple-600 group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-purple-700 group-hover:text-white transition-colors">Stok
                        Gudang</span>
                </a>
            @endif

            <a href="{{ route('supplies.stockData') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-orange-50 hover:bg-orange-500 border border-orange-100 hover:border-orange-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-orange-100 group-hover:bg-orange-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-orange-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-orange-700 group-hover:text-white transition-colors">Data
                    Stok</span>
            </a>

            <a href="{{ route('supplies.stockOpname') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-amber-50 hover:bg-amber-500 border border-amber-100 hover:border-amber-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-amber-100 group-hover:bg-amber-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-amber-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-amber-700 group-hover:text-white transition-colors">Stok
                    Opname</span>
            </a>

            @if (hasFeatureAccess('supplies.revision', 'General Manager|Koordinator|koordinator|administrator'))
                <a href="{{ route('supplies.revision.index') }}"
                    class="col-span-1 group flex items-center gap-3 p-3.5 rounded-2xl bg-indigo-50 hover:bg-indigo-600 border border-indigo-100 hover:border-indigo-600 transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-indigo-100 group-hover:bg-indigo-500 flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-indigo-600 group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                    </div>
                    <span class="text-sm font-semibold text-indigo-700 group-hover:text-white transition-colors">Revisi
                        Stok</span>
                </a>
            @endif

            <a href="{{ route('supplies.negative.index') }}"
                class="col-span-1 group flex items-center gap-3 p-3.5 rounded-2xl bg-rose-50 hover:bg-rose-600 border border-rose-100 hover:border-rose-600 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-rose-100 group-hover:bg-rose-500 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-rose-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-rose-700 group-hover:text-white transition-colors">Stok
                    Minus</span>
            </a>

        </div>
        <button
            class="closeModal mt-5 w-full py-2.5 flex items-center justify-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-600 font-semibold rounded-2xl transition-all">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            Tutup
        </button>
    </div>
</div>

{{-- Pembelian Modal --}}
<div id="receivingModal"
    class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
    w-[92%] max-w-[480px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">
    <div class="relative bg-gradient-to-br from-[#4a90d9] via-[#6196c0] to-[#3a7bd5] px-6 pt-6 pb-8">
        <div class="absolute top-0 right-0 w-32 h-32 bg-white/10 rounded-full -translate-y-1/2 translate-x-1/2"></div>
        <div class="absolute bottom-0 left-4 w-16 h-16 bg-white/10 rounded-full translate-y-1/2"></div>
        <div class="relative flex items-center justify-between">
            <div>
                <p class="text-blue-100 text-xs font-medium tracking-widest uppercase mb-1">Manajemen Sistem</p>
                <h2 class="text-2xl font-bold text-white">Pembelian</h2>
            </div>
            <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center backdrop-blur-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-white" fill="none"
                    viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                </svg>
            </div>
        </div>
    </div>
    <div class="px-5 py-6 max-h-[60vh] overflow-y-auto">
        <div class="grid grid-cols-2 gap-3">

            <a href="{{ route('receiving.index') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-blue-50 hover:bg-blue-500 border border-blue-100 hover:border-blue-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-blue-100 group-hover:bg-blue-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-blue-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                    </svg>
                </div>
                <span
                    class="text-sm font-semibold text-blue-700 group-hover:text-white transition-colors leading-tight">Pemesanan
                    & Penerimaan</span>
            </a>

            <a href="{{ route('receiving.buyPriceHistory') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-green-50 hover:bg-green-500 border border-green-100 hover:border-green-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-green-100 group-hover:bg-green-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-green-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-green-700 group-hover:text-white transition-colors">Riwayat
                    Harga Beli</span>
            </a>
            <a href="{{ route('receiving.history') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-[#d0f5dc] hover:bg-green-500 border border-green-100 hover:border-green-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-green-100 group-hover:bg-green-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-green-600 group-hover:text-white transition-colors"
                        xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#607d8b"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M7 10h14l-4 -4" />
                        <path d="M17 14h-14l4 4" />
                    </svg>

                </div>
                <span class="text-sm font-semibold text-green-700 group-hover:text-white transition-colors">Riwayat
                    Perubahan Harga</span>
            </a>
            <a href="{{ route('receiving.orderhistory') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-purple-50 hover:bg-purple-500 border border-purple-100 hover:border-purple-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-purple-100 group-hover:bg-purple-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-purple-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-purple-700 group-hover:text-white transition-colors">Data
                    Pembelian</span>
            </a>

            <a href="{{ route('receiving.rincian') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-sky-50 hover:bg-sky-500 border border-sky-100 hover:border-sky-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-sky-100 group-hover:bg-sky-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-sky-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
                <span
                    class="text-sm font-semibold text-sky-700 group-hover:text-white transition-colors leading-tight">Rincian
                    Penerimaan</span>
            </a>

            @if (hasFeatureAccess('finance.return_policy', 'administrator|General Manager|Gudang PMI|Koordinator|koordinator'))
                <a href="{{ route('finance.purchaseReturns.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-amber-50 hover:bg-amber-500 border border-amber-100 hover:border-amber-500 transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-amber-100 group-hover:bg-amber-400 flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-amber-600 group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                        </svg>
                    </div>
                    <span
                        class="text-sm font-semibold text-amber-700 group-hover:text-white transition-colors leading-tight">Input
                        Data Retur</span>
                </a>

                <a href="{{ route('finance.returnPolicies.index') }}"
                    class="group flex items-center gap-3 p-3.5 rounded-2xl bg-rose-50 hover:bg-rose-500 border border-rose-100 hover:border-rose-500 transition-all duration-200 hover:-translate-y-0.5">
                    <div
                        class="w-9 h-9 rounded-xl bg-rose-100 group-hover:bg-rose-400 flex items-center justify-center flex-shrink-0 transition-colors">
                        <svg class="w-5 h-5 text-rose-600 group-hover:text-white transition-colors" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                        </svg>
                    </div>
                    <span
                        class="text-sm font-semibold text-rose-700 group-hover:text-white transition-colors leading-tight">Ketentuan
                        Retur</span>
                </a>
            @endif

        </div>
        <button
            class="closeModal mt-5 w-full py-2.5 flex items-center justify-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-600 font-semibold rounded-2xl transition-all">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            Tutup
        </button>
    </div>
</div>

{{-- Penjualan Modal --}}
{{-- <div id="salesModal" class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
    w-[90%] max-w-[400px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">
    <div class="relative bg-gradient-to-br from-[#4a90d9] via-[#6196c0] to-[#3a7bd5] px-6 pt-6 pb-8">
        <div class="relative flex items-center justify-between">
            <div>
                <p class="text-blue-100 text-xs font-medium tracking-widest uppercase mb-1">Manajemen Sistem</p>
                <h2 class="text-2xl font-bold text-white">Penjualan</h2>
            </div>
        </div>
    </div>
    <div class="px-5 py-5">
        <div class="flex flex-col gap-2">
            <a href="{{ route('salesdata.index') }}"
                class="py-3 px-4 bg-[#6196c0] hover:bg-[#4a7aaa] text-center text-white rounded-xl font-medium transition-colors">Data
                Penjualan</a>
            <a href="{{ route('returdata.retur') }}"
                class="py-3 px-4 bg-[#6196c0] hover:bg-[#4a7aaa] text-center text-white rounded-xl font-medium transition-colors">Retur
                Penjualan</a>
            <a href="{{ route('sales.reject') }}"
                class="py-3 px-4 bg-[#6196c0] hover:bg-[#4a7aaa] text-center text-white rounded-xl font-medium transition-colors">Penolakan</a>
        </div>
        <button
            class="closeModal mt-5 w-full py-2.5 flex items-center justify-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-600 font-semibold rounded-2xl transition-all">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            Tutup
        </button>
    </div>
</div>

<div id="salesModal" class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
    w-[90%] max-w-[400px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">
    <div class="relative bg-gradient-to-br from-[#4a90d9] via-[#6196c0] to-[#3a7bd5] px-6 pt-6 pb-8">
        <div class="relative flex items-center justify-between">
            <div>
                <p class="text-blue-100 text-xs font-medium tracking-widest uppercase mb-1">Manajemen Sistem</p>
                <h2 class="text-2xl font-bold text-white">Penjualan</h2>
            </div>
        </div>
    </div>
    <div class="px-5 py-5">
        <div class="flex flex-col gap-2">
            <a href="{{ route('salesdata.index') }}"
                class="py-3 px-4 bg-[#6196c0] hover:bg-[#4a7aaa] text-center text-white rounded-xl font-medium transition-colors">Data
                Penjualan</a>
            <a href="{{ route('returdata.retur') }}"
                class="py-3 px-4 bg-[#6196c0] hover:bg-[#4a7aaa] text-center text-white rounded-xl font-medium transition-colors">Retur
                Penjualan</a>
            <a href="{{ route('sales.reject') }}"
                class="py-3 px-4 bg-[#6196c0] hover:bg-[#4a7aaa] text-center text-white rounded-xl font-medium transition-colors">Penolakan</a>
        </div>
        <button
            class="closeModal mt-5 w-full py-2.5 flex items-center justify-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-600 font-semibold rounded-2xl transition-all">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            Tutup
        </button>
    </div>
</div> --}}
<div id="salesModal"
    class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
    w-[92%] max-w-[480px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">
    <div class="relative bg-gradient-to-br from-[#4a90d9] via-[#6196c0] to-[#3a7bd5] px-6 pt-6 pb-8">
        <div class="absolute top-0 right-0 w-32 h-32 bg-white/10 rounded-full -translate-y-1/2 translate-x-1/2"></div>
        <div class="absolute bottom-0 left-4 w-16 h-16 bg-white/10 rounded-full translate-y-1/2"></div>
        <div class="relative flex items-center justify-between">
            <div>
                <p class="text-blue-100 text-xs font-medium tracking-widest uppercase mb-1">Manajemen Sistem</p>
                <h2 class="text-2xl font-bold text-white">Penjualan</h2>
            </div>
            <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center backdrop-blur-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-white" fill="none"
                    viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
            </div>
        </div>
    </div>
    <div class="px-5 py-6 max-h-[60vh] overflow-y-auto">
        <div class="grid grid-cols-2 gap-3">

            <a href="{{ route('salesdata.index') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-blue-50 hover:bg-blue-500 border border-blue-100 hover:border-blue-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-blue-100 group-hover:bg-blue-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-blue-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-blue-700 group-hover:text-white transition-colors">Data
                    Penjualan</span>
            </a>
            <a href="{{ route('salesdata.pending') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-blue-50 hover:bg-blue-500 border border-blue-100 hover:border-blue-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-blue-100 group-hover:bg-blue-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-blue-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-blue-700 group-hover:text-white transition-colors">Data
                    Kunjungan</span>
            </a>

            <a href="{{ route('returdata.retur') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-amber-50 hover:bg-amber-500 border border-amber-100 hover:border-amber-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-amber-100 group-hover:bg-amber-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-amber-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-amber-700 group-hover:text-white transition-colors">Retur
                    Penjualan</span>
            </a>

            <a href="{{ route('returdata.index') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-green-50 hover:bg-green-500 border border-green-100 hover:border-green-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-green-100 group-hover:bg-green-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-green-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-green-700 group-hover:text-white transition-colors">Data
                    Retur</span>
            </a>

            <a href="{{ route('sales.reject') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-red-50 hover:bg-red-500 border border-red-100 hover:border-red-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-red-100 group-hover:bg-red-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-red-600 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                    </svg>
                </div>
                <span
                    class="text-sm font-semibold text-red-700 group-hover:text-white transition-colors">Penolakan</span>
            </a>
            <a href="{{ route('sales.reject.follow-up') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-violet-50 hover:bg-violet-500 border border-violet-100 hover:border-violet-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-violet-100 group-hover:bg-violet-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-violet-600 group-hover:text-white" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2m-4 0a2 2 0 002 2h2a2 2 0 002-2m-6 8h6m-6 4h6m-9-4h.01M9 17h.01" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-violet-700 group-hover:text-white transition-colors">Tindak
                    Lanjut Penolakan</span>
            </a>

        </div>
        <button
            class="closeModal mt-5 w-full py-2.5 flex items-center justify-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-600 font-semibold rounded-2xl transition-all">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            Tutup
        </button>
    </div>
</div>

<div id="transfersModal"
    class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
    w-[92%] max-w-[480px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">
    <div class="relative bg-gradient-to-br from-[#4a90d9] via-[#6196c0] to-[#3a7bd5] px-6 pt-6 pb-8">
        <div class="absolute top-0 right-0 w-32 h-32 bg-white/10 rounded-full -translate-y-1/2 translate-x-1/2"></div>
        <div class="absolute bottom-0 left-4 w-16 h-16 bg-white/10 rounded-full translate-y-1/2"></div>
        <div class="relative flex items-center justify-between">
            <div>
                <p class="text-blue-100 text-xs font-medium tracking-widest uppercase mb-1">Manajemen Sistem</p>
                <h2 class="text-2xl font-bold text-white">Mutasi Stok</h2>
            </div>
            <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center backdrop-blur-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-white" fill="none"
                    viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                </svg>
            </div>
        </div>
    </div>
    <div class="px-5 py-6 max-h-[60vh] overflow-y-auto">
        <div class="grid grid-cols-2 gap-3">
            <a href="{{ route('transfers.create') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-violet-50 hover:bg-violet-500 border border-violet-100 hover:border-violet-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-violet-100 group-hover:bg-violet-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-violet-500 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-violet-700 group-hover:text-white transition-colors">Mutasi
                    Stok</span>
            </a>

            <a href="{{ route('transfers.incoming') }}"
                class="group flex items-center gap-3 p-3.5 rounded-2xl bg-orange-50 hover:bg-orange-500 border border-orange-100 hover:border-orange-500 transition-all duration-200 hover:-translate-y-0.5">
                <div
                    class="w-9 h-9 rounded-xl bg-orange-100 group-hover:bg-orange-400 flex items-center justify-center flex-shrink-0 transition-colors">
                    <svg class="w-5 h-5 text-orange-500 group-hover:text-white transition-colors" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3 7h2l2 9h10l2-9h2M3 7l1-4h16l1 4M9 16v2m6-2v2" />
                    </svg>
                </div>
                <span class="text-sm font-semibold text-orange-700 group-hover:text-white transition-colors">Riwayat
                    Mutasi
                </span>
            </a>
        </div>
        <button
            class="closeModal mt-5 w-full py-2.5 flex items-center justify-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-600 font-semibold rounded-2xl transition-all">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            Tutup
        </button>
    </div>
</div>

{{-- Notif Modal: Peringatan Stok Rendah & Dekat ED --}}
<div id="notif-modal" class="notif-overlay hidden" role="dialog" aria-labelledby="notif-panel-title">
    <div class="notif-header">
        <div class="flex items-center gap-2 overflow-hidden">
            <span id="notif-panel-title" class="notif-title truncate">Notifikasi Stok &amp; ED</span>
            <span id="notif-active-branch-badge" class="notif-active-badge">Memuat...</span>
        </div>
        <div class="flex items-center gap-1 shrink-0">
            <button id="notif-export-btn" type="button" class="notif-export-btn"
                onclick="exportStockNotifications()" title="Export seluruh notifikasi ke Excel (.xlsx)"
                aria-label="Export notifikasi stok ke Excel">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                    <polyline points="7 10 12 15 17 10" />
                    <line x1="12" y1="15" x2="12" y2="3" />
                </svg>
                <span id="notif-export-label">Excel</span>
            </button>
            <button id="notif-refresh-btn" type="button" class="notif-icon-btn"
                onclick="loadStockNotifications(true)" title="Segarkan" aria-label="Segarkan">
                <svg id="notif-refresh-icon" width="15" height="15" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                    aria-hidden="true">
                    <path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67" />
                </svg>
            </button>
            <button class="notif-close" type="button"
                onclick="document.getElementById('notif-modal').classList.add('hidden')" title="Tutup"
                aria-label="Tutup">×</button>
        </div>
    </div>

    {{-- Tab Kategori --}}
    <div id="notif-cat-tablist" class="notif-cat-tablist" role="tablist" aria-label="Kategori notifikasi stok">
        <button type="button" role="tab" id="notif-tab-all" class="notif-cat-tab" aria-selected="true"
            data-alert-tab="all" onclick="switchStockAlertTab('all')">
            <span>Semua</span>
            <span id="notif-tab-count-all" class="notif-cat-count">0</span>
        </button>
        <button type="button" role="tab" id="notif-tab-low" class="notif-cat-tab" aria-selected="false"
            data-alert-tab="low_stock" onclick="switchStockAlertTab('low_stock')">
            <span>Stok Rendah</span>
            <span id="notif-tab-count-low" class="notif-cat-count">0</span>
        </button>
        <button type="button" role="tab" id="notif-tab-ed" class="notif-cat-tab" aria-selected="false"
            data-alert-tab="near_expiry" onclick="switchStockAlertTab('near_expiry')">
            <span>Dekat ED</span>
            <span id="notif-tab-count-ed" class="notif-cat-count">0</span>
        </button>
    </div>

    <!-- Branch Filter Container (Dynamically rendered for GM/Admin/HO) -->
    <div id="notif-branch-tabs" class="notif-tabs-bar hidden"></div>

    <div class="notif-list" id="notif-list-container" role="tabpanel" aria-labelledby="notif-tab-all">
        <div class="notif-empty" id="notif-loading">
            <div
                class="animate-spin inline-block w-5 h-5 border-[2px] border-current border-t-transparent text-slate-400 rounded-full mb-2">
            </div>
            <div>Memuat notifikasi...</div>
        </div>
    </div>

    <div class="notif-panel-footer">
        <span id="notif-updated-label" class="text-slate-400">Memuat...</span>
        <div class="flex items-center gap-3">
            <a href="{{ route('supplies.stockData') }}" class="notif-footer-link">Data Stok</a>
            <a href="{{ route('kasir.nearExpiry') }}" class="notif-footer-link">Daftar ED</a>
        </div>
    </div>
</div>

<script>
    let stockNotifsLoaded = false;
    let currentStockBranchFilter = 'all';
    let currentStockAlertTab = 'all';
    let isFetchingStockNotifs = false;
    let stockNotifPayload = null;

    function escapeNotifHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getBranchBadgeStyle(pharmacyId) {
        const id = parseInt(pharmacyId);
        switch (id) {
            case 1:
                return { bg: '#eff6ff', color: '#1d4ed8', border: '#bfdbfe' };
            case 2:
                return { bg: '#fffbeb', color: '#b45309', border: '#fde68a' };
            case 3:
                return { bg: '#ecfdf5', color: '#047857', border: '#a7f3d0' };
            case 4:
                return { bg: '#eef2ff', color: '#4338ca', border: '#c7d2fe' };
            case 5:
                return { bg: '#fff1f2', color: '#be123c', border: '#fecdd3' };
            case 9:
                return { bg: '#f5f3ff', color: '#6d28d9', border: '#ddd6fe' };
            default:
                return { bg: '#f8fafc', color: '#475569', border: '#e2e8f0' };
        }
    }

    function updateNotifBellBadge(summary) {
        const bellBtn = document.getElementById('notif-bell-btn');
        const bellCount = document.getElementById('notif-bell-count');

        const total = Number(summary?.total_count || 0);
        const critical = Number(summary?.critical_count || 0);

        if (bellBtn) {
            bellBtn.classList.remove('has-alert-critical', 'has-alert-warning');
            if (total > 0) {
                bellBtn.classList.add(critical > 0 ? 'has-alert-critical' : 'has-alert-warning');
                bellBtn.title = `${total} notifikasi stok rendah & dekat ED`;
            } else {
                bellBtn.title = 'Notifikasi Stok & ED';
            }
        }

        if (bellCount) {
            if (total > 0) {
                bellCount.textContent = total > 99 ? '99+' : String(total);
                bellCount.classList.remove('hidden');
            } else {
                bellCount.classList.add('hidden');
            }
        }
    }

    function switchStockAlertTab(tab) {
        currentStockAlertTab = tab || 'all';
        const tabs = document.querySelectorAll('#notif-cat-tablist [role="tab"]');
        const listContainer = document.getElementById('notif-list-container');
        let activeTabId = 'notif-tab-all';

        tabs.forEach(btn => {
            const isActive = btn.dataset.alertTab === currentStockAlertTab;
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
            if (isActive) activeTabId = btn.id;
        });

        if (listContainer) {
            listContainer.setAttribute('aria-labelledby', activeTabId);
        }

        if (stockNotifPayload) {
            renderStockAlertItems(stockNotifPayload);
        }
    }

    function renderStockAlertItems(response) {
        const container = document.getElementById('notif-list-container');
        if (!container) return;

        const summary = response.summary || {};
        const lowCount = Number(summary.low_stock_count || 0);
        const edCount = Number(summary.near_expiry_count || 0);
        const totalCount = Number(summary.total_count || 0);

        const tabAllCount = document.getElementById('notif-tab-count-all');
        const tabLowCount = document.getElementById('notif-tab-count-low');
        const tabEdCount = document.getElementById('notif-tab-count-ed');
        if (tabAllCount) tabAllCount.textContent = String(totalCount);
        if (tabLowCount) tabLowCount.textContent = String(lowCount);
        if (tabEdCount) tabEdCount.textContent = String(edCount);

        let items = [];
        if (currentStockAlertTab === 'low_stock') {
            items = response.low_stock || [];
        } else if (currentStockAlertTab === 'near_expiry') {
            items = response.near_expiry || [];
        } else {
            items = response.notifications || [];
        }

        if (!items.length) {
            const emptyMsg = currentStockAlertTab === 'low_stock'
                ? 'Semua stok berada di atas batas minimal'
                : (currentStockAlertTab === 'near_expiry'
                    ? 'Tidak ada batch dekat ED dalam 90 hari'
                    : 'Stok aman dan tidak ada obat dekat ED');

            container.innerHTML = `
                <div class="notif-empty">
                    <div class="font-semibold text-slate-700">${emptyMsg}</div>
                    <div class="text-[11px] text-slate-400 mt-1">Tidak ada peringatan untuk cabang ini</div>
                </div>`;
            return;
        }

        let html = '';
        items.forEach(item => {
            const isCritical = item.severity === 'critical';
            const dotClass = isCritical ? 'dot-critical' : 'dot-warning';
            const badgeClass = isCritical ? 'badge-critical' : 'badge-warning';
            const metricClass = isCritical ? 'is-critical' : 'is-warning';
            const branchStyle = getBranchBadgeStyle(item.pharmacy_id);
            const safeName = escapeNotifHtml(item.name);
            const safeLabel = escapeNotifHtml(item.label);
            const safeBranch = escapeNotifHtml(item.pharmacy_short || item.pharmacy_name || 'Cabang');

            if (item.type === 'low_stock') {
                const safeCode = item.code ? `<span class="notif-code-chip">${escapeNotifHtml(item.code)}</span>` : '';
                const safeUnit = item.unit ? ` ${escapeNotifHtml(item.unit)}` : '';

                html += `
                <div class="notif-item">
                    <div class="notif-dot ${dotClass}" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                            <path d="m3.3 7 8.7 5 8.7-5" /><path d="M12 22V12" />
                        </svg>
                    </div>
                    <div style="flex:1; min-width:0;">
                        <div class="flex items-start justify-between gap-2">
                            <div class="notif-name" title="${safeName}">${safeName}</div>
                            <div class="notif-metric-box">
                                <div class="notif-metric-main ${metricClass}">${escapeNotifHtml(item.current_stock)} / ${escapeNotifHtml(item.minimal_stock)}</div>
                                <div class="notif-metric-sub">Stok / Min${safeUnit}</div>
                            </div>
                        </div>
                        <div class="notif-footer-meta">
                            <span class="notif-badge ${badgeClass}">${safeLabel}</span>
                            <span class="notif-branch-pill" style="background:${branchStyle.bg}; color:${branchStyle.color}; border:1px solid ${branchStyle.border};">${safeBranch}</span>
                            ${safeCode}
                        </div>
                    </div>
                </div>`;
            } else {
                const safeBatch = item.batch_name ? `<span class="notif-code-chip">${escapeNotifHtml(item.batch_name)}</span>` : '';
                const safeUnit = item.unit ? ` ${escapeNotifHtml(item.unit)}` : '';

                html += `
                <div class="notif-item">
                    <div class="notif-dot ${dotClass}" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10" />
                            <polyline points="12 6 12 12 16 14" />
                        </svg>
                    </div>
                    <div style="flex:1; min-width:0;">
                        <div class="flex items-start justify-between gap-2">
                            <div class="notif-name" title="${safeName}">${safeName}</div>
                            <div class="notif-metric-box">
                                <div class="notif-metric-main ${metricClass}">${escapeNotifHtml(item.countdown)}</div>
                                <div class="notif-metric-sub">${escapeNotifHtml(item.expired_date)} · Stok ${escapeNotifHtml(item.current_stock)}${safeUnit}</div>
                            </div>
                        </div>
                        <div class="notif-footer-meta">
                            <span class="notif-badge ${badgeClass}">${safeLabel}</span>
                            <span class="notif-branch-pill" style="background:${branchStyle.bg}; color:${branchStyle.color}; border:1px solid ${branchStyle.border};">${safeBranch}</span>
                            ${safeBatch}
                        </div>
                    </div>
                </div>`;
            }
        });

        container.innerHTML = html;
    }

    function loadStockNotifications(forceRefresh = false, branchId = null, silent = false) {
        if (isFetchingStockNotifs) return;
        if (stockNotifsLoaded && !forceRefresh && branchId === null) return;

        if (branchId !== null) {
            currentStockBranchFilter = branchId;
        }

        const container = document.getElementById('notif-list-container');
        const refreshIcon = document.getElementById('notif-refresh-icon');
        const activeBadgeEl = document.getElementById('notif-active-branch-badge');
        const tabsContainer = document.getElementById('notif-branch-tabs');
        const updatedLabel = document.getElementById('notif-updated-label');

        isFetchingStockNotifs = true;
        if (refreshIcon && !silent) refreshIcon.classList.add('animate-spin');

        if (container && !silent) {
            container.innerHTML = `
                <div class="notif-empty">
                    <div class="animate-spin inline-block w-5 h-5 border-[2px] border-current border-t-transparent text-rose-600 rounded-full mb-2"></div>
                    <div>Memeriksa stok rendah &amp; dekat ED...</div>
                </div>`;
        }

        let url = '{{ route('kasir.stockNotifications') }}';
        const params = new URLSearchParams();
        if (currentStockBranchFilter && currentStockBranchFilter !== 'all') {
            params.append('pharmacy_id', currentStockBranchFilter);
        } else if (currentStockBranchFilter === 'all') {
            params.append('pharmacy_id', 'all');
        }
        if (forceRefresh) {
            params.append('refresh', '1');
        }
        if (params.toString()) {
            url += '?' + params.toString();
        }

        fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(res => {
                if (!res.ok) throw new Error('Network response was not ok');
                return res.json();
            })
            .then(response => {
                stockNotifsLoaded = true;
                isFetchingStockNotifs = false;
                stockNotifPayload = response;
                if (refreshIcon) refreshIcon.classList.remove('animate-spin');

                const meta = response.meta || {};
                const summary = response.summary || {};

                updateNotifBellBadge(summary);

                if (updatedLabel) {
                    updatedLabel.textContent = meta.updated_at ? `Diperbarui ${meta.updated_at}` : 'Tersinkron';
                }

                if (activeBadgeEl) {
                    if (meta.can_filter_branch) {
                        if (currentStockBranchFilter === 'all') {
                            activeBadgeEl.textContent = 'Semua Cabang';
                            activeBadgeEl.className = 'notif-active-badge badge-all';
                        } else {
                            const matched = meta.branches ? meta.branches.find(b => String(b.id) === String(currentStockBranchFilter)) : null;
                            activeBadgeEl.textContent = matched ? (matched.short_name || matched.name) : ('Cabang ' + currentStockBranchFilter);
                            activeBadgeEl.className = 'notif-active-badge';
                        }
                    } else {
                        activeBadgeEl.textContent = meta.active_pharmacy_name
                            ? meta.active_pharmacy_name.replace(/SAHABAT /i, '')
                            : 'Cabang';
                        activeBadgeEl.className = 'notif-active-badge';
                    }
                }

                if (tabsContainer) {
                    if (meta.can_filter_branch && meta.branches && meta.branches.length > 0) {
                        tabsContainer.classList.remove('hidden');
                        let tabsHtml = `<button type="button" class="notif-tab ${currentStockBranchFilter === 'all' ? 'active' : ''}" onclick="loadStockNotifications(true, 'all')">Semua</button>`;
                        meta.branches.forEach(b => {
                            const isActive = String(currentStockBranchFilter) === String(b.id);
                            tabsHtml += `<button type="button" class="notif-tab ${isActive ? 'active' : ''}" onclick="loadStockNotifications(true, ${b.id})">${escapeNotifHtml(b.short_name || b.name)}</button>`;
                        });
                        tabsContainer.innerHTML = tabsHtml;
                    } else {
                        tabsContainer.classList.add('hidden');
                    }
                }

                renderStockAlertItems(response);
            })
            .catch(() => {
                isFetchingStockNotifs = false;
                if (refreshIcon) refreshIcon.classList.remove('animate-spin');
                if (container && !silent) {
                    container.innerHTML = `
                    <div class="notif-empty text-rose-600">
                        <p class="font-semibold mb-1">Gagal memuat peringatan stok</p>
                        <button type="button" onclick="loadStockNotifications(true)" class="text-xs text-blue-600 hover:underline">Coba lagi</button>
                    </div>`;
                }
            });
    }

    function exportStockNotifications() {
        const btn = document.getElementById('notif-export-btn');
        const label = document.getElementById('notif-export-label');
        const url = new URL('{{ route('kasir.stockNotifications.export') }}', window.location.origin);

        if (currentStockBranchFilter && currentStockBranchFilter !== 'all') {
            url.searchParams.set('pharmacy_id', String(currentStockBranchFilter));
        } else {
            url.searchParams.set('pharmacy_id', 'all');
        }
        url.searchParams.set('tab', currentStockAlertTab || 'all');

        if (btn) btn.disabled = true;
        if (label) label.textContent = 'Mengunduh…';

        window.location.href = url.toString();

        setTimeout(function() {
            if (btn) btn.disabled = false;
            if (label) label.textContent = 'Excel';
        }, 2500);
    }

    document.addEventListener('DOMContentLoaded', function() {
        // Muat otomatis secara senyap agar tombol lonceng langsung menyala mencolok bila ada peringatan
        loadStockNotifications(false, null, true);

        const tablist = document.getElementById('notif-cat-tablist');
        if (tablist) {
            tablist.addEventListener('keydown', function(e) {
                if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
                const tabs = [...tablist.querySelectorAll('[role="tab"]')];
                const idx = tabs.indexOf(document.activeElement);
                if (idx === -1) return;
                e.preventDefault();
                const next = e.key === 'ArrowRight'
                    ? tabs[(idx + 1) % tabs.length]
                    : tabs[(idx - 1 + tabs.length) % tabs.length];
                next.focus();
                switchStockAlertTab(next.dataset.alertTab);
            });
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('notif-modal');
                if (modal && !modal.classList.contains('hidden')) {
                    modal.classList.add('hidden');
                    document.getElementById('notif-bell-btn')?.focus();
                }
            }
        });
    });
</script>

{{-- Export Center Modal --}}
<div id="exportCenterModal"
    class="modal-hide modal-transition fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2
    w-[95%] max-w-[680px] bg-white rounded-3xl shadow-2xl z-[9999] overflow-hidden">

    <!-- Modal Header -->
    <div class="relative bg-gradient-to-r from-sky-600 via-indigo-600 to-blue-700 px-6 pt-6 pb-6 text-white">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div
                    class="w-12 h-12 rounded-2xl bg-white/20 backdrop-blur-md flex items-center justify-center border border-white/20 shadow-inner">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round"
                        class="icon icon-tabler icons-tabler-outline icon-tabler-file-spreadsheet text-white">
                        <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                        <path d="M14 3v4a1 1 0 0 0 1 1h4" />
                        <path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2z" />
                        <path d="M8 11h8v7h-8z" />
                        <path d="M8 15h8" />
                        <path d="M11 11v7" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold leading-tight">Pusat Export Data & Laporan</h2>
                    <p class="text-xs text-sky-100 mt-0.5">Download dokumen rekap & mutasi Excel terstandar</p>
                </div>
            </div>
            <button
                class="closeModal text-white/70 hover:text-white bg-white/10 hover:bg-white/20 rounded-full w-8 h-8 flex items-center justify-center transition-colors">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-x">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                    <path d="M18 6l-12 12" />
                    <path d="M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>

    <!-- Modal Content -->
    <div class="p-6 max-h-[72vh] overflow-y-auto space-y-5">
        <!-- Live Progress Container (for Queue Processing) -->
        <div id="exportCenterProgress"
            class="hidden bg-indigo-50/90 border border-indigo-200 rounded-2xl p-4 shadow-sm transition-all animate-fadeIn">
            <div class="flex items-center justify-between mb-2.5">
                <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 text-indigo-600 animate-spin" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2.5">
                        <circle cx="12" cy="12" r="10" stroke-dasharray="40"
                            stroke-dashoffset="15" />
                    </svg>
                    <span id="exportProgressStatus" class="text-xs font-bold text-indigo-950">Memulai proses antrean
                        di server...</span>
                </div>
                <span id="exportProgressText"
                    class="text-xs font-black text-indigo-600 bg-white px-2 py-0.5 rounded-md border border-indigo-100 shadow-2xs">0%</span>
            </div>
            <div class="w-full bg-indigo-100 rounded-full h-2.5 overflow-hidden p-0.5">
                <div id="exportProgressBar"
                    class="bg-gradient-to-r from-indigo-500 to-blue-600 h-full rounded-full transition-all duration-300"
                    style="width: 0%;"></div>
            </div>
            <p class="text-[11px] text-slate-500 mt-2">Export berjalan di background queue server agar tidak membebani
                memori dan browser.</p>
        </div>

        <!-- Date Filter Toolbar -->
        <div
            class="bg-slate-50 border border-slate-200/80 rounded-2xl p-4 flex flex-col md:flex-row items-center justify-between gap-3 shadow-xs">
            <div class="flex items-center gap-2 text-slate-700 font-bold text-xs uppercase tracking-wider">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round"
                    class="icon icon-tabler icons-tabler-outline icon-tabler-calendar text-indigo-600">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                    <path d="M4 7a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v12a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2v-12z" />
                    <path d="M16 3v4" />
                    <path d="M8 3v4" />
                    <path d="M4 11h16" />
                </svg>
                Filter Export
            </div>
            <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
                @if (hasFeatureAccess('branch.switch_and_filter', 'General Manager|Koordinator|koordinator|HO|administrator'))
                    @php
                        $exportPharmacies = \App\Models\Pharmacies::whereNotIn('id', [6, 8])
                            ->orderBy('id', 'asc')
                            ->get();
                        $activePhId = getActivePharmacyId();
                    @endphp
                    <div class="flex items-center gap-1.5">
                        <span class="text-[11px] text-slate-500 font-semibold">Cabang:</span>
                        <select id="export_center_pharmacy_id"
                            class="rounded-xl border-slate-200 text-xs font-semibold py-2 px-2.5 focus:ring-2 focus:ring-indigo-100 focus:border-indigo-500 shadow-xs bg-white cursor-pointer">
                            @foreach ($exportPharmacies as $ep)
                                <option value="{{ $ep->id }}" {{ $ep->id == $activePhId ? 'selected' : '' }}>
                                    {{ $ep->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="flex items-center gap-2">
                    <input type="text" id="export_center_start_date" value="{{ now()->format('Y-m-d') }}"
                        autocomplete="off"
                        class="flatpickr-date rounded-xl border-slate-200 text-xs font-semibold py-2 px-3 focus:ring-2 focus:ring-indigo-100 focus:border-indigo-500 shadow-xs cursor-pointer">
                    <span class="text-xs text-slate-400 font-medium">s/d</span>
                    <input type="text" id="export_center_end_date" value="{{ now()->format('Y-m-d') }}"
                        autocomplete="off"
                        class="flatpickr-date rounded-xl border-slate-200 text-xs font-semibold py-2 px-3 focus:ring-2 focus:ring-indigo-100 focus:border-indigo-500 shadow-xs cursor-pointer">
                </div>
            </div>
        </div>

        <!-- Section 0: Katalog & Master Data Obat -->
        <div>
            <div class="flex items-center gap-2 mb-3">
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Katalog & Master
                    Data</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <!-- Card Master Obat -->
                <div
                    class="bg-gradient-to-br from-emerald-50/70 to-teal-50/70 border border-emerald-200/90 rounded-2xl p-4 flex flex-col justify-between hover:shadow-md transition-all">
                    <div>
                        <div class="flex items-start justify-between gap-2 mb-2">
                            <div
                                class="w-8 h-8 rounded-xl bg-emerald-100 border border-emerald-200 flex items-center justify-center text-emerald-700">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    class="icon icon-tabler icon-tabler-pill">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                    <path d="M4.5 12.5l8 -8a4.95 4.95 0 1 1 7 7l-8 8a4.95 4.95 0 0 1 -7 -7z" />
                                    <path d="M8.5 8.5l7 7" />
                                </svg>
                            </div>
                            <span
                                class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200">Format
                                Resmi (.xlsx)</span>
                        </div>
                        <h4 class="text-sm font-bold text-slate-800 leading-snug mb-1">Master Data Obat</h4>
                        <p class="text-[11px] text-slate-500 leading-relaxed mb-4">Export seluruh database obat (kode,
                            barcode, nama, kategori, harga dasar, HNA, harga jual, stok) lengkap dan rapi.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="exportMasterMedicinesCenter(this)"
                            class="flex-1 inline-flex items-center justify-center gap-2 py-2 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 active:scale-95 text-white text-xs font-bold shadow-xs transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round"
                                class="icon icon-tabler icons-tabler-outline icon-tabler-download">
                                <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2" />
                                <path d="M7 11l5 5l5 -5" />
                                <path d="M12 4l0 12" />
                            </svg>
                            Export Excel (.xlsx)
                        </button>
                        <a href="{{ route('medicines.index') }}" title="Buka Halaman Master Obat"
                            class="inline-flex items-center justify-center p-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                <path d="M12 6h-6a2 2 0 0 0 -2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-6" />
                                <path d="M11 13l9 -9" />
                                <path d="M15 4h5v5" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- Card Rekap Stok Gudang -->
                <div
                    class="bg-gradient-to-br from-blue-50/70 to-indigo-50/70 border border-blue-200/90 rounded-2xl p-4 flex flex-col justify-between hover:shadow-md transition-all">
                    <div>
                        <div class="flex items-start justify-between gap-2 mb-2">
                            <div
                                class="w-8 h-8 rounded-xl bg-blue-100 border border-blue-200 flex items-center justify-center text-blue-700">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    class="icon icon-tabler icon-tabler-package">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                    <path d="M12 3l8 4.5l0 9l-8 4.5l-8 -4.5l0 -9l8 -4.5" />
                                    <path d="M12 12l8 -4.5" />
                                    <path d="M12 12l0 9" />
                                    <path d="M12 12l-8 -4.5" />
                                </svg>
                            </div>
                            <span
                                class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 border border-blue-200">Gudang
                                & Apotek</span>
                        </div>
                        <h4 class="text-sm font-bold text-slate-800 leading-snug mb-1">Rekap Saldo Stok Obat</h4>
                        <p class="text-[11px] text-slate-500 leading-relaxed mb-4">Export posisi stok fisik seluruh
                            obat di gudang logistik dan unit pelayanan apotek.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="exportStockGudangCenter(this)"
                            class="flex-1 inline-flex items-center justify-center gap-2 py-2 px-3 rounded-xl bg-blue-600 hover:bg-blue-700 active:scale-95 text-white text-xs font-bold shadow-xs transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round"
                                class="icon icon-tabler icons-tabler-outline icon-tabler-download">
                                <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2" />
                                <path d="M7 11l5 5l5 -5" />
                                <path d="M12 4l0 12" />
                            </svg>
                            Export Stok Gudang
                        </button>
                        <a href="{{ route('supplies.stockData') }}" title="Buka Data Stok"
                            class="inline-flex items-center justify-center p-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                <path d="M12 6h-6a2 2 0 0 0 -2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-6" />
                                <path d="M11 13l9 -9" />
                                <path d="M15 4h5v5" />
                            </svg>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 1: Pengawasan & Regulasi -->
        @if (isWarehousePharmacy() || hasFeatureAccess(['reports.special_medicines', 'reports.export_expiry'], 'General Manager|HO|Koordinator|koordinator|manager|Manager|Gudang PMI|administrator'))
            <div>
                <div class="flex items-center gap-2 mb-3">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Laporan Regulasi &
                        Monitoring</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <!-- Card SIPNAP (General Manager & Koordinator) -->
                    @if (hasFeatureAccess('reports.special_medicines', 'General Manager|Koordinator|koordinator|manager|Manager|administrator'))
                        <div
                            class="bg-gradient-to-br from-amber-50/60 to-orange-50/60 border border-amber-200/80 rounded-2xl p-4 flex flex-col justify-between hover:shadow-md transition-all">
                            <div>
                                <div class="flex items-start justify-between gap-2 mb-2">
                                    <div
                                        class="w-8 h-8 rounded-xl bg-amber-100 border border-amber-200 flex items-center justify-center text-amber-700">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18"
                                            viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                            class="icon icon-tabler icons-tabler-outline icon-tabler-pill">
                                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                            <path d="M4.5 12.5l8 -8a4.95 4.95 0 1 1 7 7l-8 8a4.95 4.95 0 0 1 -7 -7z" />
                                            <path d="M8.5 8.5l7 7" />
                                        </svg>
                                    </div>
                                    <span
                                        class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200">SIPNAP</span>
                                </div>
                                <h4 class="text-sm font-bold text-slate-800 leading-snug mb-1">Narkotika &
                                    Psikotropika
                                </h4>
                                <p class="text-[11px] text-slate-500 leading-relaxed mb-4">Mutasi obat Narkotika,
                                    Psikotropika, OOT, dan Prekursor (Awal, Masuk, Keluar, Saldo, Fisik, Selisih, ED).
                                </p>
                            </div>
                            <button onclick="triggerExportCenter('special_medicines')"
                                class="w-full inline-flex items-center justify-center gap-2 py-2 px-3 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-xs transition-colors">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    class="icon icon-tabler icons-tabler-outline icon-tabler-download">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                    <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2" />
                                    <path d="M7 11l5 5l5 -5" />
                                    <path d="M12 4l0 12" />
                                </svg>
                                Export Excel SIPNAP
                            </button>
                        </div>
                    @endif

                    <!-- Card Monitoring ED -->
                    @if (isWarehousePharmacy() || hasFeatureAccess('reports.export_expiry', 'General Manager|HO|Koordinator|koordinator|manager|Manager|Gudang PMI|administrator'))
                        <div
                            class="bg-gradient-to-br from-teal-50/60 to-emerald-50/60 border border-teal-200/80 rounded-2xl p-4 flex flex-col justify-between hover:shadow-md transition-all">
                            <div>
                                <div class="flex items-start justify-between gap-2 mb-2">
                                    <div
                                        class="w-8 h-8 rounded-xl bg-teal-100 border border-teal-200 flex items-center justify-center text-teal-700">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18"
                                            viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                            class="icon icon-tabler icons-tabler-outline icon-tabler-hourglass-high">
                                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                            <path d="M6.5 7h11" />
                                            <path d="M6 20v-2a6 6 0 1 1 12 0v2a1 1 0 0 1 -1 1h-10a1 1 0 0 1 -1 -1z" />
                                            <path d="M6 4v2a6 6 0 1 0 12 0v-2a1 1 0 0 0 -1 -1h-10a1 1 0 0 0 -1 1z" />
                                        </svg>
                                    </div>
                                    <span
                                        class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-teal-100 text-teal-800 border border-teal-200">Semua
                                        Batch</span>
                                </div>
                                <h4 class="text-sm font-bold text-slate-800 leading-snug mb-1">Data Kadaluarsa (ED)
                                </h4>
                                <p class="text-[11px] text-slate-500 leading-relaxed mb-4">Daftar seluruh batch obat
                                    dengan tanggal ED, sisa waktu, status kadaluarsa, stok gudang & pelayanan.</p>
                            </div>
                            <button onclick="triggerExportCenter('expiry_dates')"
                                class="w-full inline-flex items-center justify-center gap-2 py-2 px-3 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold shadow-xs transition-colors">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    class="icon icon-tabler icons-tabler-outline icon-tabler-download">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                    <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2" />
                                    <path d="M7 11l5 5l5 -5" />
                                    <path d="M12 4l0 12" />
                                </svg>
                                Export Monitoring ED
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <!-- Section 2: Retur & Penolakan (Semua Unit) -->
        <div>
            <div class="flex items-center gap-2 mb-3">
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Laporan Retur & Penolakan
                    (Semua Unit)</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <!-- Card Retur Penjualan -->
                <div
                    class="bg-slate-50 hover:bg-white border border-slate-200 rounded-2xl p-4 flex flex-col justify-between hover:shadow-md transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div
                                class="w-7 h-7 rounded-lg bg-indigo-100 flex items-center justify-center text-indigo-600">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    class="icon icon-tabler icons-tabler-outline icon-tabler-arrow-back-up">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                    <path d="M9 14l-4 -4l4 -4" />
                                    <path d="M5 10h11a4 4 0 1 1 0 8h-1" />
                                </svg>
                            </div>
                            <span
                                class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-200 text-slate-700">Kasir</span>
                        </div>
                        <h4 class="text-xs font-bold text-slate-800 mb-1">Retur Penjualan</h4>
                        <p class="text-[11px] text-slate-500 mb-3 leading-relaxed">Pengembalian obat dari pasien /
                            pembeli kasir.</p>
                    </div>
                    <button onclick="triggerExportCenter('sales_retur')"
                        class="w-full inline-flex items-center justify-center gap-1.5 py-2 px-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"
                            class="icon icon-tabler icons-tabler-outline icon-tabler-download">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                            <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2" />
                            <path d="M7 11l5 5l5 -5" />
                            <path d="M12 4l0 12" />
                        </svg>
                        Export Retur Jual
                    </button>
                </div>

                <!-- Card Retur Pembelian -->
                <div
                    class="bg-slate-50 hover:bg-white border border-slate-200 rounded-2xl p-4 flex flex-col justify-between hover:shadow-md transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div
                                class="w-7 h-7 rounded-lg bg-indigo-100 flex items-center justify-center text-indigo-600">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    class="icon icon-tabler icons-tabler-outline icon-tabler-truck-return">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                    <path d="M7 17m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0" />
                                    <path d="M17 17m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0" />
                                    <path d="M5 17h-2v-11a1 1 0 0 1 1 -1h9v12m-4 0h6m4 0h2v-6h-4" />
                                    <path d="M9 10.5l3 -3l3 3" />
                                    <path d="M12 7.5v6" />
                                </svg>
                            </div>
                            <span
                                class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-200 text-slate-700">Supplier</span>
                        </div>
                        <h4 class="text-xs font-bold text-slate-800 mb-1">Retur Pembelian</h4>
                        <p class="text-[11px] text-slate-500 mb-3 leading-relaxed">Pengembalian obat ke distributor /
                            supplier.</p>
                    </div>
                    <button onclick="triggerExportCenter('purchase_retur')"
                        class="w-full inline-flex items-center justify-center gap-1.5 py-2 px-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"
                            class="icon icon-tabler icons-tabler-outline icon-tabler-download">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                            <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2" />
                            <path d="M7 11l5 5l5 -5" />
                            <path d="M12 4l0 12" />
                        </svg>
                        Export Retur Beli
                    </button>
                </div>

                <!-- Card Penolakan -->
                <div
                    class="bg-slate-50 hover:bg-white border border-slate-200 rounded-2xl p-4 flex flex-col justify-between hover:shadow-md transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div class="w-7 h-7 rounded-lg bg-red-100 flex items-center justify-center text-red-600">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    class="icon icon-tabler icons-tabler-outline icon-tabler-ban">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                    <path d="M12 12m-9 0a9 9 0 1 0 18 0a9 9 0 1 0 -18 0" />
                                    <path d="M5.7 5.7l12.6 12.6" />
                                </svg>
                            </div>
                            <span
                                class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-200 text-slate-700">Rejects</span>
                        </div>
                        <h4 class="text-xs font-bold text-slate-800 mb-1">Penolakan Transaksi</h4>
                        <p class="text-[11px] text-slate-500 mb-3 leading-relaxed">Rekap penolakan resep dan transaksi
                            kasir.</p>
                    </div>
                    <button onclick="triggerExportCenter('rejects')"
                        class="w-full inline-flex items-center justify-center gap-1.5 py-2 px-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"
                            class="icon icon-tabler icons-tabler-outline icon-tabler-download">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                            <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2" />
                            <path d="M7 11l5 5l5 -5" />
                            <path d="M12 4l0 12" />
                        </svg>
                        Export Penolakan
                    </button>
                </div>
            </div>
        </div>

        <!-- Section 3: Laporan Penjualan & Pembelian Lainnya -->
        <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <span class="text-xs text-slate-400 font-medium">Butuh laporan lainnya?</span>
            <div class="flex items-center gap-2">
                @if (!isWarehousePharmacy())
                    <button onclick="closeModals(); openModal('reportModal');"
                        class="inline-flex items-center gap-1 text-xs font-bold text-indigo-600 hover:text-indigo-800 hover:underline">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"
                            class="icon icon-tabler icons-tabler-outline icon-tabler-chart-bar">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                            <path d="M3 12m0 1a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v6a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1z" />
                            <path d="M9 8m0 1a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v10a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1z" />
                            <path d="M15 4m0 1a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v14a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1z" />
                            <path d="M4 20l14 0" />
                        </svg>
                        Laporan Penjualan (LIPH, dll)
                    </button>
                @endif
                @if (canAccessPurchasing())
                    <span class="text-slate-300">•</span>
                    <button onclick="closeModals(); openModal('orderReportModal');"
                        class="inline-flex items-center gap-1 text-xs font-bold text-indigo-600 hover:text-indigo-800 hover:underline">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"
                            class="icon icon-tabler icons-tabler-outline icon-tabler-shopping-cart">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                            <path d="M6 19m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0" />
                            <path d="M17 19m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0" />
                            <path d="M17 17h-11v-14h-2" />
                            <path d="M6 5l14 1l-1 7h-13" />
                        </svg>
                        Laporan Pembelian
                    </button>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
    let exportPollInterval = null;

    async function triggerExportCenter(type) {
        const startDate = window.getDatePickerValue ? window.getDatePickerValue('export_center_start_date') : (
            document.getElementById('export_center_start_date')?.value || '');
        const endDate = window.getDatePickerValue ? window.getDatePickerValue('export_center_end_date') : (document
            .getElementById('export_center_end_date')?.value || '');
        const token = '{{ csrf_token() }}';

        let url = '';
        if (type === 'special_medicines') {
            url = "{{ route('reports.export.specialMedicines') }}";
        } else if (type === 'expiry_dates') {
            url = "{{ route('reports.export.expiryDates') }}";
        } else if (type === 'sales_retur') {
            url = "{{ route('reports.export.salesRetur') }}";
        } else if (type === 'purchase_retur') {
            url = "{{ route('reports.export.purchaseRetur') }}";
        } else if (type === 'rejects') {
            url = "{{ route('reports.export.rejects') }}";
        }

        if (!url) return;

        const progressContainer = document.getElementById('exportCenterProgress');
        const progressBar = document.getElementById('exportProgressBar');
        const progressText = document.getElementById('exportProgressText');
        const progressStatus = document.getElementById('exportProgressStatus');

        if (progressContainer) {
            progressContainer.classList.remove('hidden');
            progressBar.style.width = '10%';
            progressText.innerText = '10%';
            progressStatus.innerText = 'Mengirim permintaan antrean export...';
        }

        if (window.iziToast) {
            iziToast.info({
                title: 'Export Queue',
                message: 'Permintaan export telah dimasukkan ke dalam antrean background server...',
                position: 'topRight',
                timeout: 3000
            });
        }

        try {
            const formData = new FormData();
            formData.append('_token', token);
            formData.append('start_date', startDate);
            formData.append('end_date', endDate);
            const exportPharmacyId = document.getElementById('export_center_pharmacy_id')?.value;
            if (exportPharmacyId) {
                formData.append('pharmacy_id', exportPharmacyId);
            }

            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token
                },
                body: formData
            });

            if (!res.ok) throw new Error('Gagal memulai antrean export');
            const data = await res.json();

            if (data.job_id) {
                pollExportCenterStatus(data.job_id);
            } else {
                throw new Error(data.message || 'ID Job export tidak ditemukan');
            }
        } catch (err) {
            if (progressContainer) progressContainer.classList.add('hidden');
            if (window.iziToast) {
                iziToast.error({
                    title: 'Gagal',
                    message: err.message || 'Terjadi kesalahan saat memulai antrean export.',
                    position: 'topRight'
                });
            }
        }
    }

    function pollExportCenterStatus(jobId) {
        const progressContainer = document.getElementById('exportCenterProgress');
        const progressBar = document.getElementById('exportProgressBar');
        const progressText = document.getElementById('exportProgressText');
        const progressStatus = document.getElementById('exportProgressStatus');

        if (exportPollInterval) clearInterval(exportPollInterval);

        exportPollInterval = setInterval(async () => {
            try {
                const res = await fetch(`/reports/export/status/${jobId}`, {
                    headers: {
                        'Accept': 'application/json'
                    }
                });
                if (!res.ok) return;
                const data = await res.json();

                let prog = data.progress || 10;
                if (progressBar) progressBar.style.width = prog + '%';
                if (progressText) progressText.innerText = prog + '%';

                if (prog < 40) {
                    if (progressStatus) progressStatus.innerText =
                        'Mempersiapkan data dan kalkulasi stok...';
                } else if (prog < 100) {
                    if (progressStatus) progressStatus.innerText =
                        'Menyusun file Excel dan styling sheet...';
                }

                if (data.status === 'completed' && data.file) {
                    clearInterval(exportPollInterval);
                    if (progressBar) progressBar.style.width = '100%';
                    if (progressText) progressText.innerText = '100%';
                    if (progressStatus) progressStatus.innerText = 'Selesai! Mengunduh file...';

                    if (window.iziToast) {
                        iziToast.success({
                            title: 'Export Selesai',
                            message: 'File Excel berhasil dibuat dan sedang diunduh!',
                            position: 'topRight'
                        });
                    }

                    // Trigger direct file download
                    const dlLink = document.createElement('a');
                    dlLink.href = data.file;
                    dlLink.setAttribute('download', '');
                    document.body.appendChild(dlLink);
                    dlLink.click();
                    document.body.removeChild(dlLink);

                    setTimeout(() => {
                        if (progressContainer) progressContainer.classList.add('hidden');
                    }, 4000);
                } else if (data.status === 'failed') {
                    clearInterval(exportPollInterval);
                    if (progressContainer) progressContainer.classList.add('hidden');
                    if (window.iziToast) {
                        iziToast.error({
                            title: 'Export Gagal',
                            message: 'Gagal memproses file export di background queue. Silakan coba kembali.',
                            position: 'topRight'
                        });
                    }
                }
            } catch (e) {
                console.error("Polling export error:", e);
            }
        }, 1500);
    }

    function exportMasterMedicinesCenter(btn) {
        const pid = document.getElementById('export_center_pharmacy_id')?.value;
        let url = "{{ route('master-data.export', ['type' => 'medicines', 'status' => 1]) }}";
        if (pid) {
            url += '&pharmacy_id=' + encodeURIComponent(pid);
        }

        const progressContainer = document.getElementById('exportCenterProgress');
        const progressBar = document.getElementById('exportProgressBar');
        const progressText = document.getElementById('exportProgressText');
        const progressStatus = document.getElementById('exportProgressStatus');

        if (progressContainer) {
            progressContainer.classList.remove('hidden');
            if (progressBar) progressBar.style.width = '35%';
            if (progressText) progressText.innerText = '35%';
            if (progressStatus) progressStatus.innerText = 'Menyiapkan database Master Data Obat (.xlsx)...';
        }

        if (window.iziToast) {
            iziToast.info({
                title: 'Export Master Obat',
                message: 'Sedang menyusun file Excel Master Obat (.xlsx). Unduhan akan otomatis dimulai...',
                position: 'topRight',
                timeout: 5000
            });
        }

        const originalHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.classList.add('opacity-75', 'cursor-not-allowed');
            btn.innerHTML =
                `<svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white inline-block" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Menyiapkan...`;
        }

        // Direct top-level navigation triggers native browser download safely
        window.location.href = url;

        setTimeout(() => {
            if (progressBar) progressBar.style.width = '100%';
            if (progressText) progressText.innerText = '100%';
            if (progressStatus) progressStatus.innerText = 'Selesai! File sedang diunduh oleh browser.';

            if (window.iziToast) {
                iziToast.success({
                    title: 'Export Dimulai',
                    message: 'File Master Obat (.xlsx) sedang diunduh.',
                    position: 'topRight',
                    timeout: 4000
                });
            }

            setTimeout(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.classList.remove('opacity-75', 'cursor-not-allowed');
                    btn.innerHTML = originalHtml;
                }
                if (progressContainer) {
                    progressContainer.classList.add('hidden');
                }
            }, 2000);
        }, 3500);
    }

    function exportStockGudangCenter(btn) {
        const pid = document.getElementById('export_center_pharmacy_id')?.value;
        let url = "{{ route('supplies.printstockdata', ['status' => 1]) }}";
        if (pid) {
            url += '&pharmacy_id=' + encodeURIComponent(pid);
        }

        const progressContainer = document.getElementById('exportCenterProgress');
        const progressBar = document.getElementById('exportProgressBar');
        const progressText = document.getElementById('exportProgressText');
        const progressStatus = document.getElementById('exportProgressStatus');

        if (progressContainer) {
            progressContainer.classList.remove('hidden');
            if (progressBar) progressBar.style.width = '35%';
            if (progressText) progressText.innerText = '35%';
            if (progressStatus) progressStatus.innerText = 'Menyiapkan Rekap Saldo Stok Obat (.xlsx)...';
        }

        if (window.iziToast) {
            iziToast.info({
                title: 'Export Rekap Stok',
                message: 'Sedang menyusun data stok logistik & apotek ke Excel (.xlsx)...',
                position: 'topRight',
                timeout: 5000
            });
        }

        const originalHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.classList.add('opacity-75', 'cursor-not-allowed');
            btn.innerHTML =
                `<svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white inline-block" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Menyiapkan...`;
        }

        // Direct top-level navigation triggers native browser download safely
        window.location.href = url;

        setTimeout(() => {
            if (progressBar) progressBar.style.width = '100%';
            if (progressText) progressText.innerText = '100%';
            if (progressStatus) progressStatus.innerText = 'Selesai! File sedang diunduh oleh browser.';

            if (window.iziToast) {
                iziToast.success({
                    title: 'Export Dimulai',
                    message: 'File Rekap Stok Obat sedang diunduh.',
                    position: 'topRight',
                    timeout: 4000
                });
            }

            setTimeout(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.classList.remove('opacity-75', 'cursor-not-allowed');
                    btn.innerHTML = originalHtml;
                }
                if (progressContainer) {
                    progressContainer.classList.add('hidden');
                }
            }, 2000);
        }, 3500);
    }
</script>


<div id="loading-overlay"
    class="hidden fixed inset-0 z-[100000] flex items-center justify-center bg-black/50 backdrop-blur-sm">

    <div
        class="bg-white/90 backdrop-blur-xl rounded-2xl shadow-2xl px-10 py-8 flex flex-col items-center gap-5 animate-fadeIn">
        <div class="relative">
            <div class="w-14 h-14 border-4 border-blue-200 rounded-full"></div>
            <div
                class="w-14 h-14 border-4 border-blue-500 border-t-transparent rounded-full animate-spin absolute top-0 left-0">
            </div>
        </div>

        <div class="text-center">
            <p class="text-lg font-semibold text-gray-800">Generating Report</p>
            <p class="text-sm text-gray-500 mt-1">Please wait a moment...</p>
        </div>

        <div class="flex gap-1 mt-2">
            <span class="w-2 h-2 bg-blue-500 rounded-full animate-bounce"></span>
            <span class="w-2 h-2 bg-blue-500 rounded-full animate-bounce delay-150"></span>
            <span class="w-2 h-2 bg-blue-500 rounded-full animate-bounce delay-300"></span>
        </div>

    </div>
</div>

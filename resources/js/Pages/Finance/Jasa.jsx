import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import FinanceLayout from './Layouts/FinanceLayout';
import { formatRupiah } from './Components/Utils';
import {
    ArrowLeft,
    Banknote,
    Calendar,
    ChevronLeft,
    ChevronRight,
    FileSpreadsheet,
    Info,
    Landmark,
    Receipt,
    Search,
    Stethoscope,
    Wallet,
    X,
} from 'lucide-react';

const MONTH_OPTIONS = [
    { value: 1, label: 'Januari' },
    { value: 2, label: 'Februari' },
    { value: 3, label: 'Maret' },
    { value: 4, label: 'April' },
    { value: 5, label: 'Mei' },
    { value: 6, label: 'Juni' },
    { value: 7, label: 'Juli' },
    { value: 8, label: 'Agustus' },
    { value: 9, label: 'September' },
    { value: 10, label: 'Oktober' },
    { value: 11, label: 'November' },
    { value: 12, label: 'Desember' },
];

export default function Jasa({
    jasaList = null,
    summary = {},
    filters = {},
    stats = {},
    selectedMonth: propMonth,
    selectedYear: propYear,
    monthLabel: propMonthLabel,
}) {
    const now = new Date();
    const selectedMonth = Number(propMonth || (now.getMonth() + 1));
    const selectedYear = Number(propYear || now.getFullYear());
    const currentYear = now.getFullYear();
    const yearOptions = Array.from({ length: 6 }, (_, i) => currentYear - 4 + i);

    const monthLabel = propMonthLabel || `${MONTH_OPTIONS[selectedMonth - 1]?.label || ''} ${selectedYear}`;

    const [paymentScope, setPaymentScope] = useState(filters?.payment_scope || 'all');
    const [searchQuery, setSearchQuery] = useState(filters?.search || '');
    const [perPage, setPerPage] = useState(Number(filters?.per_page || 25));
    const [startDate, setStartDate] = useState(filters?.start_date || '');
    const [endDate, setEndDate] = useState(filters?.end_date || '');
    const [isLoading, setIsLoading] = useState(false);
    const lastAppliedSearchRef = useRef(filters?.search || '');

    useEffect(() => {
        const nextSearch = filters?.search || '';
        lastAppliedSearchRef.current = nextSearch;
        setPaymentScope(filters?.payment_scope || 'all');
        setSearchQuery(nextSearch);
        setPerPage(Number(filters?.per_page || 25));
        setStartDate(filters?.start_date || '');
        setEndDate(filters?.end_date || '');
    }, [filters?.payment_scope, filters?.search, filters?.per_page, filters?.start_date, filters?.end_date]);

    const applyFilters = (updated = {}) => {
        const nextScope = updated.payment_scope !== undefined ? updated.payment_scope : paymentScope;
        const nextSearch = updated.search !== undefined ? updated.search : searchQuery;
        const nextPerPage = updated.per_page !== undefined ? updated.per_page : perPage;
        const nextPage = updated.page !== undefined ? updated.page : 1;
        const nextMonth = updated.month !== undefined ? updated.month : selectedMonth;
        const nextYear = updated.year !== undefined ? updated.year : selectedYear;
        const nextStartDate = updated.start_date !== undefined ? updated.start_date : startDate;
        const nextEndDate = updated.end_date !== undefined ? updated.end_date : endDate;

        lastAppliedSearchRef.current = nextSearch;
        setIsLoading(true);

        const params = {
            payment_scope: nextScope,
            search: nextSearch,
            per_page: nextPerPage,
            page: nextPage,
        };

        if (nextStartDate && nextEndDate) {
            const [normStart, normEnd] = nextStartDate <= nextEndDate
                ? [nextStartDate, nextEndDate]
                : [nextEndDate, nextStartDate];
            params.start_date = normStart;
            params.end_date = normEnd;
        } else {
            params.month = nextMonth;
            params.year = nextYear;
        }

        router.get('/finance/jasa', params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => setIsLoading(false),
        });
    };

    useEffect(() => {
        if (searchQuery === lastAppliedSearchRef.current) {
            return;
        }
        const timer = setTimeout(() => {
            applyFilters({ search: searchQuery, page: 1 });
        }, 400);
        return () => clearTimeout(timer);
    }, [searchQuery]);

    const handlePeriodChange = (nextMonth, nextYear) => {
        setStartDate('');
        setEndDate('');
        applyFilters({ month: nextMonth, year: nextYear, start_date: '', end_date: '', page: 1 });
    };

    const handleDateRangeChange = (nextStart, nextEnd) => {
        if (nextStart && nextEnd) {
            const [normStart, normEnd] = nextStart <= nextEnd ? [nextStart, nextEnd] : [nextEnd, nextStart];
            setStartDate(normStart);
            setEndDate(normEnd);
            applyFilters({ start_date: normStart, end_date: normEnd, page: 1 });
            return;
        }
        setStartDate(nextStart);
        setEndDate(nextEnd);
        if (filters?.start_date && filters?.end_date && (!nextStart || !nextEnd)) {
            applyFilters({ start_date: '', end_date: '', page: 1 });
        }
    };

    const handlePrevMonth = () => {
        const nextMonth = selectedMonth === 1 ? 12 : selectedMonth - 1;
        const nextYear = selectedMonth === 1 ? selectedYear - 1 : selectedYear;
        handlePeriodChange(nextMonth, nextYear);
    };

    const handleNextMonth = () => {
        const nextMonth = selectedMonth === 12 ? 1 : selectedMonth + 1;
        const nextYear = selectedMonth === 12 ? selectedYear + 1 : selectedYear;
        handlePeriodChange(nextMonth, nextYear);
    };

    const exportUrl = useMemo(() => {
        const params = new URLSearchParams();
        if (startDate && endDate) {
            const [normStart, normEnd] = startDate <= endDate ? [startDate, endDate] : [endDate, startDate];
            params.append('start_date', normStart);
            params.append('end_date', normEnd);
        } else {
            params.append('month', String(selectedMonth));
            params.append('year', String(selectedYear));
        }
        if (paymentScope && paymentScope !== 'all') {
            params.append('payment_scope', paymentScope);
        }
        if (searchQuery.trim()) {
            params.append('search', searchQuery.trim());
        }
        return `/finance/export/jasa?${params.toString()}`;
    }, [startDate, endDate, selectedMonth, selectedYear, paymentScope, searchQuery]);

    const rows = Array.isArray(jasaList) ? jasaList : (jasaList?.data || []);
    const totalCount = jasaList?.total ?? rows.length;
    const currentPage = jasaList?.current_page ?? 1;
    const lastPage = jasaList?.last_page ?? 1;
    const fromIndex = jasaList?.from ?? (rows.length > 0 ? 1 : 0);
    const toIndex = jasaList?.to ?? rows.length;

    const totalJasaMasuk = Number(summary?.totalJasaMasuk || 0);
    const jasaTunai = Number(summary?.jasaTunai || 0);
    const jasaNonTunai = Number(summary?.jasaNonTunai || 0);
    const jasaBelumLunas = Number(summary?.jasaBelumLunas || 0);
    const totalObatTerkait = Number(summary?.totalObatTerkait || 0);
    const totalTagihanPasien = Number(summary?.totalTagihanPasien || 0);

    const hasActiveFilter = paymentScope !== 'all' || searchQuery.trim() !== '' || Boolean(startDate || endDate);

    return (
        <FinanceLayout
            title="Pemasukan Riil Jasa"
            subtitle="Rekap nominal Jasa riil yang masuk beserta deskripsi transaksi, tanpa baris numpang lewat laci kasir"
            stats={stats}
        >
            <div className="space-y-6">
                {/* Header & Kontrol Periode */}
                <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div>
                        <div className="flex items-center gap-2.5 flex-wrap">
                            <div className="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shadow-2xs">
                                <Stethoscope className="w-5 h-5" />
                            </div>
                            <div>
                                <div className="flex items-center gap-2 flex-wrap">
                                    <h1 className="text-xl font-bold text-slate-900 tracking-tight">
                                        Pemasukan Riil Jasa
                                    </h1>
                                    <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                        {monthLabel}
                                    </span>
                                </div>
                                <p className="text-xs text-slate-500 mt-0.5">
                                    Menampilkan 1 baris riil per transaksi Jasa (tanpa duplikasi masuk &amp; keluar laci kasir) dan memisahkan porsi obat.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex items-center gap-1.5 bg-white border border-slate-200 rounded-xl p-1 shadow-xs">
                            <button
                                type="button"
                                onClick={handlePrevMonth}
                                className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 transition"
                                title="Bulan Sebelumnya"
                            >
                                <ChevronLeft className="w-4 h-4" />
                            </button>
                            <select
                                aria-label="Pilih bulan laporan jasa"
                                value={selectedMonth}
                                onChange={(e) => handlePeriodChange(Number(e.target.value), selectedYear)}
                                className="px-2 py-1 text-xs font-semibold text-slate-700 bg-transparent focus:outline-none cursor-pointer"
                            >
                                {MONTH_OPTIONS.map((m) => (
                                    <option key={m.value} value={m.value}>{m.label}</option>
                                ))}
                            </select>
                            <select
                                aria-label="Pilih tahun laporan jasa"
                                value={selectedYear}
                                onChange={(e) => handlePeriodChange(selectedMonth, Number(e.target.value))}
                                className="px-2 py-1 text-xs font-semibold text-slate-700 bg-transparent focus:outline-none cursor-pointer"
                            >
                                {yearOptions.map((y) => (
                                    <option key={y} value={y}>{y}</option>
                                ))}
                            </select>
                            <button
                                type="button"
                                onClick={handleNextMonth}
                                className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 transition"
                                title="Bulan Berikutnya"
                            >
                                <ChevronRight className="w-4 h-4" />
                            </button>
                        </div>

                        <Link
                            href="/finance/kas-bank"
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 text-xs font-semibold transition shadow-xs"
                        >
                            <ArrowLeft className="w-3.5 h-3.5" />
                            <span>Kas &amp; Bank</span>
                        </Link>
                    </div>
                </div>

                {/* 4 Kartu KPI Jasa Riil */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div className="bg-gradient-to-br from-amber-600 to-amber-700 p-5 rounded-2xl text-white shadow-md shadow-amber-900/15 relative overflow-hidden">
                        <div className="absolute -right-6 -bottom-6 w-24 h-24 rounded-full bg-white/10" />
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold text-amber-100 uppercase tracking-wider">Total Riil Jasa Masuk</span>
                            <div className="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center">
                                <Stethoscope className="w-4 h-4 text-white" />
                            </div>
                        </div>
                        <div className="mt-3">
                            <div className="text-2xl font-bold tracking-tight tabular-nums">
                                {formatRupiah(totalJasaMasuk)}
                            </div>
                            <div className="text-[11px] text-amber-100 mt-1">
                                {summary?.paidCount || 0} transaksi lunas ({summary?.pureCount || 0} murni jasa, {summary?.mixedCount || 0} + obat)
                            </div>
                        </div>
                    </div>

                    <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500">Jasa Dibayar Tunai</span>
                            <div className="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                                <Banknote className="w-4 h-4" />
                            </div>
                        </div>
                        <div className="mt-3">
                            <div className="text-xl font-bold text-slate-900 tabular-nums">
                                {formatRupiah(jasaTunai)}
                            </div>
                            <div className="text-[11px] text-slate-400 mt-1">
                                {summary?.cashCount || 0} transaksi tunai • Tanpa duplikasi numpang lewat
                            </div>
                        </div>
                    </div>

                    <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500">Jasa Dibayar Non-Tunai</span>
                            <div className="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                                <Landmark className="w-4 h-4" />
                            </div>
                        </div>
                        <div className="mt-3">
                            <div className="text-xl font-bold text-slate-900 tabular-nums">
                                {formatRupiah(jasaNonTunai)}
                            </div>
                            <div className="text-[11px] text-slate-400 mt-1">
                                {summary?.nonCashCount || 0} transaksi QRIS / Debit / Transfer / EDC
                            </div>
                        </div>
                    </div>

                    <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500">Obat Terkait &amp; Total Tagihan</span>
                            <div className="w-9 h-9 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center">
                                <Wallet className="w-4 h-4" />
                            </div>
                        </div>
                        <div className="mt-3">
                            <div className="text-xl font-bold text-slate-900 tabular-nums">
                                {formatRupiah(totalObatTerkait)}
                            </div>
                            <div className="text-[11px] text-slate-500 mt-1">
                                Total bayar pasien: <strong className="text-slate-700">{formatRupiah(totalTagihanPasien)}</strong>
                            </div>
                            {jasaBelumLunas > 0 && (
                                <div className="text-[11px] font-semibold text-rose-600 mt-0.5">
                                    Belum Lunas / Piutang ({summary?.unpaidCount || 0}): {formatRupiah(jasaBelumLunas)}
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* Penjelasan Singkat Cara Hitung Jasa Riil */}
                <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50/70 px-4 py-3 text-xs text-amber-900">
                    <Info className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                    <p className="leading-relaxed">
                        Halaman ini menghitung <strong>nominal riil Jasa yang masuk</strong> satu kali per transaksi tanpa menampilkan baris keluar penyeimbang di Kas Apotek (&ldquo;numpang lewat&rdquo;). Misalnya Jasa Rp 150.000 dibayar tunai Rp 150.000 akan tampil sebesar <strong>Rp 150.000</strong>. Jika pasien juga menebus obat dalam transaksi yang sama, nominal obat dipisahkan pada kolom <strong>Obat Terkait</strong>.
                    </p>
                </div>

                {/* Tabel Transaksi Jasa */}
                <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                    <div className="p-5 border-b border-slate-100 flex flex-col xl:flex-row xl:items-center justify-between gap-4">
                        <div>
                            <div className="flex items-center gap-2.5 flex-wrap">
                                <h2 className="font-bold text-slate-900 text-sm">
                                    Daftar Transaksi Pemasukan Jasa
                                </h2>
                                <span className="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">
                                    {totalCount} Transaksi
                                </span>
                                {isLoading && (
                                    <span className="text-[11px] text-amber-600 font-medium">Memuat...</span>
                                )}
                            </div>
                            <p className="text-xs text-slate-400 mt-0.5">
                                Subtotal Jasa filter aktif: <strong className="text-slate-700">{formatRupiah(summary?.filteredJasaTotal || 0)}</strong>
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            {/* Filter Metode Pembayaran */}
                            <div className="flex flex-wrap items-center bg-slate-100 p-1 rounded-xl text-xs font-semibold text-slate-600">
                                {[
                                    { key: 'all', label: `Semua (${summary?.txCount || 0})` },
                                    { key: 'cash', label: `Tunai (${summary?.cashCount || 0})` },
                                    { key: 'non_cash', label: `Non-Tunai (${summary?.nonCashCount || 0})` },
                                    { key: 'unpaid', label: `Piutang (${summary?.unpaidCount || 0})` },
                                ].map((pill) => (
                                    <button
                                        key={pill.key}
                                        type="button"
                                        onClick={() => {
                                            setPaymentScope(pill.key);
                                            applyFilters({ payment_scope: pill.key, page: 1 });
                                        }}
                                        className={`px-3 py-1.5 rounded-lg transition ${paymentScope === pill.key
                                            ? 'bg-white text-slate-900 shadow-xs'
                                            : 'hover:text-slate-900'
                                            }`}
                                    >
                                        {pill.label}
                                    </button>
                                ))}
                            </div>

                            {/* Rentang Tanggal Spesifik */}
                            <div className="flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1 text-xs">
                                <Calendar className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                <input
                                    type="date"
                                    value={startDate}
                                    onChange={(e) => handleDateRangeChange(e.target.value, endDate)}
                                    className="px-1 py-0.5 text-xs bg-transparent border-0 text-slate-700 font-medium focus:outline-none cursor-pointer"
                                    title="Tanggal Mulai"
                                />
                                <span className="text-slate-400 text-[11px]">s/d</span>
                                <input
                                    type="date"
                                    value={endDate}
                                    onChange={(e) => handleDateRangeChange(startDate, e.target.value)}
                                    className="px-1 py-0.5 text-xs bg-transparent border-0 text-slate-700 font-medium focus:outline-none cursor-pointer"
                                    title="Tanggal Akhir"
                                />
                                {(startDate || endDate) && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setStartDate('');
                                            setEndDate('');
                                            applyFilters({ start_date: '', end_date: '', page: 1 });
                                        }}
                                        className="text-slate-400 hover:text-red-500 transition p-0.5"
                                        title="Hapus Filter Tanggal"
                                    >
                                        <X className="w-3.5 h-3.5" />
                                    </button>
                                )}
                            </div>

                            {/* Pencarian */}
                            <div className="relative">
                                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder="Cari no. bukti, jasa, pasien..."
                                    className="pl-8 pr-8 py-1.5 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-amber-500 w-56 bg-slate-50 focus:bg-white"
                                />
                                {searchQuery && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            lastAppliedSearchRef.current = '';
                                            setSearchQuery('');
                                            applyFilters({ search: '', page: 1 });
                                        }}
                                        className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                    >
                                        <X className="w-3.5 h-3.5" />
                                    </button>
                                )}
                            </div>

                            {/* Export Excel */}
                            <a
                                href={exportUrl}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 rounded-xl text-xs font-semibold transition shadow-2xs"
                                title="Export Laporan Pemasukan Jasa Riil ke Excel (.xlsx)"
                            >
                                <FileSpreadsheet className="w-3.5 h-3.5 text-emerald-600" />
                                <span>Export Excel</span>
                            </a>

                            {hasActiveFilter && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        lastAppliedSearchRef.current = '';
                                        setPaymentScope('all');
                                        setSearchQuery('');
                                        setStartDate('');
                                        setEndDate('');
                                        applyFilters({ payment_scope: 'all', search: '', start_date: '', end_date: '', page: 1 });
                                    }}
                                    className="px-2.5 py-1.5 text-xs text-slate-500 hover:text-red-600 hover:bg-red-50 rounded-xl transition"
                                    title="Reset Semua Filter"
                                >
                                    <X className="w-4 h-4" />
                                </button>
                            )}
                        </div>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="bg-[#F8FAFC] border-b border-slate-200 text-slate-600 font-semibold">
                                <tr>
                                    <th className="px-4 py-3.5">Tanggal</th>
                                    <th className="px-4 py-3.5">No. Transaksi</th>
                                    <th className="px-4 py-3.5">Jasa &amp; Pasien</th>
                                    <th className="px-4 py-3.5">Metode &amp; Rekening</th>
                                    <th className="px-4 py-3.5">Deskripsi Transaksi</th>
                                    <th className="px-4 py-3.5 text-right">Nominal Jasa (Riil)</th>
                                    <th className="px-4 py-3.5 text-right">Obat Terkait</th>
                                    <th className="px-4 py-3.5 text-right">Total Tagihan</th>
                                    <th className="px-4 py-3.5 text-center">Kasir</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {rows.length > 0 ? (
                                    rows.map((item) => (
                                        <tr key={item.id} className="hover:bg-slate-50/70 transition align-top">
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <div className="font-semibold text-slate-700">{item.date}</div>
                                                <div className="text-[11px] text-slate-400">{item.time}</div>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <span className="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 font-semibold border border-slate-200/80">
                                                    {item.transaction_code}
                                                </span>
                                                <div className="mt-1">
                                                    <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border ${item.is_mixed
                                                        ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                                        : 'bg-amber-50 text-amber-700 border-amber-200'
                                                        }`}>
                                                        {item.is_mixed ? 'Jasa + Obat' : 'Murni Jasa'}
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-bold text-slate-900">{item.service_name}</div>
                                                <div className="text-[11px] text-slate-500 mt-0.5">
                                                    Pasien: <span className="font-medium text-slate-700">{item.patient_name}</span>
                                                </div>
                                                {item.doctor_name && (
                                                    <div className="text-[11px] text-slate-400">
                                                        {item.doctor_name}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <div className="flex items-center gap-1.5">
                                                    <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border ${item.payment_status === 'UNPAID'
                                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                        : item.payment_channel === 'CASH'
                                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                            : 'bg-blue-50 text-blue-700 border-blue-200'
                                                        }`}>
                                                        {item.payment_method_label}
                                                    </span>
                                                </div>
                                                <div className="text-[11px] text-slate-500 mt-1 font-medium">
                                                    {item.account_name}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-slate-600 min-w-[260px] max-w-md whitespace-normal leading-relaxed">
                                                {item.description}
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums">
                                                <span className={`font-bold text-sm ${item.payment_status === 'UNPAID' ? 'text-rose-600' : 'text-amber-700'}`}>
                                                    {formatRupiah(item.jasa_amount)}
                                                </span>
                                                {item.payment_status === 'UNPAID' && (
                                                    <div className="text-[10px] text-rose-500 font-semibold">Belum Lunas</div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums text-slate-600 font-medium">
                                                {item.obat_amount > 0 ? formatRupiah(item.obat_amount) : <span className="text-slate-300">-</span>}
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums font-semibold text-slate-800">
                                                {formatRupiah(item.net_total)}
                                            </td>
                                            <td className="px-4 py-3 text-center text-slate-500 text-[11px] whitespace-nowrap">
                                                {item.cashier_name}
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan={9} className="text-center py-12 text-slate-400">
                                            <div className="flex flex-col items-center justify-center gap-2">
                                                <div className="w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center text-slate-400">
                                                    <Receipt className="w-5 h-5" />
                                                </div>
                                                <div className="font-semibold text-slate-600 text-xs">
                                                    Belum ada transaksi Jasa yang sesuai filter.
                                                </div>
                                                <div className="text-[11px] text-slate-400">
                                                    Transaksi Jasa dari kasir akan tampil 1 baris per transaksi dengan nominal riilnya di sini.
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Footer Pagination */}
                    <div className="p-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
                        <div className="flex items-center gap-3 text-slate-500">
                            <span>
                                Menampilkan <strong>{fromIndex}</strong> - <strong>{toIndex}</strong> dari <strong>{totalCount}</strong> Transaksi
                            </span>
                            <span className="hidden sm:inline text-slate-300">|</span>
                            <div className="flex items-center gap-1.5">
                                <span>Per hal:</span>
                                <select
                                    value={perPage}
                                    onChange={(e) => {
                                        const nextPerPage = Number(e.target.value);
                                        setPerPage(nextPerPage);
                                        applyFilters({ per_page: nextPerPage, page: 1 });
                                    }}
                                    className="px-2 py-1 bg-slate-50 border border-slate-200 rounded-lg text-xs text-slate-700 font-medium focus:outline-none focus:ring-1 focus:ring-amber-500"
                                >
                                    <option value="25">25 baris</option>
                                    <option value="50">50 baris</option>
                                    <option value="100">100 baris</option>
                                </select>
                            </div>
                        </div>

                        {lastPage > 1 && (
                            <div className="flex items-center gap-1">
                                <button
                                    type="button"
                                    onClick={() => applyFilters({ page: Math.max(1, currentPage - 1) })}
                                    disabled={currentPage <= 1}
                                    className="px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 disabled:opacity-30 disabled:cursor-not-allowed transition"
                                >
                                    Sebelumnya
                                </button>
                                {(jasaList?.links || []).slice(1, -1).map((link, idx) => {
                                    const isPageNum = !isNaN(Number(link.label));
                                    if (!isPageNum && link.label !== '...') return null;
                                    return (
                                        <button
                                            key={idx}
                                            type="button"
                                            disabled={!link.url || link.active}
                                            onClick={() => link.url && router.get(link.url, {}, { preserveState: true, preserveScroll: true })}
                                            className={`min-w-8 h-8 px-2 rounded-lg font-medium transition text-xs flex items-center justify-center ${link.active
                                                ? 'bg-amber-600 text-white font-bold shadow-xs'
                                                : link.url
                                                    ? 'border border-slate-200 text-slate-700 hover:bg-slate-50'
                                                    : 'text-slate-400 cursor-default'
                                                }`}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    );
                                })}
                                <button
                                    type="button"
                                    onClick={() => applyFilters({ page: Math.min(lastPage, currentPage + 1) })}
                                    disabled={currentPage >= lastPage}
                                    className="px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 disabled:opacity-30 disabled:cursor-not-allowed transition"
                                >
                                    Selanjutnya
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </FinanceLayout>
    );
}

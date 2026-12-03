import React, { useMemo, useState, useRef, useEffect } from 'react';
import { router } from '@inertiajs/react';
import { ArrowDownUp, CalendarDays, Download, ChevronDown } from 'lucide-react';
import FinanceLayout from './Layouts/FinanceLayout';
import Neraca from './Neraca';

function CustomSelect({ value, onChange, options, icon: Icon, className = '' }) {
    const [isOpen, setIsOpen] = useState(false);
    const containerRef = useRef(null);

    useEffect(() => {
        const handleClickOutside = (e) => {
            if (containerRef.current && !containerRef.current.contains(e.target)) {
                setIsOpen(false);
            }
        };
        document.addEventListener('mousedown', handleClickOutside);
        return () => document.removeEventListener('mousedown', handleClickOutside);
    }, []);

    const selectedOption = options.find((o) => String(o.value) === String(value));

    return (
        <div className={`relative ${className}`} ref={containerRef}>
            <button
                type="button"
                aria-haspopup="listbox"
                aria-expanded={isOpen}
                className="flex h-11 w-full items-center justify-between rounded-xl border border-transparent bg-transparent px-3 text-sm font-bold text-slate-700 hover:bg-slate-100 cursor-pointer transition-colors"
                onClick={() => setIsOpen(!isOpen)}
            >
                <span className="flex items-center gap-2">
                    {Icon && <Icon className="h-4 w-4 text-blue-500" />}
                    <span>{selectedOption?.label || value}</span>
                </span>
                <ChevronDown className={`h-4 w-4 text-slate-400 transition-transform ${isOpen ? 'rotate-180' : ''}`} />
            </button>
            {isOpen && (
                <div role="listbox" className="absolute left-0 top-full z-50 mt-1 max-h-60 w-full min-w-[120px] overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg shadow-slate-200/50">
                    {options.map((opt) => (
                        <button
                            key={opt.value}
                            type="button"
                            role="option"
                            aria-selected={String(value) === String(opt.value)}
                            className={`block w-full text-left cursor-pointer px-4 py-2 text-sm transition-colors ${String(value) === String(opt.value) ? 'bg-blue-50 text-blue-700 font-bold' : 'text-slate-600 hover:bg-slate-50'}`}
                            onClick={() => {
                                onChange(opt.value);
                                setIsOpen(false);
                            }}
                        >
                            {opt.label}
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

export default function Cashflow({ neracaData = {}, filters = {}, stats = {} }) {
    const [month, setMonth] = useState(String(filters.month || new Date().getMonth() + 1));
    const [year, setYear] = useState(String(filters.year || new Date().getFullYear()));

    useEffect(() => {
        if (filters.month) setMonth(String(filters.month));
        if (filters.year) setYear(String(filters.year));
    }, [filters.month, filters.year]);

    const monthOptions = useMemo(() => Array.from({ length: 12 }, (_, index) => ({
        value: index + 1,
        label: new Intl.DateTimeFormat('id-ID', { month: 'long' }).format(new Date(2026, index, 1)),
    })), []);

    const yearOptions = useMemo(() => {
        const currentYear = new Date().getFullYear();
        return Array.from({ length: 7 }, (_, index) => {
            const y = currentYear - 3 + index;
            return { value: y, label: String(y) };
        });
    }, []);

    const applyFilters = (event) => {
        event.preventDefault();
        router.get('/finance/cashflow', { month, year }, { preserveState: true, preserveScroll: true });
    };

    const exportUrl = `/finance/cashflow/neraca-export?month=${encodeURIComponent(month)}&year=${encodeURIComponent(year)}`;
    const monthLabel = `${monthOptions.find((option) => String(option.value) === String(month))?.label || ''} ${year}`;

    return (
        <FinanceLayout
            title="Rekap Cashflow"
            subtitle="Posisi saldo kas, bank, piutang, hutang dagang, dan valuasi persediaan"
            stats={stats}
        >
            <div className="mx-auto max-w-[1800px] space-y-6">
                <section className="flex flex-col gap-4 rounded-2xl border border-blue-100 bg-gradient-to-r from-blue-50 to-white p-5 xl:flex-row xl:items-center xl:justify-between">
                    <div className="flex items-start gap-3">
                        <span className="rounded-xl bg-blue-100 p-2.5 text-blue-700">
                            <ArrowDownUp className="h-5 w-5" />
                        </span>
                        <div>
                            <div className="text-xs font-bold uppercase tracking-wider text-blue-700">Cashflow</div>
                            <h2 className="mt-1 text-xl font-bold text-slate-900">Rekap Cashflow</h2>
                            <p className="mt-1 max-w-3xl text-sm text-slate-600">
                                Posisi saldo kas, bank, piutang, hutang dagang, dan valuasi persediaan stok barang.
                            </p>
                            <p className="mt-1 text-xs font-medium text-blue-700">
                                Hari operasional: 07.30 sampai sebelum 07.30 esok hari.
                            </p>
                        </div>
                    </div>

                    <form onSubmit={applyFilters} className="w-full rounded-3xl border border-blue-100/80 bg-white p-3 shadow-sm xl:w-auto xl:min-w-[450px]">
                        <div className="flex flex-col sm:flex-row gap-3">
                            <div className="flex items-center w-full bg-slate-50/50 rounded-2xl border border-slate-200 p-1.5 focus-within:border-blue-400 focus-within:ring-4 focus-within:ring-blue-100 transition-all">
                                <CustomSelect
                                    value={month}
                                    onChange={(val) => setMonth(val)}
                                    options={monthOptions}
                                    icon={CalendarDays}
                                    className="flex-1"
                                />

                                <div className="h-6 w-px bg-slate-200 mx-1" />

                                <CustomSelect
                                    value={year}
                                    onChange={(val) => setYear(val)}
                                    options={yearOptions}
                                    className="w-28"
                                />
                            </div>

                            <div className="flex gap-2">
                                <button
                                    type="submit"
                                    className="inline-flex h-[56px] sm:h-auto sm:px-6 flex-1 items-center justify-center gap-2 rounded-2xl bg-blue-600 text-sm font-bold tracking-wide text-white shadow-md shadow-blue-500/20 transition-all hover:bg-blue-700 hover:shadow-lg hover:shadow-blue-500/40 focus:outline-none focus:ring-4 focus:ring-blue-200 active:scale-95"
                                >
                                    Terapkan
                                </button>
                                <a
                                    href={exportUrl}
                                    className="inline-flex h-[56px] sm:h-auto px-4 items-center justify-center rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-700 transition hover:border-emerald-300 hover:bg-emerald-100 hover:text-emerald-800"
                                    title="Export Excel Rekap Cashflow"
                                >
                                    <Download className="h-5 w-5" />
                                </a>
                            </div>
                        </div>
                    </form>
                </section>

                <Neraca data={neracaData} monthLabel={monthLabel} />
            </div>
        </FinanceLayout>
    );
}

import React, { useState, useMemo, useEffect, useRef } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import TransactionCategory from './Components/TransactionCategory';
import CashFlowChart from './Components/CashFlowChart';
import FinanceLayout from './Layouts/FinanceLayout';
import { formatRupiah, formatNumberOnly } from './Components/Utils';
import {
    Landmark,
    ArrowDownLeft,
    ArrowUpRight,
    TrendingUp,
    TrendingDown,
    BarChart3,
    PieChart,
    Search,
    X,
    Receipt,
    Layers,
    Check,
    Edit3,
    Trash2,
    Plus,
    Save,
    HelpCircle,
    History,
    SlidersHorizontal,
    Scale,
    Clock,
    UserCheck,
    AlertCircle,
    Calendar,
    ChevronLeft,
    ChevronRight,
    ChevronDown,
    MoreVertical,
    ArrowLeftRight,
    FileSpreadsheet,
    Calculator,
    RefreshCw,
    Wallet,
    Stethoscope,
    EyeOff,
    Truck,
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

const localToday = () => {
    const date = new Date();
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};

const normalizePastedMoneyString = (value) => {
    const raw = String(value ?? '').replace(/rp/gi, '').replace(/[\s\u00A0]/g, '').trim();
    if (!raw) return '';

    const hasDot = raw.includes('.');
    const hasComma = raw.includes(',');
    let cleaned = raw;

    if (hasDot && hasComma) {
        if (raw.lastIndexOf(',') > raw.lastIndexOf('.')) {
            // Format Indonesia: 29.278.624,50
            cleaned = raw.replace(/\./g, '');
        } else {
            // Format Excel / US: 29,278,624.50
            cleaned = raw.replace(/,/g, '').replace('.', ',');
        }
    } else if (hasComma) {
        const commaCount = (raw.match(/,/g) || []).length;
        const afterLastComma = raw.slice(raw.lastIndexOf(',') + 1);
        if (commaCount > 1 || /^\d{3}$/.test(afterLastComma)) {
            cleaned = raw.replace(/,/g, '');
        }
    } else if (hasDot) {
        const dotCount = (raw.match(/\./g) || []).length;
        const afterLastDot = raw.slice(raw.lastIndexOf('.') + 1);
        if (dotCount === 1 && /^\d{1,2}$/.test(afterLastDot)) {
            cleaned = raw.replace('.', ',');
        } else {
            cleaned = raw.replace(/\./g, '');
        }
    }

    return formatDepositAmount(cleaned);
};

const formatDepositAmount = (value) => {
    let normalized = typeof value === 'number'
        ? (Number.isFinite(value) ? String(value).replace('.', ',') : '')
        : String(value ?? '');

    if (typeof value !== 'number') {
        const hasDot = normalized.includes('.');
        const hasComma = normalized.includes(',');
        if (hasDot && hasComma && normalized.lastIndexOf('.') > normalized.lastIndexOf(',')) {
            normalized = normalized.replace(/,/g, '').replace('.', ',');
        } else if ((normalized.match(/,/g) || []).length > 1) {
            normalized = normalized.replace(/,/g, '');
        }
    }

    const cleaned = normalized.replace(/[^\d,]/g, '');
    const [whole = '', ...fractionParts] = cleaned.split(',');
    const fraction = fractionParts.join('').slice(0, 2);
    const formattedWhole = whole.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return fractionParts.length ? `${formattedWhole},${fraction}` : formattedWhole;
};

const parseDepositAmount = (value) => String(value ?? '').replace(/\./g, '').replace(',', '.');

export default function KasBank({
    accounts = [],
    categories = [],
    mutasiKasBank = [],
    kasBankSummary: serverKasBankSummary = null,
    jasaSummary = null,
    filters = {},
    stats = {},
    openingBalances = {},
    monthlyOpeningBalances = {},
    latestOpnames = {},
    adjustmentLogs = [],
    selectedMonth: propMonth,
    selectedYear: propYear,
    monthLabel: propMonthLabel,
}) {
    const page = usePage();
    const getCsrfToken = () => page?.props?.csrf_token
        || (typeof document !== 'undefined' ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') : '')
        || '';

    const now = new Date();
    const selectedMonth = Number(propMonth || (now.getMonth() + 1));
    const selectedYear = Number(propYear || now.getFullYear());
    const currentYear = now.getFullYear();
    const yearOptions = Array.from({ length: 6 }, (_, i) => currentYear - 4 + i);
    const [isFilteringPeriod, setIsFilteringPeriod] = useState(false);

    const monthLabel = propMonthLabel || `${MONTH_OPTIONS[selectedMonth - 1]?.label || ''} ${selectedYear}`;

    // State Filter & Search Mutasi (Didukung Server-Side Pagination)
    const [selectedKasBankFilter, setSelectedKasBankFilter] = useState(String(filters?.account_id || 'all')); // 'all' | account_id
    const [mutasiTypeFilter, setMutasiTypeFilter] = useState(filters?.direction || 'all'); // 'all' | 'IN' | 'OUT'
    const [mutasiSearchQuery, setMutasiSearchQuery] = useState(filters?.search || '');
    const [mutasiCurrentPage, setMutasiCurrentPage] = useState(1);
    const [mutasiPerPage, setMutasiPerPage] = useState(Number(filters?.per_page || 25));
    const [startDate, setStartDate] = useState(filters?.start_date || '');
    const [endDate, setEndDate] = useState(filters?.end_date || '');
    const [hideJasaPassthrough, setHideJasaPassthrough] = useState(Boolean(filters?.hide_jasa_passthrough));
    const [expandedAccountIds, setExpandedAccountIds] = useState({});
    const toggleAccountBreakdown = (accountId) => {
        setExpandedAccountIds((prev) => ({
            ...prev,
            [accountId]: !prev[accountId],
        }));
    };
    const lastAppliedSearchRef = useRef(filters?.search || '');
    const mutasiItemsPerPage = mutasiPerPage;

    const isServerPaginated = Boolean(mutasiKasBank && !Array.isArray(mutasiKasBank) && Array.isArray(mutasiKasBank.data));

    // Sinkronkan state filter lokal saat props server berubah (misal ganti cabang, back/forward, atau reset)
    useEffect(() => {
        const serverSearch = filters?.search || '';
        lastAppliedSearchRef.current = serverSearch;
        setSelectedKasBankFilter(String(filters?.account_id || 'all'));
        setMutasiTypeFilter(filters?.direction || 'all');
        setMutasiSearchQuery(serverSearch);
        setMutasiPerPage(Number(filters?.per_page || 25));
        setStartDate(filters?.start_date || '');
        setEndDate(filters?.end_date || '');
        setHideJasaPassthrough(Boolean(filters?.hide_jasa_passthrough));
        setMutasiCurrentPage(1);
    }, [filters?.account_id, filters?.direction, filters?.search, filters?.per_page, filters?.start_date, filters?.end_date, filters?.hide_jasa_passthrough]);

    // URL Export Excel dengan filter aktif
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
        if (selectedKasBankFilter && selectedKasBankFilter !== 'all') {
            params.append('account_id', selectedKasBankFilter);
        }
        if (mutasiTypeFilter && mutasiTypeFilter !== 'all') {
            params.append('direction', mutasiTypeFilter);
        }
        if (mutasiSearchQuery.trim()) {
            params.append('search', mutasiSearchQuery.trim());
        }
        if (hideJasaPassthrough) {
            params.append('hide_jasa_passthrough', '1');
        }
        const qs = params.toString();
        return `/finance/export/kas-bank${qs ? `?${qs}` : ''}`;
    }, [startDate, endDate, selectedMonth, selectedYear, selectedKasBankFilter, mutasiTypeFilter, mutasiSearchQuery, hideJasaPassthrough]);

    // Navigasi Filter Server-Side via Inertia
    const applyFilters = (updated = {}) => {
        const nextAccount = updated.account_id !== undefined ? updated.account_id : selectedKasBankFilter;
        const nextDirection = updated.direction !== undefined ? updated.direction : mutasiTypeFilter;
        const nextSearch = updated.search !== undefined ? updated.search : mutasiSearchQuery;
        const nextPerPage = updated.per_page !== undefined ? updated.per_page : mutasiPerPage;
        const nextPage = updated.page !== undefined ? updated.page : 1;
        const nextMonth = updated.month !== undefined ? updated.month : selectedMonth;
        const nextYear = updated.year !== undefined ? updated.year : selectedYear;
        const nextStartDate = updated.start_date !== undefined ? updated.start_date : startDate;
        const nextEndDate = updated.end_date !== undefined ? updated.end_date : endDate;
        const nextHidePassthrough = updated.hide_jasa_passthrough !== undefined ? updated.hide_jasa_passthrough : hideJasaPassthrough;

        lastAppliedSearchRef.current = nextSearch;

        const params = {
            account_id: nextAccount,
            direction: nextDirection,
            search: nextSearch,
            per_page: nextPerPage,
            page: nextPage,
        };
        if (nextHidePassthrough) {
            params.hide_jasa_passthrough = 1;
        }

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

        router.get(
            '/finance/kas-bank',
            params,
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => setIsFilteringPeriod(false),
            }
        );
    };

    const handlePeriodChange = (nextMonth, nextYear) => {
        setIsFilteringPeriod(true);
        setStartDate('');
        setEndDate('');
        setMutasiCurrentPage(1);
        applyFilters({ month: nextMonth, year: nextYear, start_date: '', end_date: '', page: 1 });
    };

    const handleDateRangeChange = (nextStart, nextEnd) => {
        if (nextStart && nextEnd) {
            const [normStart, normEnd] = nextStart <= nextEnd ? [nextStart, nextEnd] : [nextEnd, nextStart];
            setStartDate(normStart);
            setEndDate(normEnd);
            setMutasiCurrentPage(1);
            applyFilters({ start_date: normStart, end_date: normEnd, page: 1 });
            return;
        }

        setStartDate(nextStart);
        setEndDate(nextEnd);
        if (filters?.start_date && filters?.end_date && (!nextStart || !nextEnd)) {
            setMutasiCurrentPage(1);
            applyFilters({ start_date: '', end_date: '', page: 1 });
        }
    };

    const handlePrevMonth = () => {
        let nextMonth = selectedMonth - 1;
        let nextYear = selectedYear;
        if (nextMonth < 1) {
            nextMonth = 12;
            nextYear -= 1;
        }
        handlePeriodChange(nextMonth, nextYear);
    };

    const handleNextMonth = () => {
        let nextMonth = selectedMonth + 1;
        let nextYear = selectedYear;
        if (nextMonth > 12) {
            nextMonth = 1;
            nextYear += 1;
        }
        handlePeriodChange(nextMonth, nextYear);
    };

    // Debounce search input agar tidak membebani server pada setiap ketikan
    useEffect(() => {
        if (mutasiSearchQuery === lastAppliedSearchRef.current) {
            return;
        }
        const timer = setTimeout(() => {
            applyFilters({ search: mutasiSearchQuery, page: 1 });
        }, 450);
        return () => clearTimeout(timer);
    }, [mutasiSearchQuery]);

    // State Dropdown Toolbar (Opsi 1: pengelompokan aksi)
    const [openToolbarMenu, setOpenToolbarMenu] = useState(null); // null | 'transfer' | 'opname' | 'more'
    const toolbarMenuRef = useRef(null);

    useEffect(() => {
        if (!openToolbarMenu) return;
        const handleOutsideClick = (event) => {
            if (toolbarMenuRef.current && !toolbarMenuRef.current.contains(event.target)) {
                setOpenToolbarMenu(null);
            }
        };
        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                setOpenToolbarMenu(null);
            }
        };
        document.addEventListener('mousedown', handleOutsideClick);
        document.addEventListener('keydown', handleKeyDown);
        return () => {
            document.removeEventListener('mousedown', handleOutsideClick);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [openToolbarMenu]);

    // State Account Modal (Khusus Kas & Bank)
    const [isAccountModalOpen, setIsAccountModalOpen] = useState(false);
    const [isSubmittingAccount, setIsSubmittingAccount] = useState(false);
    const [editingAccount, setEditingAccount] = useState(null);
    const [deletingAccount, setDeletingAccount] = useState(null);
    const [isDeletingAccount, setIsDeletingAccount] = useState(false);

    // State Opname / Penyesuaian Saldo Riil
    const [isOpnameModalOpen, setIsOpnameModalOpen] = useState(false);
    const [opnameMode, setOpnameMode] = useState('bulk'); // 'bulk' | 'single'
    const [opnameAsOpening, setOpnameAsOpening] = useState(false);
    const [opnameTargetAccountId, setOpnameTargetAccountId] = useState('');
    const [opnameDate, setOpnameDate] = useState(localToday());
    const [opnameNotes, setOpnameNotes] = useState('');
    const [opnameValues, setOpnameValues] = useState({});
    const [opnameNotesMap, setOpnameNotesMap] = useState({});
    const [opnamePreviewMap, setOpnamePreviewMap] = useState({});
    const [isLoadingOpnamePreview, setIsLoadingOpnamePreview] = useState(false);
    const [opnamePreviewError, setOpnamePreviewError] = useState('');
    const opnameDirtyRef = useRef({});
    const [isSubmittingOpname, setIsSubmittingOpname] = useState(false);

    // State Log Riwayat Opname
    const [isHistoryModalOpen, setIsHistoryModalOpen] = useState(false);
    const [historySearchQuery, setHistorySearchQuery] = useState('');
    const [historyAccountFilter, setHistoryAccountFilter] = useState('all');

    const [accountForm, setAccountForm] = useState({
        name: '',
        name_en: '',
        code: '',
        category: 'Kas & Bank',
        account_type: 'bank',
        account_number: '',
    });
    const [openingForm, setOpeningForm] = useState(() => {
        const accountId = accounts[0]?.id || '';
        const saved = openingBalances[accountId];
        return {
            account_id: accountId,
            payment_date: saved?.payment_date || localToday(),
            amount: saved?.amount ?? '',
            notes: saved?.notes || '',
        };
    });
    const [isSavingOpening, setIsSavingOpening] = useState(false);
    const [isOpeningModalOpen, setIsOpeningModalOpen] = useState(false);
    const [openingModalTab, setOpeningModalTab] = useState('estimate'); // 'estimate' | 'manual'
    const [estimateTargetDate, setEstimateTargetDate] = useState(() => {
        const monthStart = `${selectedYear}-${String(selectedMonth).padStart(2, '0')}-01`;
        const today = localToday();
        return monthStart > today ? today : monthStart;
    });
    const [estimateAnchorMode, setEstimateAnchorMode] = useState('auto'); // 'auto' | 'book'
    const [estimateRows, setEstimateRows] = useState([]);
    const [estimateValues, setEstimateValues] = useState({});
    const [estimateNotesMap, setEstimateNotesMap] = useState({});
    const [clearPriorOpname, setClearPriorOpname] = useState(true);
    const [manualClearPriorOpname, setManualClearPriorOpname] = useState(false);
    const [isLoadingEstimate, setIsLoadingEstimate] = useState(false);
    const [estimateError, setEstimateError] = useState('');
    const [isSavingBulkOpening, setIsSavingBulkOpening] = useState(false);
    const [isDepositModalOpen, setIsDepositModalOpen] = useState(false);
    const [isSavingDeposit, setIsSavingDeposit] = useState(false);
    const [depositForm, setDepositForm] = useState({ transfer_account_id: '', payment_date: localToday(), amount: '', reference_number: '', notes: 'Setoran tunai kasir ke rekening bank' });
    const [isWithdrawModalOpen, setIsWithdrawModalOpen] = useState(false);
    const [isSavingWithdraw, setIsSavingWithdraw] = useState(false);
    const [withdrawForm, setWithdrawForm] = useState({ account_id: '', payment_date: localToday(), amount: '', reference_number: '', notes: 'Tarik tunai dari rekening bank ke kas apotek' });
    const [isTransferBankModalOpen, setIsTransferBankModalOpen] = useState(false);
    const [isSavingTransferBank, setIsSavingTransferBank] = useState(false);
    const [transferBankForm, setTransferBankForm] = useState({
        account_id: '',
        transfer_account_id: '',
        payment_date: localToday(),
        amount: '',
        reference_number: '',
        notes: 'Transfer dana antar rekening bank',
    });
    const [isBackfillModalOpen, setIsBackfillModalOpen] = useState(false);
    const [isBackfillingSales, setIsBackfillingSales] = useState(false);
    const [backfillForm, setBackfillForm] = useState({ from_date: '', to_date: localToday() });
    const [isBackfillNonCashModalOpen, setIsBackfillNonCashModalOpen] = useState(false);
    const [isBackfillingNonCash, setIsBackfillingNonCash] = useState(false);
    const [backfillNonCashForm, setBackfillNonCashForm] = useState({ from_date: '', to_date: localToday() });
    const [isBackfillOngkirModalOpen, setIsBackfillOngkirModalOpen] = useState(false);
    const [isBackfillingOngkir, setIsBackfillingOngkir] = useState(false);
    const [backfillOngkirForm, setBackfillOngkirForm] = useState({ from_date: '', to_date: localToday() });
    const selectedOpening = openingBalances[openingForm.account_id];

    const submitDeposit = (event) => {
        event.preventDefault();
        if (!depositForm.transfer_account_id || !depositForm.amount) return alert('Pilih rekening tujuan dan masukkan nominal setoran.');
        setIsSavingDeposit(true);
        router.post('/finance/setoran', { ...depositForm, amount: parseDepositAmount(depositForm.amount) }, {
            preserveScroll: true,
            onSuccess: () => setIsDepositModalOpen(false),
            onFinish: () => setIsSavingDeposit(false),
            onError: (errors) => alert(Object.values(errors)[0] || 'Gagal mencatat setoran.'),
        });
    };

    const submitWithdraw = (event) => {
        event.preventDefault();
        if (!withdrawForm.account_id || !withdrawForm.amount) return alert('Pilih rekening bank sumber dan masukkan nominal penarikan.');
        setIsSavingWithdraw(true);
        router.post('/finance/tarik-tunai', { ...withdrawForm, amount: parseDepositAmount(withdrawForm.amount) }, {
            preserveScroll: true,
            onSuccess: () => {
                setIsWithdrawModalOpen(false);
                setWithdrawForm({ account_id: '', payment_date: localToday(), amount: '', reference_number: '', notes: 'Tarik tunai dari rekening bank ke kas apotek' });
            },
            onFinish: () => setIsSavingWithdraw(false),
            onError: (errors) => alert(Object.values(errors)[0] || 'Gagal mencatat penarikan tunai.'),
        });
    };

    const openWithdrawModal = (targetAccount = null) => {
        const source = targetAccount?.account_type === 'bank'
            ? targetAccount
            : kasBankAccounts.find((account) => account.account_type === 'bank');
        setWithdrawForm({
            account_id: source?.id || '',
            payment_date: localToday(),
            amount: '',
            reference_number: '',
            notes: 'Tarik tunai dari rekening bank ke kas apotek',
        });
        setIsWithdrawModalOpen(true);
    };

    const openTransferBankModal = (sourceAccount = null) => {
        const bankList = kasBankAccounts.filter((account) => account.account_type === 'bank');
        const source = sourceAccount?.account_type === 'bank'
            ? sourceAccount
            : bankList[0];
        const destination = bankList.find((account) => String(account.id) !== String(source?.id));
        setTransferBankForm({
            account_id: source?.id ? String(source.id) : '',
            transfer_account_id: destination?.id ? String(destination.id) : '',
            payment_date: localToday(),
            amount: '',
            reference_number: '',
            notes: 'Transfer dana antar rekening bank',
        });
        setIsTransferBankModalOpen(true);
    };

    const swapTransferBankAccounts = () => {
        setTransferBankForm((prev) => ({
            ...prev,
            account_id: prev.transfer_account_id || '',
            transfer_account_id: prev.account_id || '',
        }));
    };

    const submitTransferBank = (event) => {
        event.preventDefault();
        if (!transferBankForm.account_id || !transferBankForm.transfer_account_id) {
            return alert('Pilih rekening bank asal dan rekening bank tujuan.');
        }
        if (String(transferBankForm.account_id) === String(transferBankForm.transfer_account_id)) {
            return alert('Rekening bank tujuan harus berbeda dari rekening bank asal.');
        }
        const numericAmount = Number(parseDepositAmount(transferBankForm.amount));
        if (!transferBankForm.amount || !Number.isFinite(numericAmount) || numericAmount <= 0) {
            return alert('Masukkan nominal transfer yang valid (lebih dari Rp 0).');
        }

        setIsSavingTransferBank(true);
        router.post('/finance/transfer-bank', {
            ...transferBankForm,
            amount: parseDepositAmount(transferBankForm.amount),
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setIsTransferBankModalOpen(false);
                setTransferBankForm({
                    account_id: '',
                    transfer_account_id: '',
                    payment_date: localToday(),
                    amount: '',
                    reference_number: '',
                    notes: 'Transfer dana antar rekening bank',
                });
            },
            onFinish: () => setIsSavingTransferBank(false),
            onError: (errors) => alert(Object.values(errors)[0] || 'Gagal mencatat transfer antar bank.'),
        });
    };

    const getDefaultEstimateDate = () => {
        const monthStart = `${selectedYear}-${String(selectedMonth).padStart(2, '0')}-01`;
        const today = localToday();
        return monthStart > today ? today : monthStart;
    };

    const fetchOpeningEstimates = async (targetDate = estimateTargetDate, anchorMode = estimateAnchorMode) => {
        if (!targetDate) return;
        setIsLoadingEstimate(true);
        setEstimateError('');
        try {
            const params = new URLSearchParams({
                target_date: targetDate,
                anchor_mode: anchorMode,
            });
            const response = await fetch(`/finance/saldo-awal/estimate?${params.toString()}`, {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) {
                throw new Error('Gagal menghitung estimasi saldo awal dari opname.');
            }
            const data = await response.json();
            const rows = Array.isArray(data?.estimates) ? data.estimates : [];
            setEstimateRows(rows);
            const nextValues = {};
            const nextNotes = {};
            rows.forEach((row) => {
                nextValues[row.account_id] = formatDepositAmount(row.suggested_opening ?? 0);
                nextNotes[row.account_id] = row.anchor_source === 'opname'
                    ? `Hitung mundur dari Opname ${row.anchor_date}`
                    : `Hitung mundur dari Saldo Buku ${row.anchor_date}`;
            });
            setEstimateValues(nextValues);
            setEstimateNotesMap(nextNotes);
        } catch (err) {
            setEstimateError(err?.message || 'Gagal memuat estimasi saldo awal.');
        } finally {
            setIsLoadingEstimate(false);
        }
    };

    const openOpeningModal = (defaultTab = 'estimate', defaultAccountId = null) => {
        const defaultDate = getDefaultEstimateDate();
        setOpeningModalTab(defaultTab);
        setEstimateTargetDate(defaultDate);
        setEstimateAnchorMode('auto');
        setClearPriorOpname(true);
        setManualClearPriorOpname(false);
        if (defaultAccountId) {
            chooseOpeningAccount(String(defaultAccountId));
        } else if (!openingForm.account_id && kasBankAccounts[0]) {
            chooseOpeningAccount(String(kasBankAccounts[0].id));
        }
        setIsOpeningModalOpen(true);
        fetchOpeningEstimates(defaultDate, 'auto');
    };

    const submitBulkOpening = (event) => {
        event.preventDefault();
        if (!estimateTargetDate) {
            alert('Pilih tanggal saldo awal terlebih dahulu.');
            return;
        }
        if (estimateRows.length === 0) {
            alert('Belum ada data estimasi rekening untuk disimpan.');
            return;
        }

        const items = [];
        for (const row of estimateRows) {
            const rawVal = estimateValues[row.account_id];
            const parsed = rawVal !== undefined && rawVal !== '' ? Number(parseDepositAmount(rawVal)) : 0;
            if (isNaN(parsed) || parsed < 0) {
                alert(`Nominal saldo awal untuk ${row.account_name} tidak valid atau negatif.`);
                return;
            }
            items.push({
                account_id: row.account_id,
                amount: parsed,
                notes: estimateNotesMap[row.account_id] || null,
                clear_until_date: row.anchor_date,
            });
        }

        const opnameCleanupNote = clearPriorOpname
            ? '\n• Mutasi PENYESUAIAN SALDO (opname) lama dalam rentang hitung mundur akan dibersihkan agar tidak terhitung ganda (Log Opname tetap tersimpan).'
            : '\n• Mutasi PENYESUAIAN SALDO lama TIDAK dihapus.';

        const confirmed = window.confirm(
            `Simpan Saldo Awal per ${estimateTargetDate} untuk ${items.length} rekening Kas & Bank?${opnameCleanupNote}\n\nSaldo buku seluruh rekening akan dihitung ulang otomatis.`
        );
        if (!confirmed) return;

        const csrfToken = getCsrfToken();
        setIsSavingBulkOpening(true);
        router.post('/finance/saldo-awal', {
            ...(csrfToken ? { _token: csrfToken } : {}),
            payment_date: estimateTargetDate,
            clear_prior_opname_payments: clearPriorOpname,
            items,
        }, {
            preserveScroll: true,
            ...(csrfToken ? { headers: { 'X-CSRF-TOKEN': csrfToken } } : {}),
            onSuccess: () => setIsOpeningModalOpen(false),
            onFinish: () => setIsSavingBulkOpening(false),
            onError: (errors) => alert(Object.values(errors)[0] || 'Gagal menyimpan saldo awal massal.'),
        });
    };

    const submitOpening = (event) => {
        event.preventDefault();
        if (!openingForm.account_id || openingForm.amount === '') return alert('Pilih akun Kas & Bank dan masukkan saldo awal.');
        const csrfToken = getCsrfToken();
        setIsSavingOpening(true);
        router.post('/finance/saldo-awal', {
            ...(csrfToken ? { _token: csrfToken } : {}),
            ...openingForm,
            clear_prior_opname_payments: manualClearPriorOpname,
        }, {
            preserveScroll: true,
            ...(csrfToken ? { headers: { 'X-CSRF-TOKEN': csrfToken } } : {}),
            onSuccess: () => setIsOpeningModalOpen(false),
            onFinish: () => setIsSavingOpening(false),
            onError: (errors) => alert(Object.values(errors)[0] || 'Gagal menyimpan saldo awal.'),
        });
    };

    const submitBackfill = (event) => {
        event.preventDefault();
        if (!backfillForm.from_date || !backfillForm.to_date) return alert('Pilih rentang tanggal penjualan yang akan dicatat.');
        const confirmed = window.confirm(`Catat penjualan tunai selesai yang belum ada di Kas & Bank untuk ${backfillForm.from_date} sampai ${backfillForm.to_date}? Transaksi yang sudah tercatat akan dilewati.`);
        if (!confirmed) return;

        setIsBackfillingSales(true);
        router.post('/finance/kas-bank/backfill-penjualan-tunai', backfillForm, {
            preserveScroll: true,
            onSuccess: () => setIsBackfillModalOpen(false),
            onFinish: () => setIsBackfillingSales(false),
            onError: (errors) => alert(Object.values(errors)[0] || 'Gagal mencatat penjualan tunai lama.'),
        });
    };

    const submitBackfillNonCash = (event) => {
        event.preventDefault();
        if (!backfillNonCashForm.from_date || !backfillNonCashForm.to_date) return alert('Pilih rentang tanggal transaksi non-tunai yang akan dicatat.');
        const confirmed = window.confirm(`Catat transaksi QRIS, Debit, dan Transfer lama yang belum ada di rekening bank untuk ${backfillNonCashForm.from_date} sampai ${backfillNonCashForm.to_date}? Rekening tujuan dicocokkan dari nama bank pada transaksi.`);
        if (!confirmed) return;

        setIsBackfillingNonCash(true);
        router.post('/finance/kas-bank/backfill-penjualan-non-tunai', backfillNonCashForm, {
            preserveScroll: true,
            onSuccess: () => setIsBackfillNonCashModalOpen(false),
            onFinish: () => setIsBackfillingNonCash(false),
            onError: (errors) => alert(Object.values(errors)[0] || 'Gagal mencatat transaksi non-tunai lama.'),
        });
    };

    const submitBackfillOngkir = (event) => {
        event.preventDefault();
        if (!backfillOngkirForm.from_date || !backfillOngkirForm.to_date) return alert('Pilih rentang tanggal transaksi ongkir yang akan disinkronkan.');
        const confirmed = window.confirm(`Catat pengeluaran talangan ongkir ke Kas Apotek (Drawer) untuk ${backfillOngkirForm.from_date} sampai ${backfillOngkirForm.to_date}? Transaksi yang sudah memiliki mutasi Ongkir akan dilewati.`);
        if (!confirmed) return;

        setIsBackfillingOngkir(true);
        router.post('/finance/kas-bank/backfill-ongkir', backfillOngkirForm, {
            preserveScroll: true,
            onSuccess: () => setIsBackfillOngkirModalOpen(false),
            onFinish: () => setIsBackfillingOngkir(false),
            onError: (errors) => alert(Object.values(errors)[0] || 'Gagal menyinkronkan ongkir talangan.'),
        });
    };

    const getOpnamePreviewRow = (acc) => {
        if (!acc) {
            return { system_balance: 0, current_balance: 0, running_net_after: 0 };
        }
        const row = opnamePreviewMap[acc.id] || opnamePreviewMap[String(acc.id)];
        if (row) {
            return row;
        }
        return {
            account_id: acc.id,
            system_balance: Number(acc.balance || 0),
            current_balance: Number(acc.balance || 0),
            running_net_after: 0,
        };
    };

    const updateOpnameInputValue = (accountId, formattedValue) => {
        opnameDirtyRef.current[accountId] = true;
        setOpnameValues((prev) => ({
            ...prev,
            [accountId]: formattedValue,
        }));
    };

    const handleOpnameAmountPaste = (accountId, event) => {
        const pasted = event.clipboardData?.getData('text') ?? '';
        if (!pasted) return;
        event.preventDefault();
        updateOpnameInputValue(accountId, normalizePastedMoneyString(pasted));
    };

    useEffect(() => {
        if (!isOpnameModalOpen || !opnameDate) {
            return undefined;
        }

        const controller = new AbortController();
        setIsLoadingOpnamePreview(true);
        setOpnamePreviewError('');

        const params = new URLSearchParams({
            date: opnameDate,
            as_opening_balance: opnameAsOpening ? '1' : '0',
        });

        fetch(`/finance/kas-bank/opname-preview?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((res) => {
                if (!res.ok) {
                    throw new Error('Gagal memuat saldo sistem pada tanggal terpilih.');
                }
                return res.json();
            })
            .then((data) => {
                const accountMap = data?.accounts || {};
                setOpnamePreviewMap(accountMap);
                setOpnameValues((prev) => {
                    const next = { ...prev };
                    kasBankAccounts.forEach((acc) => {
                        if (!opnameDirtyRef.current[acc.id]) {
                            const row = accountMap[acc.id] || accountMap[String(acc.id)];
                            const sysVal = row ? Number(row.system_balance ?? 0) : Number(acc.balance ?? 0);
                            next[acc.id] = formatDepositAmount(sysVal);
                        }
                    });
                    return next;
                });
            })
            .catch((err) => {
                if (err?.name !== 'AbortError') {
                    setOpnamePreviewError(err?.message || 'Gagal memuat pratinjau saldo.');
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setIsLoadingOpnamePreview(false);
                }
            });

        return () => controller.abort();
    }, [isOpnameModalOpen, opnameDate, opnameAsOpening]);

    const openOpnameModal = (targetAccount = null) => {
        opnameDirtyRef.current = {};
        setOpnamePreviewMap({});
        setOpnamePreviewError('');
        if (targetAccount) {
            setOpnameMode('single');
            setOpnameTargetAccountId(String(targetAccount.id));
            setOpnameValues({
                [targetAccount.id]: formatDepositAmount(targetAccount.balance ?? 0),
            });
            setOpnameNotesMap({});
        } else {
            setOpnameMode('bulk');
            const initialValues = {};
            const initialNotes = {};
            kasBankAccounts.forEach((acc) => {
                initialValues[acc.id] = formatDepositAmount(acc.balance ?? 0);
                initialNotes[acc.id] = '';
            });
            setOpnameValues(initialValues);
            setOpnameNotesMap(initialNotes);
            if (kasBankAccounts.length > 0) {
                setOpnameTargetAccountId(String(kasBankAccounts[0].id));
            }
        }
        setOpnameAsOpening(false);
        setOpnameDate(localToday());
        setOpnameNotes('');
        setIsOpnameModalOpen(true);
    };

    const handleOpnameSubmit = (e) => {
        e.preventDefault();
        if (opnameMode === 'single') {
            const rawVal = opnameValues[opnameTargetAccountId];
            if (rawVal === undefined || rawVal === '') {
                alert('Silakan masukkan nominal saldo riil yang valid.');
                return;
            }
            const cleanVal = parseDepositAmount(rawVal);
            const numericVal = Number(cleanVal);
            if (cleanVal === '' || !Number.isFinite(numericVal) || numericVal < 0) {
                alert('Nominal saldo riil tidak valid atau bernilai negatif.');
                return;
            }

            const targetAcc = kasBankAccounts.find((a) => String(a.id) === String(opnameTargetAccountId));
            const previewRow = getOpnamePreviewRow(targetAcc);
            const sysBalance = Number(previewRow.system_balance ?? targetAcc?.balance ?? 0);
            const runningNet = Number(previewRow.running_net_after || 0);
            const projectedLive = numericVal + runningNet;
            const diff = numericVal - sysBalance;
            const diffFmt = (diff >= 0 ? '+' : '-') + formatRupiah(Math.abs(diff));
            const runningNote = Math.abs(runningNet) >= 0.01
                ? `\n\nMutasi berjalan (${runningNet >= 0 ? '+' : '-'}${formatRupiah(Math.abs(runningNet))}) tetap dihitung otomatis -> Proyeksi saldo sekarang: ${formatRupiah(projectedLive)}.`
                : '';

            const confirmMsg = opnameAsOpening
                ? `Tetapkan saldo riil ${formatRupiah(numericVal)} sebagai SALDO AWAL (Cut-off) untuk ${targetAcc?.name} per tanggal ${opnameDate}?${runningNote}\n\nPastikan nominal yang diisi adalah posisi awal pagi SEBELUM mutasi tanggal ${opnameDate}.`
                : `Sesuaikan saldo ${targetAcc?.name} per tanggal ${opnameDate} dari ${formatRupiah(sysBalance)} menjadi ${formatRupiah(numericVal)} (Selisih: ${diffFmt})?${runningNote}\n\nPerubahan ini akan langsung dicatat di Riwayat Log Opname.`;
            if (!window.confirm(confirmMsg)) return;

            setIsSubmittingOpname(true);
            router.post('/finance/kas-bank/adjust-balance', {
                account_id: opnameTargetAccountId,
                real_balance: numericVal,
                adjustment_date: opnameDate,
                as_opening_balance: opnameAsOpening,
                notes: opnameNotes,
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    setIsOpnameModalOpen(false);
                },
                onFinish: () => setIsSubmittingOpname(false),
                onError: (errs) => alert(Object.values(errs)[0] || 'Gagal menyesuaikan saldo.'),
            });
        } else {
            const payloadAdjustments = [];
            for (const acc of kasBankAccounts) {
                const rawVal = opnameValues[acc.id];
                if (rawVal === undefined || String(rawVal).trim() === '') {
                    alert(`Silakan masukkan nominal saldo riil yang valid (atau 0) untuk ${acc.name}.`);
                    return;
                }
                const cleanStr = parseDepositAmount(rawVal);
                const numericVal = Number(cleanStr);
                if (cleanStr === '' || !Number.isFinite(numericVal) || numericVal < 0) {
                    alert(`Nominal saldo riil untuk ${acc.name} tidak valid atau bernilai negatif.`);
                    return;
                }
                payloadAdjustments.push({
                    account_id: acc.id,
                    real_balance: numericVal,
                    notes: opnameNotesMap[acc.id] || opnameNotes || null,
                });
            }

            let changedCount = 0;
            let hasRunningTransactions = false;
            payloadAdjustments.forEach((item) => {
                const acc = kasBankAccounts.find((a) => a.id === item.account_id);
                const previewRow = getOpnamePreviewRow(acc);
                const sysBalance = Number(previewRow.system_balance ?? acc?.balance ?? 0);
                if (Math.abs(Number(item.real_balance) - sysBalance) >= 0.01) {
                    changedCount += 1;
                }
                if (Math.abs(Number(previewRow.running_net_after || 0)) >= 0.01) {
                    hasRunningTransactions = true;
                }
            });

            const runningReminder = hasRunningTransactions
                ? `\n\nMutasi berjalan setelah/pada periode cut-off akan tetap terhitung otomatis di atas saldo hasil opname.`
                : '';

            const confirmMsg = opnameAsOpening
                ? `Tetapkan hasil opname ini sebagai SALDO AWAL (Cut-off) per tanggal ${opnameDate} untuk ${payloadAdjustments.length} rekening Kas & Bank?${runningReminder}\n\nPastikan seluruh angka adalah posisi awal sebelum mutasi tanggal ${opnameDate}.`
                : changedCount > 0
                    ? `Simpan penyesuaian saldo riil per ${opnameDate} untuk ${changedCount} rekening yang mengalami perubahan saldo?${runningReminder}\n\nRiwayat lengkap perubahan dan nama staf akan dicatat di Log Opname.`
                    : `Simpan konfirmasi saldo riil per ${opnameDate} untuk seluruh rekening kas & bank?`;
            if (!window.confirm(confirmMsg)) return;

            setIsSubmittingOpname(true);
            router.post('/finance/kas-bank/adjust-balance', {
                adjustments: payloadAdjustments,
                adjustment_date: opnameDate,
                as_opening_balance: opnameAsOpening,
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    setIsOpnameModalOpen(false);
                },
                onFinish: () => setIsSubmittingOpname(false),
                onError: (errs) => alert(Object.values(errs)[0] || 'Gagal menyesuaikan saldo.'),
            });
        }
    };

    const filteredAdjustmentLogs = useMemo(() => {
        return (adjustmentLogs || []).filter((log) => {
            if (historyAccountFilter !== 'all' && String(log.account_id) !== String(historyAccountFilter)) {
                return false;
            }
            if (historySearchQuery.trim()) {
                const q = historySearchQuery.trim().toLowerCase();
                const accName = String(log.account_name || '').toLowerCase();
                const userName = String(log.user_name || '').toLowerCase();
                const notes = String(log.notes || '').toLowerCase();
                const date = String(log.adjustment_date || '').toLowerCase();
                if (!accName.includes(q) && !userName.includes(q) && !notes.includes(q) && !date.includes(q)) {
                    return false;
                }
            }
            return true;
        });
    }, [adjustmentLogs, historyAccountFilter, historySearchQuery]);

    const chooseOpeningAccount = (accountId) => {
        const saved = openingBalances[accountId];
        setOpeningForm({
            account_id: accountId,
            payment_date: saved?.payment_date || localToday(),
            amount: saved?.amount ?? '',
            notes: saved?.notes || '',
        });
    };

    const getNextCodeForKasBank = () => {
        const prefix = '1-100';
        const existing = accounts
            .map((a) => a.code)
            .filter((c) => c && c.startsWith(prefix));

        if (!existing.length) {
            return `${prefix}01`;
        }

        let maxNum = 0;
        existing.forEach((c) => {
            const numPart = c.slice(prefix.length);
            const n = parseInt(numPart, 10);
            if (!isNaN(n) && n > maxNum) {
                maxNum = n;
            }
        });

        const next = maxNum + 1;
        return `${prefix}${String(next).padStart(2, '0')}`;
    };

    const openAccountModal = () => {
        setEditingAccount(null);
        const nextCode = getNextCodeForKasBank();
        setAccountForm({
            name: '',
            name_en: '',
            code: nextCode,
            category: 'Kas & Bank',
            account_type: 'bank',
            account_number: '',
        });
        setIsAccountModalOpen(true);
    };

    const openEditAccountModal = (acc) => {
        setEditingAccount(acc);
        setAccountForm({
            name: acc.name || '',
            name_en: acc.name_en || '',
            code: acc.code || '',
            category: 'Kas & Bank',
            account_type: acc.account_type || (acc.code === '1-10001' ? 'kas_apotek' : 'bank'),
            account_number: acc.account_number || '',
        });
        setIsAccountModalOpen(true);
    };

    const handleDeleteAccount = () => {
        if (!deletingAccount) return;
        setIsDeletingAccount(true);
        router.delete(`/finance/accounts/${deletingAccount.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setDeletingAccount(null);
                setIsDeletingAccount(false);
            },
            onError: (errors) => {
                setIsDeletingAccount(false);
                alert(Object.values(errors)[0] || 'Gagal menghapus akun.');
            }
        });
    };

    const handleAccountSubmit = (e) => {
        e.preventDefault();
        if (!accountForm.name) {
            alert('Nama akun kas / rekening bank wajib diisi.');
            return;
        }

        setIsSubmittingAccount(true);
        const url = editingAccount ? `/finance/accounts/${editingAccount.id}` : '/finance/accounts';
        const method = editingAccount ? 'put' : 'post';

        router[method](url, {
            ...accountForm,
            category: 'Kas & Bank',
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setIsAccountModalOpen(false);
                setIsSubmittingAccount(false);
                setEditingAccount(null);
                setAccountForm({
                    name: '',
                    name_en: '',
                    code: '',
                    category: 'Kas & Bank',
                    account_type: 'bank',
                    account_number: '',
                });
            },
            onError: (errors) => {
                setIsSubmittingAccount(false);
                alert(Object.values(errors)[0] || 'Gagal memproses data akun kas/bank.');
            }
        });
    };

    // Filter Hanya Akun Berkategori 'Kas & Bank'
    const kasBankAccounts = useMemo(() => {
        return accounts.filter((acc) => acc.category === 'Kas & Bank' && acc.is_active);
    }, [accounts]);

    // Ringkasan Arus Kas & Saldo (Gunakan data agregasi server jika tersedia)
    const kasBankSummary = useMemo(() => {
        if (serverKasBankSummary) {
            return serverKasBankSummary;
        }

        let totalSaldo = 0;
        let totalMasuk = 0;
        let totalKeluar = 0;

        const rawList = Array.isArray(mutasiKasBank) ? mutasiKasBank : (mutasiKasBank?.data || []);
        const accountStats = {};
        kasBankAccounts.forEach((acc) => {
            totalSaldo += Number(acc.balance || 0);
            accountStats[acc.id] = {
                ...acc,
                inflow: 0,
                outflow: 0,
                net: 0,
                txCount: 0,
            };
        });

        (rawList || []).forEach((m) => {
            const amt = Number(m.amount || 0);
            if (m.category_type === 'PENYESUAIAN SALDO' || m.direction === 'OPENING') {
                if (accountStats[m.account_id]) {
                    accountStats[m.account_id].txCount += 1;
                }
            } else if (m.direction === 'IN') {
                totalMasuk += amt;
                if (accountStats[m.account_id]) {
                    accountStats[m.account_id].inflow += amt;
                    accountStats[m.account_id].txCount += 1;
                }
            } else if (m.direction === 'OUT') {
                totalKeluar += amt;
                if (accountStats[m.account_id]) {
                    accountStats[m.account_id].outflow += amt;
                    accountStats[m.account_id].txCount += 1;
                }
            }
        });

        const statsList = Object.values(accountStats);
        statsList.forEach((acc) => {
            acc.net = acc.inflow - acc.outflow;
        });

        const totalFlowVolume = totalMasuk + totalKeluar;
        statsList.forEach((acc) => {
            const accVolume = acc.inflow + acc.outflow;
            acc.sharePercent = totalFlowVolume > 0 ? Math.round((accVolume / totalFlowVolume) * 100) : 0;
        });

        return {
            totalSaldo,
            totalMasuk,
            totalKeluar,
            netCashflow: totalMasuk - totalKeluar,
            totalFlowVolume,
            accountStats: statsList,
        };
    }, [kasBankAccounts, mutasiKasBank, serverKasBankSummary]);

    const activeBalanceSummary = useMemo(() => {
        if (!kasBankSummary?.closingDateLabel) {
            return null;
        }
        if (selectedKasBankFilter !== 'all') {
            const matched = (kasBankSummary.accountStats || []).find(
                (acc) => String(acc.id) === String(selectedKasBankFilter)
            );
            if (!matched) {
                return null;
            }
            return {
                label: matched.name,
                opening: Number(matched.opening_balance ?? 0),
                closing: Number(matched.closing_balance ?? matched.balance ?? 0),
            };
        }

        return {
            label: 'Semua Rekening',
            opening: Number(kasBankSummary.totalOpeningSaldo ?? 0),
            closing: Number(kasBankSummary.totalClosingSaldo ?? kasBankSummary.totalSaldo ?? 0),
        };
    }, [kasBankSummary, selectedKasBankFilter]);

    // Filter Mutasi Transaksi Kas & Bank (Client-side fallback jika bukan server-paginated)
    const filteredMutasiKasBank = useMemo(() => {
        if (isServerPaginated) {
            return mutasiKasBank?.data || [];
        }
        return (mutasiKasBank || []).filter((item) => {
            if (selectedKasBankFilter !== 'all' && String(item.account_id) !== String(selectedKasBankFilter)) {
                return false;
            }
            if (mutasiTypeFilter !== 'all' && item.direction !== mutasiTypeFilter) {
                return false;
            }
            if (mutasiSearchQuery.trim()) {
                const q = mutasiSearchQuery.toLowerCase();
                const docNo = String(item.document_no || '').toLowerCase();
                const party = String(item.party || '').toLowerCase();
                const desc = String(item.description || '').toLowerCase();
                const accName = String(item.account_name || '').toLowerCase();
                const catType = String(item.category_type || '').toLowerCase();
                if (
                    !docNo.includes(q) &&
                    !party.includes(q) &&
                    !desc.includes(q) &&
                    !accName.includes(q) &&
                    !catType.includes(q)
                ) {
                    return false;
                }
            }
            return true;
        });
    }, [mutasiKasBank, isServerPaginated, selectedKasBankFilter, mutasiTypeFilter, mutasiSearchQuery]);

    // Data Mutasi untuk Ditampilkan di Tabel
    const paginatedMutasi = useMemo(() => {
        if (isServerPaginated) {
            return mutasiKasBank?.data || [];
        }
        const start = (mutasiCurrentPage - 1) * mutasiItemsPerPage;
        return filteredMutasiKasBank.slice(start, start + mutasiItemsPerPage);
    }, [isServerPaginated, mutasiKasBank, filteredMutasiKasBank, mutasiCurrentPage, mutasiItemsPerPage]);

    // Metadata Paginasi
    const totalMutasiCount = isServerPaginated ? (mutasiKasBank?.total || 0) : filteredMutasiKasBank.length;
    const currentMutasiPage = isServerPaginated ? (mutasiKasBank?.current_page || 1) : mutasiCurrentPage;
    const totalMutasiPages = isServerPaginated ? (mutasiKasBank?.last_page || 1) : (Math.ceil(filteredMutasiKasBank.length / mutasiItemsPerPage) || 1);
    const mutasiFrom = isServerPaginated ? (mutasiKasBank?.from || 0) : (filteredMutasiKasBank.length > 0 ? (mutasiCurrentPage - 1) * mutasiItemsPerPage + 1 : 0);
    const mutasiTo = isServerPaginated ? (mutasiKasBank?.to || 0) : Math.min(mutasiCurrentPage * mutasiItemsPerPage, filteredMutasiKasBank.length);

    const handlePageChange = (newPage) => {
        if (isServerPaginated) {
            applyFilters({ page: newPage });
        } else {
            setMutasiCurrentPage(newPage);
        }
    };

    return (
        <FinanceLayout
            title="Kas & Bank"
            subtitle="Kelola rekening kas & bank dan mutasi buku kas apotek"
            stats={stats}
        >
            <Head title="Kas & Bank - Keuangan Apotek" />

            <div className="finance-kas-bank space-y-6">
                {/* Header Action Toolbar */}
                <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
                    <div>
                        <div className="flex items-center gap-2">
                            <h2 className="text-base font-bold text-slate-900">Buku Kas & Rekening Bank</h2>
                            {isFilteringPeriod && (
                                <span className="text-[11px] text-blue-600 font-medium animate-pulse">
                                    Memuat...
                                </span>
                            )}
                        </div>
                        <p className="text-xs text-slate-500 mt-0.5">
                            Total {kasBankAccounts.length} rekening aktif • Periode Mutasi: <strong className="text-blue-700 font-semibold">{monthLabel}</strong> (Reset tiap bulan)
                        </p>
                    </div>

                    <div ref={toolbarMenuRef} className="flex flex-wrap items-center gap-2">
                        {/* Filter Periode Bulan & Tahun (Otomatis Reset Tiap Awal Bulan) */}
                        <div className="flex items-center gap-1 bg-slate-50 p-1 rounded-xl border border-slate-200">
                            <button
                                type="button"
                                onClick={handlePrevMonth}
                                className="p-1.5 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-white transition"
                                title="Bulan Sebelumnya"
                            >
                                <ChevronLeft className="w-3.5 h-3.5" />
                            </button>
                            <Calendar className="w-3.5 h-3.5 text-slate-400" />
                            <select
                                value={selectedMonth}
                                onChange={(e) => handlePeriodChange(Number(e.target.value), selectedYear)}
                                className="px-2 py-1 text-xs font-semibold bg-white border border-slate-200 rounded-lg text-slate-700 hover:bg-slate-50 focus:outline-hidden focus:border-blue-500 cursor-pointer shadow-2xs"
                                aria-label="Pilih Bulan Mutasi"
                            >
                                {MONTH_OPTIONS.map((m) => (
                                    <option key={m.value} value={m.value}>
                                        {m.label}
                                    </option>
                                ))}
                            </select>

                            <select
                                value={selectedYear}
                                onChange={(e) => handlePeriodChange(selectedMonth, Number(e.target.value))}
                                className="px-2 py-1 text-xs font-semibold bg-white border border-slate-200 rounded-lg text-slate-700 hover:bg-slate-50 focus:outline-hidden focus:border-blue-500 cursor-pointer shadow-2xs"
                                aria-label="Pilih Tahun Mutasi"
                            >
                                {yearOptions.map((y) => (
                                    <option key={y} value={y}>
                                        {y}
                                    </option>
                                ))}
                            </select>

                            <button
                                type="button"
                                onClick={handleNextMonth}
                                className="p-1.5 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-white transition"
                                title="Bulan Berikutnya"
                            >
                                <ChevronRight className="w-3.5 h-3.5" />
                            </button>
                        </div>

                        {/* Dropdown 1: Mutasi Internal (Setor & Tarik Tunai) */}
                        <div className="relative">
                            <button
                                type="button"
                                aria-haspopup="menu"
                                aria-expanded={openToolbarMenu === 'transfer'}
                                onClick={() => setOpenToolbarMenu(openToolbarMenu === 'transfer' ? null : 'transfer')}
                                className={`inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl border transition shadow-xs ${openToolbarMenu === 'transfer'
                                    ? 'bg-emerald-100 text-emerald-900 border-emerald-300'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                                    }`}
                            >
                                <ArrowLeftRight className="w-4 h-4 text-emerald-600" />
                                <span>Transfer Kas/Bank</span>
                                <ChevronDown className={`w-3.5 h-3.5 text-slate-400 transition-transform ${openToolbarMenu === 'transfer' ? 'rotate-180' : ''}`} />
                            </button>

                            {openToolbarMenu === 'transfer' && (
                                <div role="menu" className="absolute right-0 z-30 mt-1.5 w-64 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg">
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onClick={() => {
                                            setOpenToolbarMenu(null);
                                            const destination = kasBankAccounts.find((account) => account.account_type === 'bank');
                                            setDepositForm({ transfer_account_id: destination?.id || '', payment_date: localToday(), amount: '', reference_number: '', notes: 'Setoran tunai kasir ke rekening bank' });
                                            setIsDepositModalOpen(true);
                                        }}
                                        className="flex w-full items-start gap-2.5 rounded-lg px-3 py-2 text-left hover:bg-emerald-50/70 transition"
                                    >
                                        <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                                            <ArrowUpRight className="w-4 h-4" />
                                        </span>
                                        <div>
                                            <div className="text-xs font-semibold text-slate-800">Setor Kas ke Bank</div>
                                            <div className="text-[10px] text-slate-500">Pindahkan tunai kasir ke rekening bank</div>
                                        </div>
                                    </button>
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onClick={() => {
                                            setOpenToolbarMenu(null);
                                            openWithdrawModal(null);
                                        }}
                                        className="flex w-full items-start gap-2.5 rounded-lg px-3 py-2 text-left hover:bg-amber-50/70 transition"
                                    >
                                        <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700">
                                            <ArrowDownLeft className="w-4 h-4" />
                                        </span>
                                        <div>
                                            <div className="text-xs font-semibold text-slate-800">Tarik Tunai ke Kas</div>
                                            <div className="text-[10px] text-slate-500">Ambil dana rekening bank ke kas apotek</div>
                                        </div>
                                    </button>
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onClick={() => {
                                            setOpenToolbarMenu(null);
                                            openTransferBankModal(null);
                                        }}
                                        className="flex w-full items-start gap-2.5 rounded-lg px-3 py-2 text-left hover:bg-cyan-50/70 transition"
                                    >
                                        <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-cyan-100 text-cyan-700">
                                            <ArrowLeftRight className="w-4 h-4" />
                                        </span>
                                        <div>
                                            <div className="text-xs font-semibold text-slate-800">Transfer Antar Bank</div>
                                            <div className="text-[10px] text-slate-500">Pindahkan saldo antar rekening bank</div>
                                        </div>
                                    </button>
                                </div>
                            )}
                        </div>

                        {/* Dropdown 2: Opname & Saldo */}
                        <div className="relative">
                            <button
                                type="button"
                                aria-haspopup="menu"
                                aria-expanded={openToolbarMenu === 'opname'}
                                onClick={() => setOpenToolbarMenu(openToolbarMenu === 'opname' ? null : 'opname')}
                                className={`inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl border transition shadow-xs ${openToolbarMenu === 'opname'
                                    ? 'bg-blue-100 text-blue-900 border-blue-300'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                                    }`}
                            >
                                <SlidersHorizontal className="w-4 h-4 text-blue-600" />
                                <span>Opname &amp; Saldo</span>
                                <ChevronDown className={`w-3.5 h-3.5 text-slate-400 transition-transform ${openToolbarMenu === 'opname' ? 'rotate-180' : ''}`} />
                            </button>

                            {openToolbarMenu === 'opname' && (
                                <div role="menu" className="absolute right-0 z-30 mt-1.5 w-72 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg">
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onClick={() => {
                                            setOpenToolbarMenu(null);
                                            openOpnameModal(null);
                                        }}
                                        className="flex w-full items-start gap-2.5 rounded-lg px-3 py-2 text-left hover:bg-emerald-50/70 transition"
                                    >
                                        <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                                            <SlidersHorizontal className="w-4 h-4" />
                                        </span>
                                        <div>
                                            <div className="text-xs font-semibold text-slate-800">Sesuaikan Saldo Riil (Opname)</div>
                                            <div className="text-[10px] text-slate-500">Cocokkan saldo buku dengan fisik / m-Banking</div>
                                        </div>
                                    </button>
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onClick={() => {
                                            setOpenToolbarMenu(null);
                                            openOpeningModal('estimate');
                                        }}
                                        className="flex w-full items-start gap-2.5 rounded-lg px-3 py-2 text-left hover:bg-blue-50/70 transition"
                                    >
                                        <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700">
                                            <Wallet className="w-4 h-4" />
                                        </span>
                                        <div>
                                            <div className="text-xs font-semibold text-slate-800">Atur Saldo Awal</div>
                                            <div className="text-[10px] text-slate-500">Hitung mundur dari opname atau input manual</div>
                                        </div>
                                    </button>
                                    <div className="my-1 border-t border-slate-100" />
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onClick={() => {
                                            setOpenToolbarMenu(null);
                                            setIsHistoryModalOpen(true);
                                        }}
                                        className="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left hover:bg-slate-50 transition"
                                    >
                                        <span className="flex items-center gap-2.5">
                                            <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-indigo-700">
                                                <History className="w-4 h-4" />
                                            </span>
                                            <span className="text-xs font-semibold text-slate-800">Log Opname</span>
                                        </span>
                                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">
                                            {adjustmentLogs.length}
                                        </span>
                                    </button>
                                </div>
                            )}
                        </div>

                        {/* Tombol Aksi Utama */}
                        <button
                            type="button"
                            onClick={openAccountModal}
                            className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-blue-600 rounded-xl hover:bg-blue-700 transition shadow-sm"
                        >
                            <Plus className="w-4 h-4" />
                            <span>Tambah Kas / Bank</span>
                        </button>

                        {/* Dropdown 3: Utilitas / Lainnya */}
                        <div className="relative">
                            <button
                                type="button"
                                aria-haspopup="menu"
                                aria-expanded={openToolbarMenu === 'more'}
                                aria-label="Menu lainnya"
                                title="Utilitas & Lainnya"
                                onClick={() => setOpenToolbarMenu(openToolbarMenu === 'more' ? null : 'more')}
                                className={`inline-flex items-center justify-center p-2 rounded-xl border transition shadow-xs ${openToolbarMenu === 'more'
                                    ? 'bg-slate-100 text-slate-900 border-slate-300'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50 hover:text-slate-900'
                                    }`}
                            >
                                <MoreVertical className="w-4 h-4" />
                            </button>

                            {openToolbarMenu === 'more' && (
                                <div role="menu" className="absolute right-0 z-30 mt-1.5 w-64 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg">
                                    <div className="px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                        Utilitas Sinkronisasi
                                    </div>
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onClick={() => {
                                            setOpenToolbarMenu(null);
                                            setBackfillForm({ from_date: '', to_date: localToday() });
                                            setIsBackfillModalOpen(true);
                                        }}
                                        className="flex w-full items-start gap-2.5 rounded-lg px-3 py-2 text-left hover:bg-indigo-50/70 transition"
                                    >
                                        <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-indigo-700">
                                            <History className="w-4 h-4" />
                                        </span>
                                        <div>
                                            <div className="text-xs font-semibold text-slate-800">Catat Penjualan Lama</div>
                                            <div className="text-[10px] text-slate-500">Sinkron penjualan tunai belum tercatat</div>
                                        </div>
                                    </button>
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onClick={() => {
                                            setOpenToolbarMenu(null);
                                            setBackfillNonCashForm({ from_date: '', to_date: localToday() });
                                            setIsBackfillNonCashModalOpen(true);
                                        }}
                                        className="flex w-full items-start gap-2.5 rounded-lg px-3 py-2 text-left hover:bg-violet-50/70 transition"
                                    >
                                        <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-violet-700">
                                            <History className="w-4 h-4" />
                                        </span>
                                        <div>
                                            <div className="text-xs font-semibold text-slate-800">Catat Non-Tunai Lama</div>
                                            <div className="text-[10px] text-slate-500">Sinkron QRIS, Debit &amp; Transfer lama</div>
                                        </div>
                                    </button>
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onClick={() => {
                                            setOpenToolbarMenu(null);
                                            setBackfillOngkirForm({ from_date: '', to_date: localToday() });
                                            setIsBackfillOngkirModalOpen(true);
                                        }}
                                        className="flex w-full items-start gap-2.5 rounded-lg px-3 py-2 text-left hover:bg-orange-50/70 transition"
                                    >
                                        <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-orange-100 text-orange-700">
                                            <History className="w-4 h-4" />
                                        </span>
                                        <div>
                                            <div className="text-xs font-semibold text-slate-800">Sinkron Ongkir Talangan</div>
                                            <div className="text-[10px] text-slate-500">Potong Kas Apotek (mutasi Ongkir)</div>
                                        </div>
                                    </button>
                                    <div className="my-1 border-t border-slate-100" />
                                    <Link
                                        href="/finance/accounts"
                                        role="menuitem"
                                        onClick={() => setOpenToolbarMenu(null)}
                                        className="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left hover:bg-slate-50 transition"
                                    >
                                        <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-blue-600">
                                            <Layers className="w-4 h-4" />
                                        </span>
                                        <span className="text-xs font-semibold text-slate-800">Bagan Akun (COA)</span>
                                    </Link>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* 1. KARTU METRIK KPI ARUS KAS & SALDO */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    {/* Total Saldo */}
                    <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs relative overflow-hidden group hover:border-blue-300 transition">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500">
                                {kasBankSummary.closingDateLabel ? `Total Saldo (${kasBankSummary.closingDateLabel})` : 'Total Saldo Kas & Bank'}
                            </span>
                            <div className="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                                <Landmark className="w-4 h-4" />
                            </div>
                        </div>
                        <div className="mt-3">
                            <div className={`text-xl font-bold tracking-tight ${Number(kasBankSummary.totalClosingSaldo ?? kasBankSummary.totalSaldo ?? 0) < 0 ? 'text-rose-600' : 'text-slate-900'}`}>
                                {formatRupiah(kasBankSummary.totalClosingSaldo ?? kasBankSummary.totalSaldo ?? 0)}
                            </div>
                            <div className="text-[11px] text-slate-400 mt-1 flex items-center gap-1">
                                <span>
                                    Dari <strong>{kasBankAccounts.length}</strong> akun
                                    {kasBankSummary.openingDateLabel ? ` • Sblm (${kasBankSummary.openingDateLabel}): ${formatRupiah(kasBankSummary.totalOpeningSaldo ?? 0)}` : ' kas & rekening'}
                                </span>
                            </div>
                        </div>
                    </div>

                    {/* Total Kas Masuk (Debit) */}
                    <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs relative overflow-hidden group hover:border-emerald-300 transition">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500">Total Kas Masuk ({monthLabel})</span>
                            <div className="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                                <ArrowDownLeft className="w-4 h-4" />
                            </div>
                        </div>
                        <div className="mt-3">
                            <div className="text-xl font-bold text-emerald-600 tracking-tight">
                                + {formatRupiah(kasBankSummary.totalMasuk)}
                            </div>
                            <div className="text-[11px] text-slate-400 mt-1">
                                Penjualan kasir, piutang & pendapatan ({monthLabel})
                            </div>
                        </div>
                    </div>

                    {/* Total Kas Keluar (Kredit) */}
                    <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs relative overflow-hidden group hover:border-rose-300 transition">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500">Total Kas Keluar ({monthLabel})</span>
                            <div className="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center">
                                <ArrowUpRight className="w-4 h-4" />
                            </div>
                        </div>
                        <div className="mt-3">
                            <div className="text-xl font-bold text-rose-600 tracking-tight">
                                - {formatRupiah(kasBankSummary.totalKeluar)}
                            </div>
                            <div className="text-[11px] text-slate-400 mt-1">
                                Pembelian cash & bayar hutang ({monthLabel})
                            </div>
                        </div>
                    </div>

                    {/* Arus Kas Bersih (Net Cashflow) */}
                    <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs relative overflow-hidden group hover:border-indigo-300 transition">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500">Arus Kas Bersih ({monthLabel})</span>
                            <div className={`w-9 h-9 rounded-xl flex items-center justify-center ${kasBankSummary.netCashflow >= 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'}`}>
                                {kasBankSummary.netCashflow >= 0 ? <TrendingUp className="w-4 h-4" /> : <TrendingDown className="w-4 h-4" />}
                            </div>
                        </div>
                        <div className="mt-3">
                            <div className={`text-xl font-bold tracking-tight ${kasBankSummary.netCashflow >= 0 ? 'text-emerald-700' : 'text-rose-700'}`}>
                                {kasBankSummary.netCashflow >= 0 ? '+ ' : ''}{formatRupiah(kasBankSummary.netCashflow)}
                            </div>
                            <div className="text-[11px] text-slate-400 mt-1">
                                Total {totalMutasiCount} transaksi mutasi {monthLabel}
                            </div>
                        </div>
                    </div>
                </div>

                {/* 1B. RINGKASAN JASA & ONGKIR (COCOKKAN DENGAN LAPORAN PEMBAYARAN) */}
                {jasaSummary && (() => {
                    const kasBankJasaIn = Number(kasBankSummary.totalJasaInflow ?? jasaSummary.totalJasaMasuk ?? 0);
                    const kasBankJasaOut = Number(kasBankSummary.totalJasaOutflow || 0);
                    const laporanJasa = Number(jasaSummary.laporanJasaTotal ?? jasaSummary.totalJasaMasuk ?? 0);
                    const diffJasa = Math.round(kasBankJasaIn - laporanJasa);

                    const kasBankOngkirIn = Number(kasBankSummary.totalOngkirInflow || 0);
                    const kasBankOngkirOut = Number(kasBankSummary.totalOngkirOutflow || 0);
                    const laporanOngkir = Number(jasaSummary.laporanOngkirTotal || 0);
                    const diffOngkir = Math.round(kasBankOngkirIn - laporanOngkir);

                    return (
                        <div className="bg-gradient-to-r from-amber-50/80 via-white to-sky-50/50 rounded-2xl border border-amber-200/90 p-4 sm:px-5 shadow-xs space-y-3.5">
                            <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                                <div className="flex items-center gap-2.5 flex-wrap">
                                    <div className="w-8 h-8 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                                        <Stethoscope className="w-4 h-4" />
                                    </div>
                                    <div>
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <span className="text-xs font-bold text-slate-900">
                                                Ringkasan Jasa &amp; Ongkir ({monthLabel})
                                            </span>
                                            <span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                                Ikuti filter tanggal/periode aktif
                                            </span>
                                        </div>
                                        <p className="text-[11px] text-slate-500 mt-0.5">
                                            Pemisahan Jasa &amp; Ongkir dari total Masuk/Keluar rekening untuk pencocokan ke baris <strong>TOTAL JASA &amp; ONGKIR</strong> pada Laporan Pembayaran.
                                        </p>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center gap-2 shrink-0">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            const nextVal = !hideJasaPassthrough;
                                            setHideJasaPassthrough(nextVal);
                                            setMutasiCurrentPage(1);
                                            applyFilters({ hide_jasa_passthrough: nextVal, page: 1 });
                                        }}
                                        className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold border transition cursor-pointer ${hideJasaPassthrough
                                            ? 'bg-amber-600 text-white border-amber-600 shadow-xs'
                                            : 'bg-white text-slate-700 border-slate-200 hover:bg-amber-50 hover:border-amber-300'
                                            }`}
                                        title="Sembunyikan baris pengeluaran penyerahan Jasa dari Kas Apotek (numpang lewat) pada tabel mutasi di bawah"
                                    >
                                        <EyeOff className="w-3.5 h-3.5" />
                                        <span>{hideJasaPassthrough ? 'Mode: Numpang Lewat Disembunyikan' : 'Sembunyikan Numpang Lewat Jasa'}</span>
                                    </button>
                                    <Link
                                        href="/finance/jasa"
                                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-slate-900 text-white hover:bg-slate-800 transition shadow-xs"
                                    >
                                        <span>Buka Halaman Jasa</span>
                                        <ChevronRight className="w-3.5 h-3.5" />
                                    </Link>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                {/* Kartu Jasa */}
                                <div className="rounded-xl bg-white/95 border border-amber-200/80 p-3.5 flex flex-col justify-between gap-2">
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="flex items-center gap-1.5 text-xs font-bold text-amber-800">
                                            <Stethoscope className="w-3.5 h-3.5" />
                                            <span>Jasa ({jasaSummary.paidCount || 0} trx lunas)</span>
                                        </div>
                                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${diffJasa === 0
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                            : 'bg-amber-50 text-amber-800 border-amber-200'
                                            }`}>
                                            {diffJasa === 0
                                                ? 'Cocok dgn Laporan Pembayaran'
                                                : `Selisih ${diffJasa > 0 ? '+' : ''}${formatRupiah(diffJasa)}`}
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-3 gap-2 text-[11px] tabular-nums">
                                        <div>
                                            <div className="text-slate-400 text-[10px]">Masuk Kas/Bank</div>
                                            <div className="font-bold text-slate-900">{formatRupiah(kasBankJasaIn)}</div>
                                        </div>
                                        <div>
                                            <div className="text-slate-400 text-[10px]">Keluar Laci Kas</div>
                                            <div className="font-bold text-rose-600">{formatRupiah(kasBankJasaOut)}</div>
                                        </div>
                                        <div>
                                            <div className="text-slate-400 text-[10px]">Laporan Pembayaran</div>
                                            <div className="font-bold text-amber-700">{formatRupiah(laporanJasa)}</div>
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[10.5px] text-slate-500 pt-1 border-t border-slate-100">
                                        <span>Tunai: <strong className="text-emerald-700">{formatRupiah(jasaSummary.jasaTunai || 0)}</strong></span>
                                        <span>Non-Tunai: <strong className="text-blue-700">{formatRupiah(jasaSummary.jasaNonTunai || 0)}</strong></span>
                                        {(jasaSummary.totalObatTerkait || 0) > 0 && (
                                            <span>Obat Terkait: <strong className="text-slate-700">{formatRupiah(jasaSummary.totalObatTerkait)}</strong></span>
                                        )}
                                        {(jasaSummary.jasaBelumLunas || 0) > 0 && (
                                            <span className="text-rose-600 font-semibold">Piutang: {formatRupiah(jasaSummary.jasaBelumLunas)}</span>
                                        )}
                                    </div>
                                </div>

                                {/* Kartu Ongkir */}
                                <div className="rounded-xl bg-white/95 border border-sky-200/80 p-3.5 flex flex-col justify-between gap-2">
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="flex items-center gap-1.5 text-xs font-bold text-sky-800">
                                            <Truck className="w-3.5 h-3.5" />
                                            <span>Ongkir Dokter / Pengiriman ({jasaSummary.laporanOngkirCount || 0} trx)</span>
                                        </div>
                                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${diffOngkir === 0
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                            : 'bg-amber-50 text-amber-800 border-amber-200'
                                            }`}>
                                            {diffOngkir === 0
                                                ? 'Cocok dgn Laporan Pembayaran'
                                                : `Selisih ${diffOngkir > 0 ? '+' : ''}${formatRupiah(diffOngkir)}`}
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-3 gap-2 text-[11px] tabular-nums">
                                        <div>
                                            <div className="text-slate-400 text-[10px]">Masuk Kas/Bank</div>
                                            <div className="font-bold text-slate-900">{formatRupiah(kasBankOngkirIn)}</div>
                                        </div>
                                        <div>
                                            <div className="text-slate-400 text-[10px]">Keluar Talangan Kas</div>
                                            <div className="font-bold text-rose-600">{formatRupiah(kasBankOngkirOut)}</div>
                                        </div>
                                        <div>
                                            <div className="text-slate-400 text-[10px]">Laporan Pembayaran</div>
                                            <div className="font-bold text-sky-700">{formatRupiah(laporanOngkir)}</div>
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[10.5px] text-slate-500 pt-1 border-t border-slate-100">
                                        <span>Tunai: <strong className="text-emerald-700">{formatRupiah(jasaSummary.laporanOngkirTunai || 0)}</strong></span>
                                        <span>Non-Tunai: <strong className="text-blue-700">{formatRupiah(jasaSummary.laporanOngkirNonTunai || 0)}</strong></span>
                                        <span className="text-slate-400">Talangan keluar tercatat pada Kas Apotek / Drawer</span>
                                    </div>
                                </div>
                            </div>

                            {(() => {
                                const statsArr = kasBankSummary?.accountStats || [];
                                const targetStats = selectedKasBankFilter !== 'all'
                                    ? statsArr.filter((a) => String(a.id) === String(selectedKasBankFilter))
                                    : statsArr;
                                const sumField = (field) => targetStats.reduce((acc, item) => acc + Number(item?.[field] || 0), 0);
                                const bInflow = sumField('inflow');
                                const bOutflow = sumField('outflow');
                                const bObat = sumField('obat_inflow');
                                const bJasaIn = sumField('jasa_inflow');
                                const bOngkirIn = sumField('ongkir_inflow');
                                const bPiutang = sumField('piutang_inflow');
                                const bTransferIn = sumField('transfer_inflow');
                                const bPendapatan = sumField('pendapatan_inflow');
                                const bJasaOut = sumField('jasa_outflow');
                                const bOngkirOut = sumField('ongkir_outflow');
                                const bRetur = sumField('retur_outflow');
                                const bTransferOut = sumField('transfer_outflow');
                                const bBiaya = sumField('biaya_outflow');
                                const bSupplier = sumField('supplier_outflow');
                                const bObatNetto = bObat - bRetur;
                                const bTargetName = selectedKasBankFilter !== 'all'
                                    ? (targetStats[0]?.name || 'Rekening Terpilih')
                                    : 'Semua Rekening Kas & Bank';

                                if (bInflow <= 0 && bOutflow <= 0) return null;

                                const inItems = [
                                    { label: 'Penjualan Obat (Kasir)', val: bObat, cls: 'text-slate-900', always: true },
                                    { label: 'Jasa Masuk (Dari Pasien)', val: bJasaIn, cls: 'text-amber-700' },
                                    { label: 'Ongkir Masuk (Dari Pasien)', val: bOngkirIn, cls: 'text-sky-700' },
                                    { label: 'Pelunasan Piutang (Kredit Lama)', val: bPiutang, cls: 'text-indigo-700' },
                                    { label: 'Setor / Tarik / Transfer Masuk', val: bTransferIn, cls: 'text-cyan-700' },
                                    { label: 'Pendapatan Lain-lain', val: bPendapatan, cls: 'text-emerald-700' },
                                ].filter((x) => x.always || x.val > 0);

                                const outItems = [
                                    { label: 'Penyerahan Jasa (Numpang Lewat / Talangan Laci)', val: bJasaOut, cls: 'text-amber-700' },
                                    { label: 'Talangan Ongkir (Keluar Laci Kas)', val: bOngkirOut, cls: 'text-sky-700' },
                                    { label: 'Retur Penjualan (Refund)', val: bRetur, cls: 'text-rose-700' },
                                    { label: 'Setor ke Bank / Tarik / Transfer Keluar', val: bTransferOut, cls: 'text-slate-700' },
                                    { label: 'Biaya Operasional Toko', val: bBiaya, cls: 'text-rose-700' },
                                    { label: 'Pembayaran Supplier (Hutang / Cash / Konsinyasi)', val: bSupplier, cls: 'text-rose-700' },
                                ].filter((x) => x.val > 0);

                                return (
                                    <div className="rounded-xl bg-white border border-slate-200/90 p-3.5 space-y-2.5">
                                        <div className="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100">
                                            <div>
                                                <div className="text-xs font-bold text-slate-900">
                                                    Rincian Penyusun Keluar &amp; Masuk: <span className="text-blue-700">{bTargetName}</span>
                                                </div>
                                                <div className="text-[10.5px] text-slate-500">
                                                    Penjelasan rincian rupiah penyebab angka Kas &amp; Bank berbeda dari Total di Laporan Pembayaran (ikut tercetak di bagian bawah Export Excel).
                                                </div>
                                            </div>
                                            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-xl bg-emerald-50 border border-emerald-200 text-xs tabular-nums">
                                                <span className="text-emerald-800 font-medium">Estimasi Penjualan Obat Netto (Obat - Retur):</span>
                                                <strong className="text-emerald-900 font-extrabold">{formatRupiah(bObatNetto)}</strong>
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-[11px] tabular-nums">
                                            <div className="rounded-lg bg-emerald-50/40 border border-emerald-200/70 p-2.5 space-y-1">
                                                <div className="flex items-center justify-between font-bold text-emerald-800 pb-1 border-b border-emerald-200/60">
                                                    <span>Rincian Total Masuk</span>
                                                    <span>+{formatRupiah(bInflow)}</span>
                                                </div>
                                                {inItems.map((row) => (
                                                    <div key={row.label} className="flex items-center justify-between gap-2 text-slate-600">
                                                        <span>{row.label}</span>
                                                        <strong className={row.cls}>{formatRupiah(row.val)}</strong>
                                                    </div>
                                                ))}
                                            </div>

                                            <div className="rounded-lg bg-rose-50/40 border border-rose-200/70 p-2.5 space-y-1">
                                                <div className="flex items-center justify-between font-bold text-rose-800 pb-1 border-b border-rose-200/60">
                                                    <span>Rincian Total Keluar</span>
                                                    <span>-{formatRupiah(bOutflow)}</span>
                                                </div>
                                                {outItems.length > 0 ? outItems.map((row) => (
                                                    <div key={row.label} className="flex items-center justify-between gap-2 text-slate-600">
                                                        <span>{row.label}</span>
                                                        <strong className={row.cls}>-{formatRupiah(row.val)}</strong>
                                                    </div>
                                                )) : (
                                                    <div className="text-slate-400 italic">Tidak ada mutasi keluar pada filter ini.</div>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                );
                            })()}
                        </div>
                    );
                })()}

                {/* 2. VISUALISASI CHART & GRAPH AKUN KAS & BANK */}
                <div className="finance-account-panels grid grid-cols-1 xl:grid-cols-12 gap-6">
                    {/* Panel Kiri (8 cols): Distribusi Aliran Kas & Kartu Rekening Interaktif */}
                    <div className="xl:col-span-8 bg-white p-6 rounded-2xl border border-slate-200 shadow-xs space-y-5">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-4">
                            <div>
                                <h3 className="font-bold text-slate-900 text-sm flex items-center gap-2">
                                    <BarChart3 className="w-4 h-4 text-blue-600" />
                                    Rekening Kas & Bank
                                    <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 border border-blue-200">
                                        {monthLabel}
                                    </span>
                                </h3>
                                <p className="text-xs text-slate-400 mt-0.5">
                                    Pilih rekening untuk melihat mutasi. Masuk dan keluar menunjukkan arus dana periode {monthLabel} (reset tiap bulan).
                                </p>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSelectedKasBankFilter('all');
                                        setMutasiCurrentPage(1);
                                        applyFilters({ account_id: 'all', page: 1 });
                                    }}
                                    className={`px-3 py-1.5 text-xs font-semibold rounded-xl border transition ${selectedKasBankFilter === 'all'
                                        ? 'bg-blue-600 text-white border-blue-600 shadow-xs'
                                        : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                                        }`}
                                >
                                    Tampilkan Semua ({kasBankAccounts.length})
                                </button>
                            </div>
                        </div>

                        {/* Grid Kartu Akun Interaktif dengan Visual Bar */}
                        <div className="finance-account-grid grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            {kasBankSummary.accountStats.map((acc) => {
                                const isSelected = String(selectedKasBankFilter) === String(acc.id);
                                const flowVolume = acc.inflow + acc.outflow;
                                const inPercent = flowVolume > 0 ? Math.round((acc.inflow / flowVolume) * 100) : 0;
                                const outPercent = flowVolume > 0 ? 100 - inPercent : 0;

                                const handleSelectThisAccount = () => {
                                    const next = isSelected ? 'all' : String(acc.id);
                                    setSelectedKasBankFilter(next);
                                    setMutasiCurrentPage(1);
                                    applyFilters({ account_id: next, page: 1 });
                                };

                                return (
                                    <div
                                        key={acc.id}
                                        role="button"
                                        tabIndex={0}
                                        aria-label={`Filter mutasi ${acc.name}`}
                                        aria-pressed={isSelected}
                                        onKeyDown={(event) => {
                                            if (event.target !== event.currentTarget) return;
                                            if (event.key === 'Enter' || event.key === ' ') {
                                                event.preventDefault();
                                                handleSelectThisAccount();
                                            }
                                        }}
                                        onClick={handleSelectThisAccount}
                                        className={`finance-account-card p-4 rounded-xl border-2 transition cursor-pointer relative group ${isSelected
                                            ? 'bg-blue-50/40 border-blue-500 shadow-sm'
                                            : 'bg-slate-50/60 border-slate-200/80 hover:border-blue-300 hover:bg-white'
                                            }`}
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="flex items-start gap-3 min-w-0">
                                                <div className={`w-9 h-9 rounded-xl flex items-center justify-center font-bold text-sm shrink-0 ${isSelected ? 'bg-blue-600 text-white shadow-xs' : 'bg-white text-blue-600 border border-slate-200'}`}>
                                                    <Landmark className="w-4 h-4" />
                                                </div>
                                                <div className="flex-1 min-w-0">
                                                    <div className="flex items-center gap-1.5 flex-wrap">
                                                        <span className="font-bold text-slate-900 text-xs truncate">
                                                            {acc.name}
                                                        </span>
                                                        <span className={`rounded px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide ${acc.account_type === 'kas_apotek' ? 'bg-emerald-100 text-emerald-700' : 'bg-sky-100 text-sky-700'}`}>
                                                            {acc.account_type === 'kas_apotek' ? 'Kas Apotek' : 'Bank'}
                                                        </span>
                                                        {isSelected && (
                                                            <span className="px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-600 text-white">
                                                                Terpilih
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div className="text-[11px] text-slate-500 font-medium mt-0.5">
                                                        {acc.code} {acc.account_number ? `• ${acc.account_number}` : ''}
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Quick Actions (Adjust, Edit & Delete) */}
                                            <div className="flex items-center gap-0.5 shrink-0 opacity-80 group-hover:opacity-100 transition" onClick={(e) => e.stopPropagation()}>
                                                {acc.account_type === 'bank' && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => openTransferBankModal(acc)}
                                                            className="p-1 text-slate-400 hover:text-cyan-700 hover:bg-cyan-50 rounded-lg transition"
                                                            title="Transfer dari Rekening Ini ke Bank Lain"
                                                        >
                                                            <ArrowLeftRight className="w-3.5 h-3.5" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => openWithdrawModal(acc)}
                                                            className="p-1 text-slate-400 hover:text-amber-700 hover:bg-amber-50 rounded-lg transition"
                                                            title="Tarik Tunai dari Rekening Ini ke Kas Apotek"
                                                        >
                                                            <ArrowDownLeft className="w-3.5 h-3.5" />
                                                        </button>
                                                    </>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => openOpnameModal(acc)}
                                                    className="p-1 text-slate-400 hover:text-emerald-700 hover:bg-emerald-50 rounded-lg transition"
                                                    title="Sesuaikan Saldo Riil Akun Ini"
                                                >
                                                    <SlidersHorizontal className="w-3.5 h-3.5" />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openEditAccountModal(acc)}
                                                    className="p-1 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition"
                                                    title="Edit Rekening"
                                                >
                                                    <Edit3 className="w-3.5 h-3.5" />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => setDeletingAccount(acc)}
                                                    className="p-1 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition"
                                                    title="Hapus Rekening"
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </button>
                                            </div>
                                        </div>

                                        {/* Visual Bar Distribusi Aliran (Inflow vs Outflow) */}
                                        <div className="mt-3.5 space-y-1.5">
                                            <div className="finance-account-amounts flex items-center justify-between text-[11px]">
                                                <span className="text-emerald-700 font-semibold flex items-center gap-1">
                                                    <ArrowDownLeft className="w-3 h-3" /> Masuk {formatRupiah(acc.inflow)}
                                                </span>
                                                <span className="text-rose-700 font-semibold flex items-center gap-1">
                                                    <ArrowUpRight className="w-3 h-3" /> Keluar {formatRupiah(acc.outflow)}
                                                </span>
                                            </div>

                                            <div className="h-2 w-full bg-slate-200 rounded-full overflow-hidden flex">
                                                <div
                                                    style={{ width: `${flowVolume > 0 ? inPercent : 0}%` }}
                                                    className="bg-emerald-500 h-full transition-all duration-500"
                                                    title={`Masuk: ${inPercent}%`}
                                                />
                                                <div
                                                    style={{ width: `${flowVolume > 0 ? outPercent : 0}%` }}
                                                    className="bg-rose-500 h-full transition-all duration-500"
                                                    title={`Keluar: ${outPercent}%`}
                                                />
                                            </div>

                                            {(acc.inflow > 0 || acc.outflow > 0) && (() => {
                                                const accInRows = [
                                                    { label: 'Penj. Obat (Kotor)', val: acc.obat_inflow || 0, cls: 'text-slate-900', always: true },
                                                    { label: 'Jasa Masuk', val: acc.jasa_inflow || 0, cls: 'text-amber-700' },
                                                    { label: 'Ongkir Masuk', val: acc.ongkir_inflow || 0, cls: 'text-sky-700' },
                                                    { label: 'Pelunasan Piutang', val: acc.piutang_inflow || 0, cls: 'text-indigo-700' },
                                                    { label: 'Tarik / Transfer Masuk', val: acc.transfer_inflow || 0, cls: 'text-cyan-700' },
                                                    { label: 'Pendapatan Lain', val: acc.pendapatan_inflow || 0, cls: 'text-emerald-700' },
                                                ].filter((r) => r.always || r.val > 0);

                                                const accOutRows = [
                                                    { label: 'Penyerahan Jasa', val: acc.jasa_outflow || 0, cls: 'text-amber-700' },
                                                    { label: 'Talangan Ongkir', val: acc.ongkir_outflow || 0, cls: 'text-sky-700' },
                                                    { label: 'Retur (Refund)', val: acc.retur_outflow || 0, cls: 'text-rose-600' },
                                                    { label: 'Setor / Transfer Keluar', val: acc.transfer_outflow || 0, cls: 'text-slate-700' },
                                                    { label: 'Biaya Operasional', val: acc.biaya_outflow || 0, cls: 'text-rose-700' },
                                                    { label: 'Bayar Supplier', val: acc.supplier_outflow || 0, cls: 'text-rose-700' },
                                                ].filter((r) => r.val > 0);

                                                const obatNettoAcc = Number(acc.obat_inflow || 0) - Number(acc.retur_outflow || 0);
                                                const bankReturCash = acc.account_type === 'kas_apotek'
                                                    ? Number(kasBankSummary?.bankReturCountedAsCash || 0)
                                                    : 0;
                                                const setaraTotalKas = obatNettoAcc - bankReturCash;
                                                const showObatNetto = Number(acc.obat_inflow || 0) > 0 || Number(acc.retur_outflow || 0) > 0;
                                                const isBreakdownExpanded = Boolean(expandedAccountIds[acc.id]);

                                                return (
                                                    <div
                                                        onClick={(e) => e.stopPropagation()}
                                                        className="rounded-lg bg-white/95 border border-slate-200/80 overflow-hidden tabular-nums"
                                                    >
                                                        <button
                                                            type="button"
                                                            aria-expanded={isBreakdownExpanded}
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                toggleAccountBreakdown(acc.id);
                                                            }}
                                                            className="w-full flex items-center justify-between gap-2 px-3 py-1.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50 transition cursor-pointer"
                                                        >
                                                            <span className="flex items-center gap-1.5">
                                                                <ChevronDown className={`w-3.5 h-3.5 text-slate-500 transition-transform duration-200 ${isBreakdownExpanded ? 'rotate-180 text-blue-600' : ''}`} />
                                                                <span>Rincian</span>
                                                            </span>
                                                            {showObatNetto && (
                                                                <span className="text-[10px] font-medium text-slate-500">
                                                                    Obat Netto <strong className="text-emerald-700">{formatRupiah(obatNettoAcc)}</strong>
                                                                </span>
                                                            )}
                                                        </button>

                                                        {isBreakdownExpanded && (
                                                            <div className="px-3 pb-2.5 pt-1.5 border-t border-slate-100 text-[10.5px] space-y-1.5">
                                                                {acc.inflow > 0 && (
                                                                    <div className="space-y-0.5">
                                                                        <div className="font-bold text-[10px] uppercase tracking-wide text-emerald-700">
                                                                            Rincian Masuk ({formatRupiah(acc.inflow)})
                                                                        </div>
                                                                        {accInRows.map((row) => (
                                                                            <div key={row.label} className="flex items-center justify-between gap-2 text-slate-600">
                                                                                <span>{row.label}</span>
                                                                                <strong className={row.cls}>{formatRupiah(row.val)}</strong>
                                                                            </div>
                                                                        ))}
                                                                    </div>
                                                                )}

                                                                {accOutRows.length > 0 && (
                                                                    <div className={`space-y-0.5 ${acc.inflow > 0 ? 'pt-1.5 border-t border-slate-100' : ''}`}>
                                                                        <div className="font-bold text-[10px] uppercase tracking-wide text-rose-700">
                                                                            Rincian Keluar (-{formatRupiah(acc.outflow)})
                                                                        </div>
                                                                        {accOutRows.map((row) => (
                                                                            <div key={row.label} className="flex items-center justify-between gap-2 text-slate-600">
                                                                                <span>{row.label}</span>
                                                                                <strong className={row.cls}>-{formatRupiah(row.val)}</strong>
                                                                            </div>
                                                                        ))}
                                                                    </div>
                                                                )}

                                                                {showObatNetto && (
                                                                    <div className="pt-1.5 border-t border-slate-200/80 space-y-0.5">
                                                                        <div className="flex items-center justify-between gap-2 font-semibold text-slate-700">
                                                                            <span>Obat Netto (Obat − Retur)</span>
                                                                            <strong className="text-emerald-700">{formatRupiah(obatNettoAcc)}</strong>
                                                                        </div>
                                                                        {bankReturCash > 0 && (
                                                                            <>
                                                                                <div className="flex items-center justify-between gap-2 text-[10px] text-rose-600">
                                                                                    <span>Retur via Bank (terhitung di Total Kas)</span>
                                                                                    <strong>-{formatRupiah(bankReturCash)}</strong>
                                                                                </div>
                                                                                <div className="flex items-center justify-between gap-2 pt-0.5 border-t border-dashed border-slate-200 font-bold text-slate-900">
                                                                                    <span>Setara Total Kas Lap. Pembayaran</span>
                                                                                    <span className="text-blue-700">{formatRupiah(setaraTotalKas)}</span>
                                                                                </div>
                                                                            </>
                                                                        )}
                                                                        {acc.account_type !== 'kas_apotek' && Number(acc.retur_counted_as_cash || 0) > 0 && (
                                                                            <div className="text-[10px] text-slate-500">
                                                                                Retur bank {formatRupiah(acc.retur_counted_as_cash)} di Lap. Pembayaran ikut memotong Total Kas.
                                                                            </div>
                                                                        )}
                                                                    </div>
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                );
                                            })()}

                                            <div className="finance-account-balance flex items-center justify-between text-[10px] text-slate-400 pt-0.5">
                                                <div>
                                                    <span>{kasBankSummary.closingDateLabel ? `Saldo (${kasBankSummary.closingDateLabel}):` : 'Saldo Buku:'}</span>
                                                    <strong className={`font-semibold ${(acc.closing_balance ?? acc.balance) < 0 ? 'text-rose-700' : 'text-slate-900'}`}>{formatRupiah(acc.closing_balance ?? acc.balance)}</strong>
                                                    {kasBankSummary.openingDateLabel && (
                                                        <div className="text-[11px] text-slate-500 mt-1 tabular-nums">
                                                            Sblm ({kasBankSummary.openingDateLabel}):{' '}
                                                            <span className="font-semibold text-slate-700">
                                                                {formatRupiah(acc.opening_balance ?? 0)}
                                                            </span>
                                                        </div>
                                                    )}
                                                </div>
                                                <span className="font-medium text-slate-500">{acc.txCount} Mutasi ({monthLabel})</span>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>

                    {/* Panel Kanan (4 cols): Rasio Arus Kas Donut / Ring Graph */}
                    <div className="finance-cash-panel xl:col-span-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-xs space-y-5">
                        <div>
                            <h3 className="font-bold text-slate-900 text-sm flex items-center gap-2 border-b border-slate-100 pb-4">
                                <PieChart className="w-4 h-4 text-emerald-600" />
                                Perbandingan Arus Kas ({monthLabel})
                            </h3>

                            <div className="mt-5">
                                <CashFlowChart incoming={kasBankSummary.totalMasuk} outgoing={kasBankSummary.totalKeluar} compact />
                                <div className="mt-4 text-sm text-slate-600">Arus kas bersih ({monthLabel})
                                    <strong className={`block mt-1 text-lg ${kasBankSummary.netCashflow >= 0 ? 'text-emerald-700' : 'text-rose-700'}`}>{formatRupiah(kasBankSummary.netCashflow)}</strong>
                                </div>
                            </div>
                        </div>


                    </div>
                </div>

                {/* 3. TABEL MUTASI TRANSAKSI KAS & BANK */}
                <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden space-y-4">
                    <div className="p-5 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div>
                            <div className="flex items-center gap-2.5 flex-wrap">
                                <h3 className="font-bold text-slate-900 text-sm">
                                    Buku Mutasi Kas & Bank
                                </h3>
                                {/* Quick Month Switcher Pill */}
                                <div className="inline-flex items-center bg-slate-100 p-0.5 rounded-xl border border-slate-200">
                                    <button
                                        type="button"
                                        onClick={handlePrevMonth}
                                        className="p-1 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-white transition"
                                        title="Bulan Sebelumnya"
                                    >
                                        <ChevronLeft className="w-3.5 h-3.5" />
                                    </button>
                                    <span className="px-2 text-xs font-bold text-blue-900">
                                        {monthLabel}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={handleNextMonth}
                                        className="p-1 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-white transition"
                                        title="Bulan Berikutnya"
                                    >
                                        <ChevronRight className="w-3.5 h-3.5" />
                                    </button>
                                </div>
                                <span className="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">
                                    {totalMutasiCount} Baris
                                </span>
                            </div>
                            <p className="text-xs text-slate-400 mt-0.5">
                                {selectedKasBankFilter === 'all'
                                    ? `Menampilkan riwayat transaksi seluruh rekening kas & bank ${startDate && endDate ? `rentang ${startDate.split('-').reverse().join('/')} s/d ${endDate.split('-').reverse().join('/')}` : `periode ${monthLabel}`}.`
                                    : `Menampilkan mutasi akun: ${kasBankAccounts.find(a => String(a.id) === String(selectedKasBankFilter))?.name || 'Rekening'} ${startDate && endDate ? `rentang ${startDate.split('-').reverse().join('/')} s/d ${endDate.split('-').reverse().join('/')}` : `periode ${monthLabel}`}.`
                                }
                            </p>
                            {activeBalanceSummary && (
                                <p className="mt-1 text-xs text-slate-500 tabular-nums">
                                    Saldo {activeBalanceSummary.label}:{' '}
                                    <span className="text-slate-600 font-medium">{kasBankSummary.openingDateLabel}</span>{' '}
                                    <strong className="font-semibold text-slate-800">{formatRupiah(activeBalanceSummary.opening)}</strong>
                                    {' → '}
                                    <span className="text-slate-600 font-medium">{kasBankSummary.closingDateLabel}</span>{' '}
                                    <strong className={`font-bold ${activeBalanceSummary.closing < 0 ? 'text-rose-700' : 'text-emerald-700'}`}>
                                        {formatRupiah(activeBalanceSummary.closing)}
                                    </strong>
                                </p>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            {/* Filter Rekening Kas & Bank */}
                            <select
                                aria-label="Filter rekening kas atau bank"
                                value={selectedKasBankFilter}
                                onChange={(e) => {
                                    const nextAccount = e.target.value;
                                    setSelectedKasBankFilter(nextAccount);
                                    setMutasiCurrentPage(1);
                                    applyFilters({ account_id: nextAccount, page: 1 });
                                }}
                                className="px-3 py-1.5 text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl text-slate-700 hover:bg-white focus:outline-hidden focus:ring-2 focus:ring-blue-500 cursor-pointer max-w-[210px]"
                            >
                                <option value="all">Semua Rekening ({kasBankAccounts.length})</option>
                                {kasBankAccounts.map((acc) => (
                                    <option key={acc.id} value={String(acc.id)}>
                                        {acc.name}
                                    </option>
                                ))}
                            </select>

                            {/* Direction Pills */}
                            <div className="flex items-center bg-slate-100 p-1 rounded-xl text-xs font-semibold text-slate-600">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setMutasiTypeFilter('all');
                                        setMutasiCurrentPage(1);
                                        applyFilters({ direction: 'all', page: 1 });
                                    }}
                                    className={`px-3 py-1.5 rounded-lg transition ${mutasiTypeFilter === 'all' ? 'bg-white text-slate-900 shadow-xs' : 'hover:text-slate-900'}`}
                                >
                                    Semua
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setMutasiTypeFilter('IN');
                                        setMutasiCurrentPage(1);
                                        applyFilters({ direction: 'IN', page: 1 });
                                    }}
                                    className={`px-3 py-1.5 rounded-lg transition flex items-center gap-1 ${mutasiTypeFilter === 'IN' ? 'bg-emerald-600 text-white shadow-xs' : 'hover:text-emerald-700 text-emerald-700'}`}
                                >
                                    <ArrowDownLeft className="w-3.5 h-3.5" />
                                    Masuk (Debit)
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setMutasiTypeFilter('OUT');
                                        setMutasiCurrentPage(1);
                                        applyFilters({ direction: 'OUT', page: 1 });
                                    }}
                                    className={`px-3 py-1.5 rounded-lg transition flex items-center gap-1 ${mutasiTypeFilter === 'OUT' ? 'bg-rose-600 text-white shadow-xs' : 'hover:text-rose-700 text-rose-700'}`}
                                >
                                    <ArrowUpRight className="w-3.5 h-3.5" />
                                    Keluar (Kredit)
                                </button>
                            </div>

                            {/* Filter Rentang Tanggal Spesifik */}
                            <div className="flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1 text-xs">
                                <Calendar className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                <input
                                    type="date"
                                    value={startDate}
                                    onChange={(e) => handleDateRangeChange(e.target.value, endDate)}
                                    className="px-1 py-0.5 text-xs bg-transparent border-0 text-slate-700 font-medium focus:outline-none focus:ring-0 cursor-pointer"
                                    title="Tanggal Mulai"
                                />
                                <span className="text-slate-400 font-medium text-[11px]">s/d</span>
                                <input
                                    type="date"
                                    value={endDate}
                                    onChange={(e) => handleDateRangeChange(startDate, e.target.value)}
                                    className="px-1 py-0.5 text-xs bg-transparent border-0 text-slate-700 font-medium focus:outline-none focus:ring-0 cursor-pointer"
                                    title="Tanggal Akhir"
                                />
                                {(startDate || endDate) && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setStartDate('');
                                            setEndDate('');
                                            setMutasiCurrentPage(1);
                                            applyFilters({ start_date: '', end_date: '', page: 1 });
                                        }}
                                        className="text-slate-400 hover:text-red-500 transition p-0.5"
                                        title="Hapus Filter Tanggal"
                                    >
                                        <X className="w-3.5 h-3.5" />
                                    </button>
                                )}
                            </div>

                            {/* Search Box Mutasi */}
                            <div className="relative">
                                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={mutasiSearchQuery}
                                    onChange={(e) => {
                                        setMutasiSearchQuery(e.target.value);
                                        setMutasiCurrentPage(1);
                                    }}
                                    placeholder="Cari no. bukti, pihak, catatan..."
                                    className="pl-8 pr-8 py-1.5 text-xs rounded-xl border border-slate-200 focus:outline-hidden focus:ring-2 focus:ring-blue-500 w-52 bg-slate-50 focus:bg-white"
                                />
                                {mutasiSearchQuery && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            lastAppliedSearchRef.current = '';
                                            setMutasiSearchQuery('');
                                            setMutasiCurrentPage(1);
                                            applyFilters({ search: '', page: 1 });
                                        }}
                                        className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                    >
                                        <X className="w-3.5 h-3.5" />
                                    </button>
                                )}
                            </div>

                            {/* Tombol Export Excel */}
                            <a
                                href={exportUrl}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 rounded-xl text-xs font-semibold transition shadow-2xs cursor-pointer"
                                title="Export data Buku Mutasi Kas & Bank ke Excel (.xlsx)"
                            >
                                <FileSpreadsheet className="w-3.5 h-3.5 text-emerald-600" />
                                <span>Export Excel</span>
                            </a>

                            {/* Reset Filter Button */}
                            {(selectedKasBankFilter !== 'all' || mutasiTypeFilter !== 'all' || mutasiSearchQuery || startDate || endDate || hideJasaPassthrough) && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        lastAppliedSearchRef.current = '';
                                        setSelectedKasBankFilter('all');
                                        setMutasiTypeFilter('all');
                                        setMutasiSearchQuery('');
                                        setStartDate('');
                                        setEndDate('');
                                        setHideJasaPassthrough(false);
                                        setMutasiCurrentPage(1);
                                        applyFilters({ account_id: 'all', direction: 'all', search: '', start_date: '', end_date: '', hide_jasa_passthrough: false, page: 1 });
                                    }}
                                    className="px-2.5 py-1.5 text-xs text-slate-500 hover:text-red-600 hover:bg-red-50 rounded-xl transition"
                                    title="Reset Semua Filter"
                                >
                                    <X className="w-4 h-4" />
                                </button>
                            )}
                        </div>
                    </div>

                    {hideJasaPassthrough && (
                        <div className="px-5 py-2.5 bg-amber-50 border-b border-amber-200/70 flex flex-wrap items-center justify-between gap-2 text-xs text-amber-900">
                            <span className="flex items-center gap-1.5 font-medium">
                                <EyeOff className="w-3.5 h-3.5 text-amber-700 shrink-0" />
                                Baris keluar penyerahan Jasa dari Kas Apotek (numpang lewat) sedang disembunyikan dari tabel &amp; export. Saldo rekening di atas tetap mencerminkan saldo kas &amp; bank sebenarnya.
                            </span>
                            <button
                                type="button"
                                onClick={() => {
                                    setHideJasaPassthrough(false);
                                    setMutasiCurrentPage(1);
                                    applyFilters({ hide_jasa_passthrough: false, page: 1 });
                                }}
                                className="font-semibold text-amber-800 underline hover:text-amber-950 cursor-pointer"
                            >
                                Tampilkan Semua Baris
                            </button>
                        </div>
                    )}

                    {/* Table Mutasi */}
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="bg-[#F8FAFC] border-b border-slate-200 text-slate-600 font-semibold">
                                <tr>
                                    <th className="px-4 py-3.5">Tanggal</th>
                                    <th className="px-4 py-3.5">No. Dokumen / Bukti</th>
                                    <th className="px-4 py-3.5">Rekening Kas/Bank</th>
                                    <th className="px-4 py-3.5">Kategori Transaksi</th>
                                    <th className="px-4 py-3.5">Pihak Terkait</th>
                                    <th className="px-4 py-3.5">Deskripsi / Catatan</th>
                                    <th className="px-4 py-3.5 text-right">Debit (Masuk)</th>
                                    <th className="px-4 py-3.5 text-right">Kredit (Keluar)</th>
                                    <th className="px-4 py-3.5 text-center">Petugas</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {paginatedMutasi.length > 0 ? (
                                    paginatedMutasi.map((item) => (
                                        <tr key={item.id} className="hover:bg-slate-50/70 transition">
                                            <td className="px-4 py-3 font-medium text-slate-700 whitespace-nowrap">
                                                {item.date}
                                            </td>
                                            <td className="px-4 py-3 font-semibold text-slate-900 whitespace-nowrap">
                                                <span className="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-medium border border-slate-200/70">
                                                    {item.document_no}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <div className="font-bold text-slate-800 flex items-center gap-1.5">
                                                    <Landmark className="w-3.5 h-3.5 text-blue-600" />
                                                    <span>{item.account_name}</span>
                                                </div>
                                                <div className="text-[10px] text-slate-500 font-medium">
                                                    {item.account_code}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <TransactionCategory type={item.category_type} />
                                            </td>
                                            <td className="px-4 py-3 font-medium text-slate-800">
                                                {item.party}
                                            </td>
                                            <td className="px-4 py-3 text-slate-600 max-w-md whitespace-normal leading-snug" title={item.description}>
                                                {item.description}
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                {item.direction === 'IN' ? (
                                                    <span className="font-bold text-emerald-600 inline-flex items-center justify-end gap-1">
                                                        <ArrowDownLeft className="w-3 h-3" />
                                                        +{formatRupiah(item.amount)}
                                                    </span>
                                                ) : item.direction === 'OPENING' ? (
                                                    <span className="font-bold text-indigo-600 inline-flex items-center justify-end gap-1">
                                                        {formatRupiah(item.amount)} <span className="text-[10px]">Saldo awal</span>
                                                    </span>
                                                ) : (
                                                    <span className="text-slate-300">-</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                {item.direction === 'OUT' ? (
                                                    <span className="font-bold text-rose-600 inline-flex items-center justify-end gap-1">
                                                        <ArrowUpRight className="w-3 h-3" />
                                                        -{formatRupiah(item.amount)}
                                                    </span>
                                                ) : (
                                                    <span className="text-slate-300">-</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-center text-slate-400 text-[11px] whitespace-nowrap">
                                                {item.user}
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
                                                    Belum ada riwayat mutasi transaksi kas & bank yang sesuai filter.
                                                </div>
                                                <div className="text-[11px] text-slate-400">
                                                    Transaksi pembayaran hutang, pembelian tunai, atau penerimaan piutang akan otomatis tercatat di sini.
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination Mutasi */}
                    <div className="p-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
                        <div className="flex items-center gap-3 text-slate-500">
                            <span>
                                Menampilkan <strong>{mutasiFrom}</strong> - <strong>{mutasiTo}</strong> dari <strong>{totalMutasiCount}</strong> Transaksi
                            </span>
                            <span className="hidden sm:inline text-slate-300">|</span>
                            <div className="flex items-center gap-1.5">
                                <span>Per hal:</span>
                                <select
                                    value={mutasiPerPage}
                                    onChange={(e) => {
                                        const pp = Number(e.target.value);
                                        setMutasiPerPage(pp);
                                        applyFilters({ per_page: pp, page: 1 });
                                    }}
                                    className="px-2 py-1 bg-slate-50 border border-slate-200 rounded-lg text-xs text-slate-700 font-medium focus:outline-none focus:ring-1 focus:ring-blue-500"
                                >
                                    <option value="25">25 baris</option>
                                    <option value="50">50 baris</option>
                                    <option value="100">100 baris</option>
                                </select>
                            </div>
                        </div>

                        {totalMutasiPages > 1 && (
                            <div className="flex items-center gap-1">
                                <button
                                    type="button"
                                    onClick={() => handlePageChange(Math.max(currentMutasiPage - 1, 1))}
                                    disabled={currentMutasiPage <= 1}
                                    className="px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 disabled:opacity-30 disabled:cursor-not-allowed transition"
                                >
                                    Sebelumnya
                                </button>
                                {isServerPaginated && mutasiKasBank?.links && mutasiKasBank.links.length > 3 ? (
                                    mutasiKasBank.links.slice(1, -1).map((link, i) => {
                                        const isPageNumber = !isNaN(Number(link.label));
                                        if (!isPageNumber && link.label !== '...') return null;
                                        return (
                                            <button
                                                key={i}
                                                disabled={!link.url || link.active}
                                                onClick={() => link.url && router.get(link.url, {}, { preserveState: true, preserveScroll: true })}
                                                className={`min-w-8 h-8 px-2 rounded-lg font-medium transition text-xs flex items-center justify-center ${link.active
                                                    ? 'bg-blue-600 text-white font-bold shadow-xs'
                                                    : link.url
                                                        ? 'border border-slate-200 text-slate-700 hover:bg-slate-50'
                                                        : 'text-slate-400 cursor-default'
                                                    }`}
                                                dangerouslySetInnerHTML={{ __html: link.label }}
                                            />
                                        );
                                    })
                                ) : (
                                    <span className="px-3 py-1 font-semibold text-slate-700">
                                        {currentMutasiPage} / {totalMutasiPages}
                                    </span>
                                )}
                                <button
                                    type="button"
                                    onClick={() => handlePageChange(Math.min(currentMutasiPage + 1, totalMutasiPages))}
                                    disabled={currentMutasiPage >= totalMutasiPages}
                                    className="px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 disabled:opacity-30 disabled:cursor-not-allowed transition"
                                >
                                    Selanjutnya
                                </button>
                            </div>
                        )}
                    </div>
                </div>

            </div>

            {isBackfillModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
                    <form onSubmit={submitBackfill} className="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                        <div className="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                            <div>
                                <h3 className="text-base font-bold text-slate-900">Catat Penjualan Tunai Lama</h3>
                                <p className="mt-0.5 text-[11px] text-slate-500">Melengkapi mutasi yang belum tercatat untuk cabang ini.</p>
                            </div>
                            <button type="button" onClick={() => setIsBackfillModalOpen(false)} className="rounded-lg p-1 text-slate-400 hover:bg-slate-100" aria-label="Tutup modal"><X className="h-5 w-5" /></button>
                        </div>
                        <div className="grid gap-3 p-5">
                            <label className="text-xs font-semibold text-slate-600">Dari tanggal<input required type="date" max={backfillForm.to_date || localToday()} value={backfillForm.from_date} onChange={(event) => setBackfillForm({ ...backfillForm, from_date: event.target.value })} className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal" /></label>
                            <label className="text-xs font-semibold text-slate-600">Sampai tanggal<input required type="date" min={backfillForm.from_date || undefined} max={localToday()} value={backfillForm.to_date} onChange={(event) => setBackfillForm({ ...backfillForm, to_date: event.target.value })} className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal" /></label>
                            <div className="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-3 text-[11px] leading-relaxed text-amber-800">
                                Hanya transaksi penjualan berstatus selesai dengan metode Cash yang dicatat. Transaksi yang sudah memiliki mutasi akan dilewati. Jika tanggal transaksi sebelum tanggal saldo awal, saldo aktual tidak berubah.
                            </div>
                        </div>
                        <div className="flex justify-end gap-2 border-t border-slate-100 px-5 py-4">
                            <button type="button" onClick={() => setIsBackfillModalOpen(false)} className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600">Batal</button>
                            <button type="submit" disabled={isBackfillingSales || !backfillForm.from_date} className="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2 text-xs font-bold text-white hover:bg-indigo-700 disabled:opacity-50"><History size={15} />{isBackfillingSales ? 'Memproses…' : 'Catat yang Belum Masuk'}</button>
                        </div>
                    </form>
                </div>
            )}

            {isBackfillNonCashModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
                    <form onSubmit={submitBackfillNonCash} className="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                        <div className="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                            <div>
                                <h3 className="text-base font-bold text-slate-900">Catat Transaksi Non-Tunai Lama</h3>
                                <p className="mt-0.5 text-[11px] text-slate-500">Memasukkan QRIS, Debit, dan Transfer lama ke rekening bank cabang ini.</p>
                            </div>
                            <button type="button" onClick={() => setIsBackfillNonCashModalOpen(false)} className="rounded-lg p-1 text-slate-400 hover:bg-slate-100" aria-label="Tutup modal"><X className="h-5 w-5" /></button>
                        </div>
                        <div className="grid gap-3 p-5">
                            <label className="text-xs font-semibold text-slate-600">Dari tanggal<input required type="date" max={backfillNonCashForm.to_date || localToday()} value={backfillNonCashForm.from_date} onChange={(event) => setBackfillNonCashForm({ ...backfillNonCashForm, from_date: event.target.value })} className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal" /></label>
                            <label className="text-xs font-semibold text-slate-600">Sampai tanggal<input required type="date" min={backfillNonCashForm.from_date || undefined} max={localToday()} value={backfillNonCashForm.to_date} onChange={(event) => setBackfillNonCashForm({ ...backfillNonCashForm, to_date: event.target.value })} className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal" /></label>
                            <div className="rounded-xl border border-violet-200 bg-violet-50 px-3.5 py-3 text-[11px] leading-relaxed text-violet-800">
                                Hanya transaksi selesai dengan metode QRIS, Debit, atau Transfer yang belum memiliki mutasi non-tunai yang dicatat. Rekening ditentukan dari nama bank tersimpan di transaksi; bank tersebut harus cocok dengan tepat satu rekening aktif cabang ini. Jika tanggal transaksi sebelum saldo awal, saldo aktual tidak berubah.
                            </div>
                        </div>
                        <div className="flex justify-end gap-2 border-t border-slate-100 px-5 py-4">
                            <button type="button" onClick={() => setIsBackfillNonCashModalOpen(false)} className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600">Batal</button>
                            <button type="submit" disabled={isBackfillingNonCash || !backfillNonCashForm.from_date || !kasBankAccounts.some((account) => account.account_type === 'bank')} className="inline-flex items-center gap-2 rounded-xl bg-violet-600 px-4 py-2 text-xs font-bold text-white hover:bg-violet-700 disabled:opacity-50"><History size={15} />{isBackfillingNonCash ? 'Memproses…' : 'Catat yang Belum Masuk'}</button>
                        </div>
                    </form>
                </div>
            )}

            {isBackfillOngkirModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
                    <form onSubmit={submitBackfillOngkir} className="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                        <div className="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                            <div>
                                <h3 className="text-base font-bold text-slate-900">Sinkronkan Pengeluaran Ongkir Talangan</h3>
                                <p className="mt-0.5 text-[11px] text-slate-500">Mencatat mutasi keluar kategori Ongkir dari Kas Apotek (Drawer).</p>
                            </div>
                            <button type="button" onClick={() => setIsBackfillOngkirModalOpen(false)} className="rounded-lg p-1 text-slate-400 hover:bg-slate-100" aria-label="Tutup modal"><X className="h-5 w-5" /></button>
                        </div>
                        <div className="grid gap-3 p-5">
                            <label className="text-xs font-semibold text-slate-600">Dari tanggal<input required type="date" max={backfillOngkirForm.to_date || localToday()} value={backfillOngkirForm.from_date} onChange={(event) => setBackfillOngkirForm({ ...backfillOngkirForm, from_date: event.target.value })} className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal" /></label>
                            <label className="text-xs font-semibold text-slate-600">Sampai tanggal<input required type="date" min={backfillOngkirForm.from_date || undefined} max={localToday()} value={backfillOngkirForm.to_date} onChange={(event) => setBackfillOngkirForm({ ...backfillOngkirForm, to_date: event.target.value })} className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal" /></label>
                            <div className="rounded-xl border border-orange-200 bg-orange-50 px-3.5 py-3 text-[11px] leading-relaxed text-orange-800">
                                Hanya transaksi selesai dengan ongkir talangan yang belum memiliki mutasi keluar kategori <strong>Ongkir</strong> yang diproses. Mutasi ini mengurangi saldo <strong>Kas Apotek (Drawer)</strong> tanpa masuk ke Biaya Operasional. Transaksi sebelum tanggal Saldo Awal tetap dicatat sebagai riwayat mutasi tanpa mengubah saldo aktual.
                            </div>
                        </div>
                        <div className="flex justify-end gap-2 border-t border-slate-100 px-5 py-4">
                            <button type="button" onClick={() => setIsBackfillOngkirModalOpen(false)} className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600">Batal</button>
                            <button type="submit" disabled={isBackfillingOngkir || !backfillOngkirForm.from_date || !kasBankAccounts.some((account) => account.account_type === 'kas_apotek' || account.code === '1-10001')} className="inline-flex items-center gap-2 rounded-xl bg-orange-600 px-4 py-2 text-xs font-bold text-white hover:bg-orange-700 disabled:opacity-50"><History size={15} />{isBackfillingOngkir ? 'Memproses…' : 'Sinkronkan Ongkir'}</button>
                        </div>
                    </form>
                </div>
            )}

            {isDepositModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
                    <form
                        onSubmit={submitDeposit}
                        onKeyDown={(event) => {
                            if (event.key !== 'Enter' || event.nativeEvent.isComposing) return;
                            const fields = Array.from(event.currentTarget.querySelectorAll('select, input:not([type="hidden"])'))
                                .filter((field) => !field.disabled);
                            const currentIndex = fields.indexOf(event.target);
                            if (currentIndex < 0) return;
                            event.preventDefault();
                            const nextField = fields[currentIndex + 1];
                            if (nextField) nextField.focus();
                            else event.currentTarget.requestSubmit();
                        }}
                        className="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
                    >
                        <div className="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                            <div><h3 className="text-base font-bold text-slate-900">Setor Kasir ke Rekening</h3><p className="mt-0.5 text-[11px] text-slate-500">Saldo Kas Apotek / Drawer berkurang dan saldo rekening tujuan bertambah.</p></div>
                            <button type="button" onClick={() => setIsDepositModalOpen(false)} className="rounded-lg p-1 text-slate-400 hover:bg-slate-100" aria-label="Tutup modal"><X className="h-5 w-5" /></button>
                        </div>
                        <div className="grid gap-3 p-5">
                            <label className="text-xs font-semibold text-slate-600">Rekening tujuan<select required value={depositForm.transfer_account_id} onChange={(e) => setDepositForm({ ...depositForm, transfer_account_id: e.target.value })} className="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal"><option value="">Pilih rekening</option>{kasBankAccounts.filter((account) => account.account_type === 'bank').map((account) => <option key={account.id} value={account.id}>{account.code} · {account.name}</option>)}</select></label>
                            <label className="text-xs font-semibold text-slate-600">Tanggal setoran<input required type="date" max={localToday()} value={depositForm.payment_date} onChange={(e) => setDepositForm({ ...depositForm, payment_date: e.target.value })} className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal" /></label>
                            <label className="text-xs font-semibold text-slate-600">Nominal (Rupiah)<input required type="text" inputMode="decimal" value={depositForm.amount} onChange={(e) => setDepositForm({ ...depositForm, amount: formatDepositAmount(e.target.value) })} placeholder="Contoh: 500.000" className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal" /></label>
                            <label className="text-xs font-semibold text-slate-600">No. bukti (opsional)<input value={depositForm.reference_number} onChange={(e) => setDepositForm({ ...depositForm, reference_number: e.target.value })} placeholder="Opsional, contoh: TRF-20261012-001" className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal placeholder:text-slate-400" /></label>
                            <label className="text-xs font-semibold text-slate-600">Catatan<input value={depositForm.notes} onChange={(e) => setDepositForm({ ...depositForm, notes: e.target.value })} className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal" /></label>
                        </div>
                        <div className="flex justify-end gap-2 border-t border-slate-100 px-5 py-4"><button type="button" onClick={() => setIsDepositModalOpen(false)} className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600">Batal</button><button type="submit" disabled={isSavingDeposit || !kasBankAccounts.some((account) => account.account_type === 'bank')} className="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700 disabled:opacity-50">{isSavingDeposit ? 'Menyimpan…' : 'Catat Setoran'}</button></div>
                    </form>
                </div>
            )}

            {/* MODAL TARIK TUNAI KE KAS APOTEK */}
            {isWithdrawModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
                    <form
                        onSubmit={submitWithdraw}
                        onKeyDown={(event) => {
                            if (event.key !== 'Enter' || event.nativeEvent.isComposing) return;
                            const fields = Array.from(event.currentTarget.querySelectorAll('select, input:not([type="hidden"])'))
                                .filter((field) => !field.disabled);
                            const currentIndex = fields.indexOf(event.target);
                            if (currentIndex < 0) return;
                            event.preventDefault();
                            const nextField = fields[currentIndex + 1];
                            if (nextField) nextField.focus();
                            else event.currentTarget.requestSubmit();
                        }}
                        className="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl animate-in fade-in duration-150"
                    >
                        <div className="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                            <div>
                                <h3 className="text-base font-bold text-slate-900 flex items-center gap-2">
                                    <ArrowDownLeft className="w-5 h-5 text-amber-600" />
                                    Tarik Tunai ke Kas Apotek
                                </h3>
                                <p className="mt-0.5 text-[11px] text-slate-500">
                                    Saldo rekening bank berkurang dan saldo Kas Apotek / Drawer (laci kasir) bertambah.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsWithdrawModalOpen(false)}
                                className="rounded-lg p-1 text-slate-400 hover:bg-slate-100"
                                aria-label="Tutup modal"
                            >
                                <X className="h-5 w-5" />
                            </button>
                        </div>
                        <div className="grid gap-3 p-5">
                            <div className="rounded-xl border border-amber-200 bg-amber-50/70 p-3 text-xs text-amber-800 leading-relaxed">
                                💡 <strong>Tarik Tunai</strong> memindahkan dana dari rekening bank ke kas fisik laci kasir (Kas Apotek). Saldo bank berkurang, saldo kas bertambah.
                            </div>
                            <label className="text-xs font-semibold text-slate-600">
                                Rekening Bank (Sumber Dana)
                                <select
                                    required
                                    value={withdrawForm.account_id}
                                    onChange={(e) => setWithdrawForm({ ...withdrawForm, account_id: e.target.value })}
                                    className="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal focus:ring-2 focus:ring-amber-500"
                                >
                                    <option value="">Pilih rekening bank sumber</option>
                                    {kasBankAccounts.filter((account) => account.account_type === 'bank').map((account) => (
                                        <option key={account.id} value={account.id}>
                                            {account.code} · {account.name} (Saldo: {formatRupiah(account.balance ?? 0)})
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-xs font-semibold text-slate-600">
                                Tanggal Penarikan
                                <input
                                    required
                                    type="date"
                                    max={localToday()}
                                    value={withdrawForm.payment_date}
                                    onChange={(e) => setWithdrawForm({ ...withdrawForm, payment_date: e.target.value })}
                                    className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal focus:ring-2 focus:ring-amber-500"
                                />
                            </label>
                            <label className="text-xs font-semibold text-slate-600">
                                Nominal Penarikan (Rupiah)
                                <input
                                    required
                                    type="text"
                                    inputMode="decimal"
                                    value={withdrawForm.amount}
                                    onChange={(e) => setWithdrawForm({ ...withdrawForm, amount: formatDepositAmount(e.target.value) })}
                                    placeholder="Contoh: 1.000.000"
                                    className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal focus:ring-2 focus:ring-amber-500"
                                />
                            </label>
                            <label className="text-xs font-semibold text-slate-600">
                                No. Bukti / Slip / Ref (opsional)
                                <input
                                    value={withdrawForm.reference_number}
                                    onChange={(e) => setWithdrawForm({ ...withdrawForm, reference_number: e.target.value })}
                                    placeholder="Opsional, contoh: ATM-20261108-001 / Slip Tarik"
                                    className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal placeholder:text-slate-400 focus:ring-2 focus:ring-amber-500"
                                />
                            </label>
                            <label className="text-xs font-semibold text-slate-600">
                                Catatan
                                <input
                                    value={withdrawForm.notes}
                                    onChange={(e) => setWithdrawForm({ ...withdrawForm, notes: e.target.value })}
                                    placeholder="Keterangan penarikan tunai"
                                    className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal focus:ring-2 focus:ring-amber-500"
                                />
                            </label>
                        </div>
                        <div className="flex justify-end gap-2 border-t border-slate-100 px-5 py-4">
                            <button
                                type="button"
                                onClick={() => setIsWithdrawModalOpen(false)}
                                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={isSavingWithdraw || !kasBankAccounts.some((account) => account.account_type === 'bank')}
                                className="inline-flex items-center gap-1.5 rounded-xl bg-amber-600 px-4 py-2 text-xs font-bold text-white hover:bg-amber-700 transition disabled:opacity-50 shadow-sm"
                            >
                                <ArrowDownLeft className="w-4 h-4" />
                                {isSavingWithdraw ? 'Menyimpan…' : 'Catat Tarik Tunai'}
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {/* MODAL TRANSFER ANTAR BANK */}
            {isTransferBankModalOpen && (() => {
                const bankList = kasBankAccounts.filter((account) => account.account_type === 'bank');
                const sourceBank = bankList.find((account) => String(account.id) === String(transferBankForm.account_id));
                const targetBank = bankList.find((account) => String(account.id) === String(transferBankForm.transfer_account_id));
                const parsedAmount = Number(parseDepositAmount(transferBankForm.amount));
                const validAmount = Number.isFinite(parsedAmount) && parsedAmount > 0 ? parsedAmount : 0;
                const isSameAccount = sourceBank && targetBank && String(sourceBank.id) === String(targetBank.id);
                const isOverSourceBalance = sourceBank && validAmount > Number(sourceBank.balance || 0);

                return (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4 overflow-y-auto">
                        <form
                            onSubmit={submitTransferBank}
                            onKeyDown={(event) => {
                                if (event.key !== 'Enter' || event.nativeEvent.isComposing) return;
                                const fields = Array.from(event.currentTarget.querySelectorAll('select, input:not([type="hidden"])'))
                                    .filter((field) => !field.disabled);
                                const currentIndex = fields.indexOf(event.target);
                                if (currentIndex < 0) return;
                                event.preventDefault();
                                const nextField = fields[currentIndex + 1];
                                if (nextField) nextField.focus();
                                else event.currentTarget.requestSubmit();
                            }}
                            className="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl animate-in fade-in duration-150"
                        >
                            <div className="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                                <div>
                                    <h3 className="text-base font-bold text-slate-900 flex items-center gap-2">
                                        <ArrowLeftRight className="w-5 h-5 text-cyan-600" />
                                        Transfer Antar Bank
                                    </h3>
                                    <p className="mt-0.5 text-[11px] text-slate-500">
                                        Pindahkan dana dari satu rekening bank ke rekening bank lain tanpa mengubah Laba Rekap Cashflow.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setIsTransferBankModalOpen(false)}
                                    className="rounded-lg p-1 text-slate-400 hover:bg-slate-100"
                                    aria-label="Tutup modal"
                                >
                                    <X className="h-5 w-5" />
                                </button>
                            </div>

                            <div className="grid gap-3 p-5">
                                {bankList.length < 2 && (
                                    <div className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                                        Minimal dibutuhkan <strong>2 rekening bank aktif</strong> untuk mencatat transfer antar bank.
                                    </div>
                                )}

                                <div className="grid gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                                    <label className="text-xs font-semibold text-slate-600">
                                        Rekening Bank Asal (Sumber Dana)
                                        <select
                                            required
                                            value={transferBankForm.account_id}
                                            onChange={(e) => {
                                                const nextSourceId = e.target.value;
                                                setTransferBankForm((prev) => {
                                                    let nextTargetId = prev.transfer_account_id;
                                                    if (String(nextTargetId) === String(nextSourceId)) {
                                                        const alt = bankList.find((acc) => String(acc.id) !== String(nextSourceId));
                                                        nextTargetId = alt ? String(alt.id) : '';
                                                    }
                                                    return {
                                                        ...prev,
                                                        account_id: nextSourceId,
                                                        transfer_account_id: nextTargetId,
                                                    };
                                                });
                                            }}
                                            className="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal focus:ring-2 focus:ring-cyan-500"
                                        >
                                            <option value="">Pilih rekening bank asal</option>
                                            {bankList.map((account) => (
                                                <option key={account.id} value={account.id}>
                                                    {account.code} · {account.name} (Saldo: {formatRupiah(account.balance ?? 0)})
                                                </option>
                                            ))}
                                        </select>
                                    </label>

                                    <div className="flex justify-center">
                                        <button
                                            type="button"
                                            onClick={swapTransferBankAccounts}
                                            disabled={!transferBankForm.account_id || !transferBankForm.transfer_account_id}
                                            className="inline-flex items-center gap-1.5 rounded-lg border border-cyan-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-cyan-700 hover:bg-cyan-50 disabled:opacity-40 transition"
                                            title="Tukar Bank Asal dan Bank Tujuan"
                                        >
                                            <ArrowLeftRight className="w-3.5 h-3.5" />
                                            <span>Tukar Bank Asal &amp; Tujuan</span>
                                        </button>
                                    </div>

                                    <label className="text-xs font-semibold text-slate-600">
                                        Rekening Bank Tujuan (Penerima)
                                        <select
                                            required
                                            value={transferBankForm.transfer_account_id}
                                            onChange={(e) => setTransferBankForm({ ...transferBankForm, transfer_account_id: e.target.value })}
                                            className="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal focus:ring-2 focus:ring-cyan-500"
                                        >
                                            <option value="">Pilih rekening bank tujuan</option>
                                            {bankList
                                                .filter((account) => String(account.id) !== String(transferBankForm.account_id))
                                                .map((account) => (
                                                    <option key={account.id} value={account.id}>
                                                        {account.code} · {account.name} (Saldo: {formatRupiah(account.balance ?? 0)})
                                                    </option>
                                                ))}
                                        </select>
                                    </label>
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <label className="text-xs font-semibold text-slate-600">
                                        Tanggal Transfer
                                        <input
                                            required
                                            type="date"
                                            max={localToday()}
                                            value={transferBankForm.payment_date}
                                            onChange={(e) => setTransferBankForm({ ...transferBankForm, payment_date: e.target.value })}
                                            className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal focus:ring-2 focus:ring-cyan-500"
                                        />
                                    </label>
                                    <label className="text-xs font-semibold text-slate-600">
                                        Nominal Transfer (Rupiah)
                                        <input
                                            required
                                            type="text"
                                            inputMode="decimal"
                                            value={transferBankForm.amount}
                                            onPaste={(e) => {
                                                const pasted = e.clipboardData?.getData('text') ?? '';
                                                if (!pasted) return;
                                                e.preventDefault();
                                                setTransferBankForm((prev) => ({
                                                    ...prev,
                                                    amount: normalizePastedMoneyString(pasted),
                                                }));
                                            }}
                                            onChange={(e) => setTransferBankForm({ ...transferBankForm, amount: formatDepositAmount(e.target.value) })}
                                            placeholder="Contoh: 5.000.000"
                                            className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-semibold focus:ring-2 focus:ring-cyan-500"
                                        />
                                    </label>
                                </div>

                                {sourceBank && targetBank && validAmount > 0 && (
                                    <div className="rounded-xl border border-cyan-200 bg-cyan-50/70 p-3 text-xs space-y-1.5">
                                        <div className="flex items-center justify-between text-slate-700">
                                            <span>{sourceBank.name} (Keluar):</span>
                                            <span className="font-bold text-rose-700">
                                                {formatRupiah(sourceBank.balance ?? 0)} → {formatRupiah(Number(sourceBank.balance || 0) - validAmount)}
                                            </span>
                                        </div>
                                        <div className="flex items-center justify-between text-slate-700">
                                            <span>{targetBank.name} (Masuk):</span>
                                            <span className="font-bold text-emerald-700">
                                                {formatRupiah(targetBank.balance ?? 0)} → {formatRupiah(Number(targetBank.balance || 0) + validAmount)}
                                            </span>
                                        </div>
                                        {isOverSourceBalance && (
                                            <div className="pt-1 text-[11px] font-medium text-amber-800 border-t border-cyan-200/80">
                                                Catatan: Nominal melebihi saldo buku {sourceBank.name} saat ini. Tetap dapat dicatat jika ini mutasi susulan.
                                            </div>
                                        )}
                                    </div>
                                )}

                                <label className="text-xs font-semibold text-slate-600">
                                    No. Bukti / Ref Transfer (opsional)
                                    <input
                                        value={transferBankForm.reference_number}
                                        onChange={(e) => setTransferBankForm({ ...transferBankForm, reference_number: e.target.value })}
                                        placeholder="Opsional, contoh: TRF-20261201-001 / BIFAST"
                                        className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal placeholder:text-slate-400 focus:ring-2 focus:ring-cyan-500"
                                    />
                                </label>
                                <label className="text-xs font-semibold text-slate-600">
                                    Catatan
                                    <input
                                        value={transferBankForm.notes}
                                        onChange={(e) => setTransferBankForm({ ...transferBankForm, notes: e.target.value })}
                                        placeholder="Keterangan transfer antar bank"
                                        className="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-normal focus:ring-2 focus:ring-cyan-500"
                                    />
                                </label>
                            </div>

                            <div className="flex justify-end gap-2 border-t border-slate-100 px-5 py-4">
                                <button
                                    type="button"
                                    onClick={() => setIsTransferBankModalOpen(false)}
                                    className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    disabled={isSavingTransferBank || bankList.length < 2 || !transferBankForm.account_id || !transferBankForm.transfer_account_id || isSameAccount}
                                    className="inline-flex items-center gap-1.5 rounded-xl bg-cyan-600 px-4 py-2 text-xs font-bold text-white hover:bg-cyan-700 transition disabled:opacity-50 shadow-sm"
                                >
                                    <ArrowLeftRight className="w-4 h-4" />
                                    {isSavingTransferBank ? 'Menyimpan…' : 'Catat Transfer Bank'}
                                </button>
                            </div>
                        </form>
                    </div>
                );
            })()}

            {/* MODAL ATUR SALDO AWAL */}
            {isOpeningModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
                    <div className="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl animate-in fade-in duration-200">
                        <div className="sticky top-0 z-10 flex items-center justify-between border-b border-slate-100 bg-white/95 px-6 py-4 backdrop-blur">
                            <div className="flex items-center gap-3">
                                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-100 text-blue-700">
                                    <Wallet className="h-5 w-5" />
                                </div>
                                <div>
                                    <h3 className="font-bold text-slate-900 text-base">Atur Saldo Awal Kas & Bank</h3>
                                    <p className="mt-0.5 text-[11px] text-slate-500">Hitung mundur Saldo Awal otomatis dari hasil Opname terakhir atau isi manual per rekening.</p>
                                </div>
                            </div>
                            <button type="button" onClick={() => setIsOpeningModalOpen(false)} className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Tutup modal"><X className="h-5 w-5" /></button>
                        </div>

                        <div className="space-y-5 p-5 sm:p-6">
                            {/* Ringkasan Kondisi Rekening */}
                            <div className="overflow-x-auto rounded-xl border border-slate-200">
                                <table className="w-full min-w-[720px] text-left text-xs">
                                    <thead className="bg-slate-50 text-slate-500">
                                        <tr>
                                            <th className="px-4 py-3">Rekening</th>
                                            <th className="px-4 py-3 text-right">Saldo Awal Tercatat</th>
                                            <th className="px-4 py-3 text-right">Opname Terakhir</th>
                                            <th className="px-4 py-3 text-right">Saldo Awal {monthLabel}</th>
                                            <th className="px-4 py-3 text-right">Saldo Buku</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {kasBankAccounts.map((account) => {
                                            const opening = openingBalances[account.id];
                                            const opname = latestOpnames[account.id];
                                            return (
                                                <tr key={account.id} className={openingModalTab === 'manual' && String(openingForm.account_id) === String(account.id) ? 'bg-indigo-50/50' : 'hover:bg-slate-50/60'}>
                                                    <td className="px-4 py-3">
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                chooseOpeningAccount(String(account.id));
                                                                setOpeningModalTab('manual');
                                                            }}
                                                            className="text-left font-semibold text-slate-800 hover:text-indigo-700"
                                                        >
                                                            {account.name}
                                                        </button>
                                                        <div className="mt-0.5 text-[10px] text-slate-400">
                                                            {account.code} · {opening?.payment_date ? `saldo awal per ${opening.payment_date}` : 'saldo awal belum diatur'}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 text-right">
                                                        {opening ? formatRupiah(opening.amount) : <span className="text-slate-400">—</span>}
                                                    </td>
                                                    <td className="px-4 py-3 text-right">
                                                        {opname ? (
                                                            <div>
                                                                <div className="font-semibold text-emerald-700">{formatRupiah(opname.real_balance)}</div>
                                                                <div className="text-[10px] text-slate-400">{opname.adjustment_date}</div>
                                                            </div>
                                                        ) : (
                                                            <span className="text-slate-400">—</span>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 text-right">{formatRupiah(monthlyOpeningBalances[account.id] || 0)}</td>
                                                    <td className="px-4 py-3 text-right font-bold text-slate-900">{formatRupiah(account.balance || 0)}</td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Tab Switcher */}
                            <div className="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-3">
                                <button
                                    type="button"
                                    onClick={() => setOpeningModalTab('estimate')}
                                    className={`inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-bold transition ${openingModalTab === 'estimate' ? 'bg-blue-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'}`}
                                >
                                    <Calculator className="h-3.5 w-3.5" />
                                    <span>Hitung Mundur dari Opname (Semua Rekening)</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setOpeningModalTab('manual')}
                                    className={`inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-bold transition ${openingModalTab === 'manual' ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'}`}
                                >
                                    <Edit3 className="h-3.5 w-3.5" />
                                    <span>Input Manual (Per Rekening)</span>
                                </button>
                            </div>

                            {openingModalTab === 'estimate' ? (
                                <form onSubmit={submitBulkOpening} className="space-y-4 rounded-xl border border-blue-100 bg-blue-50/30 p-4 sm:p-5">
                                    <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                                        <div>
                                            <h4 className="text-sm font-bold text-slate-900">Hitung Mundur Saldo Awal dari Hasil Opname</h4>
                                            <p className="mt-1 text-[11px] text-slate-600">
                                                Rumus: <span className="font-semibold text-slate-800">Saldo Awal = Saldo Akhir Acuan − Total Masuk + Total Keluar</span>. Nominal tetap bisa Anda ubah sebelum disimpan.
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-end gap-2.5">
                                            <label className="block text-[11px] font-semibold text-slate-600">
                                                Tanggal Saldo Awal
                                                <input
                                                    type="date"
                                                    required
                                                    max={localToday()}
                                                    value={estimateTargetDate}
                                                    onChange={(e) => {
                                                        const nextDate = e.target.value;
                                                        setEstimateTargetDate(nextDate);
                                                        if (nextDate) {
                                                            fetchOpeningEstimates(nextDate, estimateAnchorMode);
                                                        }
                                                    }}
                                                    className="mt-1 block rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-800"
                                                />
                                            </label>
                                            <label className="block text-[11px] font-semibold text-slate-600">
                                                Acuan Saldo Akhir
                                                <select
                                                    value={estimateAnchorMode}
                                                    onChange={(e) => {
                                                        const nextMode = e.target.value;
                                                        setEstimateAnchorMode(nextMode);
                                                        fetchOpeningEstimates(estimateTargetDate, nextMode);
                                                    }}
                                                    className="mt-1 block rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-800"
                                                >
                                                    <option value="auto">Opname Terakhir (Otomatis)</option>
                                                    <option value="book">Saldo Buku Hari Ini</option>
                                                </select>
                                            </label>
                                            <button
                                                type="button"
                                                disabled={isLoadingEstimate}
                                                onClick={() => fetchOpeningEstimates(estimateTargetDate, estimateAnchorMode)}
                                                className="inline-flex items-center gap-1.5 rounded-xl border border-blue-200 bg-white px-3.5 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50 disabled:opacity-50"
                                            >
                                                <RefreshCw className={`h-3.5 w-3.5 ${isLoadingEstimate ? 'animate-spin' : ''}`} />
                                                <span>{isLoadingEstimate ? 'Menghitung...' : 'Hitung Ulang'}</span>
                                            </button>
                                        </div>
                                    </div>

                                    {estimateError && (
                                        <div className="flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700">
                                            <AlertCircle className="h-4 w-4 shrink-0" />
                                            <span>{estimateError}</span>
                                        </div>
                                    )}

                                    <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                                        <table className="w-full min-w-[780px] text-left text-xs">
                                            <thead className="border-b border-slate-200 bg-slate-50 text-slate-600">
                                                <tr>
                                                    <th className="px-3.5 py-2.5">Rekening</th>
                                                    <th className="px-3.5 py-2.5 text-right">Acuan Saldo Akhir</th>
                                                    <th className="px-3.5 py-2.5 text-right">Total Masuk</th>
                                                    <th className="px-3.5 py-2.5 text-right">Total Keluar</th>
                                                    <th className="px-3.5 py-2.5 w-52">Saldo Awal per {estimateTargetDate || '—'}</th>
                                                    <th className="px-3.5 py-2.5 w-48">Catatan</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100">
                                                {isLoadingEstimate ? (
                                                    <tr>
                                                        <td colSpan={6} className="px-4 py-8 text-center text-xs text-slate-400">
                                                            Menghitung mutasi masuk & keluar untuk semua rekening...
                                                        </td>
                                                    </tr>
                                                ) : estimateRows.length === 0 ? (
                                                    <tr>
                                                        <td colSpan={6} className="px-4 py-8 text-center text-xs text-slate-400">
                                                            Belum ada rekening Kas & Bank yang ditemukan.
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    estimateRows.map((row) => (
                                                        <tr key={row.account_id} className={row.is_negative ? 'bg-amber-50/40' : 'hover:bg-slate-50/50'}>
                                                            <td className="px-3.5 py-2.5">
                                                                <div className="font-bold text-slate-800">{row.account_name}</div>
                                                                <div className="mt-0.5 text-[10px] text-slate-400">
                                                                    {row.account_code}
                                                                    {row.opname_payment_count > 0 ? ` · ${row.opname_payment_count} mutasi opname dalam rentang` : ''}
                                                                </div>
                                                            </td>
                                                            <td className="px-3.5 py-2.5 text-right whitespace-nowrap">
                                                                <div className="font-semibold text-slate-800">{formatRupiah(row.anchor_balance)}</div>
                                                                <div className="mt-0.5 flex items-center justify-end gap-1 text-[10px]">
                                                                    <span className={`rounded px-1.5 py-0.5 font-semibold ${row.anchor_source === 'opname' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}>
                                                                        {row.anchor_source === 'opname' ? 'Opname' : 'Saldo Buku'}
                                                                    </span>
                                                                    <span className="text-slate-400">{row.anchor_date}</span>
                                                                </div>
                                                            </td>
                                                            <td className="px-3.5 py-2.5 text-right whitespace-nowrap text-emerald-700 font-medium">
                                                                +{formatRupiah(row.inflow)}
                                                            </td>
                                                            <td className="px-3.5 py-2.5 text-right whitespace-nowrap text-rose-700 font-medium">
                                                                -{formatRupiah(row.outflow)}
                                                            </td>
                                                            <td className="px-3.5 py-2.5">
                                                                <div className="relative">
                                                                    <span className="absolute left-2.5 top-1/2 -translate-y-1/2 text-[11px] font-semibold text-slate-400">Rp</span>
                                                                    <input
                                                                        type="text"
                                                                        inputMode="decimal"
                                                                        required
                                                                        value={estimateValues[row.account_id] ?? ''}
                                                                        onChange={(e) => setEstimateValues({
                                                                            ...estimateValues,
                                                                            [row.account_id]: formatDepositAmount(e.target.value),
                                                                        })}
                                                                        className="w-full rounded-lg border border-blue-300 bg-white py-1.5 pl-8 pr-2.5 text-xs font-bold text-slate-900 focus:border-blue-500 focus:outline-hidden"
                                                                    />
                                                                </div>
                                                                {row.is_negative && (
                                                                    <div className="mt-1 text-[10px] font-medium text-amber-700">
                                                                        Hasil mentah {formatRupiah(row.raw_estimated_opening)} (diset Rp 0 — cek mutasi keluar yang belum tercatat)
                                                                    </div>
                                                                )}
                                                            </td>
                                                            <td className="px-3.5 py-2.5">
                                                                <input
                                                                    type="text"
                                                                    value={estimateNotesMap[row.account_id] ?? ''}
                                                                    onChange={(e) => setEstimateNotesMap({
                                                                        ...estimateNotesMap,
                                                                        [row.account_id]: e.target.value,
                                                                    })}
                                                                    placeholder="Catatan opsional"
                                                                    className="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-[11px] text-slate-700"
                                                                />
                                                            </td>
                                                        </tr>
                                                    ))
                                                )}
                                            </tbody>
                                        </table>
                                    </div>

                                    <label className="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50/70 p-3 text-xs text-amber-900 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={clearPriorOpname}
                                            onChange={(e) => setClearPriorOpname(e.target.checked)}
                                            className="mt-0.5 h-4 w-4 rounded border-amber-300 text-blue-600 focus:ring-blue-500"
                                        />
                                        <span>
                                            <strong>Bersihkan mutasi PENYESUAIAN SALDO (opname) lama</strong> pada rentang hitung mundur agar saldo akhir tidak terhitung ganda.
                                            <span className="block text-[11px] text-amber-800/80 mt-0.5">
                                                Riwayat audit pada <strong>Log Opname</strong> tetap tersimpan utuh dan tidak dihapus.
                                            </span>
                                        </span>
                                    </label>

                                    <div className="flex flex-col gap-3 border-t border-blue-100 pt-3 sm:flex-row sm:items-center sm:justify-between">
                                        <p className="text-[11px] text-slate-500">
                                            Saldo Awal tidak dicatat sebagai pendapatan dan langsung menyelaraskan Saldo Buku hingga hari ini.
                                        </p>
                                        <button
                                            type="submit"
                                            disabled={isSavingBulkOpening || isLoadingEstimate || estimateRows.length === 0}
                                            className="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-blue-600 px-5 py-2.5 text-xs font-bold text-white hover:bg-blue-700 disabled:opacity-50"
                                        >
                                            <Save size={15} />
                                            <span>{isSavingBulkOpening ? 'Menyimpan…' : `Simpan Semua Saldo Awal (${estimateRows.length})`}</span>
                                        </button>
                                    </div>
                                </form>
                            ) : (
                                <form onSubmit={submitOpening} className="rounded-xl border border-indigo-100 bg-indigo-50/40 p-4 sm:p-5">
                                    <div className="mb-4">
                                        <h4 className="text-sm font-bold text-slate-900">{selectedOpening ? 'Perbarui saldo awal rekening' : 'Isi saldo awal rekening'}</h4>
                                        <p className="mt-1 text-[11px] text-slate-500">Nilai saldo aktual pada tanggal mulai pencatatan. Tidak dicatat sebagai pendapatan.</p>
                                    </div>
                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                        <label className="block text-xs font-semibold text-slate-600">Rekening
                                            <select required value={openingForm.account_id} onChange={(event) => chooseOpeningAccount(event.target.value)} className="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal">
                                                {kasBankAccounts.map((account) => <option key={account.id} value={account.id}>{account.code} · {account.name}</option>)}
                                            </select>
                                        </label>
                                        <label className="block text-xs font-semibold text-slate-600">Tanggal saldo aktual
                                            <input required type="date" max={localToday()} value={openingForm.payment_date} onChange={(event) => setOpeningForm({ ...openingForm, payment_date: event.target.value })} className="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal" />
                                        </label>
                                        <label className="block text-xs font-semibold text-slate-600">Saldo aktual
                                            <input required type="number" min="0" step="0.01" value={openingForm.amount} onChange={(event) => setOpeningForm({ ...openingForm, amount: event.target.value })} placeholder="Contoh: 25000000" className="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal" />
                                        </label>
                                        <label className="block text-xs font-semibold text-slate-600">Catatan
                                            <input value={openingForm.notes} onChange={(event) => setOpeningForm({ ...openingForm, notes: event.target.value })} placeholder="Opsional" className="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal" />
                                        </label>
                                    </div>
                                    <label className="mt-3.5 flex items-start gap-2 rounded-xl border border-indigo-200/80 bg-white/80 p-3 text-xs text-slate-700 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={manualClearPriorOpname}
                                            onChange={(e) => setManualClearPriorOpname(e.target.checked)}
                                            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                        />
                                        <span>
                                            Bersihkan mutasi <strong>PENYESUAIAN SALDO (opname)</strong> setelah tanggal saldo awal untuk rekening ini agar tidak terhitung ganda (Log Opname tetap tersimpan).
                                        </span>
                                    </label>
                                    <div className="mt-4 flex flex-col gap-3 border-t border-indigo-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                                        <p className="text-[11px] text-slate-500">{selectedOpening ? `Saldo awal tersimpan ${formatRupiah(selectedOpening.amount)} per ${selectedOpening.payment_date}.` : 'Saldo awal belum dicatat untuk rekening ini.'}</p>
                                        <button type="submit" disabled={isSavingOpening || kasBankAccounts.length === 0} className="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-indigo-700 disabled:opacity-50"><Save size={15} />{isSavingOpening ? 'Menyimpan…' : selectedOpening ? 'Simpan Perubahan' : 'Simpan Saldo Awal'}</button>
                                    </div>
                                </form>
                            )}
                        </div>
                    </div>
                </div>
            )}

            {/* MODAL TAMBAH / EDIT REKENING KAS & BANK */}
            {isAccountModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
                    <div className="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-lg w-full overflow-hidden animate-in fade-in duration-200">
                        <div className="px-6 py-4 flex items-center justify-between border-b border-slate-100">
                            <div>
                                <h3 className="font-bold text-slate-900 text-base">
                                    {editingAccount ? 'Edit Rekening Kas / Bank' : 'Tambah Rekening Kas / Bank'}
                                </h3>
                                <p className="text-[11px] text-slate-400 mt-0.5">
                                    Rekening khusus pencatatan kas laci, kasir, atau bank operasional apotek.
                                </p>
                            </div>
                            <button
                                onClick={() => {
                                    setIsAccountModalOpen(false);
                                    setEditingAccount(null);
                                }}
                                className="text-slate-400 hover:text-slate-600 p-1 rounded-lg"
                            >
                                <X className="w-5 h-5" />
                            </button>
                        </div>

                        <form onSubmit={handleAccountSubmit} className="p-6 space-y-4 text-xs">
                            <div className="grid grid-cols-2 gap-4">
                                <div>
                                    <label className="block text-slate-700 font-semibold mb-1">
                                        <span className="text-red-500">*</span> Nama Rekening / Kas
                                    </label>
                                    <input
                                        type="text"
                                        placeholder="Contoh: BCA Operasional Apotek"
                                        value={accountForm.name}
                                        onChange={(e) => setAccountForm({ ...accountForm, name: e.target.value })}
                                        required
                                        className="w-full px-3 py-2 bg-white border border-blue-500 ring-2 ring-blue-100 rounded-lg text-xs focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label className="block text-slate-700 font-semibold mb-1">
                                        Nama (EN)
                                    </label>
                                    <input
                                        type="text"
                                        placeholder="Contoh: Operational Bank"
                                        value={accountForm.name_en}
                                        onChange={(e) => setAccountForm({ ...accountForm, name_en: e.target.value })}
                                        className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-blue-500 focus:outline-none"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <label className="block text-slate-700 font-semibold">Jenis Akun
                                    <select value={accountForm.account_type} onChange={(e) => setAccountForm({ ...accountForm, account_type: e.target.value, account_number: e.target.value === 'kas_apotek' ? '' : accountForm.account_number })} className="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs">
                                        <option value="kas_apotek">Kas Apotek</option>
                                        <option value="bank">Rekening Bank</option>
                                    </select>
                                </label>
                                <div className="p-3 bg-blue-50/70 border border-blue-100 rounded-xl flex items-center gap-2 text-blue-700 text-xs">
                                    <HelpCircle className="w-4 h-4 shrink-0 text-blue-600" />
                                    <span>Akun <strong>{accountForm.account_type === 'kas_apotek' ? 'Kas Apotek' : 'Bank'}</strong> ini khusus cabang aktif.</span>
                                </div>
                            </div>

                            <div>
                                <div className="flex items-center justify-between mb-1">
                                    <label className="block text-slate-700 font-semibold">
                                        Kode Akun <span className="text-[11px] font-normal text-slate-400">(Otomatis jika kosong)</span>
                                    </label>
                                    {!editingAccount && (
                                        <span className="text-[10px] text-blue-600 font-medium">
                                            Saran: {getNextCodeForKasBank()}
                                        </span>
                                    )}
                                </div>
                                <input
                                    type="text"
                                    placeholder={`Otomatis (contoh: ${getNextCodeForKasBank()})`}
                                    value={accountForm.code}
                                    onChange={(e) => setAccountForm({ ...accountForm, code: e.target.value })}
                                    className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-blue-500 focus:outline-none"
                                />
                            </div>

                            {accountForm.account_type === 'bank' && <div>
                                <label className="block text-slate-700 font-semibold mb-1">
                                    Nomor Rekening Bank (Opsional)
                                </label>
                                <input
                                    type="text"
                                    placeholder="Contoh: 8271928192 (BCA a/n Apotek)"
                                    value={accountForm.account_number}
                                    onChange={(e) => setAccountForm({ ...accountForm, account_number: e.target.value })}
                                    className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-blue-500 focus:outline-none"
                                />
                            </div>}

                            <div className="pt-4 flex items-center justify-end gap-3 border-t border-slate-100">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setIsAccountModalOpen(false);
                                        setEditingAccount(null);
                                    }}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 border border-slate-200 text-slate-700 rounded-lg text-xs font-semibold hover:bg-slate-50 transition"
                                >
                                    <X className="w-3.5 h-3.5" />
                                    <span>Batal</span>
                                </button>
                                <button
                                    type="submit"
                                    disabled={isSubmittingAccount}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold transition disabled:opacity-50 shadow-sm"
                                >
                                    {editingAccount ? <Check className="w-3.5 h-3.5" /> : <Plus className="w-3.5 h-3.5" />}
                                    <span>
                                        {isSubmittingAccount ? 'Menyimpan...' : editingAccount ? 'Simpan Perubahan' : 'Tambah Rekening'}
                                    </span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* MODAL HAPUS AKUN */}
            {deletingAccount && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
                    <div className="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full overflow-hidden animate-in fade-in duration-200">
                        <div className="p-6 space-y-4 text-xs">
                            <div className="w-11 h-11 rounded-2xl bg-red-50 text-red-600 flex items-center justify-center mx-auto">
                                <Trash2 className="w-6 h-6" />
                            </div>
                            <div className="text-center space-y-1.5">
                                <h3 className="font-bold text-slate-900 text-base">Hapus Akun Keuangan?</h3>
                                <p className="text-slate-600">
                                    Apakah Anda yakin ingin menghapus akun <strong className="text-slate-900 font-semibold">{deletingAccount.name}</strong> ({deletingAccount.code})?
                                </p>
                                <p className="text-[11px] text-amber-600 bg-amber-50 p-2.5 rounded-xl border border-amber-200 text-left">
                                    <strong>Catatan:</strong> Akun yang sudah pernah digunakan pada transaksi pembayaran tidak dapat dihapus demi integritas pembukuan apotek.
                                </p>
                            </div>
                            <div className="pt-2 flex items-center justify-center gap-2.5">
                                <button
                                    type="button"
                                    onClick={() => setDeletingAccount(null)}
                                    className="px-4 py-2 border border-slate-200 text-slate-700 rounded-xl text-xs font-semibold hover:bg-slate-50 transition"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    onClick={handleDeleteAccount}
                                    disabled={isDeletingAccount}
                                    className="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-xl text-xs font-semibold transition disabled:opacity-50 flex items-center gap-1.5"
                                >
                                    <Trash2 className="w-3.5 h-3.5" />
                                    <span>{isDeletingAccount ? 'Menghapus...' : 'Hapus Akun'}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* MODAL SESUAIKAN SALDO RIIL (OPNAME KAS & BANK) */}
            {isOpnameModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4 overflow-y-auto">
                    <div className="max-h-[92vh] w-full max-w-4xl flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl animate-in fade-in duration-200">
                        {/* Modal Header */}
                        <div className="flex items-center justify-between border-b border-slate-100 bg-slate-50/70 px-6 py-4">
                            <div className="flex items-center gap-3">
                                <div className="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                                    <SlidersHorizontal className="w-5 h-5" />
                                </div>
                                <div>
                                    <h3 className="text-base font-bold text-slate-900">
                                        Sesuaikan Saldo Riil (Opname Kas & Bank)
                                    </h3>
                                    <p className="mt-0.5 text-xs text-slate-500">
                                        Masukkan posisi uang riil yang ada di rekening bank atau kas fisik saat ini. Bisa dilakukan kapan saja.
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsOpnameModalOpen(false)}
                                className="rounded-lg p-1 text-slate-400 hover:bg-slate-200 hover:text-slate-700 transition"
                                aria-label="Tutup modal"
                            >
                                <X className="h-5 w-5" />
                            </button>
                        </div>

                        {/* Mode Switcher & Date */}
                        <div className="px-6 pt-4 pb-2 border-b border-slate-100 bg-white flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div className="flex items-center p-1 bg-slate-100 rounded-xl text-xs font-semibold text-slate-600">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setOpnameMode('bulk');
                                        setOpnameValues((prev) => {
                                            const next = { ...prev };
                                            kasBankAccounts.forEach((acc) => {
                                                if (next[acc.id] === undefined) {
                                                    const previewRow = getOpnamePreviewRow(acc);
                                                    next[acc.id] = formatDepositAmount(previewRow.system_balance ?? 0);
                                                }
                                            });
                                            return next;
                                        });
                                    }}
                                    className={`px-3.5 py-1.5 rounded-lg transition ${opnameMode === 'bulk' ? 'bg-white text-slate-900 shadow-xs' : 'hover:text-slate-900'}`}
                                >
                                    Semua Rekening Sekaligus ({kasBankAccounts.length})
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setOpnameMode('single');
                                        if (!opnameTargetAccountId && kasBankAccounts[0]) {
                                            const firstAcc = kasBankAccounts[0];
                                            setOpnameTargetAccountId(String(firstAcc.id));
                                            setOpnameValues((prev) => {
                                                if (prev[firstAcc.id] !== undefined) return prev;
                                                const previewRow = getOpnamePreviewRow(firstAcc);
                                                return {
                                                    ...prev,
                                                    [firstAcc.id]: formatDepositAmount(previewRow.system_balance ?? 0),
                                                };
                                            });
                                        }
                                    }}
                                    className={`px-3.5 py-1.5 rounded-lg transition ${opnameMode === 'single' ? 'bg-white text-slate-900 shadow-xs' : 'hover:text-slate-900'}`}
                                >
                                    Satu Rekening Saja
                                </button>
                            </div>

                            <div className="flex items-center gap-2">
                                <span className="text-xs text-slate-500 font-medium">
                                    {opnameAsOpening ? 'Tanggal Saldo Awal:' : 'Tanggal Opname:'}
                                </span>
                                <input
                                    type="date"
                                    max={localToday()}
                                    value={opnameDate}
                                    onChange={(e) => setOpnameDate(e.target.value)}
                                    className="px-3 py-1.5 text-xs rounded-xl border border-slate-200 bg-white font-medium text-slate-700 focus:ring-2 focus:ring-emerald-500"
                                />
                            </div>
                        </div>

                        {/* Tujuan Opname: Penyesuaian Saldo Akhir vs Cut-off Saldo Awal */}
                        <div className="px-6 py-3 border-b border-slate-100 bg-slate-50/70 space-y-2.5">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <button
                                    type="button"
                                    onClick={() => setOpnameAsOpening(false)}
                                    className={`text-left rounded-xl border px-3.5 py-2.5 transition ${!opnameAsOpening ? 'border-emerald-500 bg-emerald-50/80 ring-1 ring-emerald-200' : 'border-slate-200 bg-white hover:bg-slate-50'}`}
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className={`text-xs font-bold ${!opnameAsOpening ? 'text-emerald-900' : 'text-slate-700'}`}>
                                            Opname Saldo Akhir (Penyesuaian)
                                        </span>
                                        {!opnameAsOpening && <Check className="w-4 h-4 text-emerald-600 shrink-0" />}
                                    </div>
                                    <p className="mt-0.5 text-[11px] text-slate-500">
                                        Mencocokkan saldo sistem pada tanggal opname dengan saldo riil. Mutasi setelah tanggal opname tetap dipertahankan otomatis.
                                    </p>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setOpnameAsOpening(true)}
                                    className={`text-left rounded-xl border px-3.5 py-2.5 transition ${opnameAsOpening ? 'border-blue-500 bg-blue-50/80 ring-1 ring-blue-200' : 'border-slate-200 bg-white hover:bg-slate-50'}`}
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className={`text-xs font-bold ${opnameAsOpening ? 'text-blue-900' : 'text-slate-700'}`}>
                                            Tetapkan sebagai Saldo Awal (Cut-off)
                                        </span>
                                        {opnameAsOpening && <Check className="w-4 h-4 text-blue-600 shrink-0" />}
                                    </div>
                                    <p className="mt-0.5 text-[11px] text-slate-500">
                                        Mengatur Saldo Awal per tanggal terpilih (sebelum mutasi hari tsb), lalu menghitung ulang mutasi berjalan sampai hari ini.
                                    </p>
                                </button>
                            </div>

                            {isLoadingOpnamePreview && (
                                <div className="text-[11px] text-slate-500 flex items-center gap-1.5 px-1">
                                    <RefreshCw className="w-3.5 h-3.5 animate-spin text-emerald-600" />
                                    <span>Menyesuaikan pratinjau saldo sistem untuk tanggal {opnameDate}...</span>
                                </div>
                            )}

                            {opnamePreviewError && (
                                <div className="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] text-rose-700 flex items-center gap-2">
                                    <AlertCircle className="w-4 h-4 shrink-0" />
                                    <span>{opnamePreviewError}</span>
                                </div>
                            )}

                            {opnameAsOpening && (
                                <div className="rounded-xl border border-blue-200 bg-blue-50/80 px-3.5 py-2 text-[11px] text-blue-900 flex items-start gap-2">
                                    <AlertCircle className="w-4 h-4 text-blue-600 shrink-0 mt-0.5" />
                                    <div>
                                        <strong>Mode Cut-off Saldo Awal:</strong> Isikan saldo posisi <strong>awal pagi sebelum transaksi tanggal {opnameDate}</strong> (bukan saldo tengah hari setelah transaksi masuk). Jika Anda memegang saldo akhir bulan lalu (misal akhir 30 Nov) saat sudah masuk bulan baru, lebih aman gunakan <strong>Opname Saldo Akhir</strong> dengan tanggal akhir bulan kemarin agar Rekap Cashflow bulan lalu tetap rapi.
                                    </div>
                                </div>
                            )}

                            {!opnameAsOpening && opnameDate < localToday() && (
                                <div className="rounded-xl border border-emerald-200 bg-emerald-50/80 px-3.5 py-2 text-[11px] text-emerald-900 flex items-start gap-2">
                                    <AlertCircle className="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
                                    <div>
                                        <strong>Opname Tanggal Lampau ({opnameDate}):</strong> Selisih dihitung terhadap saldo buku akhir tanggal <strong>{opnameDate}</strong>. Seluruh transaksi setelah tanggal {opnameDate} sampai hari ini otomatis ditambahkan kembali ke saldo live saat ini.
                                    </div>
                                </div>
                            )}
                        </div>

                        {/* Modal Body */}
                        <form onSubmit={handleOpnameSubmit} className="flex-1 overflow-y-auto p-6 space-y-5">
                            {opnameMode === 'single' ? (
                                /* Single Account Mode */
                                <div className="space-y-4 max-w-xl mx-auto py-2">
                                    <div>
                                        <label className="block text-xs font-bold text-slate-700 mb-1.5">
                                            Pilih Rekening / Kas yang Disesuaikan
                                        </label>
                                        <select
                                            value={opnameTargetAccountId}
                                            onChange={(e) => {
                                                const accId = e.target.value;
                                                setOpnameTargetAccountId(accId);
                                                const acc = kasBankAccounts.find((a) => String(a.id) === String(accId));
                                                const previewRow = getOpnamePreviewRow(acc);
                                                setOpnameValues((prev) => {
                                                    if (prev[accId] !== undefined) return prev;
                                                    return {
                                                        ...prev,
                                                        [accId]: formatDepositAmount(previewRow.system_balance ?? 0),
                                                    };
                                                });
                                            }}
                                            className="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-medium text-slate-800 focus:ring-2 focus:ring-emerald-500"
                                        >
                                            {kasBankAccounts.map((acc) => {
                                                const previewRow = getOpnamePreviewRow(acc);
                                                return (
                                                    <option key={acc.id} value={acc.id}>
                                                        {acc.code} — {acc.name} ({acc.account_type === 'kas_apotek' ? 'Kas Apotek' : 'Bank'}) • Saldo: {formatRupiah(previewRow.system_balance ?? acc.balance ?? 0)}
                                                    </option>
                                                );
                                            })}
                                        </select>
                                    </div>

                                    {(() => {
                                        const acc = kasBankAccounts.find((a) => String(a.id) === String(opnameTargetAccountId)) || kasBankAccounts[0];
                                        const previewRow = getOpnamePreviewRow(acc);
                                        const currentSysBalance = Number(previewRow.system_balance ?? acc?.balance ?? 0);
                                        const runningNet = Number(previewRow.running_net_after || 0);
                                        const rawInput = opnameValues[opnameTargetAccountId] ?? '';
                                        const parsedInput = Number(parseDepositAmount(rawInput));
                                        const cleanNum = rawInput !== '' && Number.isFinite(parsedInput) ? parsedInput : currentSysBalance;
                                        const diff = cleanNum - currentSysBalance;
                                        const projectedLive = cleanNum + runningNet;
                                        const sysLabel = opnameAsOpening
                                            ? `Saldo Awal Tercatat (${opnameDate})`
                                            : opnameDate < localToday()
                                                ? `Saldo Sistem (${opnameDate})`
                                                : 'Saldo Sistem Saat Ini';

                                        return (
                                            <div className="space-y-4">
                                                <div className="grid grid-cols-2 gap-3 p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                                    <div>
                                                        <span className="text-[11px] font-medium text-slate-400 block">{sysLabel}</span>
                                                        <span className="text-base font-bold text-slate-800 mt-0.5 block">
                                                            {formatRupiah(currentSysBalance)}
                                                        </span>
                                                        <span className="text-[10px] text-slate-400">{acc?.code} • {acc?.account_type === 'kas_apotek' ? 'Kas Fisik' : 'Rekening Bank'}</span>
                                                    </div>
                                                    <div>
                                                        <span className="text-[11px] font-medium text-slate-400 block">Selisih Penyesuaian</span>
                                                        <div className="mt-0.5">
                                                            {Math.abs(diff) < 0.01 ? (
                                                                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold bg-slate-200/80 text-slate-700">
                                                                    Rp 0 (Sesuai)
                                                                </span>
                                                            ) : diff > 0 ? (
                                                                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                                                    +{formatRupiah(diff)} (Bertambah)
                                                                </span>
                                                            ) : (
                                                                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                                                    -{formatRupiah(Math.abs(diff))} (Berkurang)
                                                                </span>
                                                            )}
                                                        </div>
                                                        {Math.abs(runningNet) >= 0.01 ? (
                                                            <span className="text-[10px] text-indigo-600 font-semibold block mt-1">
                                                                Mutasi berjalan ({runningNet >= 0 ? '+' : '-'}{formatRupiah(Math.abs(runningNet))}) → Saldo live jadi {formatRupiah(projectedLive)}
                                                            </span>
                                                        ) : (
                                                            <span className="text-[10px] text-slate-400">Otomatis dihitung live</span>
                                                        )}
                                                    </div>
                                                </div>

                                                <div>
                                                    <label className="block text-xs font-bold text-slate-700 mb-1.5">
                                                        {opnameAsOpening ? `Saldo Awal Pagi per ${opnameDate} (Rupiah)` : 'Saldo Riil Hasil Pengecekan / Opname (Rupiah)'} <span className="text-rose-500">*</span>
                                                    </label>
                                                    <div className="relative">
                                                        <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">Rp</span>
                                                        <input
                                                            type="text"
                                                            inputMode="decimal"
                                                            required
                                                            placeholder="0"
                                                            value={opnameValues[opnameTargetAccountId] ?? ''}
                                                            onPaste={(e) => handleOpnameAmountPaste(opnameTargetAccountId, e)}
                                                            onChange={(e) => {
                                                                updateOpnameInputValue(opnameTargetAccountId, formatDepositAmount(e.target.value));
                                                            }}
                                                            className="w-full pl-10 pr-4 py-2.5 text-base font-bold text-slate-900 rounded-xl border border-emerald-500 ring-2 ring-emerald-100 focus:outline-hidden"
                                                        />
                                                    </div>
                                                    <p className="text-[11px] text-slate-400 mt-1">
                                                        {opnameAsOpening
                                                            ? `Ketikkan posisi saldo awal sebelum ada transaksi pada ${opnameDate} (bisa copy-paste angka dari Excel/m-Banking).`
                                                            : 'Ketikkan atau copy-paste saldo aktual di mutasi m-Banking / uang fisik laci kasir sesuai tanggal opname.'}
                                                    </p>
                                                </div>

                                                <div>
                                                    <label className="block text-xs font-bold text-slate-700 mb-1.5">
                                                        Catatan / Alasan Penyesuaian (Opsional)
                                                    </label>
                                                    <input
                                                        type="text"
                                                        placeholder="Contoh: Cek m-Banking BCA sore, selisih administrasi bank"
                                                        value={opnameNotes}
                                                        onChange={(e) => setOpnameNotes(e.target.value)}
                                                        className="w-full px-3.5 py-2 text-xs rounded-xl border border-slate-200 focus:ring-2 focus:ring-emerald-500 placeholder:text-slate-400"
                                                    />
                                                </div>
                                            </div>
                                        );
                                    })()}
                                </div>
                            ) : (
                                /* Bulk / Lembar Kerja Mode */
                                <div className="space-y-4">
                                    <div className="overflow-x-auto rounded-xl border border-slate-200">
                                        <table className="w-full min-w-[760px] text-left text-xs">
                                            <thead className="bg-[#F8FAFC] border-b border-slate-200 text-slate-600 font-semibold">
                                                <tr>
                                                    <th className="px-4 py-3">Rekening Kas / Bank</th>
                                                    <th className="px-4 py-3 text-right">
                                                        {opnameAsOpening
                                                            ? `Saldo Awal (${opnameDate})`
                                                            : opnameDate < localToday()
                                                                ? `Saldo Sistem (${opnameDate})`
                                                                : 'Saldo di Sistem'}
                                                    </th>
                                                    <th className="px-4 py-3 w-56 text-left">
                                                        {opnameAsOpening ? `Input Saldo Awal (Rp)` : 'Input Saldo Riil (Rp)'}
                                                    </th>
                                                    <th className="px-4 py-3 text-right">Selisih & Proyeksi Live</th>
                                                    <th className="px-4 py-3 w-52">Catatan Singkat</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100">
                                                {kasBankAccounts.map((acc) => {
                                                    const previewRow = getOpnamePreviewRow(acc);
                                                    const sysBalance = Number(previewRow.system_balance ?? acc.balance ?? 0);
                                                    const runningNet = Number(previewRow.running_net_after || 0);
                                                    const rawVal = opnameValues[acc.id] ?? '';
                                                    const parsedNum = Number(parseDepositAmount(rawVal));
                                                    const cleanNum = rawVal !== '' && Number.isFinite(parsedNum) ? parsedNum : sysBalance;
                                                    const diff = cleanNum - sysBalance;
                                                    const projectedLive = cleanNum + runningNet;
                                                    const hasChange = Math.abs(diff) >= 0.01;

                                                    return (
                                                        <tr key={acc.id} className={`transition ${hasChange ? 'bg-emerald-50/30' : 'hover:bg-slate-50/60'}`}>
                                                            <td className="px-4 py-3">
                                                                <div className="font-bold text-slate-800 flex items-center gap-1.5">
                                                                    <Landmark className="w-3.5 h-3.5 text-blue-600 shrink-0" />
                                                                    <span>{acc.name}</span>
                                                                </div>
                                                                <div className="text-[10px] text-slate-400 mt-0.5">
                                                                    {acc.code} {acc.account_number ? `• ${acc.account_number}` : ''} ({acc.account_type === 'kas_apotek' ? 'Kas Apotek' : 'Bank'})
                                                                </div>
                                                            </td>
                                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                                <div className="font-medium text-slate-700">{formatRupiah(sysBalance)}</div>
                                                                {Math.abs(runningNet) >= 0.01 && (
                                                                    <div className="text-[10px] text-slate-400">
                                                                        Live skrg: {formatRupiah(acc.balance || 0)}
                                                                    </div>
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <div className="relative">
                                                                    <span className="absolute left-2.5 top-1/2 -translate-y-1/2 text-[11px] font-semibold text-slate-400">Rp</span>
                                                                    <input
                                                                        type="text"
                                                                        inputMode="decimal"
                                                                        value={opnameValues[acc.id] ?? ''}
                                                                        onPaste={(e) => handleOpnameAmountPaste(acc.id, e)}
                                                                        onChange={(e) => {
                                                                            updateOpnameInputValue(acc.id, formatDepositAmount(e.target.value));
                                                                        }}
                                                                        className={`w-full pl-8 pr-2.5 py-1.5 text-xs font-semibold rounded-lg border transition ${hasChange ? 'border-emerald-500 bg-white ring-1 ring-emerald-200' : 'border-slate-200 bg-white'}`}
                                                                    />
                                                                </div>
                                                            </td>
                                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                                {!hasChange ? (
                                                                    <span className="text-slate-400 font-medium">Rp 0</span>
                                                                ) : diff > 0 ? (
                                                                    <span className="font-bold text-emerald-600 inline-flex items-center gap-0.5">
                                                                        +{formatRupiah(diff)}
                                                                    </span>
                                                                ) : (
                                                                    <span className="font-bold text-rose-600 inline-flex items-center gap-0.5">
                                                                        -{formatRupiah(Math.abs(diff))}
                                                                    </span>
                                                                )}
                                                                {Math.abs(runningNet) >= 0.01 && (
                                                                    <div className="text-[10px] text-indigo-600 font-medium mt-0.5">
                                                                        Jadi skrg: {formatRupiah(projectedLive)}
                                                                    </div>
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <input
                                                                    type="text"
                                                                    placeholder="Opsional (misal: cek m-banking)"
                                                                    value={opnameNotesMap[acc.id] ?? ''}
                                                                    onChange={(e) => {
                                                                        setOpnameNotesMap({
                                                                            ...opnameNotesMap,
                                                                            [acc.id]: e.target.value,
                                                                        });
                                                                    }}
                                                                    className="w-full px-2.5 py-1.5 text-[11px] rounded-lg border border-slate-200 placeholder:text-slate-300"
                                                                />
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>

                                    <div>
                                        <label className="block text-xs font-semibold text-slate-600 mb-1">
                                            Catatan Umum Opname Seluruh Rekening (Opsional)
                                        </label>
                                        <input
                                            type="text"
                                            placeholder="Contoh: Opname fisik kasir dan rekening bank akhir shift / penyesuaian berkala"
                                            value={opnameNotes}
                                            onChange={(e) => setOpnameNotes(e.target.value)}
                                            className="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500"
                                        />
                                    </div>
                                </div>
                            )}

                            {/* Info Alert */}
                            {opnameAsOpening ? (
                                <div className="flex items-start gap-2.5 p-3.5 bg-blue-50 border border-blue-200/80 rounded-xl text-blue-900 text-[11px] leading-relaxed">
                                    <AlertCircle className="w-4 h-4 text-blue-600 shrink-0 mt-0.5" />
                                    <div>
                                        <strong>Mode Cut-off Saldo Awal:</strong> Nominal riil yang Anda masukkan akan dicatat sebagai <strong>SALDO AWAL</strong> per tanggal <strong>{opnameDate}</strong> (bukan mutasi penyesuaian selisih).
                                        Saldo buku hingga hari ini akan dihitung ulang otomatis dari transaksi <strong>mulai tanggal tersebut</strong> (pastikan nominal diinput sebagai saldo awal sebelum transaksi masuk hari itu), dan tercatat di <strong>Log Opname</strong>.
                                    </div>
                                </div>
                            ) : (
                                <div className="flex items-start gap-2.5 p-3.5 bg-amber-50 border border-amber-200/80 rounded-xl text-amber-800 text-[11px] leading-relaxed">
                                    <AlertCircle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                    <div>
                                        <strong>Penting:</strong> Penyesuaian saldo riil ini murni mencocokkan saldo buku kas/bank dengan uang fisik atau rekening koran.
                                        <strong> Tidak menambah penjualan kasir dan tidak memotong laba apotek</strong> di Ringkasan Keuangan.
                                        Seluruh riwayat penyesuaian dan nama staf yang menyimpan akan tercatat rapi di <strong>Log Opname</strong>.
                                    </div>
                                </div>
                            )}

                            {/* Footer Buttons */}
                            <div className="flex items-center justify-between pt-4 border-t border-slate-100">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setIsOpnameModalOpen(false);
                                        setIsHistoryModalOpen(true);
                                    }}
                                    className="inline-flex items-center gap-1.5 text-xs text-indigo-600 hover:text-indigo-800 font-semibold"
                                >
                                    <History className="w-3.5 h-3.5" />
                                    <span>Lihat Riwayat Log Sebelumnya ({adjustmentLogs.length})</span>
                                </button>

                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => setIsOpnameModalOpen(false)}
                                        className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-semibold hover:bg-slate-50 transition"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={isSubmittingOpname || kasBankAccounts.length === 0}
                                        className={`inline-flex items-center gap-2 px-5 py-2 text-white rounded-xl text-xs font-bold shadow-xs transition disabled:opacity-50 ${opnameAsOpening ? 'bg-blue-600 hover:bg-blue-700' : 'bg-emerald-600 hover:bg-emerald-700'}`}
                                    >
                                        <Save className="w-4 h-4" />
                                        <span>
                                            {isSubmittingOpname
                                                ? 'Menyimpan...'
                                                : opnameAsOpening
                                                    ? 'Tetapkan sebagai Saldo Awal'
                                                    : 'Simpan Penyesuaian Saldo Riil'}
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* MODAL RIWAYAT LOG PENYESUAIAN SALDO RIIL (OPNAME) */}
            {isHistoryModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4 overflow-y-auto">
                    <div className="max-h-[92vh] w-full max-w-5xl flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl animate-in fade-in duration-200">
                        {/* Modal Header */}
                        <div className="flex items-center justify-between border-b border-slate-100 bg-slate-50/70 px-6 py-4">
                            <div className="flex items-center gap-3">
                                <div className="w-10 h-10 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center shrink-0">
                                    <History className="w-5 h-5" />
                                </div>
                                <div>
                                    <h3 className="text-base font-bold text-slate-900">
                                        Riwayat Log Penyesuaian Saldo Riil (Opname Kas & Bank)
                                    </h3>
                                    <p className="mt-0.5 text-xs text-slate-500">
                                        Audit trail lengkap kapan saldo diubah, nominal sebelum vs sesudah, selisih koreksi, dan staf yang melakukan perubahan.
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsHistoryModalOpen(false)}
                                className="rounded-lg p-1 text-slate-400 hover:bg-slate-200 hover:text-slate-700 transition"
                                aria-label="Tutup modal"
                            >
                                <X className="h-5 w-5" />
                            </button>
                        </div>

                        {/* Filter Bar */}
                        <div className="p-4 border-b border-slate-100 bg-white flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                            <div className="flex flex-wrap items-center gap-2">
                                <select
                                    value={historyAccountFilter}
                                    onChange={(e) => setHistoryAccountFilter(e.target.value)}
                                    className="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-indigo-500"
                                >
                                    <option value="all">Semua Rekening Kas & Bank</option>
                                    {kasBankAccounts.map((acc) => (
                                        <option key={acc.id} value={acc.id}>
                                            {acc.name} ({acc.code})
                                        </option>
                                    ))}
                                </select>

                                <span className="text-slate-400 font-medium">
                                    Ditemukan {filteredAdjustmentLogs.length} catatan log
                                </span>
                            </div>

                            <div className="relative">
                                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={historySearchQuery}
                                    onChange={(e) => setHistorySearchQuery(e.target.value)}
                                    placeholder="Cari rekening, nama petugas, catatan..."
                                    className="pl-8 pr-3 py-1.5 text-xs rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-500 w-64"
                                />
                            </div>
                        </div>

                        {/* Log Table */}
                        <div className="flex-1 overflow-y-auto p-4 sm:p-6">
                            {filteredAdjustmentLogs.length > 0 ? (
                                <div className="overflow-x-auto rounded-xl border border-slate-200">
                                    <table className="w-full text-left text-xs min-w-[750px]">
                                        <thead className="bg-[#F8FAFC] border-b border-slate-200 text-slate-600 font-semibold">
                                            <tr>
                                                <th className="px-4 py-3">Waktu & Tanggal</th>
                                                <th className="px-4 py-3">Rekening Kas/Bank</th>
                                                <th className="px-4 py-3 text-right">Saldo Sistem (Sebelum)</th>
                                                <th className="px-4 py-3 text-right">Saldo Riil (Sesudah)</th>
                                                <th className="px-4 py-3 text-right">Selisih Koreksi</th>
                                                <th className="px-4 py-3">Catatan / Alasan</th>
                                                <th className="px-4 py-3 text-center">Diubah Oleh</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100">
                                            {filteredAdjustmentLogs.map((log) => {
                                                const diff = Number(log.difference || 0);
                                                const hasDiff = Math.abs(diff) >= 0.01;

                                                return (
                                                    <tr key={log.id} className="hover:bg-slate-50/70 transition">
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <div className="font-semibold text-slate-800 flex items-center gap-1.5">
                                                                <Clock className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                                                <span>{log.adjusted_at}</span>
                                                            </div>
                                                            <div className="text-[10px] text-slate-400 mt-0.5">
                                                                Tanggal Buku: {log.adjustment_date}
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <div className="font-bold text-slate-800 flex items-center gap-1.5">
                                                                <Landmark className="w-3.5 h-3.5 text-blue-600 shrink-0" />
                                                                <span>{log.account_name}</span>
                                                            </div>
                                                            <div className="text-[10px] text-slate-400">
                                                                {log.account_code} • {log.account_type === 'kas_apotek' ? 'Kas Apotek' : 'Bank'}
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-3 text-right whitespace-nowrap text-slate-600 font-medium">
                                                            {formatRupiah(log.system_balance)}
                                                        </td>
                                                        <td className="px-4 py-3 text-right whitespace-nowrap font-bold text-slate-900">
                                                            {formatRupiah(log.real_balance)}
                                                        </td>
                                                        <td className="px-4 py-3 text-right whitespace-nowrap">
                                                            {!hasDiff ? (
                                                                <span className="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-600">
                                                                    Rp 0 (Sesuai)
                                                                </span>
                                                            ) : diff > 0 ? (
                                                                <span className="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                                    +{formatRupiah(diff)}
                                                                </span>
                                                            ) : (
                                                                <span className="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                                    -{formatRupiah(Math.abs(diff))}
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 max-w-xs text-slate-600 truncate" title={log.notes || '-'}>
                                                            {log.notes || <span className="text-slate-300">-</span>}
                                                        </td>
                                                        <td className="px-4 py-3 text-center whitespace-nowrap">
                                                            <div className="font-semibold text-slate-800 flex items-center justify-center gap-1">
                                                                <UserCheck className="w-3.5 h-3.5 text-indigo-600 shrink-0" />
                                                                <span>{log.user_name}</span>
                                                            </div>
                                                            <div className="text-[10px] text-slate-400">
                                                                {log.user_role}
                                                            </div>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            ) : (
                                <div className="text-center py-12 text-slate-400">
                                    <div className="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center text-slate-400 mx-auto mb-3">
                                        <History className="w-6 h-6" />
                                    </div>
                                    <div className="font-semibold text-slate-700 text-sm">
                                        Belum Ada Riwayat Penyesuaian Saldo (Opname)
                                    </div>
                                    <div className="text-xs text-slate-400 mt-1 max-w-md mx-auto">
                                        Setiap kali tim Finance mengecek rekening bank atau kas fisik dan menyesuaikan saldo lewat tombol "Sesuaikan Saldo Riil", riwayat perubahan dan selisihnya akan tercatat di sini secara permanen.
                                    </div>
                                </div>
                            )}
                        </div>

                        {/* Modal Footer */}
                        <div className="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex items-center justify-between">
                            <span className="text-xs text-slate-500">
                                Audit trail dijamin permanen dan tidak dapat diubah-ubah.
                            </span>
                            <button
                                type="button"
                                onClick={() => setIsHistoryModalOpen(false)}
                                className="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-semibold transition"
                            >
                                Tutup
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </FinanceLayout>
    );
}

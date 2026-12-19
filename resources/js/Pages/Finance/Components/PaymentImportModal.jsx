import React, { useEffect, useMemo, useState } from 'react';
import axios from 'axios';
import {
    AlertCircle,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    Loader2,
    RotateCcw,
    Search,
    SkipForward,
    Upload,
    X,
} from 'lucide-react';
import { formatRupiah } from './Utils';

const MAX_RENDERED_ROWS = 500;

function escapeCsvCell(value, preserveNumericText = false) {
    const str = String(value ?? '');
    if (preserveNumericText && (/^0\d+$/.test(str) || /^\d{11,}$/.test(str))) {
        return `"=""${str.replace(/"/g, '""')}"""`;
    }
    if (/[",\r\n;]/.test(str)) {
        return `"${str.replace(/"/g, '""')}"`;
    }
    return str;
}

function downloadFailedRowsCsv(rows, mode, suffix = 'bermasalah') {
    const header = ['No. Faktur', 'Tanggal Bayar', 'Kode Bank', 'Status', 'Alasan', 'Saran'];
    const lines = [header.join(',')];
    rows.forEach((row) => {
        const statusLabel = row.status === 'skipped' ? 'DILEWATI' : 'GAGAL';
        lines.push([
            escapeCsvCell(row.invoice ?? '', true),
            escapeCsvCell(row.payment_date ?? ''),
            escapeCsvCell(row.raw_bank_code ?? row.bank_code ?? ''),
            escapeCsvCell(statusLabel),
            escapeCsvCell(row.reason ?? ''),
            escapeCsvCell(row.suggestion ?? ''),
        ].join(','));
    });

    const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `impor-${mode}-${suffix}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
}

function extractAxiosError(err, fallback) {
    const data = err?.response?.data;
    if (data?.errors && typeof data.errors === 'object') {
        const first = Object.values(data.errors).flat().filter(Boolean);
        if (first.length > 0) return first.join('\n');
    }
    if (typeof data?.message === 'string' && data.message.trim() !== '') {
        return data.message;
    }
    return fallback;
}

export default function PaymentImportModal({
    isOpen,
    mode = 'piutang',
    onClose,
    onCompleted,
}) {
    const isHutang = mode === 'hutang';
    const accent = isHutang
        ? {
              text: 'text-blue-600',
              textDark: 'text-blue-700 hover:text-blue-800',
              bg: 'bg-blue-600 hover:bg-blue-700',
              fileBg: 'file:bg-blue-50 file:text-blue-700',
              softBg: 'bg-blue-50 border-blue-200 text-blue-800',
              ring: 'focus:ring-blue-500',
          }
        : {
              text: 'text-amber-600',
              textDark: 'text-amber-700 hover:text-amber-800',
              bg: 'bg-amber-600 hover:bg-amber-700',
              fileBg: 'file:bg-amber-50 file:text-amber-700',
              softBg: 'bg-amber-50 border-amber-200 text-amber-800',
              ring: 'focus:ring-amber-500',
          };

    const labels = isHutang
        ? {
              title: 'Impor Pembayaran Hutang Dagang',
              subtitle: 'Satu faktur per baris. Sistem memvalidasi semua baris dulu sebelum mencatat pembayaran, sehingga baris valid tetap bisa diproses tanpa tersandera baris bermasalah.',
              cutoffDesc: 'Aktifkan jika seluruh baris di file adalah faktur lama pra-cut-off. Kolom Kode Bank boleh dikosongkan (atau isi CUTOFF per baris).',
              invoiceLabel: 'No. Faktur',
              partyLabel: 'Supplier / PBF',
              actionVerb: 'memotong',
              itemUnit: 'faktur',
              previewUrl: '/finance/hutang/import-payments/preview',
              executeUrl: '/finance/hutang/import-payments',
              emptyTemplateUrl: '/finance/hutang/import-template',
              unpaidTemplateUrl: '/finance/hutang/import-unpaid-template',
          }
        : {
              title: 'Impor Pembayaran Piutang',
              subtitle: 'Satu transaksi per baris. Sistem memvalidasi semua baris dulu sebelum mencatat pembayaran, sehingga baris valid tetap bisa diproses tanpa tersandera baris bermasalah.',
              cutoffDesc: 'Aktifkan jika seluruh baris di file adalah transaksi piutang lama pra-cut-off. Kolom Kode Bank boleh dikosongkan (atau isi CUTOFF per baris).',
              invoiceLabel: 'No. Faktur/Transaksi',
              partyLabel: 'Debitur / Pasien',
              actionVerb: 'menambah',
              itemUnit: 'transaksi',
              previewUrl: '/finance/piutang/import-payments/preview',
              executeUrl: '/finance/piutang/import-payments',
              emptyTemplateUrl: '/finance/piutang/import-template',
              unpaidTemplateUrl: '/finance/piutang/import-unpaid-template',
          };

    const [step, setStep] = useState('upload');
    const [file, setFile] = useState(null);
    const [isCutoff, setIsCutoff] = useState(false);
    const [isChecking, setIsChecking] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');
    const [previewData, setPreviewData] = useState(null);
    const [resultData, setResultData] = useState(null);
    const [statusFilter, setStatusFilter] = useState('all');
    const [searchQuery, setSearchQuery] = useState('');

    useEffect(() => {
        if (!isOpen) {
            setStep('upload');
            setFile(null);
            setIsCutoff(false);
            setIsChecking(false);
            setIsSubmitting(false);
            setErrorMessage('');
            setPreviewData(null);
            setResultData(null);
            setStatusFilter('all');
            setSearchQuery('');
        }
    }, [isOpen]);

    const filteredRows = useMemo(() => {
        const allRows = previewData?.rows ?? [];
        const q = searchQuery.trim().toLowerCase();
        return allRows.filter((row) => {
            if (statusFilter !== 'all' && row.status !== statusFilter) return false;
            if (!q) return true;
            const hay = `${row.line} ${row.invoice} ${row.party} ${row.bank_code} ${row.reason} ${row.suggestion}`.toLowerCase();
            return hay.includes(q);
        });
    }, [previewData, statusFilter, searchQuery]);

    const issueRows = useMemo(() => {
        const allRows = previewData?.rows ?? [];
        return allRows.filter((row) => row.status === 'error' || row.status === 'skipped');
    }, [previewData]);

    if (!isOpen) return null;

    const handlePreview = async (e) => {
        e.preventDefault();
        if (!file) {
            setErrorMessage('Pilih file Excel (.xlsx/.xls) atau CSV terlebih dahulu.');
            return;
        }
        setErrorMessage('');
        setIsChecking(true);
        try {
            const formData = new FormData();
            formData.append('file', file);
            formData.append('is_cutoff', isCutoff ? '1' : '0');
            const { data } = await axios.post(labels.previewUrl, formData, {
                headers: { Accept: 'application/json' },
            });
            setPreviewData(data);
            setStatusFilter(data?.summary?.error_count > 0 ? 'error' : 'all');
            setSearchQuery('');
            setStep('preview');
        } catch (err) {
            setErrorMessage(extractAxiosError(err, 'Gagal membaca dan memvalidasi file impor.'));
        } finally {
            setIsChecking(false);
        }
    };

    const handleExecute = async () => {
        if (!file || !previewData?.summary?.valid_count) return;
        setErrorMessage('');
        setIsSubmitting(true);
        try {
            const formData = new FormData();
            formData.append('file', file);
            formData.append('is_cutoff', isCutoff ? '1' : '0');
            formData.append('skip_invalid', '1');
            const { data } = await axios.post(labels.executeUrl, formData, {
                headers: { Accept: 'application/json' },
            });
            setResultData(data);
            setStep('done');
        } catch (err) {
            setErrorMessage(extractAxiosError(err, 'Gagal memproses pembayaran dari file impor.'));
        } finally {
            setIsSubmitting(false);
        }
    };

    const handleCloseDone = () => {
        if (resultData && onCompleted) {
            onCompleted(resultData);
        }
        onClose();
    };

    const summary = previewData?.summary ?? {
        total_rows: 0,
        valid_count: 0,
        skipped_count: 0,
        error_count: 0,
        total_valid_amount: 0,
    };
    const displayedRows = filteredRows.slice(0, MAX_RENDERED_ROWS);

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
            <div className={`bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-h-[92vh] flex flex-col overflow-hidden ${step === 'preview' ? 'max-w-5xl' : 'max-w-xl'}`}>
                {/* Header */}
                <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between shrink-0">
                    <div className="flex items-center gap-2.5">
                        <Upload className={`w-5 h-5 ${accent.text}`} />
                        <div>
                            <h3 className="font-bold text-slate-900 text-sm">{labels.title}</h3>
                            <p className="text-[11px] text-slate-500">
                                {step === 'upload' && 'Langkah 1 dari 2 · Pilih file & cek validasi'}
                                {step === 'preview' && 'Langkah 2 dari 2 · Tinjau hasil validasi sebelum memproses'}
                                {step === 'done' && 'Selesai · Ringkasan hasil impor'}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={step === 'done' ? handleCloseDone : onClose}
                        className="text-slate-400 hover:text-slate-600 p-1 rounded-lg"
                        aria-label="Tutup"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                {/* Body */}
                {step === 'upload' && (
                    <form onSubmit={handlePreview} className="p-6 space-y-4 text-xs overflow-y-auto">
                        <p className="text-slate-600 leading-relaxed">{labels.subtitle}</p>

                        <label className={`flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition ${isCutoff ? 'bg-indigo-50 border-indigo-300' : 'bg-slate-50 border-slate-200 hover:bg-slate-100/70'}`}>
                            <input
                                type="checkbox"
                                checked={isCutoff}
                                onChange={(e) => setIsCutoff(e.target.checked)}
                                className="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                            />
                            <div>
                                <div className="font-bold text-slate-800">
                                    Mode Pelunasan Pra-Cut-off (Tanpa {isHutang ? 'Potong' : 'Tambah'} Kas &amp; Bank)
                                </div>
                                <div className="text-[11px] text-slate-500 mt-0.5 leading-snug">{labels.cutoffDesc}</div>
                            </div>
                        </label>

                        {/* Templates */}
                        <div className={`rounded-xl border p-3 space-y-2.5 ${accent.softBg}`}>
                            <div className="font-bold text-[11px] uppercase tracking-wide">Unduh Template</div>
                            <div className="flex flex-wrap items-center gap-2">
                                <a
                                    href={labels.unpaidTemplateUrl}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-white font-semibold transition ${accent.bg}`}
                                >
                                    <FileSpreadsheet className="w-3.5 h-3.5" />
                                    Unduh Daftar Belum Lunas (.xlsx)
                                </a>
                                <a
                                    href={labels.emptyTemplateUrl}
                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-slate-700 font-semibold hover:bg-slate-50 transition"
                                >
                                    <Download className="w-3.5 h-3.5" />
                                    Template Kosong (.csv)
                                </a>
                            </div>
                            <div className="text-[11px] text-slate-600 leading-snug">
                                <strong>Disarankan:</strong> gunakan <em>Daftar Belum Lunas (.xlsx)</em> — kolom A sudah terisi nomor faktur berformat Text (nol di depan aman), sheet ke-2 berisi <strong>Daftar Kode Bank</strong>. Cukup isi kolom B (Tanggal Bayar) &amp; C (Kode Bank), hapus baris yang belum dibayar, lalu unggah kembali.
                            </div>
                        </div>

                        <div className="rounded-xl bg-slate-50 border border-slate-200 p-3 text-slate-600">
                            <div className="font-semibold text-slate-700 mb-1">Urutan kolom wajib (A–C)</div>
                            <div>A: {labels.invoiceLabel} · B: Tanggal Bayar · {isCutoff ? 'C: Kode Bank (opsional)' : 'C: Kode Bank'}</div>
                            <div className="mt-1 text-slate-500">
                                Baris pertama dilewati. Tanggal: <code className="px-1 bg-white rounded border">YYYY-MM-DD</code>, <code className="px-1 bg-white rounded border">DD/MM/YYYY</code>, atau <code className="px-1 bg-white rounded border">DD-MM-YYYY</code>. Kolom D ke kanan diabaikan.
                            </div>
                        </div>

                        <div>
                            <input
                                type="file"
                                accept=".xlsx,.xls,.csv,.txt"
                                onChange={(e) => {
                                    setFile(e.target.files?.[0] || null);
                                    setErrorMessage('');
                                }}
                                className={`block w-full rounded-xl border border-slate-200 p-2.5 text-xs file:mr-3 file:rounded-lg file:border-0 file:px-3 file:py-1.5 file:font-semibold ${accent.fileBg}`}
                                required
                            />
                            {file && (
                                <div className="text-[11px] text-slate-500 mt-1.5 truncate">
                                    File dipilih: <span className="font-semibold text-slate-700">{file.name}</span>
                                </div>
                            )}
                        </div>

                        {errorMessage && (
                            <div className="rounded-xl bg-rose-50 border border-rose-200 p-3 text-rose-700 whitespace-pre-line flex items-start gap-2 max-h-40 overflow-y-auto">
                                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
                                <span>{errorMessage}</span>
                            </div>
                        )}

                        <div className="pt-3 border-t border-slate-100 flex justify-end gap-2">
                            <button
                                type="button"
                                onClick={onClose}
                                className="px-4 py-2 border border-slate-200 text-slate-700 rounded-xl text-xs font-semibold hover:bg-slate-50"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={isChecking || !file}
                                className={`inline-flex items-center gap-1.5 px-4 py-2 text-white rounded-xl text-xs font-semibold disabled:opacity-50 ${accent.bg}`}
                            >
                                {isChecking && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                {isChecking ? 'Memeriksa File...' : 'Cek & Preview File'}
                            </button>
                        </div>
                    </form>
                )}

                {step === 'preview' && (
                    <div className="flex flex-col flex-1 min-h-0 p-5 gap-4 text-xs">
                        {/* Summary Cards */}
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5 shrink-0">
                            <button
                                type="button"
                                onClick={() => setStatusFilter('valid')}
                                className={`text-left p-3 rounded-xl border transition ${statusFilter === 'valid' ? 'bg-emerald-50 border-emerald-400 ring-1 ring-emerald-300' : 'bg-emerald-50/60 border-emerald-200 hover:bg-emerald-50'}`}
                            >
                                <div className="text-[11px] font-semibold text-emerald-700 flex items-center gap-1">
                                    <CheckCircle2 className="w-3.5 h-3.5" /> Siap Diproses
                                </div>
                                <div className="text-lg font-extrabold text-emerald-800 mt-0.5">{summary.valid_count}</div>
                                <div className="text-[10px] font-semibold text-emerald-700 truncate">
                                    {formatRupiah(summary.total_valid_amount || 0)}
                                </div>
                            </button>

                            <button
                                type="button"
                                onClick={() => setStatusFilter('skipped')}
                                className={`text-left p-3 rounded-xl border transition ${statusFilter === 'skipped' ? 'bg-amber-50 border-amber-400 ring-1 ring-amber-300' : 'bg-amber-50/60 border-amber-200 hover:bg-amber-50'}`}
                            >
                                <div className="text-[11px] font-semibold text-amber-700 flex items-center gap-1">
                                    <SkipForward className="w-3.5 h-3.5" /> Dilewati / Lunas
                                </div>
                                <div className="text-lg font-extrabold text-amber-800 mt-0.5">{summary.skipped_count}</div>
                                <div className="text-[10px] text-amber-700">Otomatis tidak diproses</div>
                            </button>

                            <button
                                type="button"
                                onClick={() => setStatusFilter('error')}
                                className={`text-left p-3 rounded-xl border transition ${statusFilter === 'error' ? 'bg-rose-50 border-rose-400 ring-1 ring-rose-300' : 'bg-rose-50/60 border-rose-200 hover:bg-rose-50'}`}
                            >
                                <div className="text-[11px] font-semibold text-rose-700 flex items-center gap-1">
                                    <AlertCircle className="w-3.5 h-3.5" /> Bermasalah
                                </div>
                                <div className="text-lg font-extrabold text-rose-800 mt-0.5">{summary.error_count}</div>
                                <div className="text-[10px] text-rose-700">Perlu cek / perbaiki</div>
                            </button>

                            <button
                                type="button"
                                onClick={() => setStatusFilter('all')}
                                className={`text-left p-3 rounded-xl border transition ${statusFilter === 'all' ? 'bg-slate-100 border-slate-400 ring-1 ring-slate-300' : 'bg-slate-50 border-slate-200 hover:bg-slate-100'}`}
                            >
                                <div className="text-[11px] font-semibold text-slate-600">Total Baris</div>
                                <div className="text-lg font-extrabold text-slate-800 mt-0.5">{summary.total_rows}</div>
                                <div className="text-[10px] text-slate-500 truncate">{file?.name}</div>
                            </button>
                        </div>

                        {/* Search & Filter */}
                        <div className="flex flex-wrap items-center justify-between gap-2 shrink-0">
                            <div className="relative flex-1 min-w-[200px]">
                                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder="Cari nomor faktur, pihak, alasan, atau saran..."
                                    className={`w-full pl-8 pr-3 py-1.5 rounded-lg border border-slate-200 text-xs focus:outline-none focus:ring-2 ${accent.ring}`}
                                />
                            </div>
                            <div className="flex items-center gap-1.5 text-[11px] text-slate-500">
                                <span>Menampilkan {displayedRows.length} dari {filteredRows.length} baris</span>
                                {isCutoff && (
                                    <span className="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 font-bold">
                                        Mode Pra-Cut-off
                                    </span>
                                )}
                            </div>
                        </div>

                        {/* Table */}
                        <div className="flex-1 min-h-0 overflow-auto rounded-xl border border-slate-200">
                            <table className="w-full text-left border-collapse">
                                <thead className="bg-slate-50 text-[11px] text-slate-600 sticky top-0 z-10 border-b border-slate-200">
                                    <tr>
                                        <th className="px-3 py-2 font-semibold w-14">Baris</th>
                                        <th className="px-3 py-2 font-semibold">{labels.invoiceLabel}</th>
                                        <th className="px-3 py-2 font-semibold">{labels.partyLabel}</th>
                                        <th className="px-3 py-2 font-semibold">Tgl. Bayar</th>
                                        <th className="px-3 py-2 font-semibold">Bank</th>
                                        <th className="px-3 py-2 font-semibold text-right">Sisa</th>
                                        <th className="px-3 py-2 font-semibold text-center w-24">Status</th>
                                        <th className="px-3 py-2 font-semibold min-w-[240px]">Keterangan &amp; Saran</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 text-[11px]">
                                    {displayedRows.length === 0 ? (
                                        <tr>
                                            <td colSpan={8} className="px-4 py-8 text-center text-slate-400">
                                                Tidak ada baris yang cocok dengan filter ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        displayedRows.map((row) => (
                                            <tr
                                                key={`${row.line}-${row.invoice}`}
                                                className={
                                                    row.status === 'error'
                                                        ? 'bg-rose-50/40'
                                                        : row.status === 'skipped'
                                                        ? 'bg-amber-50/30'
                                                        : 'hover:bg-slate-50/60'
                                                }
                                            >
                                                <td className="px-3 py-2 text-slate-500 font-mono">#{row.line}</td>
                                                <td className="px-3 py-2 font-mono font-semibold text-slate-800 whitespace-nowrap">
                                                    {row.invoice || <span className="text-rose-500 italic">(kosong)</span>}
                                                </td>
                                                <td className="px-3 py-2 text-slate-700">{row.party || '-'}</td>
                                                <td className="px-3 py-2 text-slate-600 whitespace-nowrap">{row.payment_date || '-'}</td>
                                                <td className="px-3 py-2 text-slate-600 whitespace-nowrap">
                                                    {row.is_cutoff ? (
                                                        <span className="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold">CUTOFF</span>
                                                    ) : (
                                                        row.bank_code || '-'
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 text-right font-semibold text-slate-800 whitespace-nowrap">
                                                    {row.amount > 0 ? formatRupiah(row.amount) : '-'}
                                                </td>
                                                <td className="px-3 py-2 text-center whitespace-nowrap">
                                                    {row.status === 'valid' && (
                                                        <span className="inline-flex px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold">Valid</span>
                                                    )}
                                                    {row.status === 'skipped' && (
                                                        <span className="inline-flex px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold">Dilewati</span>
                                                    )}
                                                    {row.status === 'error' && (
                                                        <span className="inline-flex px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-bold">Gagal</span>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2">
                                                    {row.status === 'valid' ? (
                                                        <span className="text-emerald-700">
                                                            {row.source ? `${row.source} siap dilunasi` : 'Siap dilunasi'}
                                                        </span>
                                                    ) : (
                                                        <div className="space-y-0.5">
                                                            <div className={row.status === 'error' ? 'text-rose-700 font-medium' : 'text-amber-800 font-medium'}>
                                                                {row.reason}
                                                            </div>
                                                            {row.suggestion && (
                                                                <div className="text-[10px] text-slate-500">Saran: {row.suggestion}</div>
                                                            )}
                                                        </div>
                                                    )}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {filteredRows.length > MAX_RENDERED_ROWS && (
                            <div className="text-[11px] text-slate-500 shrink-0">
                                Menampilkan {MAX_RENDERED_ROWS} baris pertama di layar agar ringan. Seluruh {summary.total_rows} baris tetap diproses, dan tombol unduh CSV mencakup semua baris bermasalah/dilewati.
                            </div>
                        )}

                        {errorMessage && (
                            <div className="rounded-xl bg-rose-50 border border-rose-200 p-3 text-rose-700 whitespace-pre-line flex items-start gap-2 shrink-0">
                                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
                                <span>{errorMessage}</span>
                            </div>
                        )}

                        {/* Footer */}
                        <div className="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 shrink-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setStep('upload');
                                        setErrorMessage('');
                                    }}
                                    className="inline-flex items-center gap-1.5 px-3 py-2 border border-slate-200 text-slate-700 rounded-xl text-xs font-semibold hover:bg-slate-50"
                                >
                                    <RotateCcw className="w-3.5 h-3.5" /> Ganti File
                                </button>
                                {issueRows.length > 0 && (
                                    <button
                                        type="button"
                                        onClick={() => downloadFailedRowsCsv(issueRows, mode, 'bermasalah')}
                                        className="inline-flex items-center gap-1.5 px-3 py-2 border border-rose-200 bg-rose-50 text-rose-700 rounded-xl text-xs font-semibold hover:bg-rose-100"
                                    >
                                        <Download className="w-3.5 h-3.5" />
                                        Unduh {issueRows.length} Baris Bermasalah/Dilewati (.csv)
                                    </button>
                                )}
                            </div>
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={onClose}
                                    className="px-4 py-2 border border-slate-200 text-slate-700 rounded-xl text-xs font-semibold hover:bg-slate-50"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    onClick={handleExecute}
                                    disabled={isSubmitting || summary.valid_count === 0}
                                    className={`inline-flex items-center gap-1.5 px-4 py-2 text-white rounded-xl text-xs font-semibold disabled:opacity-50 ${accent.bg}`}
                                >
                                    {isSubmitting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                    {isSubmitting
                                        ? 'Memproses Pembayaran...'
                                        : `Proses ${summary.valid_count} Baris Valid`}
                                </button>
                            </div>
                        </div>
                    </div>
                )}

                {step === 'done' && resultData && (
                    <div className="p-6 space-y-4 text-xs">
                        <div className="rounded-2xl bg-emerald-50 border border-emerald-200 p-4 flex items-start gap-3">
                            <CheckCircle2 className="w-6 h-6 text-emerald-600 shrink-0 mt-0.5" />
                            <div className="space-y-1">
                                <div className="font-bold text-emerald-900 text-sm">
                                    {resultData.processed_count} {labels.itemUnit} berhasil dilunasi
                                </div>
                                <div className="text-emerald-800 font-semibold">
                                    Total: {formatRupiah(resultData.total_amount || 0)}
                                    {isCutoff ? ` (Pra-Cut-off, tanpa ${labels.actionVerb} Kas & Bank)` : ''}
                                </div>
                                {(resultData.skipped_count > 0 || resultData.error_count > 0) && (
                                    <div className="text-[11px] text-emerald-700 pt-0.5">
                                        Dilewati: <strong>{resultData.skipped_count}</strong> · Bermasalah (tidak diproses): <strong>{resultData.error_count}</strong>
                                    </div>
                                )}
                            </div>
                        </div>

                        {resultData.failed_rows?.length > 0 && (
                            <div className="rounded-xl bg-slate-50 border border-slate-200 p-3 space-y-2">
                                <div className="text-slate-700 font-semibold">
                                    Ada {resultData.failed_rows.length} baris yang belum terproses
                                </div>
                                <div className="text-[11px] text-slate-500 leading-snug">
                                    Unduh file sisa baris berikut (sudah dilengkapi kolom <strong>Alasan</strong> dan <strong>Saran</strong>) untuk diperbaiki lalu diunggah ulang.
                                </div>
                                <button
                                    type="button"
                                    onClick={() => downloadFailedRowsCsv(resultData.failed_rows, mode, 'sisa-gagal')}
                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-rose-600 text-white font-semibold hover:bg-rose-700"
                                >
                                    <Download className="w-3.5 h-3.5" />
                                    Unduh Sisa {resultData.failed_rows.length} Baris (.csv)
                                </button>
                            </div>
                        )}

                        <div className="pt-3 border-t border-slate-100 flex justify-end">
                            <button
                                type="button"
                                onClick={handleCloseDone}
                                className={`px-5 py-2 text-white rounded-xl text-xs font-semibold ${accent.bg}`}
                            >
                                Selesai &amp; Muat Ulang Data
                            </button>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}

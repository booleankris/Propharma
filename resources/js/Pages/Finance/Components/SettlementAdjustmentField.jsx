import React, { useId } from 'react';
import { formatRupiah } from './Utils';

/**
 * Parse signed Penambahan/Pengurangan input string into a finite number (2 decimals),
 * supporting raw digits (-100000, 50000.5) and Indonesian formatted thousands (-100.000, 1.250.000,50).
 */
export function parseAdjustmentAmount(rawValue) {
    const cleaned = String(rawValue ?? '')
        .replace(/rp/gi, '')
        .replace(/\s+/g, '')
        .trim();

    if (cleaned === '' || cleaned === '-' || cleaned === '+') {
        return 0;
    }

    let normalized = null;
    if (/^[+-]?\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(cleaned)) {
        normalized = cleaned.replace(/\./g, '').replace(',', '.');
    } else if (/^[+-]?\d*([.,]\d*)?$/.test(cleaned)) {
        normalized = cleaned.replace(',', '.');
    }

    if (normalized === null || normalized === '.' || normalized === '-.' || normalized === '+.') {
        return NaN;
    }

    const numeric = Number(normalized);
    if (!Number.isFinite(numeric)) {
        return NaN;
    }

    return Math.round(numeric * 100) / 100;
}

export function SettlementBulkSummaryCard({
    baseAmount = 0,
    adjustmentRaw = '',
    isCutoff = false,
    mode = 'payable', // 'payable' | 'receivable'
    accentColor = 'blue', // 'blue' | 'amber'
}) {
    const parsed = isCutoff ? 0 : parseAdjustmentAmount(adjustmentRaw);
    const isNaNInput = !isCutoff && Number.isNaN(parsed);
    const safeBase = Math.round((Number(baseAmount) || 0) * 100) / 100;
    const effectiveAdjustment = isNaNInput ? 0 : parsed;
    const netKasBank = Math.round((safeBase + effectiveAdjustment) * 100) / 100;
    const isBelowZero = !isCutoff && !isNaNInput && netKasBank < 0;

    const cardClass = isCutoff
        ? 'bg-indigo-50/70 border-indigo-200'
        : (accentColor === 'amber' ? 'bg-amber-50/70 border-amber-200' : 'bg-blue-50/70 border-blue-100');
    const amountClass = isBelowZero
        ? 'text-rose-600'
        : (isCutoff ? 'text-indigo-700' : (accentColor === 'amber' ? 'text-amber-700' : 'text-blue-700'));
    const headerLabel = mode === 'receivable'
        ? 'Total Nominal Pelunasan Piutang:'
        : 'Total Nominal Pelunasan:';
    const kasBankLabel = mode === 'receivable'
        ? 'Total Masuk Kas & Bank:'
        : 'Total Keluar Kas & Bank:';

    return (
        <div className={`p-3 border rounded-xl ${cardClass}`}>
            {!isCutoff && Math.abs(effectiveAdjustment) >= 0.005 ? (
                <div className="space-y-1.5">
                    <div className="flex items-center justify-between text-xs text-slate-600">
                        <span>{headerLabel}</span>
                        <span className="font-bold text-slate-800">{formatRupiah(safeBase)}</span>
                    </div>
                    <div className="flex items-center justify-between text-xs text-slate-600">
                        <span>Penambahan/Pengurangan:</span>
                        <span className={`font-bold ${effectiveAdjustment < 0 ? 'text-rose-600' : 'text-emerald-700'}`}>
                            {effectiveAdjustment > 0 ? `+${formatRupiah(effectiveAdjustment)}` : formatRupiah(effectiveAdjustment)}
                        </span>
                    </div>
                    <div className="pt-1.5 border-t border-slate-200/70 flex items-baseline justify-between">
                        <span className="text-slate-700 font-semibold text-xs">{kasBankLabel}</span>
                        <span className={`text-xl font-black ${amountClass}`}>{formatRupiah(netKasBank)}</span>
                    </div>
                </div>
            ) : (
                <>
                    <div className="text-slate-500 font-medium">{headerLabel}</div>
                    <div className={`text-xl font-black mt-0.5 ${amountClass}`}>
                        {formatRupiah(safeBase)}
                    </div>
                </>
            )}
        </div>
    );
}

/**
 * Shared form input for Penambahan / Pengurangan on Hutang & Piutang settlement modals,
 * ensuring Kas & Bank mutation reconciles when prior paid invoices have returs or unentered invoices exist.
 */
export function SettlementAdjustmentField({
    value,
    onChange,
    baseAmount = 0,
    mode = 'payable', // 'payable' | 'receivable'
    accentColor = 'blue', // 'blue' | 'amber'
    inputRef = null,
    hasSubmittedError = false,
    showSummary = true,
}) {
    const inputId = useId();
    const helpId = `${inputId}-help`;
    const errorId = `${inputId}-error`;

    const rawText = String(value ?? '');
    const parsedAdjustment = parseAdjustmentAmount(rawText);
    const isNaNInput = Number.isNaN(parsedAdjustment);
    const safeBase = Math.round((Number(baseAmount) || 0) * 100) / 100;
    const effectiveAdjustment = isNaNInput ? 0 : parsedAdjustment;
    const netKasBank = Math.round((safeBase + effectiveAdjustment) * 100) / 100;

    const isNegativeMode = rawText.trim().startsWith('-') || effectiveAdjustment < 0;
    const isPositiveMode = !isNegativeMode && (rawText.trim().startsWith('+') || effectiveAdjustment > 0);
    const isBelowZero = !isNaNInput && netKasBank < 0;
    const errorMessage = isNaNInput
        ? 'Masukkan angka penambahan atau pengurangan yang valid (contoh: -100000 atau 50000).'
        : (isBelowZero
            ? 'Total pembayaran setelah pengurangan tidak boleh kurang dari Rp 0.'
            : '');
    const showError = Boolean(errorMessage) && (hasSubmittedError || isNaNInput || isBelowZero);

    const ringClass = accentColor === 'amber' ? 'focus:ring-amber-500' : 'focus:ring-blue-500';
    const flowLabel = mode === 'receivable' ? 'Total Masuk Kas & Bank' : 'Total Keluar Kas & Bank';
    const summaryTheme = accentColor === 'amber'
        ? 'bg-amber-50/70 border-amber-200 text-amber-800'
        : 'bg-blue-50/70 border-blue-100 text-blue-700';

    const handleSetMode = (targetSign) => {
        const trimmed = rawText.trim();
        if (targetSign === '-') {
            if (trimmed === '' || trimmed === '0' || trimmed === '+') {
                onChange('-');
            } else if (!trimmed.startsWith('-')) {
                onChange('-' + trimmed.replace(/^\+/, ''));
            }
        } else {
            if (trimmed === '-') {
                onChange('');
            } else {
                onChange(trimmed.replace(/^[+-]/, ''));
            }
        }
        if (inputRef?.current) {
            inputRef.current.focus();
        }
    };

    const handleInputBlur = () => {
        const trimmed = rawText.trim();
        if (trimmed === '-' || trimmed === '+') {
            onChange('');
        }
    };

    return (
        <div className="space-y-3">
            <div>
                <div className="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                    <label htmlFor={inputId} className="block text-slate-700 font-semibold">
                        Penambahan/Pengurangan (Rp)
                    </label>
                    <div className="inline-flex items-center gap-1" role="group" aria-label="Pilih tanda penyesuaian">
                        <button
                            type="button"
                            aria-pressed={isNegativeMode}
                            onClick={() => handleSetMode('-')}
                            className={`px-2 py-0.5 rounded-lg text-[11px] font-semibold border transition cursor-pointer ${
                                isNegativeMode
                                    ? 'bg-rose-50 text-rose-700 border-rose-300'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                            }`}
                        >
                            − Pengurangan
                        </button>
                        <button
                            type="button"
                            aria-pressed={isPositiveMode}
                            onClick={() => handleSetMode('+')}
                            className={`px-2 py-0.5 rounded-lg text-[11px] font-semibold border transition cursor-pointer ${
                                isPositiveMode
                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-300'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                            }`}
                        >
                            + Penambahan
                        </button>
                        {rawText !== '' && (
                            <button
                                type="button"
                                onClick={() => onChange('')}
                                className="px-2 py-0.5 rounded-lg text-[11px] font-medium text-slate-500 hover:text-slate-700 hover:bg-slate-100 border border-transparent transition cursor-pointer"
                            >
                                Reset
                            </button>
                        )}
                    </div>
                </div>

                <input
                    ref={inputRef}
                    id={inputId}
                    name="adjustment_amount"
                    type="text"
                    inputMode="decimal"
                    autoCorrect="off"
                    spellCheck={false}
                    enterKeyHint="next"
                    placeholder="Contoh: -100000 untuk potongan retur atau 50000 untuk penambahan"
                    value={rawText}
                    onChange={(e) => onChange(e.target.value)}
                    onBlur={handleInputBlur}
                    aria-describedby={showError ? `${helpId} ${errorId}` : helpId}
                    aria-invalid={showError ? 'true' : undefined}
                    className={`w-full px-3 py-2 bg-white border rounded-xl text-xs font-semibold text-slate-900 focus:ring-2 focus:outline-none ${
                        showError ? 'border-rose-400 focus:ring-rose-500' : `border-slate-200 ${ringClass}`
                    }`}
                />

                <p id={helpId} className="text-[11px] text-slate-500 mt-1 leading-snug">
                    Isi nominal negatif (<code className="px-1 bg-slate-100 rounded">-</code>) untuk mengurangi kas/bank (misal potongan retur faktur lunas / belum terinput) atau positif untuk menambah pembayaran.
                </p>

                {showError && (
                    <p id={errorId} role="status" aria-live="polite" className="text-[11px] font-semibold text-rose-600 mt-1">
                        {errorMessage}
                    </p>
                )}
            </div>

            {showSummary && (
                <div className={`p-3 rounded-xl border text-xs space-y-1 ${summaryTheme}`}>
                    <div className="flex items-center justify-between text-slate-600">
                        <span>Nominal Pelunasan Tagihan:</span>
                        <span className="font-semibold text-slate-800">{formatRupiah(safeBase)}</span>
                    </div>
                    {Math.abs(effectiveAdjustment) >= 0.005 && (
                        <div className="flex items-center justify-between text-slate-600">
                            <span>Penambahan/Pengurangan:</span>
                            <span className={`font-bold ${effectiveAdjustment < 0 ? 'text-rose-600' : 'text-emerald-700'}`}>
                                {effectiveAdjustment > 0 ? `+${formatRupiah(effectiveAdjustment)}` : formatRupiah(effectiveAdjustment)}
                            </span>
                        </div>
                    )}
                    <div className="flex items-center justify-between pt-1 border-t border-slate-200/70 font-bold">
                        <span className="text-slate-700">{flowLabel}:</span>
                        <span className={`text-sm font-black ${isBelowZero ? 'text-rose-600' : ''}`}>
                            {formatRupiah(netKasBank)}
                        </span>
                    </div>
                </div>
            )}
        </div>
    );
}

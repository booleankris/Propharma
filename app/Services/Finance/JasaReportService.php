<?php

namespace App\Services\Finance;

use App\Exports\Report\BankSalesExport;
use App\Exports\Report\LiphExport;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\MedicineTransactions;
use App\Support\FinanceShift;
use App\Support\LiphTransactionScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Layanan laporan khusus transaksi Jasa (1 baris per transaksi).
 * Memisahkan nominal jasa riil dari mutasi "numpang lewat" (kas masuk + kas keluar di Kas Apotek)
 * serta memisahkan porsi obat apabila pasien menebus obat pada transaksi yang sama.
 */
class JasaReportService
{
    public const VALID_SCOPES = ['all', 'paid', 'cash', 'non_cash', 'unpaid'];

    /**
     * Cek ketersediaan tabel relasi Jasa (penting agar test SQLite lama tanpa tabel Jasa tetap aman).
     */
    public static function schemaReady(): bool
    {
        return Schema::hasTable('transaction_services') && Schema::hasTable('medicine_transactions');
    }

    /**
     * Format angka menjadi Rupiah tanpa desimal untuk deskripsi teks.
     */
    public static function formatRp(float|int $amount): string
    {
        return 'Rp ' . number_format((float) $amount, 0, ',', '.');
    }

    /**
     * Bentuk deskripsi mutasi Kas & Bank yang informatif untuk baris terkait transaksi Jasa.
     * Tetap mempertahankan catatan custom pengguna jika bukan teks bawaan sistem.
     */
    public static function resolveKasBankDescription(FinancePayment $payment, string $fallback = ''): string
    {
        $rawNotes = trim((string) ($payment->notes ?? ''));

        if (!in_array($payment->payment_type, ['PENJUALAN TUNAI', 'PENJUALAN NON TUNAI', 'JASA'], true)) {
            return $rawNotes !== '' ? $rawNotes : $fallback;
        }

        if ($rawNotes !== '' && str_contains(mb_strtolower($rawNotes), 'talangan ongkir')) {
            return $rawNotes;
        }

        $tx = $payment->relationLoaded('transaction') ? $payment->transaction : null;
        $service = ($tx && $tx->relationLoaded('service')) ? $tx->service : null;
        if (!$tx || !$service) {
            return $rawNotes !== '' ? $rawNotes : $fallback;
        }

        $isGenericNote = $rawNotes === ''
            || $rawNotes === 'Penerimaan penjualan tunai kasir'
            || str_starts_with($rawNotes, 'Penerimaan penjualan ')
            || str_starts_with($rawNotes, 'Pengeluaran pembayaran jasa');

        if (!$isGenericNote) {
            return $rawNotes;
        }

        $serviceName = trim((string) ($service->service_name ?: 'Jasa'));
        $jasaAmount = round((float) ($service->price ?? 0), 2);
        $txNet = self::resolveNetTotal($tx, $jasaAmount);
        $obatAmount = round(max(0, $txNet - $jasaAmount), 2);
        $patientName = self::resolvePatientName($tx);
        $doctorName = self::resolveDoctorName($tx);

        if ($payment->payment_type === 'JASA') {
            $desc = "Penyerahan jasa {$serviceName} (" . self::formatRp($jasaAmount) . ') dari Kas Apotek (numpang lewat)';
            if ($doctorName) {
                $desc .= " • {$doctorName}";
            }
            if ($patientName && $patientName !== 'Pelanggan Umum') {
                $desc .= " • Pasien: {$patientName}";
            }
            return $desc;
        }

        $method = strtoupper(trim((string) ($tx->payment_method ?: '')));
        $bank = trim((string) ($tx->transfer_bank_name ?: ($payment->account->name ?? 'Bank')));
        $viaLabel = $payment->payment_type === 'PENJUALAN TUNAI'
            ? 'Tunai (Kas Apotek)'
            : trim(($method !== '' ? $method : 'NON-TUNAI') . ($bank !== '' ? " via {$bank}" : ''));

        $desc = "Penerimaan Jasa {$serviceName} (" . self::formatRp($jasaAmount) . ')';
        if ($obatAmount > 0) {
            $desc .= ' + Obat (' . self::formatRp($obatAmount) . ')';
        }
        $desc .= " • {$viaLabel}";
        if ($patientName && $patientName !== 'Pelanggan Umum') {
            $desc .= " • Pasien: {$patientName}";
        }
        if ($doctorName) {
            $desc .= " • {$doctorName}";
        }

        return $desc;
    }

    /**
     * Hitung ringkasan riil Jasa untuk periode & filter tertentu (tanpa menggandakan numpang lewat).
     */
    public function summarize(
        array $targetPharmacyIds,
        string $startDate,
        string $endDate,
        string $search = '',
        string $paymentScope = 'all'
    ): array {
        if (!self::schemaReady()) {
            return array_merge(
                $this->emptySummary(),
                $this->summarizePaymentReportReference($targetPharmacyIds, $startDate, $endDate)
            );
        }

        $transactions = $this->baseQuery($targetPharmacyIds, $startDate, $endDate, 'all', $search)
            ->get();

        $totalJasaMasuk = 0.0;
        $jasaTunai = 0.0;
        $jasaNonTunai = 0.0;
        $jasaBelumLunas = 0.0;
        $totalObatTerkait = 0.0;
        $totalTagihanPasien = 0.0;
        $paidCount = 0;
        $cashCount = 0;
        $nonCashCount = 0;
        $unpaidCount = 0;
        $pureCount = 0;
        $mixedCount = 0;

        $normalizedScope = in_array($paymentScope, self::VALID_SCOPES, true) ? $paymentScope : 'all';
        $filteredCount = 0;
        $filteredJasaTotal = 0.0;

        foreach ($transactions as $tx) {
            $row = $this->formatRow($tx);
            $jasa = $row['jasa_amount'];
            $obat = $row['obat_amount'];
            $net = $row['net_total'];

            if ($row['payment_status'] === 'PAID') {
                $totalJasaMasuk += $jasa;
                $totalObatTerkait += $obat;
                $totalTagihanPasien += $net;
                $paidCount++;

                if ($row['payment_channel'] === 'CASH') {
                    $jasaTunai += $jasa;
                    $cashCount++;
                } else {
                    $jasaNonTunai += $jasa;
                    $nonCashCount++;
                }

                if ($row['is_mixed']) {
                    $mixedCount++;
                } else {
                    $pureCount++;
                }
            } else {
                $jasaBelumLunas += $jasa;
                $unpaidCount++;
            }

            if ($this->matchesPaymentScope($row, $normalizedScope)) {
                $filteredCount++;
                $filteredJasaTotal += $jasa;
            }
        }

        return array_merge([
            'totalJasaMasuk' => round($totalJasaMasuk, 2),
            'jasaTunai' => round($jasaTunai, 2),
            'jasaNonTunai' => round($jasaNonTunai, 2),
            'jasaBelumLunas' => round($jasaBelumLunas, 2),
            'totalObatTerkait' => round($totalObatTerkait, 2),
            'totalTagihanPasien' => round($totalTagihanPasien, 2),
            'txCount' => $transactions->count(),
            'paidCount' => $paidCount,
            'cashCount' => $cashCount,
            'nonCashCount' => $nonCashCount,
            'unpaidCount' => $unpaidCount,
            'pureCount' => $pureCount,
            'mixedCount' => $mixedCount,
            'filteredCount' => $filteredCount,
            'filteredJasaTotal' => round($filteredJasaTotal, 2),
        ], $this->summarizePaymentReportReference($targetPharmacyIds, $startDate, $endDate));
    }

    /**
     * Ringkas Jasa & Ongkir acuan Laporan Pembayaran (BankSalesExport) pada periode tanggal operasional yang sama.
     * Menjaga pengecualian aman apabila tabel/kolom opsional tidak ada pada skema test tertentu.
     */
    public function summarizePaymentReportReference(array $targetPharmacyIds, string $startDate, string $endDate): array
    {
        $result = [
            'laporanJasaTotal' => 0.0,
            'laporanJasaTunai' => 0.0,
            'laporanJasaNonTunai' => 0.0,
            'laporanJasaCount' => 0,
            'laporanOngkirTotal' => 0.0,
            'laporanOngkirTunai' => 0.0,
            'laporanOngkirNonTunai' => 0.0,
            'laporanOngkirCount' => 0,
        ];

        if (
            !Schema::hasTable('medicine_transactions')
            || !Schema::hasColumn('medicine_transactions', 'transaction_type')
            || !Schema::hasColumn('medicine_transactions', 'status')
        ) {
            return $result;
        }

        $startAt = FinanceShift::start($startDate);
        $untilAt = FinanceShift::endExclusive($endDate);
        $hasCartTable = Schema::hasTable('medicine_cart');

        $applyOperationalPeriodAndStatus = function (Builder $q) use ($targetPharmacyIds, $startAt, $untilAt, $hasCartTable) {
            $q->whereIn('pharmacy_id', $targetPharmacyIds);

            if ($hasCartTable) {
                LiphTransactionScope::applySalesStatus($q);
            } else {
                $q->where('status', 1);
            }

            $q->where(function (Builder $period) use ($startAt, $untilAt) {
                $period->where(function (Builder $main) use ($startAt, $untilAt) {
                    $main->where('created_at', '>=', $startAt)->where('created_at', '<', $untilAt);
                })->orWhere(function (Builder $legacy) use ($startAt, $untilAt) {
                    $legacy->whereNull('created_at')
                        ->where('updated_at', '>=', $startAt)
                        ->where('updated_at', '<', $untilAt);
                });
            });
        };

        if (Schema::hasTable('transaction_services')) {
            $jasaQuery = MedicineTransactions::with(['service'])
                ->where(function (Builder $q) {
                    $q->where('transaction_type', 'JASA')->orWhereHas('service');
                });
            if ($hasCartTable) {
                $jasaQuery->with(['transactions' => fn($q) => $q->select('id', 'transaction_id', 'status')->where('status', 1)]);
            }
            $applyOperationalPeriodAndStatus($jasaQuery);

            foreach ($jasaQuery->get() as $trx) {
                $rawType = strtoupper(trim((string) ($trx->transaction_type ?? '')));
                $effectiveType = LiphTransactionScope::resolveEffectiveTransactionType($trx);
                $typeGroup = LiphExport::TYPE_MAP[$effectiveType][0] ?? 'tunai';
                $originalLabel = (LiphExport::TYPE_MAP[$effectiveType] ?? (LiphExport::TYPE_MAP[$rawType] ?? []))[1] ?? '';
                $isReturnTrx = in_array($originalLabel, ['Retur Tunai', 'Retur Kredit'], true)
                    || in_array($rawType, ['RETUR JUAL', 'RETUR KREDIT'], true)
                    || str_starts_with(strtoupper(trim((string) ($trx->transaction_code ?? ''))), 'RT');
                $methodUpper = strtoupper(trim((string) ($trx->payment_method ?? 'CASH')));

                if ($isReturnTrx || $typeGroup === 'kredit' || in_array($methodUpper, ['KREDIT', 'BELUM BAYAR'], true)) {
                    continue;
                }

                $items = $hasCartTable ? collect($trx->transactions ?? []) : collect();
                $serviceAmt = (float) ($trx->service->price ?? 0);
                if ($serviceAmt <= 0 && $rawType === 'JASA' && $items->isEmpty() && is_numeric($trx->subtotal)) {
                    $serviceAmt = (float) $trx->subtotal;
                }
                if ($serviceAmt <= 0) {
                    continue;
                }

                $amt = (float) round($serviceAmt);
                $result['laporanJasaTotal'] += $amt;
                $result['laporanJasaCount']++;
                if (in_array($methodUpper, ['CASH', 'TUNAI', ''], true)) {
                    $result['laporanJasaTunai'] += $amt;
                } else {
                    $result['laporanJasaNonTunai'] += $amt;
                }
            }
        }

        if (
            Schema::hasColumn('medicine_transactions', 'has_doctor_shipping_fee')
            && Schema::hasColumn('medicine_transactions', 'doctor_shipping_fee')
        ) {
            $ongkirQuery = MedicineTransactions::query()
                ->where('has_doctor_shipping_fee', 1)
                ->where('doctor_shipping_fee', '>', 0);
            $applyOperationalPeriodAndStatus($ongkirQuery);

            foreach ($ongkirQuery->get() as $trx) {
                $shipCat = BankSalesExport::resolveShippingCategory($trx);
                $shipCatUpper = strtoupper(trim((string) $shipCat));
                if ($shipCat === null || in_array($shipCatUpper, ['KREDIT', 'BELUM BAYAR'], true)) {
                    continue;
                }

                $shipAmt = (float) round((float) ($trx->doctor_shipping_fee ?? 0));
                if ($shipAmt <= 0) {
                    continue;
                }

                $shipMethod = strtoupper(trim((string) (!empty($trx->doctor_shipping_payment_method)
                    ? $trx->doctor_shipping_payment_method
                    : ($trx->payment_method ?? 'CASH'))));

                $result['laporanOngkirTotal'] += $shipAmt;
                $result['laporanOngkirCount']++;
                if (in_array($shipMethod, ['CASH', 'TUNAI', ''], true)) {
                    $result['laporanOngkirTunai'] += $shipAmt;
                } else {
                    $result['laporanOngkirNonTunai'] += $shipAmt;
                }
            }
        }

        return $result;
    }

    /**
     * Ambil daftar transaksi Jasa berpaginasi (1 baris per transaksi).
     */
    public function paginate(
        array $targetPharmacyIds,
        string $startDate,
        string $endDate,
        string $paymentScope = 'all',
        string $search = '',
        int $perPage = 25,
        int $page = 1
    ): LengthAwarePaginator {
        if (!self::schemaReady()) {
            return new LengthAwarePaginator([], 0, $perPage, max(1, $page));
        }

        $query = $this->baseQuery($targetPharmacyIds, $startDate, $endDate, $paymentScope, $search)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($paymentScope === 'all') {
            $paginator = $query->paginate($perPage, ['*'], 'page', max(1, $page));
            $paginator->getCollection()->transform(fn($tx) => $this->formatRow($tx));
            return $paginator;
        }

        // Beberapa filter (mis. pelunasan piutang pada transaksi kredit) bergantung pada relasi payments,
        // sehingga pemfilteran scope dilakukan konsisten atas koleksi terformat lalu dipaginasi.
        $allFormatted = $query->get()
            ->map(fn($tx) => $this->formatRow($tx))
            ->filter(fn(array $row) => $this->matchesPaymentScope($row, $paymentScope))
            ->values();

        $total = $allFormatted->count();
        $safePage = max(1, $page);
        $slice = $allFormatted->slice(($safePage - 1) * $perPage, $perPage)->values();

        return new LengthAwarePaginator($slice, $total, $perPage, $safePage, [
            'path' => request()?->url() ?: '/finance/jasa',
            'query' => request()?->query() ?: [],
        ]);
    }

    /**
     * Ambil seluruh baris terformat secara kronologis untuk export Excel.
     */
    public function exportRows(
        array $targetPharmacyIds,
        string $startDate,
        string $endDate,
        string $paymentScope = 'all',
        string $search = ''
    ): Collection {
        if (!self::schemaReady()) {
            return collect();
        }

        $rows = $this->baseQuery($targetPharmacyIds, $startDate, $endDate, $paymentScope, $search)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn($tx) => $this->formatRow($tx));

        if ($paymentScope === 'all') {
            return $rows->values();
        }

        return $rows
            ->filter(fn(array $row) => $this->matchesPaymentScope($row, $paymentScope))
            ->values();
    }

    /**
     * Bangun satu baris transaksi Jasa yang bersih dan mudah dipahami.
     */
    public function formatRow(MedicineTransactions $tx): array
    {
        $service = $tx->service;
        $serviceName = trim((string) ($service?->service_name ?: 'Jasa Medis'));
        $jasaAmount = round((float) ($service?->price ?? 0), 2);
        $discountAmount = round((float) ($tx->discount ?? 0), 2);
        $netTotal = self::resolveNetTotal($tx, $jasaAmount);
        $obatAmount = round(max(0, $netTotal - $jasaAmount), 2);
        $isMixed = $obatAmount > 0;

        $patientName = self::resolvePatientName($tx) ?: 'Pelanggan Umum';
        $doctorName = self::resolveDoctorName($tx);
        $cashierName = $tx->relationLoaded('user') ? ($tx->user?->name ?: 'Kasir') : 'Kasir';

        $method = strtoupper(trim((string) ($tx->payment_method ?: 'CASH')));
        $payments = $tx->relationLoaded('payments') ? $tx->payments : collect();

        $salesInflows = $payments->filter(function (FinancePayment $p) {
            if (!in_array($p->payment_type, ['PENJUALAN TUNAI', 'PENJUALAN NON TUNAI'], true)) {
                return false;
            }
            $notes = mb_strtolower((string) ($p->notes ?? ''));
            return !str_contains($notes, 'talangan ongkir');
        })->values();
        $salesInflow = $salesInflows->first();
        $piutangPayments = $payments->where('payment_type', 'PIUTANG');
        $piutangPaid = round((float) $piutangPayments->sum('amount'), 2);
        $jasaOutflow = $payments->firstWhere('payment_type', 'JASA');

        $isUnpaidMethod = in_array($method, ['BELUM BAYAR', 'KREDIT'], true);
        $settledViaPiutang = $isUnpaidMethod && $piutangPaid >= $netTotal && $netTotal > 0;
        $isPaid = !$isUnpaidMethod || $settledViaPiutang;

        if (!$isPaid) {
            $paymentChannel = 'UNPAID';
            $methodLabel = $method === 'KREDIT' ? 'Kredit / Piutang' : 'Belum Bayar';
            $accountName = 'Piutang Usaha';
            $paymentStatusLabel = 'Belum Lunas';
        } elseif ($settledViaPiutang) {
            $lastPiutang = $piutangPayments->last();
            $accType = $lastPiutang?->account?->account_type;
            $paymentChannel = $accType === 'bank' ? 'NON_CASH' : 'CASH';
            $methodLabel = 'Pelunasan Piutang';
            $accountName = $lastPiutang?->account?->name ?: 'Kas / Bank';
            $paymentStatusLabel = 'Lunas (Piutang)';
        } elseif (in_array($method, ['CASH', 'TUNAI', ''], true)) {
            $paymentChannel = 'CASH';
            $methodLabel = 'Tunai';
            $accountName = $salesInflow?->account?->name ?: 'Kas Apotek (Tunai)';
            $paymentStatusLabel = 'Lunas';
        } elseif (!empty($tx->is_split_bill) && (float) ($tx->split_cash_amount ?? 0) > 0) {
            $paymentChannel = 'NON_CASH';
            $methodLabel = \App\Support\PaymentMethod::receiptLabel($method, $tx->transfer_bank_name, null, true);
            $shortBank = $tx->transfer_bank_name
                ? FinanceAccount::extractShortBankName($tx->transfer_bank_name)
                : '';
            $bankAccName = $salesInflows->firstWhere('payment_type', 'PENJUALAN NON TUNAI')?->account?->name
                ?: ($shortBank !== '' ? "Bank {$shortBank}" : 'Rekening Bank');
            $accountName = "Kas Apotek + {$bankAccName}";
            $paymentStatusLabel = 'Lunas (Split Bill)';
        } else {
            $paymentChannel = 'NON_CASH';
            $methodLabel = $method;
            $shortBank = $tx->transfer_bank_name
                ? FinanceAccount::extractShortBankName($tx->transfer_bank_name)
                : '';
            $accountName = $salesInflow?->account?->name
                ?: ($shortBank !== '' ? "Bank {$shortBank}" : 'Rekening Bank');
            $paymentStatusLabel = 'Lunas';
        }

        $txAt = $tx->created_at ?? $tx->updated_at;
        $carbonAt = $txAt ? Carbon::parse($txAt) : now();
        $operationalDate = FinanceShift::operationalDate($carbonAt) ?? $carbonAt->toDateString();

        $description = $this->buildTransactionDescription(
            $serviceName,
            $jasaAmount,
            $obatAmount,
            $netTotal,
            $patientName,
            $doctorName,
            $paymentChannel,
            $methodLabel,
            $accountName,
            $isPaid,
            $jasaOutflow !== null
        );

        return [
            'id' => $tx->id,
            'transaction_code' => $tx->transaction_code ?: ('JSA-' . str_pad((string) $tx->id, 5, '0', STR_PAD_LEFT)),
            'operational_date' => $operationalDate,
            'date' => Carbon::parse($operationalDate)->format('d/m/Y'),
            'time' => $carbonAt->format('H:i'),
            'service_name' => $serviceName,
            'doctor_service_id' => $service?->doctor_service_id,
            'patient_name' => $patientName,
            'doctor_name' => $doctorName,
            'cashier_name' => $cashierName,
            'jasa_amount' => $jasaAmount,
            'obat_amount' => $obatAmount,
            'discount_amount' => $discountAmount,
            'net_total' => $netTotal,
            'payment_method' => $method,
            'payment_method_label' => $methodLabel,
            'payment_channel' => $paymentChannel,
            'payment_status' => $isPaid ? 'PAID' : 'UNPAID',
            'payment_status_label' => $paymentStatusLabel,
            'is_mixed' => $isMixed,
            'account_name' => $accountName,
            'has_passthrough_outflow' => $jasaOutflow !== null,
            'passthrough_amount' => round((float) ($jasaOutflow?->amount ?? 0), 2),
            'description' => $description,
        ];
    }

    /**
     * Buat query dasar transaksi Jasa sesuai cabang, tanggal operasional, metode, dan kata kunci.
     */
    protected function baseQuery(
        array $targetPharmacyIds,
        string $startDate,
        string $endDate,
        string $paymentScope = 'all',
        string $search = ''
    ): Builder {
        $with = ['service', 'patients', 'debtors', 'user', 'payments.account'];
        if (Schema::hasTable('doctors')) {
            $with[] = 'doctors';
        }

        $query = MedicineTransactions::with($with)
            ->whereIn('pharmacy_id', $targetPharmacyIds)
            ->where('status', 1)
            ->whereHas('service');

        $startAt = FinanceShift::start($startDate);
        $untilAt = FinanceShift::endExclusive($endDate);

        $query->where(function (Builder $period) use ($startAt, $untilAt) {
            $period->where(function (Builder $main) use ($startAt, $untilAt) {
                $main->where('created_at', '>=', $startAt)->where('created_at', '<', $untilAt);
            })->orWhere(function (Builder $legacy) use ($startAt, $untilAt) {
                $legacy->whereNull('created_at')
                    ->where('updated_at', '>=', $startAt)
                    ->where('updated_at', '<', $untilAt);
            });
        });

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $query->where(function (Builder $q) use ($trimmed) {
                $q->where('transaction_code', 'like', "%{$trimmed}%")
                    ->orWhere('payment_method', 'like', "%{$trimmed}%")
                    ->orWhere('transfer_bank_name', 'like', "%{$trimmed}%")
                    ->orWhereHas('service', fn(Builder $s) => $s->where('service_name', 'like', "%{$trimmed}%"))
                    ->orWhereHas('patients', fn(Builder $p) => $p->where('name', 'like', "%{$trimmed}%"))
                    ->orWhereHas('debtors', fn(Builder $d) => $d->where('name', 'like', "%{$trimmed}%"))
                    ->orWhereHas('user', fn(Builder $u) => $u->where('name', 'like', "%{$trimmed}%"));

                if (Schema::hasTable('doctors')) {
                    $q->orWhereHas('doctors', fn(Builder $doc) => $doc->where('name', 'like', "%{$trimmed}%"));
                }
            });
        }

        if ($paymentScope === 'cash') {
            $query->where(function (Builder $q) {
                $q->whereNull('payment_method')
                    ->orWhere('payment_method', '')
                    ->orWhereIn('payment_method', ['CASH', 'TUNAI', 'BELUM BAYAR', 'KREDIT']);
            });
        } elseif ($paymentScope === 'unpaid') {
            $query->whereIn('payment_method', ['BELUM BAYAR', 'KREDIT']);
        }

        return $query;
    }

    protected function matchesPaymentScope(array $row, string $scope): bool
    {
        return match ($scope) {
            'paid' => $row['payment_status'] === 'PAID',
            'cash' => $row['payment_status'] === 'PAID' && $row['payment_channel'] === 'CASH',
            'non_cash' => $row['payment_status'] === 'PAID' && $row['payment_channel'] === 'NON_CASH',
            'unpaid' => $row['payment_status'] === 'UNPAID',
            default => true,
        };
    }

    protected function buildTransactionDescription(
        string $serviceName,
        float $jasaAmount,
        float $obatAmount,
        float $netTotal,
        string $patientName,
        ?string $doctorName,
        string $paymentChannel,
        string $methodLabel,
        string $accountName,
        bool $isPaid,
        bool $hasPassthroughOutflow
    ): string {
        $parts = [];
        $head = "Jasa {$serviceName} (" . self::formatRp($jasaAmount) . ')';
        if ($obatAmount > 0) {
            $head .= ' + Obat (' . self::formatRp($obatAmount) . ')';
        }
        $parts[] = $head;

        if ($patientName !== '' && $patientName !== 'Pelanggan Umum') {
            $parts[] = "Pasien: {$patientName}";
        }
        if ($doctorName) {
            $parts[] = $doctorName;
        }

        if (!$isPaid) {
            $parts[] = "{$methodLabel} • Belum masuk ke Kas/Bank";
        } elseif ($paymentChannel === 'CASH') {
            $cashNote = $obatAmount > 0
                ? "Dibayar Tunai (Total " . self::formatRp($netTotal) . " ke {$accountName})"
                : "Dibayar Tunai ({$accountName})";
            if ($hasPassthroughOutflow) {
                $cashNote .= ' • Jasa riil tanpa baris keluar laci';
            }
            $parts[] = $cashNote;
        } else {
            $parts[] = "Dibayar {$methodLabel} → {$accountName}";
        }

        return implode(' • ', $parts);
    }

    protected static function resolveNetTotal(MedicineTransactions $tx, float $jasaAmount): float
    {
        $subtotal = (float) ($tx->subtotal ?? 0);
        $discount = (float) ($tx->discount ?? 0);
        if ($subtotal <= 0 && $jasaAmount > 0) {
            return round($jasaAmount, 2);
        }
        return round(max(0, $subtotal - $discount), 2);
    }

    protected static function resolvePatientName(MedicineTransactions $tx): ?string
    {
        $patient = $tx->relationLoaded('patients') ? ($tx->patients?->name ?? null) : null;
        if ($patient) {
            return trim((string) $patient);
        }
        $debtor = $tx->relationLoaded('debtors') ? ($tx->debtors?->name ?? null) : null;
        return $debtor ? trim((string) $debtor) : null;
    }

    protected static function resolveDoctorName(MedicineTransactions $tx): ?string
    {
        if (!$tx->relationLoaded('doctors') || !$tx->doctors) {
            return null;
        }
        $name = trim((string) ($tx->doctors->name ?? ''));
        return $name !== '' ? $name : null;
    }

    protected function emptySummary(): array
    {
        return [
            'totalJasaMasuk' => 0.0,
            'jasaTunai' => 0.0,
            'jasaNonTunai' => 0.0,
            'jasaBelumLunas' => 0.0,
            'totalObatTerkait' => 0.0,
            'totalTagihanPasien' => 0.0,
            'txCount' => 0,
            'paidCount' => 0,
            'cashCount' => 0,
            'nonCashCount' => 0,
            'unpaidCount' => 0,
            'pureCount' => 0,
            'mixedCount' => 0,
            'filteredCount' => 0,
            'filteredJasaTotal' => 0.0,
            'laporanJasaTotal' => 0.0,
            'laporanJasaTunai' => 0.0,
            'laporanJasaNonTunai' => 0.0,
            'laporanJasaCount' => 0,
            'laporanOngkirTotal' => 0.0,
            'laporanOngkirTunai' => 0.0,
            'laporanOngkirNonTunai' => 0.0,
            'laporanOngkirCount' => 0,
        ];
    }
}

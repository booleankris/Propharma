<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class KasBankMutationQuery
{
    private const EXCLUDED_TYPES = [
        'KREDIT CUTOFF',
        'PIUTANG CUTOFF',
        'CASH CUTOFF',
        'PENYESUAIAN HUTANG',
        'PENYESUAIAN PIUTANG',
        'RETUR',
        'DISKON',
        'BIAYA NON KAS',
    ];

    private const CATEGORY_SEARCH_MAP = [
        'penjualan tunai' => 'PENJUALAN TUNAI',
        'penjualan non-tunai' => 'PENJUALAN NON TUNAI',
        'penjualan non tunai' => 'PENJUALAN NON TUNAI',
        'piutang' => 'PIUTANG',
        'penambahan piutang' => 'TAMBAHAN PIUTANG',
        'tambahan piutang' => 'TAMBAHAN PIUTANG',
        'pembelian cash' => 'CASH',
        'hutang' => 'KREDIT',
        'penambahan hutang' => 'TAMBAHAN HUTANG',
        'tambahan hutang' => 'TAMBAHAN HUTANG',
        'konsinyasi' => 'KONSINYASI',
        'biaya' => 'BIAYA',
        'pendapatan' => 'PENDAPATAN',
        'setor' => 'SETOR',
        'tarik tunai' => 'TARIK TUNAI',
        'transfer' => 'TRANSFER BANK',
        'saldo awal' => 'SALDO AWAL',
        'opname' => 'PENYESUAIAN SALDO',
        'penyesuaian' => 'PENYESUAIAN SALDO',
        'retur' => 'RETUR PENJUALAN',
        'refund' => 'RETUR PENJUALAN',
        'ongkir' => 'ONGKIR',
        'jasa' => 'JASA',
    ];

    /**
     * Normalisasi rentang tanggal filter Kas & Bank (fallback aman jika tanggal invalid atau terbalik).
     *
     * @return array{start: string, end: string, is_custom: bool}
     */
    public static function resolveDateRange(?string $rawStart, ?string $rawEnd, string $fallbackStart, string $fallbackEnd): array
    {
        $parsedStart = self::parseValidDate($rawStart);
        $parsedEnd = self::parseValidDate($rawEnd);

        if ($parsedStart !== null && $parsedEnd !== null) {
            if ($parsedStart > $parsedEnd) {
                [$parsedStart, $parsedEnd] = [$parsedEnd, $parsedStart];
            }

            return [
                'start' => $parsedStart,
                'end' => $parsedEnd,
                'is_custom' => true,
            ];
        }

        return [
            'start' => $fallbackStart,
            'end' => $fallbackEnd,
            'is_custom' => false,
        ];
    }

    private static function parseValidDate(?string $value): ?string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }

        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
                return Carbon::createFromFormat('Y-m-d', $trimmed)->toDateString();
            }

            return Carbon::parse($trimmed)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Terapkan filter cabang, akun Kas & Bank, rentang tanggal, arah mutasi, dan pencarian secara konsisten
     * untuk tabel Buku Mutasi Kas & Bank dan Export Excel.
     */
    public static function apply(
        Builder $query,
        int $activePharmacyId,
        array $targetPharmacyIds,
        ?int $filterAccountId = null,
        string $filterDirection = 'ALL',
        ?string $startDate = null,
        ?string $endDate = null,
        string $search = '',
        bool $hideJasaPassthrough = false
    ): Builder {
        $direction = strtoupper(trim($filterDirection));
        if (!in_array($direction, ['ALL', 'IN', 'OUT'], true)) {
            $direction = 'ALL';
        }

        $query->whereNotIn('payment_type', self::EXCLUDED_TYPES);
        if ($hideJasaPassthrough) {
            $query->where('payment_type', '!=', 'JASA');
        }

        // Pastikan baris dimiliki rekening Kas & Bank aktif pada cabang aktif (termasuk transfer masuk).
        $query->where(function (Builder $q) use ($activePharmacyId) {
            $q->whereHas('account', function (Builder $acc) use ($activePharmacyId) {
                $acc->where('category', 'Kas & Bank')
                    ->where('pharmacy_id', $activePharmacyId)
                    ->where('is_active', true);
            })->orWhere(function (Builder $transferQ) use ($activePharmacyId) {
                $transferQ->whereIn('payment_type', FinanceAccountBalanceResolver::TRANSFER_TYPES)
                    ->whereHas('transferAccount', function (Builder $acc) use ($activePharmacyId) {
                        $acc->where('category', 'Kas & Bank')
                            ->where('pharmacy_id', $activePharmacyId)
                            ->where('is_active', true);
                    });
            });
        });

        // Branch scope tunggal agar mutasi selalu konsisten dengan kartu rekening.
        $query->where(function (Builder $q) use ($targetPharmacyIds) {
            $q->whereHas('receiving', fn (Builder $sub) => $sub->whereIn('pharmacy_id', $targetPharmacyIds))
                ->orWhereHas('transaction', fn (Builder $sub) => $sub->whereIn('pharmacy_id', $targetPharmacyIds))
                ->orWhere(function (Builder $sub) use ($targetPharmacyIds) {
                    $sub->whereNotNull('opening_invoice_id')
                        ->whereIn('pharmacy_id', $targetPharmacyIds);
                })
                ->orWhere(function (Builder $sub) use ($targetPharmacyIds) {
                    $sub->where('payment_type', 'BIAYA')
                        ->where(function (Builder $sub2) use ($targetPharmacyIds) {
                            $sub2->whereIn('pharmacy_id', $targetPharmacyIds)
                                ->orWhereNull('pharmacy_id');
                        });
                })
                ->orWhere(function (Builder $sub) use ($targetPharmacyIds) {
                    $sub->where('payment_type', 'PENDAPATAN')
                        ->whereIn('pharmacy_id', $targetPharmacyIds);
                })
                ->orWhere(function (Builder $sub) use ($targetPharmacyIds) {
                    $sub->whereIn('payment_type', FinanceAccountBalanceResolver::TRANSFER_TYPES)
                        ->whereIn('pharmacy_id', $targetPharmacyIds);
                })
                ->orWhere(function (Builder $sub) use ($targetPharmacyIds) {
                    $sub->whereIn('payment_type', ['PENJUALAN TUNAI', 'PENJUALAN NON TUNAI', 'RETUR PENJUALAN', 'ONGKIR', 'JASA', 'TAMBAHAN HUTANG', 'TAMBAHAN PIUTANG'])
                        ->whereIn('pharmacy_id', $targetPharmacyIds);
                })
                ->orWhere('payment_type', 'SALDO AWAL')
                ->orWhere('payment_type', 'PENYESUAIAN SALDO');
        });

        // Filter rentang tanggal.
        if (!empty($startDate) && !empty($endDate)) {
            $query->whereDate('payment_date', '>=', $startDate)
                ->whereDate('payment_date', '<=', $endDate);
        } elseif (!empty($startDate)) {
            $query->whereDate('payment_date', '>=', $startDate);
        } elseif (!empty($endDate)) {
            $query->whereDate('payment_date', '<=', $endDate);
        }

        // Filter rekening Kas & Bank tertentu (termasuk transfer masuk ke rekening tersebut).
        if ($filterAccountId) {
            $query->where(function (Builder $q) use ($filterAccountId) {
                $q->where('account_id', $filterAccountId)
                    ->orWhere(function (Builder $sub) use ($filterAccountId) {
                        $sub->where('transfer_account_id', $filterAccountId)
                            ->whereIn('payment_type', FinanceAccountBalanceResolver::TRANSFER_TYPES);
                    });
            });
        }

        // Filter arah transaksi (kecualikan PENYESUAIAN SALDO & SALDO AWAL agar selaras dengan Masuk/Keluar operasional).
        if ($direction === 'IN') {
            $query->where(function (Builder $q) use ($filterAccountId) {
                $q->whereIn('payment_type', FinanceAccountBalanceResolver::INFLOW_TYPES);
                if ($filterAccountId) {
                    $q->orWhere(function (Builder $sub) use ($filterAccountId) {
                        $sub->where('transfer_account_id', $filterAccountId)
                            ->whereIn('payment_type', FinanceAccountBalanceResolver::TRANSFER_TYPES);
                    });
                } else {
                    $q->orWhere(function (Builder $sub) {
                        $sub->whereNotNull('transfer_account_id')
                            ->whereIn('payment_type', FinanceAccountBalanceResolver::TRANSFER_TYPES);
                    });
                }
            });
        } elseif ($direction === 'OUT') {
            $nonTransferOutflows = array_values(array_diff(
                FinanceAccountBalanceResolver::OUTFLOW_TYPES,
                FinanceAccountBalanceResolver::TRANSFER_TYPES
            ));
            $query->where(function (Builder $q) use ($filterAccountId, $nonTransferOutflows) {
                $q->whereIn('payment_type', $nonTransferOutflows);
                if ($filterAccountId) {
                    $q->orWhere(function (Builder $sub) use ($filterAccountId) {
                        $sub->where('account_id', $filterAccountId)
                            ->whereIn('payment_type', FinanceAccountBalanceResolver::TRANSFER_TYPES);
                    });
                } else {
                    $q->orWhereIn('payment_type', FinanceAccountBalanceResolver::TRANSFER_TYPES);
                }
            });
        }

        // Pencarian teks di seluruh kolom yang ditampilkan pada tabel mutasi.
        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $lowerSearch = mb_strtolower($trimmedSearch);
            $matchedCategoryTypes = [];
            foreach (self::CATEGORY_SEARCH_MAP as $keyword => $paymentType) {
                if (str_contains($keyword, $lowerSearch) || str_contains($lowerSearch, $keyword)) {
                    $matchedCategoryTypes[] = $paymentType;
                }
            }
            $matchedCategoryTypes = array_values(array_unique($matchedCategoryTypes));

            $fallbackDocTarget = null;
            if (preg_match('/^(BY|PL|SA|OPN|ONG|JSA|MUT)-0*(\d+)$/i', $trimmedSearch, $matches) === 1) {
                $prefix = strtoupper($matches[1]);
                $idNum = (int) $matches[2];
                if ($idNum > 0) {
                    $fallbackDocTarget = [
                        'id' => $idNum,
                        'payment_type' => match ($prefix) {
                            'BY' => 'BIAYA',
                            'PL' => 'PENDAPATAN',
                            'SA' => 'SALDO AWAL',
                            'OPN' => 'PENYESUAIAN SALDO',
                            'ONG' => 'ONGKIR',
                            'JSA' => 'JASA',
                            default => null,
                        },
                    ];
                }
            }

            $query->where(function (Builder $q) use ($trimmedSearch, $matchedCategoryTypes, $fallbackDocTarget) {
                $q->where('reference_number', 'like', "%{$trimmedSearch}%")
                    ->orWhere('notes', 'like', "%{$trimmedSearch}%")
                    ->orWhere('recipient', 'like', "%{$trimmedSearch}%")
                    ->orWhere('payment_type', 'like', "%{$trimmedSearch}%")
                    ->orWhereHas('transaction', function (Builder $sub) use ($trimmedSearch) {
                        $sub->where('transaction_code', 'like', "%{$trimmedSearch}%")
                            ->orWhereHas('debtors', fn (Builder $d) => $d->where('name', 'like', "%{$trimmedSearch}%"))
                            ->orWhereHas('patients', fn (Builder $p) => $p->where('name', 'like', "%{$trimmedSearch}%"))
                            ->when(
                                Schema::hasTable('transaction_services'),
                                fn (Builder $txQ) => $txQ->orWhereHas('service', fn (Builder $s) => $s->where('service_name', 'like', "%{$trimmedSearch}%"))
                            )
                            ->when(
                                Schema::hasTable('doctors'),
                                fn (Builder $txQ) => $txQ->orWhereHas('doctors', fn (Builder $doc) => $doc->where('name', 'like', "%{$trimmedSearch}%"))
                            );
                    })
                    ->orWhereHas('receivingDetail', function (Builder $sub) use ($trimmedSearch) {
                        $sub->where('invoice_number', 'like', "%{$trimmedSearch}%")
                            ->orWhereHas('creditor', fn (Builder $c) => $c->where('name', 'like', "%{$trimmedSearch}%"));
                    })
                    ->orWhereHas('openingInvoice', function (Builder $sub) use ($trimmedSearch) {
                        $sub->where('invoice_number', 'like', "%{$trimmedSearch}%")
                            ->orWhereHas('creditor', fn (Builder $c) => $c->where('name', 'like', "%{$trimmedSearch}%"))
                            ->orWhereHas('debtor', fn (Builder $d) => $d->where('name', 'like', "%{$trimmedSearch}%"));
                    })
                    ->orWhereHas('account', function (Builder $sub) use ($trimmedSearch) {
                        $sub->where('name', 'like', "%{$trimmedSearch}%")
                            ->orWhere('code', 'like', "%{$trimmedSearch}%");
                    })
                    ->orWhereHas('transferAccount', function (Builder $sub) use ($trimmedSearch) {
                        $sub->where('name', 'like', "%{$trimmedSearch}%")
                            ->orWhere('code', 'like', "%{$trimmedSearch}%");
                    })
                    ->orWhereHas('expenseAccount', function (Builder $sub) use ($trimmedSearch) {
                        $sub->where('name', 'like', "%{$trimmedSearch}%")
                            ->orWhere('code', 'like', "%{$trimmedSearch}%");
                    })
                    ->orWhereHas('incomeAccount', function (Builder $sub) use ($trimmedSearch) {
                        $sub->where('name', 'like', "%{$trimmedSearch}%")
                            ->orWhere('code', 'like', "%{$trimmedSearch}%");
                    })
                    ->orWhereHas('creator', fn (Builder $sub) => $sub->where('name', 'like', "%{$trimmedSearch}%"));

                if (!empty($matchedCategoryTypes)) {
                    $q->orWhereIn('payment_type', $matchedCategoryTypes);
                }
                if ($fallbackDocTarget !== null) {
                    $q->orWhere(function (Builder $docQ) use ($fallbackDocTarget) {
                        $docQ->where('id', $fallbackDocTarget['id']);
                        if ($fallbackDocTarget['payment_type'] !== null) {
                            $docQ->where('payment_type', $fallbackDocTarget['payment_type']);
                        }
                    });
                }
            });
        }

        return $query;
    }
}

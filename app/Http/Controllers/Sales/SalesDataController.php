<?php

namespace App\Http\Controllers\Sales;

use App\Exports\Report\SalesDataExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SalesController;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\MedicineCart;
use App\Models\MedicineTransactions;
use App\Models\Pharmacies;
use App\Models\Retur;
use App\Models\User;
use App\Support\FinanceShift;
use Carbon\Carbon;
use Illuminate\Http\Request;
use DataTables;
use Form;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;

class SalesDataController extends Controller
{
    public function index(Request $request)
    {
        $restrictedRole    = getRestrictedOnlineRole();
        $restrictedChannel = getRestrictedOnlineChannelKey();

        if ($request->ajax()) {

            $search   = trim((string) $request->input('search.value'));
            $searchScope = $request->input('search_scope', 'all');
            $dateFrom = $request->input('date_from');
            $dateTo   = $request->input('date_to');
            // Jika user dibatasi role online (Online, Online Shopee, Online Grab, Digital), kunci channel ke role mereka
            $channel  = $restrictedChannel ?: $request->input('channel');

            $query = MedicineCart::query()
                ->join('medicine_transactions', 'medicine_transactions.id', '=', 'medicine_cart.transaction_id')
                ->with(['transactions.patients', 'transactions.user.roles', 'transactions.transactions.user.roles', 'transactions', 'user.roles'])
                ->where('medicine_transactions.status', 1)
                ->where('medicine_cart.status', 1)
                ->whereHas('transactions', function ($transaction) {
                    $transaction->where('pharmacy_id', getActivePharmacyId());
                })
                ->selectRaw('
                transaction_id,
                MAX(medicine_cart.user_id) as user_id,
                MAX(medicine_transactions.transaction_code) as transaction_code,
                MAX(COALESCE(medicine_transactions.created_at, medicine_transactions.updated_at)) as updated_at,
                SUM(ROUND(COALESCE(medicine_cart.discount, 0))) as totaldiscount,
                MAX(medicine_cart.status) as status,
                SUM(ROUND(COALESCE(medicine_cart.final_price, medicine_cart.total_price, (ROUND(COALESCE(medicine_cart.item_price, 0)) * COALESCE(medicine_cart.quantity, 0)) - ROUND(COALESCE(medicine_cart.discount, 0))))) as final_price,
                SUM(ROUND(COALESCE(medicine_cart.total_price, COALESCE(medicine_cart.item_price, 0) * COALESCE(medicine_cart.quantity, 0)))) as subtotal,
                MAX(ROUND(COALESCE(medicine_transactions.discount, 0))) as cart_discount,
                MAX(medicine_transactions.doctor_shipping_fee) as doctor_shipping_fee,
                MAX(medicine_transactions.doctor_shipping_payment_method) as doctor_shipping_payment_method,
                MAX(medicine_transactions.doctor_shipping_bank_name) as doctor_shipping_bank_name,
                MAX(medicine_transactions.has_doctor_shipping_fee) as has_doctor_shipping_fee
            ')
                ->groupBy('transaction_id')
                ->orderBy('transaction_code');

            $applyChannel = function ($q, $roleName) {
                $q->where(function ($sub) use ($roleName) {
                    $sub->whereHas('user.roles', function ($r) use ($roleName) {
                        $r->where('name', $roleName);
                    })->orWhereHas('transactions.user.roles', function ($r) use ($roleName) {
                        $r->where('name', $roleName);
                    })->orWhereHas('transactions.transactions.user.roles', function ($r) use ($roleName) {
                        $r->where('name', $roleName);
                    });
                });
            };

            // Filter Channel / Jenis Transaksi
            if ($restrictedRole) {
                $applyChannel($query, $restrictedRole);
            } elseif ($channel) {
                if ($channel === 'shopee') {
                    $applyChannel($query, 'Online Shopee');
                } elseif ($channel === 'grab') {
                    $applyChannel($query, 'Online Grab');
                } elseif ($channel === 'online') {
                    $applyChannel($query, 'Online');
                } elseif ($channel === 'digital') {
                    $applyChannel($query, 'Digital');
                } elseif ($channel === 'kasir') {
                    $query->where(function ($q) {
                        $q->whereDoesntHave('user.roles', function ($r) {
                            $r->whereIn('name', ['Online Shopee', 'Online Grab', 'Online', 'Digital']);
                        })->whereDoesntHave('transactions.user.roles', function ($r) {
                            $r->whereIn('name', ['Online Shopee', 'Online Grab', 'Online', 'Digital']);
                        })->whereDoesntHave('transactions.transactions.user.roles', function ($r) {
                            $r->whereIn('name', ['Online Shopee', 'Online Grab', 'Online', 'Digital']);
                        });
                    });
                }
            }

            // text search (mencari nomor transaksi, nama pasien, no telp, kasir, nama/kode obat, atau tahun)
            if ($search) {
                $cleanPhone = preg_replace('/[^0-9]/', '', $search);
                $query->where(function ($q) use ($search, $cleanPhone, $searchScope) {
                    if ($searchScope === 'patient') {
                        $q->whereHas('transactions.patients', function ($p) use ($search) {
                            $p->where('name', 'like', "%{$search}%");
                        });
                    } elseif ($searchScope === 'cashier') {
                        $q->where(function ($cashierQuery) use ($search) {
                            $cashierQuery->whereHas('transactions.user', function ($u) use ($search) {
                                $u->where('name', 'like', "%{$search}%")
                                    ->orWhere('username', 'like', "%{$search}%");
                            })->orWhereHas('user', function ($u) use ($search) {
                                $u->where('name', 'like', "%{$search}%")
                                    ->orWhere('username', 'like', "%{$search}%");
                            })->orWhereHas('transactions.transactions.user', function ($u) use ($search) {
                                $u->where('name', 'like', "%{$search}%")
                                    ->orWhere('username', 'like', "%{$search}%");
                            });
                        });
                    } else {
                        $q->where('medicine_transactions.transaction_code', 'like', "%{$search}%")
                            ->orWhereHas('transactions.patients', function ($p) use ($search, $cleanPhone) {
                                $p->where('name', 'like', "%{$search}%")
                                    ->orWhere('phone', 'like', "%{$search}%");
                                if (!empty($cleanPhone) && strlen($cleanPhone) >= 3 && $cleanPhone !== $search) {
                                    $p->orWhere('phone', 'like', "%{$cleanPhone}%");
                                }
                            })
                            ->orWhereHas('transactions.user', function ($u) use ($search) {
                                $u->where('name', 'like', "%{$search}%")
                                    ->orWhere('username', 'like', "%{$search}%");
                            })
                            ->orWhereHas('user', function ($u) use ($search) {
                                $u->where('name', 'like', "%{$search}%")
                                    ->orWhere('username', 'like', "%{$search}%");
                            })
                            ->orWhereHas('transactions.transactions', function ($cartQuery) use ($search) {
                                $cartQuery->where('status', 1)
                                    ->whereHas('medicine', function ($m) use ($search) {
                                        $m->where('name', 'like', "%{$search}%")
                                            ->orWhere('code', 'like', "%{$search}%");
                                    });
                            });
                    }

                    if ($searchScope === 'all' && preg_match('/^(19|20)\d{2}$/', $search)) {
                        $q->orWhereYear('medicine_transactions.updated_at', $search)
                          ->orWhereYear('medicine_transactions.created_at', $search);
                    }
                });
            }

            // Keep the selected period active during text searches so results stay scoped to the visible date filter.
            if ($dateFrom || $dateTo) {
                // If only one date was sent, treat it as a single-day filter
                if ($dateFrom && !$dateTo) {
                    $dateTo = $dateFrom;
                } elseif ($dateTo && !$dateFrom) {
                    $dateFrom = $dateTo;
                }

                try {
                    $startObj = $dateFrom ? Carbon::createFromFormat('d/m/Y', $dateFrom)->startOfDay()->setTime(7, 30, 0) : null;
                    $endObj   = $dateTo   ? Carbon::createFromFormat('d/m/Y', $dateTo)->startOfDay()->addDay()->setTime(7, 30, 0) : null;

                    $query->where(function ($q) use ($startObj, $endObj) {
                        $q->where(function ($main) use ($startObj, $endObj) {
                            if ($startObj) $main->where('medicine_transactions.created_at', '>=', $startObj);
                            if ($endObj)   $main->where('medicine_transactions.created_at', '<', $endObj);
                        })->orWhere(function ($legacy) use ($startObj, $endObj) {
                            $legacy->whereNull('medicine_transactions.created_at');
                            if ($startObj) $legacy->where('medicine_transactions.updated_at', '>=', $startObj);
                            if ($endObj)   $legacy->where('medicine_transactions.updated_at', '<', $endObj);
                        });
                    });
                } catch (\Exception $e) {
                }
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('date', function ($row) {
                    return Carbon::parse($row->updated_at)->format('d/m/Y');
                })
                ->addColumn('time', function ($row) {
                    return Carbon::parse($row->updated_at)->format('H:i:s');
                })
                ->addColumn('datetime', function ($row) {
                    $d = Carbon::parse($row->updated_at)->format('d/m/Y');
                    $t = Carbon::parse($row->updated_at)->format('H:i:s');
                    return '<div class="leading-tight"><span class="font-medium text-gray-800">' . $d . '</span><span class="block text-[10px] text-gray-400 font-mono">' . $t . '</span></div>';
                })
                ->addColumn('kwitansi_printed_at', fn ($row) => $row->transactions?->kwitansi_printed_at)
                ->addColumn('code', function ($row) {
                    return $row->transactions?->transaction_code ?? '-';
                })
                ->addColumn('channel', function ($row) {
                    $cartUsers = $row->transactions?->transactions?->pluck('user')->filter() ?? collect();
                    return MedicineTransactions::renderChannelBadge($row->user, $row->transactions?->user, $cartUsers);
                })
                ->addColumn('channel_name', function ($row) {
                    $cartUsers = $row->transactions?->transactions?->pluck('user')->filter() ?? collect();
                    return MedicineTransactions::resolveChannelInfo($row->user, $row->transactions?->user, $cartUsers)['label'];
                })
                ->addColumn('creator_name', function ($row) {
                    $cartUsers = $row->transactions?->transactions?->pluck('user')->filter() ?? collect();
                    $info = MedicineTransactions::resolveChannelInfo($row->user, $row->transactions?->user, $cartUsers);
                    $user = $info['effective_user'] ?? $row->user ?? $row->transactions?->user;
                    return $user ? ($user->name ?? $user->username) : '-';
                })
                ->addColumn('type', function ($row) {
                    $type = $row->transactions?->transaction_type ?? '-';

                    if ($type == "KREDIT") $type = "UK";
                    else if ($type == "RESEP TUNAI") $type = "UM";
                    else if ($type == "HV/OTC") $type = "HV";
                    else if ($type == "UPDS") $type = "UP";

                    return $type;
                })
                ->addColumn('name', function ($row) {
                    return $row->transactions?->patients?->name ?? '-';
                })
                ->addColumn('final_price', function ($row) {
                    $trxDiscount = is_numeric($row->transactions?->discount) ? (int) round((float) $row->transactions->discount) : 0;
                    return 'Rp ' . number_format((int) round((float) $row->final_price) - $trxDiscount, 0, ',', '.');
                })
                ->addColumn('subtotal', function ($row) {
                    return 'Rp ' . number_format((int) round((float) $row->subtotal), 0, ',', '.');
                })
                ->addColumn('totaldiscount', function ($row) {
                    return 'Rp ' . number_format((int) round((float) $row->totaldiscount) + (int) round((float) $row->cart_discount), 0, ',', '.');
                })
                ->addColumn('payment_method', function ($row) {
                    $trx = $row->transactions;
                    $isSplit = !empty($trx?->is_split_bill) && (float) ($trx?->split_cash_amount ?? 0) > 0;
                    $label = \App\Support\PaymentMethod::label(
                        $trx?->payment_method,
                        $trx?->transfer_bank_name,
                        $isSplit
                    );
                    if ($isSplit) {
                        $label .= ' (Bank Rp ' . number_format((float) ($trx->split_bank_amount ?? 0), 0, ',', '.')
                            . ' | Tunai Rp ' . number_format((float) ($trx->split_cash_amount ?? 0), 0, ',', '.') . ')';
                    }

                    return $label;
                })
                ->addColumn('doctor_shipping_fee', function ($row) {
                    $fee = (float) ($row->doctor_shipping_fee ?? $row->transactions?->doctor_shipping_fee ?? 0);
                    if ($fee > 0) {
                        $method = $row->doctor_shipping_payment_method ?? $row->transactions?->doctor_shipping_payment_method;
                        $bank = $row->doctor_shipping_bank_name ?? $row->transactions?->doctor_shipping_bank_name;
                        $methodLabel = !empty($method) ? \App\Support\PaymentMethod::label($method, $bank) : '';

                        return '<div class="leading-tight">' .
                            '<span class="font-semibold text-blue-700">Rp ' . number_format($fee, 0, ',', '.') . '</span>' .
                            ($methodLabel ? '<span class="block text-[10px] text-gray-500 font-medium">(' . e($methodLabel) . ')</span>' : '') .
                            '</div>';
                    }
                    return '<span class="text-gray-300 font-mono">—</span>';
                })
                ->addColumn('doctor_shipping_fee_raw', function ($row) {
                    return (float) ($row->doctor_shipping_fee ?? $row->transactions?->doctor_shipping_fee ?? 0);
                })
                ->addColumn('doctor_shipping_payment_method', function ($row) {
                    $fee = (float) ($row->doctor_shipping_fee ?? $row->transactions?->doctor_shipping_fee ?? 0);
                    $method = $row->doctor_shipping_payment_method ?? $row->transactions?->doctor_shipping_payment_method;
                    $bank = $row->doctor_shipping_bank_name ?? $row->transactions?->doctor_shipping_bank_name;
                    if ($fee > 0 && !empty($method)) {
                        return \App\Support\PaymentMethod::label($method, $bank);
                    }
                    return '<span class="text-gray-300 font-mono">—</span>';
                })
                ->addColumn('raw_payment_method', function ($row) {
                    return strtoupper(trim((string) ($row->transactions?->payment_method ?? 'CASH')));
                })
                ->addColumn('raw_bank_name', function ($row) {
                    return $row->transactions?->transfer_bank_name ?? '';
                })
                ->addColumn('raw_user_id', function ($row) {
                    return $row->transactions?->user_id ?? $row->user_id;
                })
                ->addColumn('raw_effective_user_id', function ($row) {
                    $cartUsers = $row->transactions?->transactions?->pluck('user')->filter() ?? collect();
                    $info = MedicineTransactions::resolveChannelInfo($row->user, $row->transactions?->user, $cartUsers);
                    return $info['effective_user']?->id ?? ($row->transactions?->user_id ?? $row->user_id);
                })
                ->addColumn('channel_key', function ($row) {
                    $cartUsers = $row->transactions?->transactions?->pluck('user')->filter() ?? collect();
                    return MedicineTransactions::resolveChannelInfo($row->user, $row->transactions?->user, $cartUsers)['key'] ?? 'kasir';
                })
                ->addColumn('channel_label', function ($row) {
                    $cartUsers = $row->transactions?->transactions?->pluck('user')->filter() ?? collect();
                    return MedicineTransactions::resolveChannelInfo($row->user, $row->transactions?->user, $cartUsers)['label'] ?? 'Kasir (Offline)';
                })
                ->addColumn('has_mixed_channel_users', function ($row) {
                    $txUserId = (int) ($row->transactions?->user_id ?? 0);
                    $cartUsers = $row->transactions?->transactions?->pluck('user')->filter() ?? collect();
                    if ($cartUsers->isEmpty() || $txUserId <= 0) {
                        return false;
                    }
                    return $cartUsers->pluck('id')->map(fn ($id) => (int) $id)->unique()->contains(fn ($id) => $id !== $txUserId);
                })
                ->addColumn('raw_transaction_type', function ($row) {
                    return strtoupper(trim((string) ($row->transactions?->transaction_type ?? '')));
                })
                ->addColumn('is_split_bill', function ($row) {
                    $trx = $row->transactions;
                    return !empty($trx?->is_split_bill) && (float) ($trx?->split_cash_amount ?? 0) > 0;
                })
                ->addColumn('split_cash_amount', function ($row) {
                    return (float) ($row->transactions?->split_cash_amount ?? 0);
                })
                ->addColumn('split_bank_amount', function ($row) {
                    return (float) ($row->transactions?->split_bank_amount ?? 0);
                })
                ->rawColumns(['datetime', 'final_price', 'channel', 'doctor_shipping_fee', 'doctor_shipping_payment_method'])
                ->make(true);
        }

        $user = auth()->user();
        $canEditPayment = $user && hasFeatureAccess('sales.update_payment', ['General Manager', 'administrator'], $user);
        $canEditChannel = $user
            && empty($restrictedRole)
            && hasFeatureAccess('sales.update_channel', ['General Manager', 'administrator', 'HO', 'Koordinator', 'koordinator'], $user);
        $pharmacyId = (int) getActivePharmacyId();

        $availableBanks = FinanceAccount::getBranchBankOptions($pharmacyId);

        $allCashierUsers = User::with(['pharmacy', 'roles'])
            ->orderByRaw("CASE WHEN pharmacy_id = ? THEN 0 WHEN pharmacy_id IS NULL THEN 1 ELSE 2 END", [$pharmacyId])
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'pharmacy_id']);

        $cashierChannelMeta = [];
        foreach ($allCashierUsers as $u) {
            $ch = MedicineTransactions::resolveChannelInfo(null, $u);
            $roleNames = $u->roles->pluck('name')->values()->all();
            $cashierChannelMeta[(string) $u->id] = [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'channel_key' => $ch['key'] ?? 'kasir',
                'channel_label' => $ch['label'] ?? 'Kasir (Offline)',
                'channel_badge' => $ch['badge_text'] ?? 'Kasir',
                'roles_label' => !empty($roleNames) ? implode(', ', $roleNames) : 'Staf',
            ];
        }

        $cashiers = $allCashierUsers->groupBy(function ($u) use ($pharmacyId) {
            if ($u->pharmacy_id == $pharmacyId) {
                return 'Cabang Ini (' . ($u->pharmacy->name ?? 'Cabang') . ')';
            }
            return $u->pharmacy?->name ?? 'Pusat / Lainnya';
        });

        return view('sales.salesdata', [
            'restrictedChannel'     => $restrictedChannel,
            'restrictedRole'        => $restrictedRole,
            'restrictedChannelName' => $restrictedRole ? getOnlineChannelName() : null,
            'canEditPayment'        => $canEditPayment,
            'canEditChannel'        => $canEditChannel,
            'availableBanks'        => $availableBanks,
            'cashiers'              => $cashiers,
            'cashierChannelMeta'    => $cashierChannelMeta,
        ]);
    }

    public function export(Request $request)
    {
        $pharmacyId        = getActivePharmacyId();
        $restrictedRole    = getRestrictedOnlineRole();
        $restrictedChannel = getRestrictedOnlineChannelKey();

        $dateFrom   = $request->input('date_from');
        $dateTo     = $request->input('date_to');
        // Jika user dibatasi role online, paksa channel sesuai role mereka
        $channel    = $restrictedChannel ?: $request->input('channel');
        $search     = $request->input('search');
        $mode       = $request->input('mode', 'all');

        $pharmacy = Pharmacies::find($pharmacyId);
        $pharmacyName = $pharmacy?->name ?? 'APOTEK';

        $safePharmacy = $pharmacy ? preg_replace('/[^A-Za-z0-9_]/', '_', $pharmacy->name) . '_' : '';
        $modeSuffix = $mode === 'all' ? 'Lengkap' : ucfirst($mode);
        $channelSuffix = $restrictedChannel ? '_' . ucfirst($restrictedChannel) : ($channel ? '_' . ucfirst($channel) : '');
        $fileName = 'Data_Penjualan_' . $safePharmacy . $modeSuffix . $channelSuffix . '_' . date('Ymd_His') . '.xlsx';

        return Excel::download(
            new SalesDataExport(
                $pharmacyId,
                $dateFrom,
                $dateTo,
                $channel,
                $search,
                $mode,
                $pharmacyName
            ),
            $fileName
        );
    }

    public function pending(Request $request)
    {
        $restrictedRole    = getRestrictedOnlineRole();
        $restrictedChannel = getRestrictedOnlineChannelKey();

        if ($request->ajax()) {

            $search   = trim((string) $request->input('search.value'));
            $dateFrom = $request->input('date_from');
            $dateTo   = $request->input('date_to');
            // Jika user dibatasi role online, paksa channel sesuai role mereka
            $channel  = $restrictedChannel ?: $request->input('channel');

            $hasServiceTable = Schema::hasTable('transaction_services');
            $serviceSelect = $hasServiceTable
                ? ", COALESCE(MAX(CASE WHEN UPPER(TRIM(COALESCE(medicine_transactions.transaction_type, ''))) = 'JASA' THEN ts.price ELSE 0 END), 0) as service_price"
                : ', 0 as service_price';

            $query = MedicineCart::query()
                ->join('medicine_transactions', 'medicine_transactions.id', '=', 'medicine_cart.transaction_id');

            if ($hasServiceTable) {
                $query->leftJoin('transaction_services as ts', 'ts.medicine_transaction_id', '=', 'medicine_cart.transaction_id');
            }

            $query->with(['transactions.patients', 'transactions.user.roles', 'transactions.transactions.user.roles', 'transactions', 'user.roles'])
                ->whereHas('transactions', function ($transaction) {
                    $transaction->where('pharmacy_id', getActivePharmacyId())
                        ->where('status', 0);
                })
                ->selectRaw('
                transaction_id,
                MAX(medicine_cart.user_id) as user_id,
                MAX(medicine_transactions.transaction_code) as transaction_code,
                MAX(COALESCE(medicine_transactions.updated_at, medicine_cart.updated_at)) as updated_at,
                SUM(medicine_cart.discount) as totaldiscount,
                MAX(medicine_cart.status) as status,
                SUM(final_price) as final_price,
                SUM(total_price) as subtotal,
                MAX(medicine_transactions.discount) as cart_discount' . $serviceSelect . '
            ')
                ->groupBy('transaction_id')
                ->orderBy('transaction_code');

            $applyChannel = function ($q, $roleName) {
                $q->where(function ($sub) use ($roleName) {
                    $sub->whereHas('user.roles', function ($r) use ($roleName) {
                        $r->where('name', $roleName);
                    })->orWhereHas('transactions.user.roles', function ($r) use ($roleName) {
                        $r->where('name', $roleName);
                    })->orWhereHas('transactions.transactions.user.roles', function ($r) use ($roleName) {
                        $r->where('name', $roleName);
                    });
                });
            };

            // Filter Channel / Jenis Transaksi
            if ($restrictedRole) {
                $applyChannel($query, $restrictedRole);
            } elseif ($channel) {
                if ($channel === 'shopee') {
                    $applyChannel($query, 'Online Shopee');
                } elseif ($channel === 'grab') {
                    $applyChannel($query, 'Online Grab');
                } elseif ($channel === 'online') {
                    $applyChannel($query, 'Online');
                } elseif ($channel === 'digital') {
                    $applyChannel($query, 'Digital');
                } elseif ($channel === 'kasir') {
                    $query->where(function ($q) {
                        $q->whereDoesntHave('user.roles', function ($r) {
                            $r->whereIn('name', ['Online Shopee', 'Online Grab', 'Online', 'Digital']);
                        })->whereDoesntHave('transactions.user.roles', function ($r) {
                            $r->whereIn('name', ['Online Shopee', 'Online Grab', 'Online', 'Digital']);
                        })->whereDoesntHave('transactions.transactions.user.roles', function ($r) {
                            $r->whereIn('name', ['Online Shopee', 'Online Grab', 'Online', 'Digital']);
                        });
                    });
                }
            }

            // text search only
            if ($search) {
                $cleanPhone = preg_replace('/[^0-9]/', '', $search);
                $query->where(function ($q) use ($search, $cleanPhone) {
                    if (preg_match('/^\d{4}$/', $search)) {
                        $q->whereYear('medicine_cart.updated_at', $search);
                    } else {
                        $q->whereHas('transactions', function ($t) use ($search) {
                            $t->where('transaction_code', 'like', "%{$search}%");
                        })
                            ->orWhereHas('transactions.patients', function ($p) use ($search, $cleanPhone) {
                                $p->where('name', 'like', "%{$search}%")
                                    ->orWhere('phone', 'like', "%{$search}%");
                                if (!empty($cleanPhone) && strlen($cleanPhone) >= 3 && $cleanPhone !== $search) {
                                    $p->orWhere('phone', 'like', "%{$cleanPhone}%");
                                }
                            })
                            ->orWhereHas('transactions.user', function ($u) use ($search) {
                                $u->where('name', 'like', "%{$search}%")
                                    ->orWhere('username', 'like', "%{$search}%");
                            })
                            ->orWhereHas('user', function ($u) use ($search) {
                                $u->where('name', 'like', "%{$search}%")
                                    ->orWhere('username', 'like', "%{$search}%");
                            })
                            ->orWhereHas('transactions.transactions.medicine', function ($m) use ($search) {
                                $m->where('name', 'like', "%{$search}%")
                                    ->orWhere('code', 'like', "%{$search}%");
                            });
                    }
                });
            }

            // If only one date was sent, treat it as a single-day filter
            // If only one date was sent, treat it as a single-day filter
            if ($dateFrom && !$dateTo) {
                $dateTo = $dateFrom;
            } elseif ($dateTo && !$dateFrom) {
                $dateFrom = $dateTo;
            }

            if ($dateFrom || $dateTo) {
                try {
                    $startObj = $dateFrom ? Carbon::createFromFormat('d/m/Y', $dateFrom)->startOfDay()->setTime(7, 30, 0) : null;
                    $endObj   = $dateTo   ? Carbon::createFromFormat('d/m/Y', $dateTo)->startOfDay()->addDay()->setTime(7, 30, 0) : null;

                    $query->where(function ($q) use ($startObj, $endObj) {
                        $q->where(function ($main) use ($startObj, $endObj) {
                            if ($startObj) $main->where('medicine_cart.created_at', '>=', $startObj);
                            if ($endObj)   $main->where('medicine_cart.created_at', '<', $endObj);
                        })->orWhere(function ($legacy) use ($startObj, $endObj) {
                            $legacy->whereNull('medicine_cart.created_at');
                            if ($startObj) $legacy->where('medicine_cart.updated_at', '>=', $startObj);
                            if ($endObj)   $legacy->where('medicine_cart.updated_at', '<', $endObj);
                        });
                    });
                } catch (\Exception $e) {
                }
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('date', function ($row) {
                    return Carbon::parse($row->updated_at)->format('d/m/Y');
                })
                ->addColumn('time', function ($row) {
                    return Carbon::parse($row->updated_at)->format('H:i:s');
                })
                ->addColumn('code', function ($row) {
                    return $row->transactions?->transaction_code ?? '-';
                })
                ->addColumn('channel', function ($row) {
                    $cartUsers = $row->transactions?->transactions?->pluck('user')->filter() ?? collect();
                    return MedicineTransactions::renderChannelBadge($row->user, $row->transactions?->user, $cartUsers);
                })
                ->addColumn('channel_name', function ($row) {
                    $cartUsers = $row->transactions?->transactions?->pluck('user')->filter() ?? collect();
                    return MedicineTransactions::resolveChannelInfo($row->user, $row->transactions?->user, $cartUsers)['label'];
                })
                ->addColumn('creator_name', function ($row) {
                    $cartUsers = $row->transactions?->transactions?->pluck('user')->filter() ?? collect();
                    $info = MedicineTransactions::resolveChannelInfo($row->user, $row->transactions?->user, $cartUsers);
                    $user = $info['effective_user'] ?? $row->user ?? $row->transactions?->user;
                    return $user ? ($user->name ?? $user->username) : '-';
                })
                ->addColumn('type', function ($row) {
                    $type = $row->transactions?->transaction_type ?? '-';

                    if ($type == "KREDIT") $type = "UK";
                    else if ($type == "RESEP TUNAI") $type = "UM";
                    else if ($type == "HV/OTC") $type = "HV";
                    else if ($type == "UPDS") $type = "UP";

                    return $type;
                })
                ->addColumn('type_slug', function ($row) {
                    return SalesController::routeSlugForTransactionType($row->transactions?->transaction_type);
                })
                ->addColumn('name', function ($row) {
                    return $row->transactions?->patients?->name ?? '-';
                })
                ->addColumn('final_price', function ($row) {
                    $trxDiscount = is_numeric($row->transactions?->discount) ? (int) round((float) $row->transactions->discount) : 0;
                    $servicePrice = is_numeric($row->service_price ?? null) ? (int) round((float) $row->service_price) : 0;
                    return 'Rp ' . number_format((int) round((float) $row->final_price) + $servicePrice - $trxDiscount, 0, ',', '.');
                })
                ->addColumn('subtotal', function ($row) {
                    $servicePrice = is_numeric($row->service_price ?? null) ? (int) round((float) $row->service_price) : 0;
                    return 'Rp ' . number_format((int) round((float) $row->subtotal) + $servicePrice, 0, ',', '.');
                })
                ->addColumn('totaldiscount', function ($row) {
                    return 'Rp ' . number_format((int) round((float) $row->totaldiscount) + (int) round((float) $row->cart_discount), 0, ',', '.');
                })
                ->addColumn('payment_method', function ($row) {
                    $trx = $row->transactions;
                    $isSplit = !empty($trx?->is_split_bill) && (float) ($trx?->split_cash_amount ?? 0) > 0;

                    return \App\Support\PaymentMethod::label(
                        $trx?->payment_method,
                        $trx?->transfer_bank_name,
                        $isSplit
                    );
                })
                ->rawColumns(['final_price', 'channel'])
                ->make(true);
        }

        return view('sales.pending', [
            'restrictedChannel'     => $restrictedChannel,
            'restrictedRole'        => $restrictedRole,
            'restrictedChannelName' => $restrictedRole ? getOnlineChannelName() : null,
        ]);
    }

    public function transactionItems($transactionId)
    {
        $items = MedicineCart::with('medicine')
            ->where('transaction_id', $transactionId);
        return DataTables::of($items)
            ->addIndexColumn()

            ->addColumn('medicine', function ($row) {
                return $row->medicine?->name ?? '-';
            })

            ->addColumn('price', function ($row) {
                return 'Rp ' . number_format($row->item_price, 0, ',', '.');
            })

            ->addColumn('total', function ($row) {
                return 'Rp ' . number_format($row->final_price, 0, ',', '.');
            })

            ->make(true);
    }

    public function updatePayment(Request $request, $id)
    {
        $currentUser = auth()->user();
        if (!$currentUser || !hasFeatureAccess('sales.update_payment', ['General Manager', 'administrator'], $currentUser)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Fitur ini hanya dapat diakses oleh akun yang memiliki izin Ubah Metode Pembayaran.',
            ], 403);
        }

        $validated = $request->validate([
            'payment_method' => 'required|in:CASH,QRIS,TRANSFER,DEBIT,EDC,BELUM BAYAR,KREDIT',
            'bank_name'      => 'nullable|string|max:50',
            'user_id'        => 'required|exists:users,id',
        ]);

        $nonCashMethods = ['QRIS', 'TRANSFER', 'DEBIT', 'EDC'];
        $newPaymentMethod = strtoupper(trim($validated['payment_method']));
        $newBankName = in_array($newPaymentMethod, $nonCashMethods, true)
            ? trim((string) ($validated['bank_name'] ?? ''))
            : null;

        if (in_array($newPaymentMethod, $nonCashMethods, true) && empty($newBankName)) {
            return response()->json([
                'success' => false,
                'message' => 'Nama bank wajib dipilih untuk pembayaran non-tunai (' . $newPaymentMethod . ').',
            ], 422);
        }

        $newUserId = (int) $validated['user_id'];
        $activePharmacyId = (int) getActivePharmacyId();

        return DB::transaction(function () use ($id, $newPaymentMethod, $newBankName, $newUserId, $currentUser, $nonCashMethods, $activePharmacyId) {
            $transaction = MedicineTransactions::lockForUpdate()->findOrFail($id);

            if ($activePharmacyId > 0 && (int) $transaction->pharmacy_id !== $activePharmacyId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Transaksi ini bukan milik cabang aktif saat ini.',
                ], 403);
            }

            if ((int) $transaction->status !== 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya transaksi penjualan yang sudah selesai yang dapat diubah.',
                ], 422);
            }

            $txTypeUpper = strtoupper(trim((string) $transaction->transaction_type));
            if (in_array($txTypeUpper, ['RETUR', 'RETUR JUAL', 'RETUR KREDIT', 'RETUR TUNAI'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Baris retur penjualan tidak dapat diubah melalui menu ini.',
                ], 422);
            }

            $isCreditType = in_array($txTypeUpper, ['KREDIT', 'RESEP KREDIT'], true);
            if ($isCreditType && $newPaymentMethod !== 'KREDIT') {
                return response()->json([
                    'success' => false,
                    'message' => 'Transaksi Resep Kredit (UK) pembayarannya dikelola di modul Finance (Piutang Penjualan) dan harus tetap KREDIT.',
                ], 422);
            }

            $pharmacyId = (int) ($transaction->pharmacy_id ?: $activePharmacyId);
            $totalAmount = round(max(0, (float) ($transaction->subtotal - ($transaction->discount ?? 0))), 2);

            $oldPaymentMethod = strtoupper(trim((string) ($transaction->payment_method ?? '')));
            $oldBankShort = FinanceAccount::extractShortBankName($transaction->transfer_bank_name ?? '');
            $newBankShort = $newBankName ? FinanceAccount::extractShortBankName($newBankName) : '';
            $paymentChanged = ($newPaymentMethod !== $oldPaymentMethod) || ($newBankShort !== $oldBankShort);

            if (!$isCreditType && $paymentChanged) {
                $hasSettlementOrRefund = FinancePayment::where('medicine_transaction_id', $transaction->id)
                    ->whereIn('payment_type', ['PIUTANG', 'RETUR PENJUALAN'])
                    ->exists();
                if ($hasSettlementOrRefund) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Metode pembayaran tidak dapat diubah karena transaksi sudah memiliki mutasi Piutang atau Retur Penjualan di Finance. Gunakan Edit Akun / Channel jika hanya ingin memindahkan kasir/channel.',
                    ], 422);
                }
            }

            $splitSummary = MedicineTransactions::resolveSplitBillSummary($transaction, $totalAmount);
            $preserveSplitBill = !$isCreditType && $splitSummary['is_split_bill'] && !$paymentChanged;

            // Reconcile FinancePayment & Account Balances hanya jika bukan KREDIT dan bukan Split Bill yang metode bayar & bank-nya tidak berubah
            if (!$isCreditType && !$preserveSplitBill) {
                $existingPayments = FinancePayment::where('medicine_transaction_id', $transaction->id)
                    ->whereIn('payment_type', ['PENJUALAN TUNAI', 'PENJUALAN NON TUNAI'])
                    ->where(function ($q) {
                        $q->whereNull('notes')
                            ->orWhere('notes', 'not like', 'Penerimaan talangan ongkir%');
                    })
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                // 1. Rollback saldo dari seluruh akun lama (termasuk dua mutasi bila sebelumnya Split Bill)
                foreach ($existingPayments as $ep) {
                    if ($ep->account_id) {
                        $oldAccount = FinanceAccount::where('id', $ep->account_id)->lockForUpdate()->first();
                        if ($oldAccount) {
                            $oldAccount->decrement('balance', $ep->amount);
                        }
                    }
                }
                $existingPayment = $existingPayments->first();
                foreach ($existingPayments->slice(1) as $extraPayment) {
                    $extraPayment->delete();
                }

                // 2. Tentukan akun keuangan baru berdasarkan metode pembayaran baru & cabang transaksi
                $newTargetAccount = null;
                $newPaymentType = null;
                $newNotes = null;

                if ($newPaymentMethod === 'CASH') {
                    $newTargetAccount = FinanceAccount::resolveBranchCashAccount($pharmacyId, true);
                    $newPaymentType = 'PENJUALAN TUNAI';
                    $newNotes = 'Penerimaan penjualan tunai kasir (diedit oleh ' . $currentUser->name . ')';
                } elseif (in_array($newPaymentMethod, $nonCashMethods, true)) {
                    $newTargetAccount = FinanceAccount::resolveBranchBankAccount($pharmacyId, $newBankName, true, true);

                    if (!$newTargetAccount) {
                        return response()->json([
                            'success' => false,
                            'message' => "Rekening bank {$newBankName} tidak ditemukan atau belum aktif di cabang ini.",
                        ], 422);
                    }

                    $bankShort = FinanceAccount::extractShortBankName($newBankName);
                    $newPaymentType = 'PENJUALAN NON TUNAI';
                    $newNotes = "Penerimaan penjualan {$newPaymentMethod} melalui {$bankShort} (diedit oleh {$currentUser->name})";
                }

                // 3. Update atau create FinancePayment record (gunakan nominal netto penuh transaksi)
                if ($newTargetAccount) {
                    $amount = $totalAmount > 0 ? $totalAmount : (float) $existingPayments->sum('amount');
                    if ($existingPayment) {
                        $existingPayment->update([
                            'pharmacy_id' => $pharmacyId,
                            'account_id' => $newTargetAccount->id,
                            'payment_type' => $newPaymentType,
                            'amount' => $amount,
                            'notes' => $newNotes,
                        ]);
                    } else {
                        FinancePayment::create([
                            'pharmacy_id' => $pharmacyId,
                            'medicine_transaction_id' => $transaction->id,
                            'account_id' => $newTargetAccount->id,
                            'payment_type' => $newPaymentType,
                            'payment_date' => FinanceShift::operationalDate(Carbon::parse($transaction->created_at ?? $transaction->updated_at))
                                ?? Carbon::parse($transaction->created_at ?? $transaction->updated_at)->toDateString(),
                            'amount' => $amount,
                            'reference_number' => $transaction->transaction_code,
                            'notes' => $newNotes,
                            'created_by' => $currentUser->id,
                        ]);
                    }
                    $newTargetAccount->increment('balance', $amount);
                } elseif (in_array($newPaymentMethod, ['BELUM BAYAR', 'KREDIT'], true) && $existingPayment) {
                    $existingPayment->delete();
                }

                // Pastikan mutasi keluar pembayaran JASA dari Kas Apotek tetap sinkron jika berubah status lunas <-> belum bayar
                if (strtoupper((string) $transaction->transaction_type) === 'JASA') {
                    $serviceRow = \App\Models\TransactionService::where('medicine_transaction_id', $transaction->id)->first();
                    $servicePrice = $serviceRow ? round((float) ($serviceRow->price ?? 0), 2) : 0.0;
                    $existingJasaOutflow = FinancePayment::where('medicine_transaction_id', $transaction->id)
                        ->where('payment_type', 'JASA')
                        ->lockForUpdate()
                        ->first();

                    if (in_array($newPaymentMethod, ['BELUM BAYAR', 'KREDIT'], true) && $existingJasaOutflow) {
                        if ($existingJasaOutflow->account_id) {
                            $jasaAcc = FinanceAccount::where('id', $existingJasaOutflow->account_id)->lockForUpdate()->first();
                            if ($jasaAcc) {
                                $jasaAcc->increment('balance', $existingJasaOutflow->amount);
                            }
                        }
                        $existingJasaOutflow->delete();
                    } elseif ($newTargetAccount && $servicePrice > 0 && !$existingJasaOutflow) {
                        $drawerAcc = FinanceAccount::resolveBranchCashAccount($pharmacyId, true);
                        if ($drawerAcc) {
                            $jasaLabel = $newPaymentMethod === 'CASH'
                                ? 'CASH'
                                : trim($newPaymentMethod . ' melalui ' . FinanceAccount::extractShortBankName($newBankName));
                            FinancePayment::create([
                                'pharmacy_id' => $pharmacyId,
                                'medicine_transaction_id' => $transaction->id,
                                'account_id' => $drawerAcc->id,
                                'payment_type' => 'JASA',
                                'payment_date' => FinanceShift::operationalDate(Carbon::parse($transaction->created_at ?? $transaction->updated_at))
                                    ?? Carbon::parse($transaction->created_at ?? $transaction->updated_at)->toDateString(),
                                'amount' => $servicePrice,
                                'reference_number' => $transaction->transaction_code,
                                'notes' => "Pengeluaran pembayaran jasa ({$serviceRow->service_name}) dari Kas Apotek ({$jasaLabel})",
                                'created_by' => $currentUser->id,
                            ]);
                            $drawerAcc->decrement('balance', $servicePrice);
                        }
                    }
                }

                Cache::forget('finance_stats_summary_branch_' . $pharmacyId . '_' . $pharmacyId);
                Cache::forget('finance_stats_summary_branch_v3_' . $pharmacyId . '_' . $pharmacyId);
            }

            // 4. Update data transaksi (pertahankan Split Bill bila metode & bank tidak berubah)
            $txUpdate = [
                'user_id' => $newUserId,
            ];
            if (!$preserveSplitBill) {
                $txUpdate['payment_method'] = $newPaymentMethod;
                $txUpdate['transfer_bank_name'] = $newBankName;
                if (Schema::hasColumn('medicine_transactions', 'is_split_bill')) {
                    $txUpdate['is_split_bill'] = false;
                    $txUpdate['split_cash_amount'] = 0;
                    $txUpdate['split_bank_amount'] = 0;
                }
            }
            $transaction->update($txUpdate);

            // 5. Update user_id di medicine_cart agar konsisten
            MedicineCart::where('transaction_id', $transaction->id)->update([
                'user_id' => $newUserId,
            ]);

            return response()->json([
                'success' => true,
                'message' => $preserveSplitBill
                    ? 'Kasir / akun transaksi Split Bill berhasil diperbarui (rincian Split Bill dan saldo Kas & Bank tetap dipertahankan).'
                    : 'Metode pembayaran dan kasir transaksi berhasil diperbarui.',
                'data' => [
                    'id' => $transaction->id,
                    'transaction_code' => $transaction->transaction_code,
                    'payment_method' => $transaction->payment_method,
                    'transfer_bank_name' => $transaction->transfer_bank_name,
                    'user_id' => $transaction->user_id,
                ],
            ]);
        });
    }

    /**
     * Ubah akun pembuat / channel (Kasir, Online WA, Shopee, Grab, Digital) pada 1 transaksi penjualan
     * tanpa mengubah metode pembayaran, split bill, ataupun mutasi saldo Kas & Bank.
     */
    public function updateChannel(Request $request, $id)
    {
        if ($denied = $this->authorizeChannelUpdate()) {
            return $denied;
        }

        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
        ]);

        return $this->executeChannelUpdate([(int) $id], (int) $validated['user_id']);
    }

    /**
     * Ubah akun pembuat / channel secara massal (beberapa transaksi terpilih sekaligus)
     * tanpa mengubah metode pembayaran ataupun mutasi saldo Kas & Bank.
     */
    public function bulkUpdateChannel(Request $request)
    {
        if ($denied = $this->authorizeChannelUpdate()) {
            return $denied;
        }

        $validated = $request->validate([
            'transaction_ids'   => 'required|array|min:1|max:100',
            'transaction_ids.*' => 'required|integer|distinct|exists:medicine_transactions,id',
            'user_id'           => 'required|integer|exists:users,id',
        ]);

        return $this->executeChannelUpdate($validated['transaction_ids'], (int) $validated['user_id']);
    }

    private function authorizeChannelUpdate()
    {
        $currentUser = auth()->user();
        if (
            !$currentUser
            || !empty(getRestrictedOnlineRole($currentUser))
            || !hasFeatureAccess('sales.update_channel', ['General Manager', 'administrator', 'HO', 'Koordinator', 'koordinator'], $currentUser)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda tidak memiliki izin untuk mengubah akun / channel transaksi penjualan.',
            ], 403);
        }

        return null;
    }

    private function executeChannelUpdate(array $rawTransactionIds, int $newUserId)
    {
        $transactionIds = collect($rawTransactionIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($transactionIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih minimal 1 transaksi yang valid.',
            ], 422);
        }

        $activePharmacyId = (int) getActivePharmacyId();

        return DB::transaction(function () use ($transactionIds, $newUserId, $activePharmacyId) {
            $targetUser = User::with('roles')->findOrFail($newUserId);
            $transactions = MedicineTransactions::whereIn('id', $transactionIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($transactionIds as $txId) {
                $trx = $transactions->get($txId);
                if (!$trx) {
                    return response()->json([
                        'success' => false,
                        'message' => "Transaksi #{$txId} tidak ditemukan.",
                    ], 404);
                }
                if ($activePharmacyId > 0 && (int) $trx->pharmacy_id !== $activePharmacyId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Transaksi ' . ($trx->transaction_code ?: "#{$txId}") . ' bukan milik cabang aktif saat ini.',
                    ], 403);
                }
                if ((int) $trx->status !== 1) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Transaksi ' . ($trx->transaction_code ?: "#{$txId}") . ' belum berstatus selesai.',
                    ], 422);
                }
                $txTypeUpper = strtoupper(trim((string) $trx->transaction_type));
                if (in_array($txTypeUpper, ['RETUR', 'RETUR JUAL', 'RETUR KREDIT', 'RETUR TUNAI'], true)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Baris retur ' . ($trx->transaction_code ?: "#{$txId}") . ' tidak dapat diubah channel-nya dari menu ini.',
                    ], 422);
                }
            }

            // Perbarui header transaksi dan seluruh item keranjang tanpa menyentuh timestamps/pembayaran/saldo Kas & Bank.
            DB::table('medicine_transactions')
                ->whereIn('id', $transactionIds)
                ->update(['user_id' => $newUserId]);

            DB::table('medicine_cart')
                ->whereIn('transaction_id', $transactionIds)
                ->update(['user_id' => $newUserId]);

            $channelInfo = MedicineTransactions::resolveChannelInfo(null, $targetUser);
            $channelLabel = $channelInfo['label'] ?? 'Kasir (Offline)';
            $firstCode = $transactions->get($transactionIds[0])?->transaction_code ?: ('#' . $transactionIds[0]);

            return response()->json([
                'success' => true,
                'message' => count($transactionIds) === 1
                    ? "Akun / channel transaksi {$firstCode} berhasil dipindahkan ke {$channelLabel} ({$targetUser->name})."
                    : count($transactionIds) . " transaksi berhasil dipindahkan ke {$channelLabel} ({$targetUser->name}).",
                'data' => [
                    'updated_count' => count($transactionIds),
                    'transaction_ids' => $transactionIds,
                    'user_id' => $targetUser->id,
                    'user_name' => $targetUser->name,
                    'channel_key' => $channelInfo['key'] ?? 'kasir',
                    'channel_label' => $channelLabel,
                ],
            ]);
        });
    }
}

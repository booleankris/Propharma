<?php

namespace Tests\Feature;

use App\Exports\Finance\KasBankExport;
use App\Http\Controllers\FinanceController;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\User;
use App\Support\KasBankMutationQuery;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class FinanceKasBankFilterTest extends TestCase
{
    private User $financeUser;
    private FinanceAccount $kasAccount;
    private FinanceAccount $bcaAccount;
    private FinanceAccount $expenseAccount;
    private FinanceAccount $otherBranchKas;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        $this->createSchema();

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1],
            ['id' => 2, 'name' => 'SAHABAT MULAWARMAN', 'status' => 1],
        ]);

        $this->financeUser = User::create([
            'name' => 'FINANCE FILTER TESTER',
            'username' => 'finance_filter',
            'password' => bcrypt('secret'),
            'secret_pin' => '1234',
            'pharmacy_id' => 1,
        ]);

        $this->kasAccount = FinanceAccount::create([
            'code' => '1-10001',
            'pharmacy_id' => 1,
            'name' => 'Kas Apotek',
            'category' => 'Kas & Bank',
            'account_type' => 'kas_apotek',
            'balance' => 5000000,
            'is_active' => true,
        ]);

        $this->bcaAccount = FinanceAccount::create([
            'code' => '1-10002',
            'pharmacy_id' => 1,
            'name' => 'Rekening BCA',
            'category' => 'Kas & Bank',
            'account_type' => 'bank',
            'balance' => 10000000,
            'is_active' => true,
        ]);

        $this->otherBranchKas = FinanceAccount::create([
            'code' => '1-10001',
            'pharmacy_id' => 2,
            'name' => 'Kas Mulawarman',
            'category' => 'Kas & Bank',
            'account_type' => 'kas_apotek',
            'balance' => 2000000,
            'is_active' => true,
        ]);

        $this->expenseAccount = FinanceAccount::create([
            'code' => '6-10001',
            'pharmacy_id' => null,
            'name' => 'Beban Listrik PLN',
            'category' => 'Beban Operasional',
            'account_type' => null,
            'balance' => 0,
            'is_active' => true,
        ]);

        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);
    }

    public function test_direction_filters_with_all_accounts_include_transfer_sides_and_export_matches(): void
    {
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'transfer_account_id' => $this->bcaAccount->id,
            'payment_type' => 'SETOR',
            'payment_date' => '2026-12-02',
            'amount' => 1500000,
            'reference_number' => 'STR-001',
            'created_by' => $this->financeUser->id,
        ]);

        $biaya = FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'expense_account_id' => $this->expenseAccount->id,
            'payment_type' => 'BIAYA',
            'payment_date' => '2026-12-03',
            'amount' => 250000,
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->bcaAccount->id,
            'payment_type' => 'PENYESUAIAN SALDO',
            'payment_date' => '2026-12-03',
            'amount' => 50000,
            'reference_number' => 'OPNAME-IN',
            'created_by' => $this->financeUser->id,
        ]);

        $helper = new class extends FinanceController {
            public function __construct()
            {
            }

            public function mutasi(Request $request, string $start, string $end)
            {
                return $this->getPaginatedMutasiData($request, $start, $end, $this->getTargetPharmacyIds());
            }
        };

        // 1. Direction IN + account_id = all -> menampilkan Setor Masuk ke BCA (+1.500.000)
        $reqIn = Request::create('/finance/kas-bank', 'GET', [
            'account_id' => 'all',
            'direction' => 'IN',
        ]);
        $rowsIn = $helper->mutasi($reqIn, '2026-12-01', '2026-12-31')->items();
        $this->assertCount(1, $rowsIn);
        $this->assertSame('IN', $rowsIn[0]['direction']);
        $this->assertSame('Setor Masuk', $rowsIn[0]['type_label']);
        $this->assertSame($this->bcaAccount->id, $rowsIn[0]['account_id']);

        // Export IN + all -> hanya sisi IN (Total Masuk 1.500.000, Total Keluar 0)
        $exportIn = (new KasBankExport([1], [
            'account_id' => 'all',
            'direction' => 'IN',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]))->array();
        $totalInRow = collect($exportIn)->first(fn ($r) => ($r[0] ?? '') === 'TOTAL MUTASI');
        $this->assertSame(1500000.0, (float) $totalInRow[7]);
        $this->assertSame(0.0, (float) $totalInRow[8]);

        // 2. Direction OUT + account_id = all -> menampilkan Setor Kas + Biaya (total keluar 1.750.000)
        $reqOut = Request::create('/finance/kas-bank', 'GET', [
            'account_id' => 'all',
            'direction' => 'OUT',
        ]);
        $rowsOut = $helper->mutasi($reqOut, '2026-12-01', '2026-12-31')->items();
        $this->assertCount(2, $rowsOut);

        $exportOut = (new KasBankExport([1], [
            'account_id' => 'all',
            'direction' => 'OUT',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]))->array();
        $totalOutRow = collect($exportOut)->first(fn ($r) => ($r[0] ?? '') === 'TOTAL MUTASI');
        $this->assertSame(0.0, (float) $totalOutRow[7]);
        $this->assertSame(1750000.0, (float) $totalOutRow[8]);

        // 3. Swapped date range (start > end) tetap menormalkan rentang tanggal dan menemukan data
        $reqSwapped = Request::create('/finance/kas-bank', 'GET', [
            'start_date' => '2026-12-03',
            'end_date' => '2026-12-02',
        ]);
        $rowsSwapped = $helper->mutasi($reqSwapped, '2026-12-01', '2026-12-31')->items();
        $this->assertCount(3, $rowsSwapped);

        // 4. Search berdasarkan nama akun beban, nama petugas, kata kategori, dan kode fallback BY-xxxxx
        $byDocCode = 'BY-' . str_pad($biaya->id, 5, '0', STR_PAD_LEFT);
        $this->assertCount(1, $helper->mutasi(Request::create('/finance/kas-bank', 'GET', ['search' => 'Listrik PLN']), '2026-12-01', '2026-12-31')->items());
        $this->assertCount(1, $helper->mutasi(Request::create('/finance/kas-bank', 'GET', ['search' => $byDocCode]), '2026-12-01', '2026-12-31')->items());
        $this->assertCount(1, $helper->mutasi(Request::create('/finance/kas-bank', 'GET', ['search' => 'Opname']), '2026-12-01', '2026-12-31')->items());
        $this->assertCount(3, $helper->mutasi(Request::create('/finance/kas-bank', 'GET', ['search' => 'FILTER TESTER']), '2026-12-01', '2026-12-31')->items());
    }

    public function test_kas_bank_endpoint_resets_orphan_account_id_and_handles_swapped_or_invalid_dates(): void
    {
        $swappedRange = KasBankMutationQuery::resolveDateRange('2026-12-05', '2026-12-01', '2026-12-01', '2026-12-31');
        $this->assertTrue($swappedRange['is_custom']);
        $this->assertSame('2026-12-01', $swappedRange['start']);
        $this->assertSame('2026-12-05', $swappedRange['end']);

        $invalidRange = KasBankMutationQuery::resolveDateRange('bukan-tanggal', '2026-12-05', '2026-12-01', '2026-12-31');
        $this->assertFalse($invalidRange['is_custom']);
        $this->assertSame('2026-12-01', $invalidRange['start']);
        $this->assertSame('2026-12-31', $invalidRange['end']);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENDAPATAN',
            'payment_date' => '2026-12-02',
            'amount' => 100000,
            'reference_number' => 'PL-TEST-01',
            'created_by' => $this->financeUser->id,
        ]);

        Cache::put('finance_stats_summary_branch_v3_1_1_9', [
            'nilaiStok' => ['total' => 0],
            'countCashbondActive' => 0,
        ], 60);

        // Kirim account_id milik cabang 2 + tanggal terbalik ke controller kasBank()
        $response = $this->get('/finance/kas-bank?month=12&year=2026&account_id=' . $this->otherBranchKas->id . '&start_date=2026-12-05&end_date=2026-12-01');
        $response->assertOk();

        // Pastikan response invalid date juga tidak crash 500
        $invalidDateResponse = $this->get('/finance/kas-bank?month=12&year=2026&start_date=bukan-tanggal&end_date=2026-12-05');
        $invalidDateResponse->assertOk();
    }

    public function test_kas_bank_export_appends_closing_balance_as_of_exported_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 11:15:00'));

        try {
            FinancePayment::create([
                'pharmacy_id' => 1,
                'account_id' => $this->bcaAccount->id,
                'payment_type' => 'PENDAPATAN',
                'payment_date' => '2026-12-03',
                'amount' => 655000,
                'reference_number' => 'PL-BCA-01',
                'created_by' => $this->financeUser->id,
            ]);

            FinancePayment::create([
                'pharmacy_id' => 1,
                'account_id' => $this->kasAccount->id,
                'expense_account_id' => $this->expenseAccount->id,
                'payment_type' => 'BIAYA',
                'payment_date' => '2026-12-03',
                'amount' => 200000,
                'reference_number' => 'BY-KAS-01',
                'created_by' => $this->financeUser->id,
            ]);

            // 1. Single account export per 03/12/2026 -> saldo BCA 10.000.000 + baris total tetap utuh
            $singleExport = new KasBankExport([1], [
                'account_id' => (string) $this->bcaAccount->id,
                'direction' => 'ALL',
                'start_date' => '2026-12-03',
                'end_date' => '2026-12-03',
            ]);
            $singleRows = $singleExport->array();
            $balanceRowSingle = collect($singleRows)->first(
                fn ($r) => str_starts_with((string) ($r[0] ?? ''), 'SALDO REKENING BCA PER 03/12/2026')
            );
            $this->assertNotNull($balanceRowSingle);
            $this->assertSame(10000000.0, (float) $balanceRowSingle[7]);
            $this->assertSame('Saldo Akhir', $balanceRowSingle[9]);
            $this->assertNotNull(collect($singleRows)->first(fn ($r) => ($r[0] ?? '') === 'TOTAL MUTASI'));

            $spreadsheetSingle = new Spreadsheet();
            $spreadsheetSingle->getActiveSheet()->fromArray($singleRows);
            $singleExport->styles($spreadsheetSingle->getActiveSheet());

            // 2. All accounts export per 03/12/2026 -> jumlah saldo Kas (5 jt) + BCA (10 jt) = 15 jt
            $allExportToday = new KasBankExport([1], [
                'account_id' => 'all',
                'direction' => 'ALL',
                'start_date' => '2026-12-03',
                'end_date' => '2026-12-03',
            ]);
            $allRowsToday = $allExportToday->array();
            $balanceRowAllToday = collect($allRowsToday)->first(
                fn ($r) => ($r[0] ?? '') === 'TOTAL SALDO KAS & BANK PER 03/12/2026'
            );
            $this->assertNotNull($balanceRowAllToday);
            $this->assertSame(15000000.0, (float) $balanceRowAllToday[7]);

            // 3. Export pada tanggal lampau tanpa mutasi (02/12/2026) -> mundur dari transaksi 03/12/2026:
            // Kas = 5.000.000 + 200.000 (outflow 3 Des) = 5.200.000
            // BCA = 10.000.000 - 655.000 (inflow 3 Des) = 9.345.000
            // Total = 14.545.000, tetap muncul di bawah pesan empty state
            $emptyExport = new KasBankExport([1], [
                'account_id' => 'all',
                'direction' => 'ALL',
                'start_date' => '2026-12-02',
                'end_date' => '2026-12-02',
            ]);
            $emptyRows = $emptyExport->array();
            $balanceRowPast = collect($emptyRows)->first(
                fn ($r) => ($r[0] ?? '') === 'TOTAL SALDO KAS & BANK PER 02/12/2026'
            );
            $this->assertNotNull($balanceRowPast);
            $this->assertSame(14545000.0, (float) $balanceRowPast[7]);

            $spreadsheetEmpty = new Spreadsheet();
            $spreadsheetEmpty->getActiveSheet()->fromArray($emptyRows);
            $emptyExport->styles($spreadsheetEmpty->getActiveSheet());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_kas_bank_summary_resolves_period_opening_and_closing_balances(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 11:15:00'));

        try {
            // Mutasi 02/12/2026: BCA +128.000
            FinancePayment::create([
                'pharmacy_id' => 1,
                'account_id' => $this->bcaAccount->id,
                'payment_type' => 'PENDAPATAN',
                'payment_date' => '2026-12-02',
                'amount' => 128000,
                'reference_number' => 'PL-BCA-02',
                'created_by' => $this->financeUser->id,
            ]);

            // Mutasi 03/12/2026: BCA +655.000
            FinancePayment::create([
                'pharmacy_id' => 1,
                'account_id' => $this->bcaAccount->id,
                'payment_type' => 'PENDAPATAN',
                'payment_date' => '2026-12-03',
                'amount' => 655000,
                'reference_number' => 'PL-BCA-03',
                'created_by' => $this->financeUser->id,
            ]);

            $helper = new class extends FinanceController {
                public function __construct()
                {
                }

                public function summary($accounts, string $start, string $end, bool $isCustom = false): array
                {
                    return $this->getMonthlyKasBankSummary($accounts, $start, $end, [1], $isCustom);
                }
            };

            $accounts = FinanceAccount::where('pharmacy_id', 1)->where('category', 'Kas & Bank')->orderBy('code')->get();

            // Custom range 02/12/2026:
            // Saldo BCA per 03/12 = 10.000.000 -> per 02/12 = 9.345.000 -> per 01/12 (awal 02/12) = 9.217.000
            $day2 = $helper->summary($accounts, '2026-12-02', '2026-12-02', true);
            $bcaDay2 = collect($day2['accountStats'])->firstWhere('id', $this->bcaAccount->id);
            $this->assertSame('01/12/2026', $day2['openingDateLabel']);
            $this->assertSame('02/12/2026', $day2['closingDateLabel']);
            $this->assertSame(9217000.0, (float) $bcaDay2['opening_balance']);
            $this->assertSame(9345000.0, (float) $bcaDay2['closing_balance']);
            $this->assertSame(128000.0, (float) $bcaDay2['inflow']);

            // Bulan berjalan (Desember 2026, bukan custom): tanggal tutup efektif dipatok ke hari ini 03/12/2026
            $monthView = $helper->summary($accounts, '2026-12-01', '2026-12-31', false);
            $bcaMonth = collect($monthView['accountStats'])->firstWhere('id', $this->bcaAccount->id);
            $this->assertSame('30/11/2026', $monthView['openingDateLabel']);
            $this->assertSame('03/12/2026', $monthView['closingDateLabel']);
            $this->assertSame(9217000.0, (float) $bcaMonth['opening_balance']);
            $this->assertSame(10000000.0, (float) $bcaMonth['closing_balance']);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function createSchema(): void
    {
        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('status')->default(1);
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('password');
            $table->string('secret_pin')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('finance_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('category')->default('Kas & Bank');
            $table->string('account_type')->nullable();
            $table->string('account_number')->nullable();
            $table->decimal('balance', 18, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('finance_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->unsignedBigInteger('receiving_detail_id')->nullable();
            $table->unsignedBigInteger('medicine_transaction_id')->nullable();
            $table->unsignedBigInteger('opening_invoice_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedBigInteger('transfer_account_id')->nullable();
            $table->unsignedBigInteger('expense_account_id')->nullable();
            $table->unsignedBigInteger('income_account_id')->nullable();
            $table->string('payment_type');
            $table->date('payment_date');
            $table->decimal('amount', 18, 2)->default(0);
            $table->string('recipient')->nullable();
            $table->string('reference_number')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_balance_adjustments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('account_id');
            $table->decimal('system_balance', 18, 2)->default(0);
            $table->decimal('real_balance', 18, 2)->default(0);
            $table->decimal('difference', 18, 2)->default(0);
            $table->date('adjustment_date');
            $table->timestamp('adjusted_at')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('finance_payment_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_cashbonds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('status')->default('BELUM LUNAS');
            $table->decimal('amount', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('debtors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('code')->nullable();
            $table->date('date')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('creditor_code')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('transaction_code')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('transfer_bank_name')->nullable();
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_opening_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('type')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('creditor_code')->nullable();
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->timestamps();
        });
    }
}

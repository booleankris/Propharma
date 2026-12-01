<?php

namespace Tests\Feature;

use App\Exports\Finance\KasBankExport;
use App\Http\Controllers\FinanceController;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\User;
use App\Support\FinanceAccountBalanceResolver;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinanceTransferBankTest extends TestCase
{
    private User $financeUser;
    private FinanceAccount $kasAccount;
    private FinanceAccount $bcaAccount;
    private FinanceAccount $mandiriAccount;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 15, 45, 0));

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
            'name' => 'FINANCE STAFF',
            'username' => 'finance_staff',
            'password' => bcrypt('secret'),
            'secret_pin' => '1234',
            'pharmacy_id' => 1,
        ]);

        $this->kasAccount = FinanceAccount::create([
            'code' => '1-10001',
            'pharmacy_id' => 1,
            'name' => 'Kas Apotek / Drawer',
            'category' => 'Kas & Bank',
            'account_type' => 'kas_apotek',
            'balance' => 2000000,
            'is_active' => true,
        ]);

        $this->bcaAccount = FinanceAccount::create([
            'code' => '1-10002',
            'pharmacy_id' => 1,
            'name' => 'Rekening BCA',
            'category' => 'Kas & Bank',
            'account_type' => 'bank',
            'balance' => 15000000,
            'is_active' => true,
        ]);

        $this->mandiriAccount = FinanceAccount::create([
            'code' => '1-10003',
            'pharmacy_id' => 1,
            'name' => 'Rekening Mandiri',
            'category' => 'Kas & Bank',
            'account_type' => 'bank',
            'balance' => 5000000,
            'is_active' => true,
        ]);

        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_transfer_antar_bank_updates_both_bank_balances_and_preserves_total_cash_bank(): void
    {
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->bcaAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-12-01',
            'amount' => 15000000,
            'created_by' => $this->financeUser->id,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->mandiriAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-12-01',
            'amount' => 5000000,
            'created_by' => $this->financeUser->id,
        ]);

        $response = $this->post('/finance/transfer-bank', [
            'account_id' => $this->bcaAccount->id,
            'transfer_account_id' => $this->mandiriAccount->id,
            'payment_date' => '2026-12-01',
            'amount' => '4500000',
            'reference_number' => 'TRF-BANK-001',
            'notes' => 'Pemindahan dana operasional ke Mandiri',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $payment = FinancePayment::where('payment_type', 'TRANSFER BANK')->first();
        $this->assertNotNull($payment);
        $this->assertSame($this->bcaAccount->id, (int) $payment->account_id);
        $this->assertSame($this->mandiriAccount->id, (int) $payment->transfer_account_id);
        $this->assertSame(4500000.0, (float) $payment->amount);
        $this->assertSame('TRF-BANK-001', $payment->reference_number);

        $freshBca = $this->bcaAccount->fresh();
        $freshMandiri = $this->mandiriAccount->fresh();
        $freshKas = $this->kasAccount->fresh();

        $this->assertSame(10500000.0, (float) $freshBca->balance);
        $this->assertSame(9500000.0, (float) $freshMandiri->balance);
        $this->assertSame(2000000.0, (float) $freshKas->balance);
        $this->assertSame(22000000.0, (float) $freshKas->balance + (float) $freshBca->balance + (float) $freshMandiri->balance);

        $this->assertSame(
            10500000.0,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($freshBca, '2026-12-01', '2026-12-01')
        );
        $this->assertSame(
            9500000.0,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($freshMandiri, '2026-12-01', '2026-12-01')
        );
    }

    public function test_transfer_antar_bank_validates_distinct_banks_active_branch_and_amount(): void
    {
        $foreignBank = FinanceAccount::create([
            'code' => '1-10002',
            'pharmacy_id' => 2,
            'name' => 'Rekening BCA Mulawarman',
            'category' => 'Kas & Bank',
            'account_type' => 'bank',
            'balance' => 7000000,
            'is_active' => true,
        ]);

        // Rekening asal dan tujuan sama
        $sameRes = $this->post('/finance/transfer-bank', [
            'account_id' => $this->bcaAccount->id,
            'transfer_account_id' => $this->bcaAccount->id,
            'payment_date' => '2026-12-01',
            'amount' => 1000000,
        ]);
        $sameRes->assertSessionHasErrors('transfer_account_id');

        // Kas Apotek tidak boleh dipakai pada Transfer Antar Bank
        $kasRes = $this->post('/finance/transfer-bank', [
            'account_id' => $this->kasAccount->id,
            'transfer_account_id' => $this->mandiriAccount->id,
            'payment_date' => '2026-12-01',
            'amount' => 1000000,
        ]);
        $kasRes->assertNotFound();

        // Rekening cabang lain tidak boleh diakses
        $foreignRes = $this->post('/finance/transfer-bank', [
            'account_id' => $this->bcaAccount->id,
            'transfer_account_id' => $foreignBank->id,
            'payment_date' => '2026-12-01',
            'amount' => 1000000,
        ]);
        $foreignRes->assertNotFound();
        $this->assertSame(7000000.0, (float) $foreignBank->fresh()->balance);

        // Nominal <= 0 dan tanggal masa depan ditolak
        $zeroRes = $this->post('/finance/transfer-bank', [
            'account_id' => $this->bcaAccount->id,
            'transfer_account_id' => $this->mandiriAccount->id,
            'payment_date' => '2026-12-01',
            'amount' => -50000,
        ]);
        $zeroRes->assertSessionHasErrors('amount');

        $futureRes = $this->post('/finance/transfer-bank', [
            'account_id' => $this->bcaAccount->id,
            'transfer_account_id' => $this->mandiriAccount->id,
            'payment_date' => '2026-12-02',
            'amount' => 500000,
        ]);
        $futureRes->assertSessionHasErrors('payment_date');

        $this->assertSame(0, FinancePayment::where('payment_type', 'TRANSFER BANK')->count());
    }

    public function test_transfer_antar_bank_backdated_before_saldo_awal_does_not_shift_post_cutoff_balance(): void
    {
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->bcaAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-12-01',
            'amount' => 15000000,
            'created_by' => $this->financeUser->id,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->mandiriAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-12-01',
            'amount' => 5000000,
            'created_by' => $this->financeUser->id,
        ]);

        $response = $this->post('/finance/transfer-bank', [
            'account_id' => $this->bcaAccount->id,
            'transfer_account_id' => $this->mandiriAccount->id,
            'payment_date' => '2026-11-28',
            'amount' => 2000000,
            'notes' => 'Catatan historis pra cut-off Desember',
        ]);

        $response->assertRedirect();
        $this->assertSame(1, FinancePayment::where('payment_type', 'TRANSFER BANK')->count());
        // Saldo cut-off Des 1 tetap utuh
        $this->assertSame(15000000.0, (float) $this->bcaAccount->fresh()->balance);
        $this->assertSame(5000000.0, (float) $this->mandiriAccount->fresh()->balance);
    }

    public function test_transfer_antar_bank_integrates_with_mutasi_summary_filters_and_excel_export(): void
    {
        $this->post('/finance/transfer-bank', [
            'account_id' => $this->bcaAccount->id,
            'transfer_account_id' => $this->mandiriAccount->id,
            'payment_date' => '2026-12-01',
            'amount' => 3000000,
            'reference_number' => 'TRF-1201',
            'notes' => 'Topup Mandiri',
        ])->assertRedirect();

        $helper = new class extends FinanceController {
            public function __construct()
            {
            }

            public function summary($accounts, string $start, string $end): array
            {
                return $this->getMonthlyKasBankSummary($accounts, $start, $end, $this->getTargetPharmacyIds());
            }

            public function mutasi(Request $request, string $start, string $end)
            {
                return $this->getPaginatedMutasiData($request, $start, $end, $this->getTargetPharmacyIds());
            }
        };

        $accounts = FinanceAccount::where('pharmacy_id', 1)->where('category', 'Kas & Bank')->orderBy('code')->get();
        $summary = $helper->summary($accounts, '2026-12-01', '2026-12-31');
        $statsById = collect($summary['accountStats'])->keyBy('id');

        $this->assertSame(3000000.0, $statsById[$this->bcaAccount->id]['outflow']);
        $this->assertSame(0.0, $statsById[$this->bcaAccount->id]['inflow']);
        $this->assertSame(1, $statsById[$this->bcaAccount->id]['txCount']);

        $this->assertSame(3000000.0, $statsById[$this->mandiriAccount->id]['inflow']);
        $this->assertSame(0.0, $statsById[$this->mandiriAccount->id]['outflow']);
        $this->assertSame(1, $statsById[$this->mandiriAccount->id]['txCount']);

        // Filter akun Mandiri arah IN -> muncul Transfer Masuk (Bank) +3.000.000
        $reqIn = Request::create('/finance/kas-bank', 'GET', [
            'account_id' => $this->mandiriAccount->id,
            'direction' => 'IN',
        ]);
        $rowsIn = $helper->mutasi($reqIn, '2026-12-01', '2026-12-31')->items();
        $this->assertCount(1, $rowsIn);
        $this->assertSame('IN', $rowsIn[0]['direction']);
        $this->assertSame('Transfer Masuk (Bank)', $rowsIn[0]['type_label']);
        $this->assertSame($this->mandiriAccount->id, $rowsIn[0]['account_id']);
        $this->assertSame('Rekening BCA', $rowsIn[0]['party']);

        // Filter akun BCA arah OUT -> muncul Transfer Antar Bank -3.000.000
        $reqOut = Request::create('/finance/kas-bank', 'GET', [
            'account_id' => $this->bcaAccount->id,
            'direction' => 'OUT',
        ]);
        $rowsOut = $helper->mutasi($reqOut, '2026-12-01', '2026-12-31')->items();
        $this->assertCount(1, $rowsOut);
        $this->assertSame('OUT', $rowsOut[0]['direction']);
        $this->assertSame('Transfer Antar Bank', $rowsOut[0]['type_label']);
        $this->assertSame('Rekening Mandiri', $rowsOut[0]['party']);

        // Search berdasarkan bank tujuan ("Mandiri") menemukan mutasi transfer
        $reqSearch = Request::create('/finance/kas-bank', 'GET', [
            'search' => 'Mandiri',
        ]);
        $rowsSearch = $helper->mutasi($reqSearch, '2026-12-01', '2026-12-31')->items();
        $this->assertCount(1, $rowsSearch);
        $this->assertSame('TRF-1201', $rowsSearch[0]['document_no']);

        // Export Excel tanpa filter akun memperluas menjadi 2 sisi (Keluar BCA + Masuk Mandiri) agar net 0
        $exportRows = (new KasBankExport([1], [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]))->array();

        $totalRow = collect($exportRows)->first(fn ($row) => ($row[0] ?? '') === 'TOTAL MUTASI');
        $this->assertNotNull($totalRow);
        $this->assertSame(3000000.0, (float) $totalRow[7]);
        $this->assertSame(3000000.0, (float) $totalRow[8]);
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

        Schema::create('permissions', function (Blueprint $table) {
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

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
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
            $table->string('invoice_number')->nullable();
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

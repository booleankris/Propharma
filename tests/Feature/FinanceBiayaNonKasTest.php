<?php

namespace Tests\Feature;

use App\Exports\Finance\BiayaExport;
use App\Exports\Finance\KasBankExport;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\User;
use App\Services\Finance\KinerjaOmzetService;
use App\Support\FinanceAccountBalanceResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinanceBiayaNonKasTest extends TestCase
{
    private User $financeUser;
    private FinanceAccount $kasAccount;
    private FinanceAccount $bankAccount;
    private FinanceAccount $expenseAccount;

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
            'name' => 'Kas Apotek',
            'category' => 'Kas & Bank',
            'account_type' => 'kas_apotek',
            'balance' => 5000000,
            'is_active' => true,
        ]);

        $this->bankAccount = FinanceAccount::create([
            'code' => '1-10002',
            'pharmacy_id' => 1,
            'name' => 'Rekening BCA',
            'category' => 'Kas & Bank',
            'account_type' => 'bank',
            'balance' => 10000000,
            'is_active' => true,
        ]);

        $this->expenseAccount = FinanceAccount::create([
            'code' => '6-10001',
            'pharmacy_id' => null,
            'name' => 'Beban Listrik & Air',
            'category' => 'Beban Operasional',
            'account_type' => null,
            'balance' => 0,
            'is_active' => true,
        ]);

        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);
    }

    public function test_store_biaya_non_kas_does_not_deduct_kas_bank_balance(): void
    {
        $response = $this->post('/finance/biaya', [
            'is_non_cash' => true,
            'account_id' => null,
            'expense_account_id' => $this->expenseAccount->id,
            'payment_date' => '2026-12-02',
            'amount' => 450000,
            'recipient' => 'PLN Cabang',
            'reference_number' => 'BY-NK-001',
            'notes' => 'Dibayar pribadi owner',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $payment = FinancePayment::where('reference_number', 'BY-NK-001')->first();
        $this->assertNotNull($payment);
        $this->assertSame('BIAYA NON KAS', $payment->payment_type);
        $this->assertSame($this->kasAccount->id, (int) $payment->account_id);
        $this->assertSame(450000.0, (float) $payment->amount);

        $this->assertSame(5000000.0, (float) $this->kasAccount->fresh()->balance);
        $this->assertSame(10000000.0, (float) $this->bankAccount->fresh()->balance);

        $closing = FinanceAccountBalanceResolver::resolveClosingBalanceAsOf(
            $this->kasAccount->fresh(),
            '2026-12-02',
            '2026-12-02'
        );
        $this->assertSame(5000000.0, $closing);

        $flows = FinanceAccountBalanceResolver::sumOperationalFlows(
            $this->kasAccount->id,
            '2026-12-01',
            '2026-12-31'
        );
        $this->assertSame(0.0, $flows['outflow']);
    }

    public function test_update_and_delete_biaya_handle_cash_and_non_cash_transitions(): void
    {
        // 1. Buat biaya reguler Rp 200.000 -> saldo kas berkurang jadi Rp 4.800.000
        $this->post('/finance/biaya', [
            'is_non_cash' => false,
            'account_id' => $this->kasAccount->id,
            'expense_account_id' => $this->expenseAccount->id,
            'payment_date' => '2026-12-02',
            'amount' => 200000,
            'reference_number' => 'BY-TR-001',
        ])->assertSessionHasNoErrors();

        $payment = FinancePayment::where('reference_number', 'BY-TR-001')->firstOrFail();
        $this->assertSame('BIAYA', $payment->payment_type);
        $this->assertSame(4800000.0, (float) $this->kasAccount->fresh()->balance);

        // 2. Ubah ke non-kas Rp 350.000 -> Rp 200.000 dikembalikan ke kas, saldo kembali Rp 5.000.000
        $this->put("/finance/biaya/{$payment->id}", [
            'is_non_cash' => true,
            'account_id' => null,
            'expense_account_id' => $this->expenseAccount->id,
            'payment_date' => '2026-12-02',
            'amount' => 350000,
            'reference_number' => 'BY-TR-001',
        ])->assertSessionHasNoErrors();

        $payment->refresh();
        $this->assertSame('BIAYA NON KAS', $payment->payment_type);
        $this->assertSame(350000.0, (float) $payment->amount);
        $this->assertSame(5000000.0, (float) $this->kasAccount->fresh()->balance);

        // 3. Hapus biaya non-kas -> saldo kas tetap Rp 5.000.000
        $this->delete("/finance/biaya/{$payment->id}")->assertSessionHasNoErrors();
        $this->assertNull(FinancePayment::find($payment->id));
        $this->assertSame(5000000.0, (float) $this->kasAccount->fresh()->balance);
    }

    public function test_biaya_non_kas_appears_in_kinerja_omzet_and_biaya_export_but_not_kas_bank(): void
    {
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'expense_account_id' => $this->expenseAccount->id,
            'payment_type' => 'BIAYA',
            'payment_date' => '2026-12-02',
            'amount' => 100000,
            'reference_number' => 'BY-KAS-01',
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'expense_account_id' => $this->expenseAccount->id,
            'payment_type' => 'BIAYA NON KAS',
            'payment_date' => '2026-12-02',
            'amount' => 250000,
            'reference_number' => 'BY-NONKAS-01',
            'created_by' => $this->financeUser->id,
        ]);

        $kinerja = (new KinerjaOmzetService())->build([1], '2026-12-02', '2026-12-02');
        $this->assertSame(350000.0, (float) ($kinerja['days'][0]['expense'] ?? 0));

        $exportAll = (new BiayaExport([1]))->array();
        $flatAll = json_encode($exportAll);
        $this->assertStringContainsString('BY-KAS-01', $flatAll);
        $this->assertStringContainsString('BY-NONKAS-01', $flatAll);
        $this->assertStringContainsString('Non-Kas (Tidak Potong Saldo)', $flatAll);

        $exportNonCashOnly = json_encode((new BiayaExport([1], ['account_id' => 'NON_CASH']))->array());
        $this->assertStringContainsString('BY-NONKAS-01', $exportNonCashOnly);
        $this->assertStringNotContainsString('BY-KAS-01', $exportNonCashOnly);

        $exportKasOnly = json_encode((new BiayaExport([1], ['account_id' => (string) $this->kasAccount->id]))->array());
        $this->assertStringContainsString('BY-KAS-01', $exportKasOnly);
        $this->assertStringNotContainsString('BY-NONKAS-01', $exportKasOnly);

        $kasBankRows = json_encode((new KasBankExport([1]))->array());
        $this->assertStringContainsString('BY-KAS-01', $kasBankRows);
        $this->assertStringNotContainsString('BY-NONKAS-01', $kasBankRows);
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

        Schema::create('debtors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->string('transaction_type');
            $table->string('service_invoice_type')->nullable();
            $table->string('transaction_code')->nullable();
            $table->decimal('paid', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_cart', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->string('quantity')->default('1');
            $table->string('item_price')->default('0');
            $table->string('discount')->default('0');
            $table->string('total_price')->default('0');
            $table->string('final_price')->default('0');
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('transaction_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transaction_id');
            $table->decimal('price', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('code')->nullable();
            $table->string('date')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_payment')->nullable();
            $table->string('invoice_ppn')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('creditor_code')->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id')->nullable();
            $table->unsignedBigInteger('order_items_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->decimal('qty_received', 12, 2)->default(0);
            $table->decimal('qty', 12, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('extra_discount', 15, 2)->default(0);
            $table->decimal('raw_price', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->string('ppn_type')->nullable();
            $table->timestamps();
        });

        Schema::create('items_log', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code')->nullable();
            $table->integer('status')->default(1);
            $table->dateTime('date')->nullable();
            $table->string('total')->default('0');
            $table->timestamps();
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
    }
}

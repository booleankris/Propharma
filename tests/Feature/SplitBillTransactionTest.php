<?php

namespace Tests\Feature;

use App\Exports\Report\BankSalesExport;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\SalesController;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\MedicineCart;
use App\Models\MedicineTransactions;
use App\Models\Medicines;
use App\Models\TransactionService;
use App\Models\User;
use App\Services\Finance\CashflowReportService;
use App\Services\Finance\KeuanganReportService;
use App\Services\Finance\KinerjaOmzetService;
use App\Support\PaymentMethod;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SplitBillTransactionTest extends TestCase
{
    private User $user;
    private FinanceAccount $kasAccount;
    private FinanceAccount $mandiriAccount;
    private FinanceAccount $bcaAccount;
    private int $patientId;
    private int $doctorId;
    private int $debtorId;
    private int $medicineId;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        $pdo = DB::connection()->getPdo();
        if (method_exists($pdo, 'sqliteCreateFunction')) {
            $pdo->sqliteCreateFunction('STR_TO_DATE', function ($value, $format) {
                if (!$value) {
                    return null;
                }
                $phpFormat = str_replace(['%Y', '%m', '%d'], ['Y', 'm', 'd'], (string) $format);
                $dt = \DateTime::createFromFormat($phpFormat, (string) $value);
                return $dt ? $dt->format('Y-m-d') : null;
            }, 2);
            $pdo->sqliteCreateFunction('GREATEST', fn (...$args) => max($args));
        }

        $this->createSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1, 'phone' => '0541-12345', 'address' => 'Jl. PMI'],
        ]);

        $adminRole = Role::create(['name' => 'administrator', 'guard_name' => 'web']);

        $this->user = User::create([
            'name' => 'KASIR SPLIT',
            'username' => 'kasir_split',
            'password' => bcrypt('secret'),
            'secret_pin' => '1234',
            'pharmacy_id' => 1,
        ]);
        $this->user->assignRole($adminRole);

        $this->kasAccount = FinanceAccount::create([
            'code' => '1-10001',
            'pharmacy_id' => 1,
            'name' => 'Kas Apotek / Drawer',
            'category' => 'Kas & Bank',
            'account_type' => 'kas_apotek',
            'balance' => 1000000,
            'is_active' => true,
        ]);

        $this->mandiriAccount = FinanceAccount::create([
            'code' => '1-10002',
            'pharmacy_id' => 1,
            'name' => 'Rekening Mandiri',
            'category' => 'Kas & Bank',
            'account_type' => 'bank',
            'balance' => 2000000,
            'is_active' => true,
        ]);

        $this->bcaAccount = FinanceAccount::create([
            'code' => '1-10003',
            'pharmacy_id' => 1,
            'name' => 'Rekening BCA',
            'category' => 'Kas & Bank',
            'account_type' => 'bank',
            'balance' => 3000000,
            'is_active' => true,
        ]);

        $this->patientId = DB::table('patients')->insertGetId(['name' => 'Pasien Split']);
        $this->doctorId = DB::table('doctors')->insertGetId(['name' => 'dr. Andi']);
        $this->debtorId = DB::table('debtors')->insertGetId(['name' => 'PT Debitur Jaya']);
        $this->medicineId = DB::table('medicines')->insertGetId([
            'code' => 'MED-001',
            'name' => 'AMOXICILLIN 500MG',
            'stock' => 100,
        ]);

        $batchId = DB::table('batches')->insertGetId([
            'medicine_id' => $this->medicineId,
            'pharmacy_id' => 1,
            'name' => 'BATCH-SPLIT-1',
            'expired_date' => '2028-12-31',
            'stock' => '100',
            'status' => 1,
        ]);
        $transferId = DB::table('medicine_transfers')->insertGetId([
            'code' => 'TRF-INIT-1',
            'status' => 1,
        ]);
        DB::table('medicine_transfer_items')->insert([
            'medicine_transfer_id' => $transferId,
            'batches_id' => $batchId,
            'qty' => 100,
            'status' => 1,
        ]);

        DB::table('transaction_parameter')->insert([
            'id' => 1,
            'otc' => '1.1',
            'pdu' => '1.2',
            'receipt' => '1.25',
            'embalas' => '1000',
            'rounding' => '500',
            'credit' => '1.3',
        ]);

        $this->withoutMiddleware();
        $this->withoutExceptionHandling();
        $this->actingAs($this->user);
        session(['ho_pharmacy_id' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_split_bill_debit_mandiri_500k_and_cash_30k_reconciles_finance_receipt_and_all_reports(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00'));
        $today = '2026-12-16';

        $openingKas = FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => $today,
            'amount' => 1000000,
            'created_by' => $this->user->id,
        ]);

        $tx = $this->createPendingMedicineTransaction('UPDS', 530000);

        $response = $this->postJson('/transaction/checkout', [
            'transaction_id' => $tx->id,
            'paid' => 530000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 530000,
            'changes' => 0,
            'patient_id' => $this->patientId,
            'paymentType' => 'DEBIT',
            'bank_name' => 'Mandiri',
            'user_id' => $this->user->id,
            'is_split_bill' => 1,
            'split_cash_amount' => 30000,
        ]);

        $this->assertSame(200, $response->status(), 'Checkout failed: ' . json_encode($response->json()));
        $response->assertJson(['success' => true]);

        // 1. Database transaction values match exact zero-selisih split
        $tx->refresh();
        $this->assertTrue((bool) $tx->is_split_bill);
        $this->assertSame('DEBIT', $tx->payment_method);
        $this->assertSame('Mandiri', $tx->transfer_bank_name);
        $this->assertSame(30000.0, (float) $tx->split_cash_amount);
        $this->assertSame(500000.0, (float) $tx->split_bank_amount);

        // 2. Finance balances: Mandiri +500.000, Kas Drawer +30.000
        $this->assertSame(2500000.0, (float) $this->mandiriAccount->fresh()->balance);
        $this->assertSame(1030000.0, (float) $this->kasAccount->fresh()->balance);

        $bankPayment = FinancePayment::where('medicine_transaction_id', $tx->id)
            ->where('payment_type', 'PENJUALAN NON TUNAI')
            ->firstOrFail();
        $cashPayment = FinancePayment::where('medicine_transaction_id', $tx->id)
            ->where('payment_type', 'PENJUALAN TUNAI')
            ->firstOrFail();
        $this->assertSame($this->mandiriAccount->id, $bankPayment->account_id);
        $this->assertSame(500000.0, (float) $bankPayment->amount);
        $this->assertSame($this->kasAccount->id, $cashPayment->account_id);
        $this->assertSame(30000.0, (float) $cashPayment->amount);

        // 3. Receipt, Full Receipt, and ESC/POS show MANDIRI + TUNAI & split nominal breakdown
        $commandsText = implode('', $response->json('commands'));
        $this->assertStringContainsString('MANDIRI + TUNAI', $commandsText);
        $this->assertStringContainsString('500.000', $commandsText);
        $this->assertStringContainsString('30.000', $commandsText);

        $this->assertSame('MANDIRI + TUNAI', PaymentMethod::receiptLabel('DEBIT', 'Mandiri', 'UPDS', true));
        $this->assertSame('DEBIT MANDIRI + TUNAI', PaymentMethod::label('DEBIT', 'Mandiri', true));

        $receiptHtml = $this->get(route('sales.print', $tx->id))->assertOk()->getContent();
        $this->assertStringContainsString('MANDIRI + TUNAI', $receiptHtml);
        $this->assertStringContainsString('500,000', $receiptHtml);
        $this->assertStringContainsString('30,000', $receiptHtml);

        $fullReceiptHtml = $this->get(route('salesrecipe.print', $tx->id))->assertOk()->getContent();
        $this->assertStringContainsString('MANDIRI + TUNAI', $fullReceiptHtml);
        $this->assertStringContainsString('500,000', $fullReceiptHtml);
        $this->assertStringContainsString('30,000', $fullReceiptHtml);

        // 4. Cashflow Report Service & Keuangan Report Service klop (30k Cash, 500k Mandiri EDC)
        $cashflowDays = app(CashflowReportService::class)->build([1], $today, $today);
        $this->assertCount(1, $cashflowDays);
        $this->assertSame(30000.0, (float) $cashflowDays[0]['morning']['cash']);
        $this->assertSame(500000.0, (float) $cashflowDays[0]['morning']['banks']['MANDIRI']['edc']);
        $this->assertSame(530000.0, (float) $cashflowDays[0]['morning']['total']);

        $keuanganDays = app(KeuanganReportService::class)->build([1], $today, $today, $this->kasAccount->id, $openingKas);
        $this->assertSame(30000.0, (float) $keuanganDays[0]['pagi']);
        $this->assertSame(1030000.0, (float) $keuanganDays[0]['saldo_sd']);

        // 5. Kinerja Omzet Service matches Cash 30k & Bank 500k
        $kinerja = app(KinerjaOmzetService::class)->build([1], $today, $today);
        $this->assertSame(30000.0, (float) $kinerja['days'][0]['sales']['cash']['morning']);
        $this->assertSame(500000.0, (float) $kinerja['days'][0]['sales']['bank']['morning']);

        // 6. BankSalesExport Rekap + Detail sheets reconcile cleanly to 30k CASH & 500k DEBIT MANDIRI
        $bankSheets = (new BankSalesExport(1, $today, $today))->sheets();
        $rekapRows = collect($bankSheets[0]->array());
        $totalKasRow = $rekapRows->firstWhere(1, 'TOTAL KAS');
        $totalMandiriRow = $rekapRows->firstWhere(1, 'TOTAL MANDIRI');
        $grandTotalRow = $rekapRows->firstWhere(1, 'TOTAL KESELURUHAN');
        $this->assertSame(30000, (int) $totalKasRow[6]);
        $this->assertSame(500000, (int) $totalMandiriRow[6]);
        $this->assertSame(530000, (int) $grandTotalRow[6]);

        $cashDetailSheet = collect($bankSheets)->first(fn ($s) => $s->title() === 'CASH');
        $mandiriDetailSheet = collect($bankSheets)->first(fn ($s) => $s->title() === 'DEBIT MANDIRI');
        $this->assertNotNull($cashDetailSheet);
        $this->assertNotNull($mandiriDetailSheet);
        $cashDetailTotal = collect($cashDetailSheet->array())->firstWhere(1, 'TOTAL CASH');
        $mandiriDetailTotal = collect($mandiriDetailSheet->array())->firstWhere(1, 'TOTAL DEBIT MANDIRI');
        $this->assertSame(30000, (int) $cashDetailTotal[9]);
        $this->assertSame(500000, (int) $mandiriDetailTotal[9]);

        // 7. Backfill / Sync idempotency must NEVER duplicate or alter split amounts
        app(FinanceController::class)->backfillPenjualanNonTunai(Request::create('/finance/backfill-non-cash', 'POST', [
            'from_date' => $today,
            'to_date' => $today,
            'pharmacy_id' => 1,
        ]));
        $this->assertSame(2500000.0, (float) $this->mandiriAccount->fresh()->balance);
        $this->assertSame(1030000.0, (float) $this->kasAccount->fresh()->balance);
        $this->assertSame(1, FinancePayment::where('medicine_transaction_id', $tx->id)->where('payment_type', 'PENJUALAN NON TUNAI')->count());
        $this->assertSame(1, FinancePayment::where('medicine_transaction_id', $tx->id)->where('payment_type', 'PENJUALAN TUNAI')->count());

        // Also verify deleting FinancePayment rows and running backfill restores exact 500k + 30k split
        FinancePayment::where('medicine_transaction_id', $tx->id)->delete();
        FinanceAccount::whereKey($this->mandiriAccount->id)->update(['balance' => 2000000]);
        FinanceAccount::whereKey($this->kasAccount->id)->update(['balance' => 1000000]);
        app(FinanceController::class)->backfillPenjualanNonTunai(Request::create('/finance/backfill-non-cash', 'POST', [
            'from_date' => $today,
            'to_date' => $today,
            'pharmacy_id' => 1,
        ]));
        $this->assertSame(2500000.0, (float) $this->mandiriAccount->fresh()->balance);
        $this->assertSame(1030000.0, (float) $this->kasAccount->fresh()->balance);
    }

    public function test_split_bill_validation_rejects_cash_zero_missing_bank_excess_cash_and_kredit(): void
    {
        $tx = $this->createPendingMedicineTransaction('RESEP TUNAI', 530000);

        // 1. Payment method CASH rejected
        $this->postJson('/transaction/checkout', [
            'transaction_id' => $tx->id,
            'paid' => 530000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 530000,
            'changes' => 0,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'paymentType' => 'CASH',
            'user_id' => $this->user->id,
            'is_split_bill' => 1,
            'split_cash_amount' => 30000,
        ])->assertStatus(422);

        // 2. Non-cash without bank rejected
        $this->postJson('/transaction/checkout', [
            'transaction_id' => $tx->id,
            'paid' => 530000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 530000,
            'changes' => 0,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'paymentType' => 'DEBIT',
            'bank_name' => '',
            'user_id' => $this->user->id,
            'is_split_bill' => 1,
            'split_cash_amount' => 30000,
        ])->assertStatus(422);

        // 3. Split cash = 0 rejected
        $this->postJson('/transaction/checkout', [
            'transaction_id' => $tx->id,
            'paid' => 530000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 530000,
            'changes' => 0,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'paymentType' => 'DEBIT',
            'bank_name' => 'Mandiri',
            'user_id' => $this->user->id,
            'is_split_bill' => 1,
            'split_cash_amount' => 0,
        ])->assertStatus(422);

        // 4. Split cash >= totaltransaction (no remainder for bank) rejected
        $this->postJson('/transaction/checkout', [
            'transaction_id' => $tx->id,
            'paid' => 530000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 530000,
            'changes' => 0,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'paymentType' => 'DEBIT',
            'bank_name' => 'Mandiri',
            'user_id' => $this->user->id,
            'is_split_bill' => 1,
            'split_cash_amount' => 530000,
        ])->assertStatus(422);

        // Balances remain completely untouched
        $this->assertSame(1000000.0, (float) $this->kasAccount->fresh()->balance);
        $this->assertSame(2000000.0, (float) $this->mandiriAccount->fresh()->balance);

        // 5. KREDIT transaction must reject forced split bill cleanly
        $creditTx = $this->createPendingMedicineTransaction('KREDIT', 200000, $this->debtorId);
        $this->postJson('/transaction/checkout', [
            'transaction_id' => $creditTx->id,
            'paid' => 0,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 200000,
            'changes' => 0,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'debtor_id' => $this->debtorId,
            'paymentType' => 'KREDIT',
            'user_id' => $this->user->id,
            'is_split_bill' => 1,
            'split_cash_amount' => 50000,
        ])->assertStatus(422);
    }

    public function test_kredit_transaction_page_and_checkout_work_safely_without_split_bill_controls(): void
    {
        $resepTx = $this->createPendingMedicineTransaction('RESEP TUNAI', 100000);
        $resepHtml = $this->get(route('transaction', ['type' => 'resep', 'id' => $resepTx->id]))->assertOk()->getContent();
        $this->assertStringContainsString('id="toggleSplitBill" disabled', $resepHtml);
        $this->assertStringContainsString('Hanya tersedia untuk pembayaran QRIS, Debit, atau Transfer', $resepHtml);
        $this->assertStringContainsString('id="split_cash_amount_input"', $resepHtml);
        $this->assertStringContainsString('id="splitBillContainer"', $resepHtml);

        $creditTx = $this->createPendingMedicineTransaction('KREDIT', 250000, $this->debtorId);
        $kreditHtml = $this->get(route('transaction', ['type' => 'kredit', 'id' => $creditTx->id]))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="toggleSplitBill"', $kreditHtml);
        $this->assertStringNotContainsString('id="splitBillContainer"', $kreditHtml);

        $this->postJson('/transaction/checkout', [
            'transaction_id' => $creditTx->id,
            'paid' => 0,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 250000,
            'changes' => 0,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'debtor_id' => $this->debtorId,
            'paymentType' => 'KREDIT',
            'user_id' => $this->user->id,
            'is_split_bill' => 0,
            'split_cash_amount' => 0,
        ])->assertOk()->assertJson(['success' => true]);

        $creditTx->refresh();
        $this->assertFalse((bool) $creditTx->is_split_bill);
        $this->assertSame('KREDIT', $creditTx->payment_method);
        $this->assertSame(0, FinancePayment::where('medicine_transaction_id', $creditTx->id)->count());
    }

    public function test_update_payment_and_mixed_jasa_split_bill_keep_finance_and_kas_drawer_exact(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 14:00:00'));
        $today = '2026-12-16';

        $openingKas = FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => $today,
            'amount' => 1000000,
            'created_by' => $this->user->id,
        ]);

        // Mixed JASA (100k) + Obat (430k) = 530k, paid via QRIS BCA (80k) + Cash (450k)
        // Physical Drawer delta: +450k (cash in) - 100k (jasa paid out) = +350k
        // Bank BCA delta: +80k
        $txJasa = $this->createPendingMedicineTransaction('JASA', 430000);
        TransactionService::create([
            'medicine_transaction_id' => $txJasa->id,
            'service_name' => 'Konsultasi',
            'price' => 100000,
        ]);

        $jasaRes = $this->postJson('/transaction/checkout', [
            'transaction_id' => $txJasa->id,
            'paid' => 530000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 530000,
            'changes' => 0,
            'patient_id' => $this->patientId,
            'paymentType' => 'QRIS',
            'bank_name' => 'BCA',
            'user_id' => $this->user->id,
            'is_split_bill' => 1,
            'split_cash_amount' => 450000,
        ]);
        $this->assertSame(200, $jasaRes->status(), 'Jasa checkout failed: ' . json_encode($jasaRes->json()));

        $this->assertSame(1350000.0, (float) $this->kasAccount->fresh()->balance);
        $this->assertSame(3080000.0, (float) $this->bcaAccount->fresh()->balance);

        // Cashflow shows Obat max 430k in Cash (0 in Bank), Keuangan deducts remaining Jasa 80k => +350k drawer = 1.350.000!
        $keuanganDays = app(KeuanganReportService::class)->build([1], $today, $today, $this->kasAccount->id, $openingKas);
        $this->assertSame(1350000.0, (float) $keuanganDays[0]['saldo_sd']);

        // Switch transaction to full CASH in Data Penjualan: reverses BCA (-80k) & Kas split (+450k), applies full 530k CASH
        // Kas Drawer net becomes 1.000.000 + 530.000 (cash in) - 100.000 (jasa out) = 1.430.000; BCA returns to 3.000.000
        $this->postJson("/data/sales/{$txJasa->id}/update-payment", [
            'payment_method' => 'CASH',
            'user_id' => $this->user->id,
        ])->assertOk()->assertJson(['success' => true]);

        $txJasa->refresh();
        $this->assertFalse((bool) $txJasa->is_split_bill);
        $this->assertSame(0.0, (float) $txJasa->split_cash_amount);
        $this->assertSame(0.0, (float) $txJasa->split_bank_amount);
        $this->assertSame(3000000.0, (float) $this->bcaAccount->fresh()->balance);
        $this->assertSame(1430000.0, (float) $this->kasAccount->fresh()->balance);
    }

    public function test_split_bill_ui_omits_klop_text_and_receipt_falls_back_and_backfills_from_payments(): void
    {
        $bladeSource = file_get_contents(resource_path('views/kasir/transaction.blade.php'));
        $this->assertIsString($bladeSource);
        $this->assertStringNotContainsString('KLOP', $bladeSource);
        $this->assertStringNotContainsString('Klop', $bladeSource);

        $tx = $this->createPendingMedicineTransaction('UPDS', 285000);
        $tx->forceFill([
            'status' => 1,
            'transaction_code' => '26122000101',
            'subtotal' => 285000,
            'paid' => 285000,
            'changes' => 0,
            'discount' => 0,
            'payment_method' => 'DEBIT',
            'transfer_bank_name' => 'BCA',
            'is_split_bill' => false,
            'split_cash_amount' => 0,
            'split_bank_amount' => 0,
        ])->save();

        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $tx->id,
            'account_id' => $this->bcaAccount->id,
            'payment_type' => 'PENJUALAN NON TUNAI',
            'payment_date' => '2026-12-16',
            'amount' => 225000,
            'reference_number' => $tx->transaction_code,
            'notes' => 'Penerimaan penjualan split bill (DEBIT melalui BCA)',
            'created_by' => $this->user->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $tx->id,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-12-16',
            'amount' => 60000,
            'reference_number' => $tx->transaction_code,
            'notes' => 'Penerimaan penjualan split bill (Tunai, pendamping DEBIT BCA)',
            'created_by' => $this->user->id,
        ]);

        // Even before backfill, receipt & full receipt & ESC/POS still show BCA + TUNAI and both nominals
        $receiptHtml = $this->get(route('sales.print', $tx->id))->assertOk()->getContent();
        $this->assertStringContainsString('BCA + TUNAI', $receiptHtml);
        $this->assertStringContainsString('225,000', $receiptHtml);
        $this->assertStringContainsString('60,000', $receiptHtml);

        $fullReceiptHtml = $this->get(route('salesrecipe.print', $tx->id))->assertOk()->getContent();
        $this->assertStringContainsString('BCA + TUNAI', $fullReceiptHtml);
        $this->assertStringContainsString('225,000', $fullReceiptHtml);
        $this->assertStringContainsString('60,000', $fullReceiptHtml);

        // Run backfill migration and confirm database row is permanently repaired
        $migration = require database_path('migrations/2026_12_16_110000_backfill_split_bill_columns_from_finance_payments.php');
        $migration->up();

        $tx->refresh();
        $this->assertTrue((bool) $tx->is_split_bill);
        $this->assertSame(60000.0, (float) $tx->split_cash_amount);
        $this->assertSame(225000.0, (float) $tx->split_bank_amount);
    }

    public function test_opening_penjualan_menu_without_id_creates_transaction_and_opens_page_for_all_types(): void
    {
        foreach (['resep', 'upds', 'hv', 'kredit', 'jasa'] as $type) {
            $res = $this->from('/home')->get(route('transaction', ['type' => $type]));
            $res->assertRedirect();
            $location = (string) $res->headers->get('Location');
            $this->assertMatchesRegularExpression('#/transaction/' . preg_quote($type, '#') . '/\d+$#', $location);

            $pageRes = $this->get($location);
            $pageRes->assertOk();
            $pageRes->assertSessionMissing('message');
        }

        $createNewRes = $this->from('/transaction/resep')->post(route('transaction.createnew'), [
            'type' => 'upds',
        ]);
        $createNewRes->assertRedirect();
        $this->assertMatchesRegularExpression('#/transaction/upds/\d+#', (string) $createNewRes->headers->get('Location'));
    }

    private function createPendingMedicineTransaction(string $type, float $medicineSubtotal, ?int $debtorId = null): MedicineTransactions
    {
        $tx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->user->id,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'debtor_id' => $debtorId,
            'transaction_type' => $type,
            'status' => 0,
        ]);

        MedicineCart::create([
            'user_id' => $this->user->id,
            'medicine_id' => $this->medicineId,
            'transaction_id' => $tx->id,
            'quantity' => 1,
            'item_price' => $medicineSubtotal,
            'discount' => 0,
            'embalase' => 0,
            'raw_total' => $medicineSubtotal,
            'total_price' => $medicineSubtotal,
            'final_price' => $medicineSubtotal,
            'status' => 0,
        ]);

        $typeCodes = ['RESEP TUNAI' => '1', 'UPDS' => '2', 'HV/OTC' => '3', 'KREDIT' => '4', 'JASA' => '5'];
        $seqKey = now()->format('ym') . ($typeCodes[$type] ?? '2') . '01';
        DB::table('medicine_transaction_sequences')->updateOrInsert(
            ['sequence_key' => $seqKey],
            ['last_number' => 1, 'created_at' => now(), 'updated_at' => now()]
        );

        return $tx;
    }

    private function createSchema(): void
    {
        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique()->nullable();
            $table->string('password')->nullable();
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

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('debtors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('debtor_parameters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('debtor_id');
            $table->string('receipt')->nullable();
            $table->string('rounding')->nullable();
            $table->string('embalas')->nullable();
            $table->timestamps();
        });

        Schema::create('transaction_parameter', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->string('otc')->default('1');
            $table->string('pdu')->default('1');
            $table->string('receipt')->default('1');
            $table->string('embalas')->default('0');
            $table->string('service')->nullable();
            $table->string('rounding')->default('0');
            $table->string('credit')->default('1');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('shift_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->string('shift_name')->nullable();
            $table->timestamp('clock_out')->nullable();
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->double('stock')->default(0);
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('name')->nullable();
            $table->string('expired_date')->nullable();
            $table->string('stock')->default('0');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transfer_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->string('source_type')->nullable();
            $table->decimal('qty', 15, 3)->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('items_log', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code')->nullable();
            $table->string('code')->nullable();
            $table->string('type')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->double('qty')->default(0);
            $table->double('qty_before')->default(0);
            $table->double('qty_after')->default(0);
            $table->string('total')->nullable();
            $table->dateTime('date')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->unsignedBigInteger('shift_logs_id')->nullable();
            $table->string('transaction_type');
            $table->string('service_invoice_type')->nullable();
            $table->string('transaction_code')->nullable();
            $table->decimal('paid', 15, 2)->nullable()->default(0);
            $table->decimal('discount', 15, 2)->nullable()->default(0);
            $table->decimal('subtotal', 15, 2)->nullable()->default(0);
            $table->decimal('changes', 15, 2)->nullable()->default(0);
            $table->string('payment_method')->nullable();
            $table->string('transfer_bank_name')->nullable();
            $table->boolean('is_split_bill')->default(false);
            $table->decimal('split_cash_amount', 15, 2)->default(0);
            $table->decimal('split_bank_amount', 15, 2)->default(0);
            $table->boolean('has_doctor_shipping_fee')->default(false);
            $table->decimal('doctor_shipping_fee', 15, 2)->default(0);
            $table->string('doctor_shipping_payment_method')->nullable();
            $table->string('doctor_shipping_bank_name')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_cart', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('item_price', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('embalase', 15, 2)->default(0);
            $table->decimal('raw_total', 15, 2)->default(0);
            $table->decimal('total_price', 15, 2)->default(0);
            $table->decimal('final_price', 15, 2)->default(0);
            $table->string('cart_type')->nullable();
            $table->string('recipe_status')->nullable();
            $table->string('recipe_number')->nullable();
            $table->string('package')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('doctor_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('name');
            $table->decimal('price', 15, 2)->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('transaction_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transaction_id');
            $table->unsignedBigInteger('doctor_service_id')->nullable();
            $table->string('service_name');
            $table->decimal('price', 15, 2)->default(0);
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

        Schema::create('medicine_transaction_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('sequence_key')->unique();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('date')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('sp_code')->nullable();
            $table->string('receiving_details_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('invoice_date')->nullable();
            $table->string('invoice_due')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_payment')->nullable();
            $table->string('invoice_ppn')->nullable();
            $table->boolean('is_submitted')->default(false);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->string('ppn_type')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('return_no')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('status')->default('selesai');
            $table->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_return_id');
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->string('status')->default('diajukan');
            $table->string('status_date')->nullable();
            $table->string('deduction_date')->nullable();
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
            $table->unsignedBigInteger('receiving_detail_id')->nullable();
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

        Schema::create('finance_opening_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('invoice_number')->nullable();
            $table->string('creditor_code')->nullable();
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->timestamps();
        });
    }
}

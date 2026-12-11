<?php

namespace Tests\Feature;

use App\Exports\Report\BankSalesExport;
use App\Exports\Report\LiphExport;
use App\Exports\Report\SalesDataDetailSheet;
use App\Exports\Report\SalesDataRecapSheet;
use App\Http\Controllers\FinanceController;
use App\Models\Factory;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\MedicineCart;
use App\Models\MedicineCategory;
use App\Models\Medicines;
use App\Models\MedicineTransactions;
use App\Models\Patients;
use App\Models\Pharmacies;
use App\Models\TransactionService;
use App\Models\User;
use App\Services\Finance\CashflowReportService;
use App\Services\Finance\KeuanganReportService;
use App\Services\Finance\KinerjaOmzetService;
use App\Support\FinanceAccountBalanceResolver;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JasaTalanganKasBankOmzetTest extends TestCase
{
    private User $user;
    private FinanceAccount $kasAccount;
    private FinanceAccount $bniAccount;
    private int $medId;
    private int $patientId;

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
            $pdo->sqliteCreateFunction('GREATEST', function (...$args) {
                return max($args);
            });
        }

        $this->createSchema();

        Pharmacies::create([
            'id' => 1,
            'name' => 'SAHABAT PMI',
            'code' => 'PMI',
            'address' => 'Jl. Test No. 1',
            'status' => 1,
        ]);

        $this->user = User::create([
            'name' => 'ADMIN KASIR',
            'username' => 'admin_kasir',
            'password' => bcrypt('secret'),
            'secret_pin' => '1234',
            'pharmacy_id' => 1,
        ]);

        $roleId = DB::table('roles')->insertGetId([
            'name' => 'administrator',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => User::class,
            'model_id' => $this->user->id,
        ]);

        $this->kasAccount = FinanceAccount::create([
            'code' => '1-10001',
            'pharmacy_id' => 1,
            'name' => 'Kas Apotek / Drawer',
            'category' => 'Kas & Bank',
            'account_type' => 'kas_apotek',
            'balance' => 1000000,
            'is_active' => true,
        ]);

        $this->bniAccount = FinanceAccount::create([
            'code' => '1-10002',
            'pharmacy_id' => 1,
            'name' => 'Bank BNI',
            'category' => 'Kas & Bank',
            'account_type' => 'bank',
            'balance' => 5000000,
            'is_active' => true,
        ]);

        $patient = Patients::create(['name' => 'Pasien Jasa']);
        $this->patientId = $patient->id;

        $cat = MedicineCategory::create(['name' => 'BEBAS']);
        $fac = Factory::create(['code' => 'KF', 'name' => 'KIMIA FARMA']);
        $med = Medicines::create([
            'code' => 'MED-J01',
            'name' => 'PARACETAMOL 500 MG',
            'unit' => 'TAB',
            'type' => 'REGULER',
            'medicine_category_id' => $cat->id,
            'factory_id' => $fac->id,
            'stock' => 100,
        ]);
        $this->medId = $med->id;

        $batchId = DB::table('batches')->insertGetId([
            'pharmacy_id' => 1,
            'medicine_id' => $this->medId,
            'name' => 'B-JASA-01',
            'stock' => 100,
            'expired_date' => '2028-12-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('medicine_transfer_items')->insert([
            'batches_id' => $batchId,
            'qty' => 100,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('medicine_transaction_sequences')->insert([
            'sequence_key' => '2611501',
            'last_number' => 100,
            'created_at' => now(),
            'updated_at' => now(),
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

    private function createDraftJasaTransaction(float $medicineNet = 10000, float $jasaPrice = 100000, string $serviceInvoiceType = 'UPDS'): MedicineTransactions
    {
        $tx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->user->id,
            'patient_id' => $this->patientId,
            'transaction_type' => 'JASA',
            'service_invoice_type' => $serviceInvoiceType,
            'subtotal' => $medicineNet + $jasaPrice,
            'status' => 0,
        ]);

        if ($medicineNet > 0) {
            MedicineCart::create([
                'user_id' => $this->user->id,
                'medicine_id' => $this->medId,
                'transaction_id' => $tx->id,
                'quantity' => 1,
                'item_price' => $medicineNet,
                'total_price' => $medicineNet,
                'final_price' => $medicineNet,
                'cart_type' => $serviceInvoiceType === 'RESEP TUNAI' ? 'UM' : 'UP',
                'status' => 0,
            ]);
        }

        TransactionService::create([
            'medicine_transaction_id' => $tx->id,
            'service_name' => 'Jasa Tindakan',
            'price' => $jasaPrice,
        ]);

        return $tx;
    }

    public function test_qris_jasa_checkout_credits_bank_full_and_deducts_jasa_from_kas_apotek_drawer(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 10:00:00'));

        $openingKas = FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-11-26',
            'amount' => 1000000,
            'created_by' => $this->user->id,
        ]);

        $openingBni = FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->bniAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-11-26',
            'amount' => 5000000,
            'created_by' => $this->user->id,
        ]);

        $tx = $this->createDraftJasaTransaction(10000, 100000);

        $response = $this->postJson('/transaction/checkout', [
            'transaction_id' => $tx->id,
            'paid' => 110000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 110000,
            'changes' => 0,
            'paymentType' => 'QRIS',
            'bank_name' => 'BNI',
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        // 110.000 masuk BNI, 100.000 keluar dari Kas Apotek (drawer)
        $this->assertSame(5110000.0, (float) $this->bniAccount->fresh()->balance);
        $this->assertSame(900000.0, (float) $this->kasAccount->fresh()->balance);

        $bniPayment = FinancePayment::where('medicine_transaction_id', $tx->id)
            ->where('payment_type', 'PENJUALAN NON TUNAI')
            ->first();
        $jasaPayment = FinancePayment::where('medicine_transaction_id', $tx->id)
            ->where('payment_type', 'JASA')
            ->first();

        $this->assertNotNull($bniPayment);
        $this->assertSame($this->bniAccount->id, (int) $bniPayment->account_id);
        $this->assertSame(110000.0, (float) $bniPayment->amount);

        $this->assertNotNull($jasaPayment);
        $this->assertSame($this->kasAccount->id, (int) $jasaPayment->account_id);
        $this->assertSame(100000.0, (float) $jasaPayment->amount);
        $this->assertSame(0, FinancePayment::where('payment_type', 'BIAYA')->count());

        $this->assertSame(900000.0, FinanceAccountBalanceResolver::calculateFromOpening($this->kasAccount->id, $openingKas, '2026-11-26'));
        $this->assertSame(5110000.0, FinanceAccountBalanceResolver::calculateFromOpening($this->bniAccount->id, $openingBni, '2026-11-26'));
    }

    public function test_cash_jasa_checkout_credits_full_and_deducts_jasa_in_kas_apotek(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 11:00:00'));

        $tx = $this->createDraftJasaTransaction(10000, 100000);

        $response = $this->postJson('/transaction/checkout', [
            'transaction_id' => $tx->id,
            'paid' => 110000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 110000,
            'changes' => 0,
            'paymentType' => 'CASH',
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        // +110.000 PENJUALAN TUNAI - 100.000 JASA = net +10.000 di laci kasir
        $this->assertSame(1010000.0, (float) $this->kasAccount->fresh()->balance);

        $cashIn = FinancePayment::where('medicine_transaction_id', $tx->id)
            ->where('payment_type', 'PENJUALAN TUNAI')
            ->first();
        $jasaOut = FinancePayment::where('medicine_transaction_id', $tx->id)
            ->where('payment_type', 'JASA')
            ->first();

        $this->assertNotNull($cashIn);
        $this->assertSame(110000.0, (float) $cashIn->amount);
        $this->assertNotNull($jasaOut);
        $this->assertSame(100000.0, (float) $jasaOut->amount);
    }

    public function test_jasa_checkout_rejects_discount_exceeding_medicine_subtotal_and_keeps_full_jasa_outflow(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 12:00:00'));

        $txInvalid = $this->createDraftJasaTransaction(10000, 100000);

        $invalidResponse = $this->postJson('/transaction/checkout', [
            'transaction_id' => $txInvalid->id,
            'paid' => 95000,
            'discounsubtotalvalue' => 15000,
            'totaltransaction' => 110000,
            'changes' => 0,
            'paymentType' => 'QRIS',
            'bank_name' => 'BNI',
        ]);

        $invalidResponse->assertStatus(422)->assertJson(['success' => false]);
        $this->assertSame(0, FinancePayment::where('medicine_transaction_id', $txInvalid->id)->count());

        $txValid = $this->createDraftJasaTransaction(10000, 100000);
        $validResponse = $this->postJson('/transaction/checkout', [
            'transaction_id' => $txValid->id,
            'paid' => 108000,
            'discounsubtotalvalue' => 2000,
            'totaltransaction' => 110000,
            'changes' => 0,
            'paymentType' => 'QRIS',
            'bank_name' => 'BNI',
        ]);

        $validResponse->assertOk()->assertJson(['success' => true]);
        $this->assertSame(5108000.0, (float) $this->bniAccount->fresh()->balance);
        $this->assertSame(900000.0, (float) $this->kasAccount->fresh()->balance);
    }

    public function test_update_payment_method_preserves_jasa_outflow_on_method_switch_and_reverses_when_unpaid(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 13:00:00'));

        $tx = $this->createDraftJasaTransaction(10000, 100000);

        $this->postJson('/transaction/checkout', [
            'transaction_id' => $tx->id,
            'paid' => 110000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 110000,
            'changes' => 0,
            'paymentType' => 'QRIS',
            'bank_name' => 'BNI',
        ])->assertOk();

        // Pindah QRIS BNI -> CASH: BNI kembali ke 5jt, Kas jadi 1jt + 110rb - 100rb = 1.010.000
        $this->postJson("/data/sales/{$tx->id}/update-payment", [
            'payment_method' => 'CASH',
            'user_id' => $this->user->id,
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(5000000.0, (float) $this->bniAccount->fresh()->balance);
        $this->assertSame(1010000.0, (float) $this->kasAccount->fresh()->balance);
        $this->assertSame(1, FinancePayment::where('medicine_transaction_id', $tx->id)->where('payment_type', 'JASA')->count());

        // Pindah ke BELUM BAYAR -> penjualan maupun pengeluaran jasa dibatalkan bersih
        $this->postJson("/data/sales/{$tx->id}/update-payment", [
            'payment_method' => 'BELUM BAYAR',
            'user_id' => $this->user->id,
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(1000000.0, (float) $this->kasAccount->fresh()->balance);
        $this->assertSame(0, FinancePayment::where('medicine_transaction_id', $tx->id)->count());
    }

    public function test_omzet_liph_kinerja_cashflow_keuangan_and_sales_exports_exclude_jasa_fee(): void
    {
        $date = '2026-11-26';

        $openingKas = FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => $date,
            'amount' => 1000000,
            'created_by' => $this->user->id,
        ]);

        // 1. Tunai: Obat 10.000 + Jasa 100.000 = 110.000
        Carbon::setTestNow(Carbon::parse('2026-11-26 09:00:00'));
        $txCash = $this->createDraftJasaTransaction(10000, 100000, 'UPDS');
        $this->postJson('/transaction/checkout', [
            'transaction_id' => $txCash->id,
            'user_id' => $this->user->id,
            'paid' => 110000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 110000,
            'changes' => 0,
            'paymentType' => 'CASH',
        ])->assertOk();

        // 2. Non-tunai (QRIS BNI): Obat 10.000 + Jasa 100.000 = 110.000
        Carbon::setTestNow(Carbon::parse('2026-11-26 10:00:00'));
        $txQris = $this->createDraftJasaTransaction(10000, 100000, 'RESEP TUNAI');
        $this->postJson('/transaction/checkout', [
            'transaction_id' => $txQris->id,
            'user_id' => $this->user->id,
            'paid' => 110000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 110000,
            'changes' => 0,
            'paymentType' => 'QRIS',
            'bank_name' => 'BNI',
        ])->assertOk();

        // 3. Jasa murni tanpa obat (QRIS BNI): Jasa 50.000
        Carbon::setTestNow(Carbon::parse('2026-11-26 11:00:00'));
        $txServiceOnly = $this->createDraftJasaTransaction(0, 50000, 'UPDS');
        $this->postJson('/transaction/checkout', [
            'transaction_id' => $txServiceOnly->id,
            'user_id' => $this->user->id,
            'paid' => 50000,
            'discounsubtotalvalue' => 0,
            'totaltransaction' => 50000,
            'changes' => 0,
            'paymentType' => 'QRIS',
            'bank_name' => 'BNI',
        ])->assertOk();

        // Saldo riil Kas Apotek: 1.000.000 + 110.000 - 100.000 (cash) - 100.000 (qris) - 50.000 (qris murni) = 860.000
        $this->assertSame(860000.0, (float) $this->kasAccount->fresh()->balance);
        // Saldo riil BNI: 5.000.000 + 110.000 + 50.000 = 5.160.000
        $this->assertSame(5160000.0, (float) $this->bniAccount->fresh()->balance);

        // LIPH: hanya obat (10.000 UPDS + 10.000 Resep Tunai = 20.000)
        $liphRows = (new LiphExport(1, $date, $date))->array();
        $grandLiph = collect($liphRows)->first(fn ($row) => is_array($row) && ($row[1] ?? null) === 'Grand Total');
        $this->assertNotNull($grandLiph);
        $this->assertEquals(20000, $grandLiph[9]);

        // Pembayaran (BankSalesExport - Opsi A): total omzet = 20.000 (10rb CASH + 10rb QRIS BNI), Jasa di catatan = 250.000
        $bankSheets = (new BankSalesExport(1, $date, $date, 'SAHABAT PMI', '', null, 'semua'))->sheets();
        $recapRows = $bankSheets[0]->array();
        $totalKeseluruhan = $recapRows[count($recapRows) - 2];
        $jasaNoteRow = end($recapRows);
        $this->assertSame(20000, $totalKeseluruhan[6]);
        $this->assertSame('Jasa: 250.000', $jasaNoteRow[5]);

        // Kinerja Omzet: total = 20.000, profit_loss_sd = 20.000 (jasa tidak masuk omzet maupun biaya)
        $kinerja = app(KinerjaOmzetService::class)->build([1], $date, $date);
        $this->assertSame(20000.0, (float) ($kinerja['days'][0]['sales']['total'] ?? 0));
        $this->assertSame(20000.0, (float) ($kinerja['days'][0]['profit_loss_sd'] ?? 0));

        // Cashflow Report: pagi cash = 10.000, bank BNI qris = 10.000, total hari = 20.000
        $cashflowDays = app(CashflowReportService::class)->build([1], $date, $date);
        $this->assertCount(1, $cashflowDays);
        $this->assertSame(10000.0, (float) $cashflowDays[0]['morning']['cash']);
        $this->assertSame(10000.0, (float) $cashflowDays[0]['morning']['banks']['BNI']['qris']);
        $this->assertSame(20000.0, (float) $cashflowDays[0]['total']);

        // Keuangan Daily Report: pagi cash = 10.000, BAYAR JASA non-tunai = 150.000, saldo_sd = 860.000 (= Kas Apotek!)
        $keuanganDays = app(KeuanganReportService::class)->build([1], $date, $date, $this->kasAccount->id, $openingKas);
        $this->assertCount(1, $keuanganDays);
        $this->assertSame(10000.0, (float) $keuanganDays[0]['pagi']);
        $this->assertSame(150000.0, (float) $keuanganDays[0]['jasa']);
        $this->assertSame(860000.0, (float) $keuanganDays[0]['saldo_sd']);

        // Data Penjualan Export (Recap & Detail): hanya 20.000 obat, transaksi jasa murni = 0
        $recapExportRows = (new SalesDataRecapSheet(1, $date, $date))->array();
        $recapFooter = end($recapExportRows);
        $this->assertSame(20000, $recapFooter[8]);
        $this->assertSame(20000, $recapFooter[11]);

        $detailExportRows = (new SalesDataDetailSheet(1, $date, $date))->array();
        $detailFooter = end($detailExportRows);
        $this->assertEquals(2, $detailFooter[11]);
        $this->assertSame(20000, $detailFooter[13]);

        // FinanceController::buildCashflowRecap: cash = 10.000, edcTransfer = 10.000
        $financeController = app(FinanceController::class);
        $method = new \ReflectionMethod(FinanceController::class, 'buildCashflowRecap');
        $method->setAccessible(true);
        $recap = $method->invoke($financeController, $date, $date);
        $this->assertSame(10000.0, (float) ($recap['periodCashSales'] ?? 0));
        $this->assertSame(10000.0, (float) ($recap['periodEdcTransferSales'] ?? 0));

        // StaffStatsController::summary: omzet = 20.000 (jasa dikecualikan), 2 transaksi (jasa murni dikecualikan)
        $staffSummary = $this->getJson("/staff-stats/summary?period=custom&start_date={$date}&end_date={$date}&pharmacy_id=1")
            ->assertOk()
            ->json();
        $this->assertSame(20000.0, (float) ($staffSummary['total_sales'] ?? 0));
        $this->assertSame(2, (int) ($staffSummary['total_transactions'] ?? 0));
    }

    public function test_jasa_checkout_always_prompts_full_receipt_for_all_invoice_types(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 13:00:00'));

        foreach (['UPDS', 'HV/OTC', 'RESEP TUNAI'] as $invoiceType) {
            $tx = $this->createDraftJasaTransaction(10000, 25000, $invoiceType);

            $payload = [
                'transaction_id' => $tx->id,
                'paid' => 35000,
                'discounsubtotalvalue' => 0,
                'totaltransaction' => 35000,
                'changes' => 0,
                'paymentType' => 'CASH',
            ];

            $res = $this->postJson('/transaction/checkout', $payload);
            $res->assertOk();
            $res->assertJson([
                    'success' => true,
                    'transaction_id' => $tx->id,
                    'transaction_type' => 'JASA',
                    'is_recipe' => true,
                    'print_url' => route('sales.print', $tx->id),
                    'print_resep_url' => route('salesrecipe.print', $tx->id),
                ]);

            // Respons idempoten (checkout ulang pada transaksi status = 1) juga harus konsisten
            $idempotentRes = $this->postJson('/transaction/checkout', $payload);
            $idempotentRes->assertOk()
                ->assertJson([
                    'success' => true,
                    'transaction_id' => $tx->id,
                    'transaction_type' => 'JASA',
                    'is_recipe' => true,
                    'print_url' => route('sales.print', $tx->id),
                    'print_resep_url' => route('salesrecipe.print', $tx->id),
                ]);
        }

        $kasirView = file_get_contents(resource_path('views/kasir/transaction.blade.php'));
        $this->assertNotFalse($kasirView);
        $this->assertStringContainsString("['RESEP TUNAI', 'KREDIT', 'RESEP KREDIT', 'JASA']", $kasirView);

        $salesDataView = file_get_contents(resource_path('views/sales/salesdata.blade.php'));
        $this->assertNotFalse($salesDataView);
        $this->assertStringContainsString("['UM', 'UK', 'RESEP TUNAI', 'KREDIT', 'RESEP KREDIT', 'JASA']", $salesDataView);
    }

    public function test_non_jasa_upds_and_hv_checkout_still_return_is_recipe_false(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 14:00:00'));

        DB::table('medicine_transaction_sequences')->insert([
            ['sequence_key' => '2611201', 'last_number' => 100, 'created_at' => now(), 'updated_at' => now()],
            ['sequence_key' => '2611301', 'last_number' => 100, 'created_at' => now(), 'updated_at' => now()],
        ]);

        foreach ([
            ['type' => 'UPDS', 'cart_type' => 'UP'],
            ['type' => 'HV/OTC', 'cart_type' => 'HV'],
        ] as $case) {
            $tx = MedicineTransactions::create([
                'pharmacy_id' => 1,
                'user_id' => $this->user->id,
                'patient_id' => $this->patientId,
                'transaction_type' => $case['type'],
                'subtotal' => 10000,
                'status' => 0,
            ]);

            MedicineCart::create([
                'user_id' => $this->user->id,
                'medicine_id' => $this->medId,
                'transaction_id' => $tx->id,
                'quantity' => 1,
                'item_price' => 10000,
                'total_price' => 10000,
                'final_price' => 10000,
                'cart_type' => $case['cart_type'],
                'status' => 0,
            ]);

            $payload = [
                'transaction_id' => $tx->id,
                'paid' => 10000,
                'discounsubtotalvalue' => 0,
                'totaltransaction' => 10000,
                'changes' => 0,
                'paymentType' => 'CASH',
            ];

            $this->postJson('/transaction/checkout', $payload)
                ->assertOk()
                ->assertJson([
                    'success' => true,
                    'transaction_id' => $tx->id,
                    'transaction_type' => $case['type'],
                    'is_recipe' => false,
                ]);

            $this->postJson('/transaction/checkout', $payload)
                ->assertOk()
                ->assertJson([
                    'success' => true,
                    'transaction_id' => $tx->id,
                    'transaction_type' => $case['type'],
                    'is_recipe' => false,
                ]);
        }
    }

    private function createSchema(): void
    {
        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('address')->nullable();
            $table->integer('status')->default(1);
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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('password');
            $table->string('secret_pin')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('debtors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('shift_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->timestamp('clock_in')->nullable();
            $table->timestamp('clock_out')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->nullable();
            $table->string('type')->nullable();
            $table->unsignedBigInteger('medicine_category_id')->nullable();
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->boolean('psychotropic')->default(false);
            $table->boolean('precursor')->default(false);
            $table->decimal('stock', 12, 2)->default(100);
            $table->tinyInteger('status')->default(1);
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
            $table->decimal('paid', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('changes', 15, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->string('transfer_bank_name')->nullable();
            $table->boolean('has_doctor_shipping_fee')->default(false);
            $table->decimal('doctor_shipping_fee', 15, 2)->default(0);
            $table->string('doctor_shipping_payment_method')->nullable();
            $table->string('doctor_shipping_bank_name')->nullable();
            $table->boolean('is_submitted')->default(false);
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_cart', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->string('quantity')->default('1');
            $table->string('item_price')->default('0');
            $table->string('raw_total')->default('0');
            $table->string('discount')->default('0');
            $table->string('embalase')->nullable();
            $table->string('cart_type')->nullable();
            $table->string('total_price')->default('0');
            $table->string('final_price')->default('0');
            $table->string('service_fee')->nullable();
            $table->string('recipe_status')->nullable();
            $table->string('recipe_number')->nullable();
            $table->integer('status')->default(0);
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

        Schema::create('retur', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('medicine_id');
            $table->decimal('qty_retur', 12, 2)->default(0);
            $table->decimal('total_retur', 15, 2)->default(0);
            $table->tinyInteger('status')->default(1);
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

        Schema::create('finance_expense_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category')->nullable();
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
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('code')->nullable();
            $table->string('date')->nullable();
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

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('medicine_id');
            $table->string('name')->nullable();
            $table->decimal('stock', 12, 2)->default(0);
            $table->date('expired_date')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('batches_id');
            $table->decimal('qty', 12, 2)->default(0);
            $table->tinyInteger('status')->default(1);
            $table->string('source_type')->nullable();
            $table->timestamps();
        });

        Schema::create('items_log', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code')->nullable();
            $table->string('code')->nullable();
            $table->string('type')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->decimal('qty', 12, 2)->default(0);
            $table->decimal('qty_before', 12, 2)->default(0);
            $table->decimal('qty_after', 12, 2)->default(0);
            $table->integer('status')->default(1);
            $table->dateTime('date')->nullable();
            $table->string('total')->default('0');
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_opening_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('type')->nullable();
            $table->string('creditor_code')->nullable();
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->boolean('is_submitted')->default(false);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }
}

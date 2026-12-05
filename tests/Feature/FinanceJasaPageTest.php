<?php

namespace Tests\Feature;

use App\Exports\Finance\JasaExport;
use App\Exports\Finance\KasBankExport;
use App\Http\Controllers\FinanceController;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\MedicineTransactions;
use App\Models\TransactionService;
use App\Models\User;
use App\Services\Finance\JasaReportService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class FinanceJasaPageTest extends TestCase
{
    private User $financeUser;
    private FinanceAccount $kasAccount;
    private FinanceAccount $bniAccount;
    private int $patientId;
    private int $doctorId;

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
            'id' => 1,
            'name' => 'SAHABAT PMI',
            'status' => 1,
        ]);

        $this->financeUser = User::create([
            'name' => 'FINANCE JASA TESTER',
            'username' => 'finance_jasa_tester',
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

        $this->patientId = DB::table('patients')->insertGetId([
            'name' => 'Budi Santoso',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->doctorId = DB::table('doctors')->insertGetId([
            'name' => 'dr. Ani Wijaya',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withoutMiddleware();
        $this->withoutExceptionHandling();
        $this->actingAs($this->financeUser);
        session(['ho_pharmacy_id' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pure_cash_jasa_shows_real_amount_once_without_passthrough_duplication(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 10:00:00'));

        $tx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->financeUser->id,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'transaction_type' => 'JASA',
            'transaction_code' => 'JSA-261205-001',
            'subtotal' => 150000,
            'discount' => 0,
            'paid' => 150000,
            'changes' => 0,
            'payment_method' => 'CASH',
            'status' => 1,
        ]);

        TransactionService::create([
            'medicine_transaction_id' => $tx->id,
            'service_name' => 'Konsultasi & Tindakan',
            'price' => 150000,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $tx->id,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-12-05',
            'amount' => 150000,
            'reference_number' => $tx->transaction_code,
            'notes' => 'Penerimaan penjualan tunai kasir',
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $tx->id,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'JASA',
            'payment_date' => '2026-12-05',
            'amount' => 150000,
            'reference_number' => $tx->transaction_code,
            'notes' => 'Pengeluaran pembayaran jasa (Konsultasi & Tindakan) dari Kas Apotek (CASH)',
            'created_by' => $this->financeUser->id,
        ]);

        $service = new JasaReportService();
        $summary = $service->summarize([1, 9], '2026-12-01', '2026-12-31');

        $this->assertSame(150000.0, $summary['totalJasaMasuk']);
        $this->assertSame(150000.0, $summary['jasaTunai']);
        $this->assertSame(0.0, $summary['jasaNonTunai']);
        $this->assertSame(0.0, $summary['totalObatTerkait']);
        $this->assertSame(1, $summary['paidCount']);
        $this->assertSame(1, $summary['pureCount']);

        $paginator = $service->paginate([1, 9], '2026-12-01', '2026-12-31');
        $this->assertSame(1, $paginator->total());
        $row = $paginator->items()[0];
        $this->assertSame(150000.0, $row['jasa_amount']);
        $this->assertSame(0.0, $row['obat_amount']);
        $this->assertStringContainsString('Konsultasi & Tindakan', $row['description']);
        $this->assertStringContainsString('Rp 150.000', $row['description']);
        $this->assertStringContainsString('Budi Santoso', $row['description']);
    }

    public function test_jasa_summary_separates_cash_non_cash_medicine_split_and_unpaid(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 11:00:00'));

        // 1. Mixed Cash: Jasa 150.000 + Obat (60.000 - 10.000 diskon = 50.000) => Total Tagihan 200.000
        $txCashMixed = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->financeUser->id,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'transaction_type' => 'JASA',
            'transaction_code' => 'JSA-MIX-001',
            'subtotal' => 210000,
            'discount' => 10000,
            'paid' => 200000,
            'payment_method' => 'CASH',
            'status' => 1,
        ]);
        TransactionService::create([
            'medicine_transaction_id' => $txCashMixed->id,
            'service_name' => 'Periksa Dokter',
            'price' => 150000,
        ]);

        // 2. Pure QRIS: Jasa 120.000 ke BNI
        $txQris = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->financeUser->id,
            'patient_id' => $this->patientId,
            'transaction_type' => 'JASA',
            'transaction_code' => 'JSA-QRIS-002',
            'subtotal' => 120000,
            'discount' => 0,
            'paid' => 120000,
            'payment_method' => 'QRIS',
            'transfer_bank_name' => 'BNI',
            'status' => 1,
        ]);
        TransactionService::create([
            'medicine_transaction_id' => $txQris->id,
            'service_name' => 'Suntik Vitamin',
            'price' => 120000,
        ]);

        // 3. Unpaid Credit: Jasa 80.000 belum lunas
        $txUnpaid = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->financeUser->id,
            'patient_id' => $this->patientId,
            'transaction_type' => 'JASA',
            'transaction_code' => 'JSA-KRD-003',
            'subtotal' => 80000,
            'discount' => 0,
            'paid' => 0,
            'payment_method' => 'BELUM BAYAR',
            'status' => 1,
        ]);
        TransactionService::create([
            'medicine_transaction_id' => $txUnpaid->id,
            'service_name' => 'Cek Tensi',
            'price' => 80000,
        ]);

        $service = new JasaReportService();
        $summary = $service->summarize([1, 9], '2026-12-01', '2026-12-31');

        $this->assertSame(270000.0, $summary['totalJasaMasuk']);
        $this->assertSame(150000.0, $summary['jasaTunai']);
        $this->assertSame(120000.0, $summary['jasaNonTunai']);
        $this->assertSame(80000.0, $summary['jasaBelumLunas']);
        $this->assertSame(50000.0, $summary['totalObatTerkait']);
        $this->assertSame(320000.0, $summary['totalTagihanPasien']);
        $this->assertSame(2, $summary['paidCount']);
        $this->assertSame(1, $summary['unpaidCount']);

        // Export Excel rows should show 3 transactions + summary footer
        $exportRows = (new JasaExport([1, 9], [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'payment_scope' => 'all',
        ]))->array();

        $footer = end($exportRows);
        $this->assertSame('TOTAL RIIL JASA', $footer[0]);
        $this->assertSame(350000.0, $footer[9]);
        $this->assertSame(50000.0, $footer[10]);
    }

    public function test_kas_bank_enriches_jasa_description_and_supports_hide_passthrough_filter(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 12:00:00'));

        $tx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->financeUser->id,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'transaction_type' => 'JASA',
            'transaction_code' => 'JSA-KB-001',
            'subtotal' => 150000,
            'discount' => 0,
            'paid' => 150000,
            'payment_method' => 'CASH',
            'status' => 1,
        ]);
        TransactionService::create([
            'medicine_transaction_id' => $tx->id,
            'service_name' => 'Konsultasi Khusus',
            'price' => 150000,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $tx->id,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-12-05',
            'amount' => 150000,
            'reference_number' => $tx->transaction_code,
            'notes' => 'Penerimaan penjualan tunai kasir',
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $tx->id,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'JASA',
            'payment_date' => '2026-12-05',
            'amount' => 150000,
            'reference_number' => $tx->transaction_code,
            'notes' => 'Pengeluaran pembayaran jasa (Konsultasi Khusus) dari Kas Apotek (CASH)',
            'created_by' => $this->financeUser->id,
        ]);

        $controller = new class extends FinanceController {
            public function mutasi(Request $request, string $start, string $end, ?bool $hidePassthrough = null)
            {
                return $this->getPaginatedMutasiData($request, $start, $end, [1, 9], null, $hidePassthrough);
            }
        };

        // Default Kas & Bank retains both accounting entries, with enriched Jasa description on incoming row
        $defaultPaginator = $controller->mutasi(Request::create('/finance/kas-bank', 'GET'), '2026-12-01', '2026-12-31', false);
        $this->assertSame(2, $defaultPaginator->total());
        $incomingRow = collect($defaultPaginator->items())->firstWhere('category_type', 'PENJUALAN TUNAI');
        $this->assertNotNull($incomingRow);
        $this->assertStringContainsString('Penerimaan Jasa Konsultasi Khusus', $incomingRow['description']);
        $this->assertStringContainsString('Rp 150.000', $incomingRow['description']);

        // When hide_jasa_passthrough=1 is active, only the 150.000 real incoming Jasa row appears
        $filteredPaginator = $controller->mutasi(
            Request::create('/finance/kas-bank', 'GET', ['hide_jasa_passthrough' => 1]),
            '2026-12-01',
            '2026-12-31',
            true
        );
        $this->assertSame(1, $filteredPaginator->total());
        $this->assertSame('PENJUALAN TUNAI', $filteredPaginator->items()[0]['category_type']);
        $this->assertSame(150000.0, $filteredPaginator->items()[0]['amount']);

        // KasBankExport respects hide_jasa_passthrough as well
        $exportFiltered = (new KasBankExport([1, 9], [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'hide_jasa_passthrough' => true,
        ]))->array();
        $dataRow = $exportFiltered[5];
        $this->assertStringContainsString('Konsultasi Khusus', $dataRow[6]);
        $this->assertSame(150000.0, (float) $dataRow[7]);

        // Seed stats cache like FinanceKasBankFilterTest so route rendering focuses strictly on Jasa & KasBank queries
        Cache::put('finance_stats_summary_branch_v3_1_1_9', [
            'nilaiStok' => ['total' => 0],
            'countCashbondActive' => 0,
        ], 60);

        // Route /finance/jasa renders cleanly via Inertia
        $response = $this->get('/finance/jasa?month=12&year=2026');
        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Finance/Jasa')
            ->where('summary.totalJasaMasuk', 150000)
            ->has('jasaList.data', 1)
        );

        // Route /finance/kas-bank also passes jasaSummary, ongkir/jasa account breakdown, and hide_jasa_passthrough filter
        $kasBankResponse = $this->get('/finance/kas-bank?month=12&year=2026&hide_jasa_passthrough=1');
        $kasBankResponse->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Finance/KasBank')
            ->where('jasaSummary.totalJasaMasuk', 150000)
            ->where('jasaSummary.laporanJasaTotal', 150000)
            ->where('kasBankSummary.totalJasaInflow', 150000)
            ->where('kasBankSummary.totalJasaOutflow', 150000)
            ->where('filters.hide_jasa_passthrough', true)
            ->has('mutasiKasBank.data', 1)
        );
    }

    public function test_kas_bank_account_cards_split_obat_jasa_ongkir_and_match_payment_report_dates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 14:00:00'));

        // Transaction on 04/12/2026: Obat 100.000 + Jasa 200.000 + Ongkir 25.000 via QRIS BNI
        $txBni = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->financeUser->id,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'transaction_type' => 'JASA',
            'transaction_code' => 'JSA-BNI-004',
            'subtotal' => 300000,
            'discount' => 0,
            'paid' => 325000,
            'payment_method' => 'QRIS',
            'transfer_bank_name' => 'BNI',
            'has_doctor_shipping_fee' => true,
            'doctor_shipping_fee' => 25000,
            'doctor_shipping_payment_method' => 'QRIS',
            'doctor_shipping_bank_name' => 'BNI',
            'status' => 1,
        ]);
        TransactionService::create([
            'medicine_transaction_id' => $txBni->id,
            'service_name' => 'Tindakan Klinik',
            'price' => 200000,
        ]);

        // BNI receives Obat+Jasa (300.000) + Ongkir (25.000)
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $txBni->id,
            'account_id' => $this->bniAccount->id,
            'payment_type' => 'PENJUALAN NON TUNAI',
            'payment_date' => '2026-12-04',
            'amount' => 300000,
            'reference_number' => $txBni->transaction_code,
            'notes' => 'Penerimaan penjualan QRIS melalui BNI',
            'created_by' => $this->financeUser->id,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $txBni->id,
            'account_id' => $this->bniAccount->id,
            'payment_type' => 'PENJUALAN NON TUNAI',
            'payment_date' => '2026-12-04',
            'amount' => 25000,
            'reference_number' => $txBni->transaction_code,
            'notes' => 'Penerimaan talangan ongkir (QRIS melalui BNI)',
            'created_by' => $this->financeUser->id,
        ]);

        // Kas Apotek pays out Jasa (200.000) + Ongkir talangan (25.000)
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $txBni->id,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'JASA',
            'payment_date' => '2026-12-04',
            'amount' => 200000,
            'reference_number' => $txBni->transaction_code,
            'notes' => 'Pengeluaran pembayaran jasa (Tindakan Klinik) dari Kas Apotek (QRIS melalui BNI)',
            'created_by' => $this->financeUser->id,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $txBni->id,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'ONGKIR',
            'payment_date' => '2026-12-04',
            'amount' => 25000,
            'reference_number' => $txBni->transaction_code,
            'notes' => 'Pengeluaran talangan ongkir dari Kas Apotek (QRIS melalui BNI)',
            'created_by' => $this->financeUser->id,
        ]);

        // Bank refund (RETUR JUAL with payment_method = null) on 04/12/2026 out of BNI
        $txReturBni = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->financeUser->id,
            'patient_id' => $this->patientId,
            'transaction_type' => 'RETUR JUAL',
            'transaction_code' => 'RT',
            'subtotal' => 12000,
            'payment_method' => null,
            'status' => 1,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $txReturBni->id,
            'account_id' => $this->bniAccount->id,
            'payment_type' => 'RETUR PENJUALAN',
            'payment_date' => '2026-12-04',
            'amount' => 12000,
            'reference_number' => '2612R0044',
            'notes' => 'Pengembalian dana retur penjualan (rekening Rekening BNI)',
            'created_by' => $this->financeUser->id,
        ]);

        // Different date transaction on 05/12/2026 must be excluded when filtering 2026-12-04..2026-12-04
        Carbon::setTestNow(Carbon::parse('2026-12-05 10:00:00'));
        $txNextDay = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->financeUser->id,
            'patient_id' => $this->patientId,
            'transaction_type' => 'UPDS',
            'transaction_code' => 'UPDS-005',
            'subtotal' => 50000,
            'paid' => 50000,
            'payment_method' => 'CASH',
            'has_doctor_shipping_fee' => true,
            'doctor_shipping_fee' => 15000,
            'doctor_shipping_payment_method' => 'TRANSFER',
            'doctor_shipping_bank_name' => 'BNI',
            'status' => 1,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $txNextDay->id,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-12-05',
            'amount' => 50000,
            'reference_number' => $txNextDay->transaction_code,
            'created_by' => $this->financeUser->id,
        ]);

        Cache::put('finance_stats_summary_branch_v3_1_1_9', [
            'nilaiStok' => ['total' => 0],
            'countCashbondActive' => 0,
        ], 60);

        $response = $this->get('/finance/kas-bank?start_date=2026-12-04&end_date=2026-12-04');
        $response->assertOk()->assertInertia(function (Assert $page) {
            $page->component('Finance/KasBank')
                ->where('jasaSummary.laporanJasaTotal', 200000)
                ->where('jasaSummary.laporanOngkirTotal', 25000)
                ->where('kasBankSummary.totalObatInflow', 100000)
                ->where('kasBankSummary.totalJasaInflow', 200000)
                ->where('kasBankSummary.totalOngkirInflow', 25000)
                ->where('kasBankSummary.totalJasaOutflow', 200000)
                ->where('kasBankSummary.totalOngkirOutflow', 25000)
                ->where('kasBankSummary.totalReturOutflow', 12000)
                ->where('kasBankSummary.bankReturCountedAsCash', 12000);

            $accountStats = collect($page->toArray()['props']['kasBankSummary']['accountStats']);
            $bni = $accountStats->firstWhere('id', $this->bniAccount->id);
            $kas = $accountStats->firstWhere('id', $this->kasAccount->id);

            $this->assertSame(100000.0, (float) $bni['obat_inflow']);
            $this->assertSame(200000.0, (float) $bni['jasa_inflow']);
            $this->assertSame(25000.0, (float) $bni['ongkir_inflow']);
            $this->assertSame(12000.0, (float) $bni['retur_outflow']);
            $this->assertSame(12000.0, (float) $bni['retur_counted_as_cash']);
            $this->assertSame(200000.0, (float) $kas['jasa_outflow']);
            $this->assertSame(25000.0, (float) $kas['ongkir_outflow']);
        });

        // Verify Excel export prints reconciliation breakdown section & styles cleanly
        $exportAll = new KasBankExport([1, 9], [
            'account_id' => 'all',
            'direction' => 'ALL',
            'start_date' => '2026-12-04',
            'end_date' => '2026-12-04',
        ]);
        $rows = $exportAll->array();
        $netObatRow = collect($rows)->first(fn ($r) => str_starts_with((string) ($r[0] ?? ''), 'ESTIMASI PENJUALAN OBAT NETTO'));
        $jasaInRow = collect($rows)->first(fn ($r) => ($r[0] ?? '') === 'MASUK • Jasa Masuk (Dari Pasien)');
        $ongkirOutRow = collect($rows)->first(fn ($r) => ($r[0] ?? '') === 'KELUAR • Talangan Ongkir (Keluar Laci Kas)');
        $this->assertNotNull($netObatRow);
        $this->assertSame(88000.0, (float) $netObatRow[7]);
        $this->assertNotNull($jasaInRow);
        $this->assertSame(200000.0, (float) $jasaInRow[7]);
        $this->assertNotNull($ongkirOutRow);
        $this->assertSame(25000.0, (float) $ongkirOutRow[8]);

        $sheet = (new Spreadsheet())->getActiveSheet();
        $sheet->fromArray($rows);
        $exportAll->styles($sheet);
    }

    private function createSchema(): void
    {
        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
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

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->unsignedBigInteger('debtor_id')->nullable();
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

        Schema::create('finance_cashbonds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('status')->default('aktif');
            $table->decimal('amount', 15, 2)->default(0);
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
            $table->string('invoice_payment')->nullable();
            $table->string('creditor_code')->nullable();
            $table->boolean('is_submitted')->default(false);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('status')->default('selesai');
            $table->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_return_id');
            $table->string('status')->default('diajukan');
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_detail_id')->nullable();
            $table->unsignedBigInteger('receiving_details_id')->nullable();
            $table->decimal('total', 15, 2)->default(0);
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

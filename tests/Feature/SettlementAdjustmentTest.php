<?php

namespace Tests\Feature;

use App\Exports\Finance\KasBankExport;
use App\Http\Controllers\FinanceController;
use App\Models\FinanceAccount;
use App\Models\FinanceOpeningInvoice;
use App\Models\FinancePayment;
use App\Models\User;
use App\Services\Finance\CashflowTradeReportService;
use App\Services\Finance\KeuanganReportService;
use App\Services\Finance\KinerjaOmzetService;
use App\Services\Finance\NeracaReportService;
use App\Services\Finance\PayablesReceivablesService;
use App\Support\FinanceAccountBalanceResolver;
use App\Support\KasBankMutationQuery;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class SettlementAdjustmentTest extends TestCase
{
    private User $user;
    private FinanceAccount $bcaAccount;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        $pdo = DB::connection('sqlite')->getPdo();
        if (method_exists($pdo, 'sqliteCreateFunction')) {
            $pdo->sqliteCreateFunction('GREATEST', fn (...$args) => max($args));
            $pdo->sqliteCreateFunction('STR_TO_DATE', function (?string $value, string $format): ?string {
                if ($value === null || trim($value) === '') {
                    return null;
                }
                $phpFormat = str_replace(['%Y', '%m', '%d'], ['Y', 'm', 'd'], $format);
                try {
                    $dt = \DateTimeImmutable::createFromFormat($phpFormat, trim($value));
                    return $dt ? $dt->format('Y-m-d') : null;
                } catch (\Throwable $e) {
                    return null;
                }
            });
        }

        $this->createSchema();

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1],
            ['id' => 9, 'name' => 'GUDANG PMI', 'status' => 1],
        ]);

        $hoRoleId = DB::table('roles')->insertGetId([
            'name' => 'HO',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->user = User::create([
            'name' => 'STAF FINANCE',
            'username' => 'staf_fin_adj',
            'password' => bcrypt('secret'),
            'secret_pin' => '1234',
            'pharmacy_id' => 1,
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => $hoRoleId,
            'model_type' => User::class,
            'model_id' => $this->user->id,
        ]);

        $this->bcaAccount = FinanceAccount::create([
            'code' => '1-10002',
            'pharmacy_id' => 1,
            'name' => 'Rekening BCA',
            'category' => 'Kas & Bank',
            'account_type' => 'bank',
            'balance' => 5000000,
            'is_active' => true,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->bcaAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-12-01',
            'amount' => 5000000,
            'created_by' => $this->user->id,
        ]);

        DB::table('creditors')->insert([
            'code' => 'PBF-A',
            'name' => 'PT ANUGRAH ARGON MEDICA',
            'ppn_type' => 'TANPA',
        ]);

        DB::table('debtors')->insert([
            'id' => 10,
            'code' => 'DEB-A',
            'name' => 'KLINIK MITRA',
        ]);

        $this->withoutMiddleware();
        $this->withoutExceptionHandling();
        $this->actingAs($this->user);
        session(['ho_pharmacy_id' => 1]);
        Cache::flush();
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 14, 0, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_bulk_hutang_payment_with_negative_adjustment_settles_invoices_and_matches_kas_bank(): void
    {
        [$detail1Id, $rec1Id] = $this->createCreditPurchaseDetail('INV-HUT-1', 600000, 9, '2026-12-10');
        [$detail2Id, $rec2Id] = $this->createCreditPurchaseDetail('INV-HUT-2', 228438, 9, '2026-12-11');

        $response = $this->post('/finance/bulk-payments', [
            'receiving_detail_ids' => [$detail1Id, $detail2Id],
            'account_id' => $this->bcaAccount->id,
            'payment_date' => '2026-12-12',
            'adjustment_amount' => -100000,
            'reference_number' => 'BULK-ADJ-001',
            'notes' => 'Potongan retur faktur lama',
            'is_cutoff' => false,
        ]);
        $response->assertRedirect();

        // Total tagihan 828.438, pengurangan -100.000 => Kas & Bank turun 728.438
        $this->bcaAccount->refresh();
        $this->assertEquals(4271562.0, (float) $this->bcaAccount->balance);
        $this->assertEquals(
            4271562.0,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($this->bcaAccount, '2026-12-12', '2026-12-12')
        );

        // Kedua faktur berstatus Lunas & sisa 0 di data Hutang Dagang
        $this->assertSame(3, (int) DB::table('receiving')->where('id', $rec1Id)->value('status'));
        $this->assertSame(3, (int) DB::table('receiving')->where('id', $rec2Id)->value('status'));

        $payablesService = app(PayablesReceivablesService::class);
        $dataset = $payablesService->getHutangDataset([1, 9], [], true);
        $row1 = collect($dataset['rows'])->firstWhere('id', $detail1Id);
        $row2 = collect($dataset['rows'])->firstWhere('id', $detail2Id);
        $this->assertSame('Lunas', $row1['status']);
        $this->assertEquals(0.0, (float) $row1['sisa']);
        $this->assertEquals(600000.0, (float) $row1['terbayar']);
        $this->assertSame('Lunas', $row2['status']);
        $this->assertEquals(0.0, (float) $row2['sisa']);
        $this->assertEquals(228438.0, (float) $row2['terbayar']);

        // Riwayat pembayaran faktur 2 menampilkan komponen Non-Kas PENYESUAIAN HUTANG
        $adjPay = collect($row2['payments'])->firstWhere('tipe', 'PENYESUAIAN HUTANG');
        $this->assertNotNull($adjPay);
        $this->assertNull($adjPay['akunId']);
        $this->assertSame('PENYESUAIAN', $adjPay['akunKode']);
        $this->assertEquals(100000.0, (float) $adjPay['nominal']);

        // Mutasi Kas & Bank hanya melihat arus kas keluar riil Rp 728.438 (tanpa PENYESUAIAN HUTANG)
        $mutasiQuery = FinancePayment::query();
        KasBankMutationQuery::apply($mutasiQuery, 1, [1, 9], $this->bcaAccount->id, 'OUT', '2026-12-12', '2026-12-12');
        $mutasiRows = $mutasiQuery->get();
        $this->assertEquals(728438.0, round((float) $mutasiRows->sum('amount'), 2));
        $this->assertFalse($mutasiRows->contains('payment_type', 'PENYESUAIAN HUTANG'));

        // Laporan Keuangan & Cashflow Trade & Neraca selaras
        $keuangan = app(KeuanganReportService::class)->build([1, 9], '2026-12-12', '2026-12-12', $this->bcaAccount->id, null);
        $this->assertEquals(728438.0, round((float) $keuangan[0]['hutang_dagang'], 2));

        $trade = app(CashflowTradeReportService::class)->payables([1], '2026-12-12', '2026-12-12');
        $this->assertEquals(828438.0, round((float) $trade['periodPayments'], 2));
        $this->assertEquals(0.0, round((float) $trade['closingBalance'], 2));

        $neraca = app(NeracaReportService::class)->build([1], '2026-12-12', '2026-12-12', 1);
        $this->assertEquals(0.0, round((float) $neraca['kewajiban']['akhir'], 2));
        $bcaRow = collect($neraca['items'])->firstWhere('label', 'BANK BCA');
        $this->assertNotNull($bcaRow);
        $this->assertEquals(4271562.0, round((float) $bcaRow['akhir'], 2));
    }

    public function test_single_hutang_payment_with_positive_adjustment_adds_tambahan_hutang_mutation(): void
    {
        [$detailId, $recId] = $this->createCreditPurchaseDetail('INV-HUT-POS', 500000, 9, '2026-12-10');

        $this->post('/finance/payments', [
            'receiving_detail_id' => $detailId,
            'account_id' => $this->bcaAccount->id,
            'payment_date' => '2026-12-12',
            'amount' => 500000,
            'adjustment_amount' => 75000,
            'reference_number' => 'PAY-PLUS-001',
            'notes' => 'Tambahan faktur lama belum terinput',
            'is_cutoff' => false,
        ])->assertRedirect();

        // Kas & Bank turun 500.000 + 75.000 = 575.000
        $this->bcaAccount->refresh();
        $this->assertEquals(4425000.0, (float) $this->bcaAccount->balance);
        $this->assertEquals(
            4425000.0,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($this->bcaAccount, '2026-12-12', '2026-12-12')
        );
        $this->assertSame(3, (int) DB::table('receiving')->where('id', $recId)->value('status'));

        // Record TAMBAHAN HUTANG tercipta tanpa mengaitkan ke receiving_detail_id agar hutang tidak over-credit
        $extra = FinancePayment::where('payment_type', 'TAMBAHAN HUTANG')->first();
        $this->assertNotNull($extra);
        $this->assertNull($extra->receiving_detail_id);
        $this->assertEquals(75000.0, (float) $extra->amount);
        $this->assertSame('PT ANUGRAH ARGON MEDICA', $extra->recipient);

        $mutasiQuery = FinancePayment::query();
        KasBankMutationQuery::apply($mutasiQuery, 1, [1, 9], $this->bcaAccount->id, 'OUT', '2026-12-12', '2026-12-12');
        $this->assertEquals(575000.0, round((float) $mutasiQuery->sum('amount'), 2));

        $keuangan = app(KeuanganReportService::class)->build([1, 9], '2026-12-12', '2026-12-12', $this->bcaAccount->id, null);
        $this->assertEquals(575000.0, round((float) $keuangan[0]['hutang_dagang'], 2));

        // KasBankExport mengenali kategori TAMBAHAN HUTANG sebagai arus keluar
        $export = new KasBankExport([1, 9], [
            'account_id' => $this->bcaAccount->id,
            'direction' => 'OUT',
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-12',
        ]);
        $formattedExtra = (new \ReflectionMethod($export, 'formatRowData'))->invoke($export, $extra->load('account'));
        $this->assertSame('OUT', $formattedExtra['direction']);
        $this->assertSame('Penambahan Pelunasan Hutang', $formattedExtra['category_label']);
    }

    public function test_bulk_piutang_payment_with_negative_adjustment_supports_regular_and_opening_invoices(): void
    {
        $txId = $this->createCreditSaleTransaction('TRX-PIU-1', 400000, '2026-12-10 10:00:00');
        $opening = FinanceOpeningInvoice::create([
            'pharmacy_id' => 1,
            'type' => 'PIUTANG',
            'invoice_number' => 'OB-PIU-1',
            'debtor_id' => 10,
            'invoice_date' => '2026-10-31',
            'due_date' => '2026-11-30',
            'amount' => 250000,
        ]);

        // Total tagihan 650.000, potongan retur -150.000 => Kas & Bank masuk 500.000
        $this->post('/finance/bulk-piutang-payments', [
            'transaction_ids' => [$txId, 'OB-' . $opening->id],
            'account_id' => $this->bcaAccount->id,
            'payment_date' => '2026-12-12',
            'adjustment_amount' => -150000,
            'reference_number' => 'PIU-BULK-01',
            'notes' => 'Potongan retur piutang lunas',
            'is_cutoff' => false,
        ])->assertRedirect();

        $this->bcaAccount->refresh();
        $this->assertEquals(5500000.0, (float) $this->bcaAccount->balance);
        $this->assertEquals(
            5500000.0,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($this->bcaAccount, '2026-12-12', '2026-12-12')
        );
        $this->assertEquals(400000.0, (float) DB::table('medicine_transactions')->where('id', $txId)->value('paid'));

        $payablesService = app(PayablesReceivablesService::class);
        $piutangDetail = $payablesService->getPiutangDetail('OB-' . $opening->id, [1]);
        $this->assertSame('Lunas', $piutangDetail['status']);
        $this->assertEquals(0.0, (float) $piutangDetail['sisa']);
        $adjPay = collect($piutangDetail['payments'])->firstWhere('tipe', 'PENYESUAIAN PIUTANG');
        $this->assertNotNull($adjPay);
        $this->assertNull($adjPay['akunId']);
        $this->assertEquals(150000.0, (float) $adjPay['nominal']);

        $mutasiQuery = FinancePayment::query();
        KasBankMutationQuery::apply($mutasiQuery, 1, [1], $this->bcaAccount->id, 'IN', '2026-12-12', '2026-12-12');
        $this->assertEquals(500000.0, round((float) $mutasiQuery->sum('amount'), 2));

        $keuangan = app(KeuanganReportService::class)->build([1], '2026-12-12', '2026-12-12', $this->bcaAccount->id, null);
        $this->assertEquals(500000.0, round((float) $keuangan[0]['piutang'], 2));

        $trade = app(CashflowTradeReportService::class)->receivables([1], '2026-12-12', '2026-12-12');
        $this->assertEquals(650000.0, round((float) $trade['periodPayments'], 2));
        $this->assertEquals(0.0, round((float) $trade['closingBalance'], 2));
    }

    public function test_single_piutang_payment_supports_positive_addition_and_exact_full_offset(): void
    {
        $txPlusId = $this->createCreditSaleTransaction('TRX-PIU-PLUS', 300000, '2026-12-10 10:00:00');
        $txZeroId = $this->createCreditSaleTransaction('TRX-PIU-ZERO', 200000, '2026-12-10 11:00:00');

        // Penambahan +40.000 => Kas masuk 340.000
        $this->post('/finance/piutang-payments', [
            'medicine_transaction_id' => $txPlusId,
            'account_id' => $this->bcaAccount->id,
            'payment_date' => '2026-12-12',
            'amount' => 300000,
            'adjustment_amount' => 40000,
            'reference_number' => 'PIU-PLUS-01',
            'is_cutoff' => false,
        ])->assertRedirect();

        $this->bcaAccount->refresh();
        $this->assertEquals(5340000.0, (float) $this->bcaAccount->balance);
        $this->assertDatabaseHas('finance_payments', [
            'payment_type' => 'TAMBAHAN PIUTANG',
            'amount' => 40000,
            'medicine_transaction_id' => null,
        ]);

        // Pengurangan penuh -200.000 (Kas masuk Rp 0) => tagihan tetap Lunas, saldo kas tidak berubah
        $this->post('/finance/piutang-payments', [
            'medicine_transaction_id' => $txZeroId,
            'account_id' => $this->bcaAccount->id,
            'payment_date' => '2026-12-12',
            'amount' => 200000,
            'adjustment_amount' => -200000,
            'reference_number' => 'PIU-ZERO-01',
            'is_cutoff' => false,
        ])->assertRedirect();

        $this->bcaAccount->refresh();
        $this->assertEquals(5340000.0, (float) $this->bcaAccount->balance);
        $this->assertDatabaseHas('finance_payments', [
            'payment_type' => 'PENYESUAIAN PIUTANG',
            'amount' => 200000,
            'medicine_transaction_id' => $txZeroId,
        ]);
        $this->assertEquals(200000.0, (float) DB::table('medicine_transactions')->where('id', $txZeroId)->value('paid'));
    }

    public function test_adjustment_below_zero_net_cash_throws_validation_and_cutoff_ignores_adjustment(): void
    {
        [$detailId] = $this->createCreditPurchaseDetail('INV-GUARD', 100000, 9, '2026-12-10');

        $rejected = false;
        try {
            $this->post('/finance/payments', [
                'receiving_detail_id' => $detailId,
                'account_id' => $this->bcaAccount->id,
                'payment_date' => '2026-12-12',
                'amount' => 100000,
                'adjustment_amount' => -150000,
                'is_cutoff' => false,
            ]);
        } catch (ValidationException $e) {
            $rejected = true;
            $this->assertArrayHasKey('adjustment_amount', $e->errors());
        }

        $this->assertTrue($rejected, 'Expected ValidationException when net Kas & Bank amount < 0.');
        $this->bcaAccount->refresh();
        $this->assertEquals(5000000.0, (float) $this->bcaAccount->balance);

        // Mode Pra-Cut-off harus mengabaikan adjustment_amount dan membiarkan Kas & Bank utuh
        $this->post('/finance/payments', [
            'receiving_detail_id' => $detailId,
            'account_id' => null,
            'payment_date' => '2026-12-12',
            'amount' => 100000,
            'adjustment_amount' => 50000,
            'is_cutoff' => true,
        ])->assertRedirect();

        $this->bcaAccount->refresh();
        $this->assertEquals(5000000.0, (float) $this->bcaAccount->balance);
        $this->assertDatabaseMissing('finance_payments', ['payment_type' => 'TAMBAHAN HUTANG']);
        $this->assertDatabaseHas('finance_payments', [
            'receiving_detail_id' => $detailId,
            'payment_type' => 'KREDIT CUTOFF',
            'amount' => 100000,
        ]);
    }

    public function test_single_cash_purchase_cutoff_does_not_reduce_kas_bank_or_total_pembelian(): void
    {
        [$detailId] = $this->createCashPurchaseDetail('INV-CASH-CO-1', 750000, 9, '2026-10-25');

        $this->post('/finance/cash-payment', [
            'receiving_detail_id' => $detailId,
            'account_id' => null,
            'payment_date' => '2026-12-12',
            'reference_number' => 'CO-CASH-01',
            'notes' => 'Faktur tunai pra-cut-off sudah dibayar sebelumnya',
            'is_cutoff' => true,
        ])->assertRedirect();

        $payment = FinancePayment::where('receiving_detail_id', $detailId)->first();
        $this->assertNotNull($payment);
        $this->assertSame('CASH CUTOFF', $payment->payment_type);
        $this->assertEquals(750000.0, (float) $payment->amount);
        $this->assertSame('2026-12-12', $payment->payment_date?->toDateString());
        $this->assertNotNull($payment->account_id);

        // Saldo Kas & Bank maupun akun referensi cut-off sama sekali tidak berkurang
        $this->bcaAccount->refresh();
        $this->assertEquals(5000000.0, (float) $this->bcaAccount->balance);
        $this->assertEquals(5000000.0, (float) FinanceAccount::sum('balance'));
        $this->assertEquals(
            5000000.0,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($this->bcaAccount, '2026-12-12', '2026-12-12')
        );

        // Tidak muncul di Buku Mutasi Kas & Bank
        $mutasiQuery = FinancePayment::query();
        KasBankMutationQuery::apply($mutasiQuery, 1, [1, 9], null, 'OUT', '2026-12-01', '2026-12-31');
        $this->assertSame(0, $mutasiQuery->count());

        // Tidak masuk Ringkasan Keuangan maupun Kinerja Omzet (Nilai Pembelian Cash = 0)
        $keuangan = app(KeuanganReportService::class)->build([1, 9], '2026-12-12', '2026-12-12', $this->bcaAccount->id, null);
        $this->assertEquals(0.0, round((float) $keuangan[0]['pembelian_cash'], 2));

        $kinerjaDays = app(KinerjaOmzetService::class)->build([1], '2026-12-01', '2026-12-31')['days'];
        $kinerjaSummary = KinerjaOmzetService::summarizeDays($kinerjaDays);
        $this->assertEquals(0.0, (float) $kinerjaSummary['pembelian_cash']);
        $this->assertEquals(0.0, (float) $kinerjaSummary['pembelian']);

        // Halaman Pembelian Cash tidak menghitung faktur cut-off dalam totalCashPurchases, namun menandainya sbg Cut-off (Non-Kas)
        $this->get('/finance/cash?month=10&year=2026')
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($detailId) {
                $page->component('Finance/Cash')
                    ->where('stats.totalCashPurchases', 0)
                    ->where('stats.countCutoffCash', 1);

                $row = collect($page->toArray()['props']['pembelianCash'])->firstWhere('id', $detailId);
                $this->assertNotNull($row);
                $this->assertTrue((bool) $row['is_cutoff']);
                $this->assertSame('Cut-off (Non-Kas)', $row['status']);
                $this->assertSame('CUTOFF', $row['akunPembayaran']['kode']);
            });

        // Export Excel Pembelian Cash mengecualikan nominal cut-off dari TOTAL KESELURUHAN PEMBELIAN TUNAI
        $exportResponse = $this->get('/finance/export/cash?month=10&year=2026&account_status=CUTOFF');
        $exportResponse->assertOk();
        $spreadsheet = IOFactory::load($exportResponse->getFile()->getPathname());
        $sheetRows = $spreadsheet->getActiveSheet()->toArray();
        $allFlat = collect($sheetRows)->flatten()->map(fn ($v) => (string) $v);
        $this->assertTrue($allFlat->contains('INV-CASH-CO-1'));
        $this->assertTrue($allFlat->contains('Cut-off (Non-Kas)'));
        $headerRow = collect($sheetRows)->first(fn ($r) => collect($r)->contains(fn ($c) => str_contains(strtoupper((string) $c), 'FAKTUR')));
        $this->assertNotNull($headerRow, 'Header Faktur harus ditemukan di CashExport');
        $totalColIndex = collect($headerRow)->search(fn ($h) => str_contains(strtoupper((string) $h), 'TOTAL') && !str_contains(strtoupper((string) $h), 'SUB'));
        $this->assertNotFalse($totalColIndex, 'Kolom TOTAL harus ditemukan pada header: ' . json_encode($headerRow));
        $coExportRow = collect($sheetRows)->first(fn ($r) => in_array('INV-CASH-CO-1', $r, true));
        $this->assertNotNull($coExportRow);
        $this->assertStringContainsString('Cut-off', (string) ($coExportRow[6] ?? ''));
        $this->assertStringContainsString('CUT-OFF', (string) ($coExportRow[7] ?? ''));
        $totalRow = collect($sheetRows)->first(fn ($r) => str_contains((string) ($r[0] ?? ''), 'TOTAL KESELURUHAN'));
        $this->assertNotNull($totalRow);
        $this->assertSame(0.0, (float) ($totalRow[$totalColIndex] ?? 0));
    }

    public function test_bulk_cash_purchase_cutoff_marks_all_selected_without_touching_kas_bank(): void
    {
        [$detail1Id] = $this->createCashPurchaseDetail('INV-BULK-CO-1', 300000, 9, '2026-10-20');
        [$detail2Id] = $this->createCashPurchaseDetail('INV-BULK-CO-2', 450000, 9, '2026-10-22');

        $this->post('/finance/bulk-cash-payment', [
            'receiving_detail_ids' => [$detail1Id, $detail2Id],
            'account_id' => null,
            'payment_date' => '2026-10-31',
            'notes' => 'Bulk cut-off pembelian cash lama',
            'is_cutoff' => true,
        ])->assertRedirect();

        $this->assertSame(2, FinancePayment::where('payment_type', 'CASH CUTOFF')->count());
        $this->bcaAccount->refresh();
        $this->assertEquals(5000000.0, (float) $this->bcaAccount->balance);
        $this->assertEquals(5000000.0, (float) FinanceAccount::sum('balance'));

        $kinerjaDays = app(KinerjaOmzetService::class)->build([1], '2026-10-01', '2026-10-31')['days'];
        $kinerjaSummary = KinerjaOmzetService::summarizeDays($kinerjaDays);
        $this->assertEquals(0.0, (float) $kinerjaSummary['pembelian_cash']);
        $this->assertEquals(0.0, (float) $kinerjaSummary['pembelian']);

        $this->get('/finance/cash?month=10&year=2026')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.totalCashPurchases', 0)
                ->where('stats.countCutoffCash', 2)
            );
    }

    public function test_cash_purchase_state_transitions_between_regular_cash_and_cutoff_keep_balances_accurate(): void
    {
        [$detailId] = $this->createCashPurchaseDetail('INV-CASH-TRANS', 600000, 9, '2026-12-10');

        // 1. Belum Ditentukan -> CASH biasa (Kas & Bank berkurang, Nilai Pembelian bertambah)
        $this->post('/finance/cash-payment', [
            'receiving_detail_id' => $detailId,
            'account_id' => $this->bcaAccount->id,
            'payment_date' => '2026-12-12',
            'reference_number' => 'CASH-REG-1',
            'is_cutoff' => false,
        ])->assertRedirect();

        $this->bcaAccount->refresh();
        $this->assertEquals(4400000.0, (float) $this->bcaAccount->balance);
        $kinerjaReg = KinerjaOmzetService::summarizeDays(
            app(KinerjaOmzetService::class)->build([1], '2026-12-01', '2026-12-31')['days']
        );
        $this->assertEquals(600000.0, (float) $kinerjaReg['pembelian_cash']);

        // 2. CASH -> CASH CUTOFF (saldo BCA harus kembali utuh 5.000.000 & Nilai Pembelian jadi 0)
        $this->post('/finance/cash-payment', [
            'receiving_detail_id' => $detailId,
            'account_id' => null,
            'payment_date' => '2026-12-12',
            'is_cutoff' => true,
        ])->assertRedirect();

        $this->bcaAccount->refresh();
        $this->assertEquals(5000000.0, (float) $this->bcaAccount->balance);
        $this->assertEquals(
            5000000.0,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($this->bcaAccount, '2026-12-12', '2026-12-12')
        );
        $kinerjaCutoff = KinerjaOmzetService::summarizeDays(
            app(KinerjaOmzetService::class)->build([1], '2026-12-01', '2026-12-31')['days']
        );
        $this->assertEquals(0.0, (float) $kinerjaCutoff['pembelian_cash']);

        // 3. CASH CUTOFF -> CASH CUTOFF (edit catatan/tanggal tetap tidak menyentuh saldo apa pun)
        $this->post('/finance/cash-payment', [
            'receiving_detail_id' => $detailId,
            'account_id' => null,
            'payment_date' => '2026-10-31',
            'notes' => 'Update tanggal cut-off',
            'is_cutoff' => true,
        ])->assertRedirect();

        $this->assertEquals(5000000.0, (float) FinanceAccount::sum('balance'));

        // 4. CASH CUTOFF -> CASH biasa (hanya potong BCA terpilih, akun referensi cut-off tetap 0)
        $this->post('/finance/cash-payment', [
            'receiving_detail_id' => $detailId,
            'account_id' => $this->bcaAccount->id,
            'payment_date' => '2026-12-12',
            'reference_number' => 'CASH-REG-2',
            'is_cutoff' => false,
        ])->assertRedirect();

        $this->bcaAccount->refresh();
        $this->assertEquals(4400000.0, (float) $this->bcaAccount->balance);
        $this->assertEquals(
            0.0,
            (float) FinanceAccount::where('id', '!=', $this->bcaAccount->id)->sum('balance')
        );
        $kinerjaRestored = KinerjaOmzetService::summarizeDays(
            app(KinerjaOmzetService::class)->build([1], '2026-12-01', '2026-12-31')['days']
        );
        $this->assertEquals(600000.0, (float) $kinerjaRestored['pembelian_cash']);
    }

    private function createCreditPurchaseDetail(string $invoiceNumber, float $amount, int $pharmacyId, string $date): array
    {
        return $this->createPurchaseDetail($invoiceNumber, $amount, $pharmacyId, $date, 'KREDIT', false);
    }

    private function createCashPurchaseDetail(string $invoiceNumber, float $amount, int $pharmacyId, string $date): array
    {
        return $this->createPurchaseDetail($invoiceNumber, $amount, $pharmacyId, $date, 'TUNAI', true);
    }

    private function createPurchaseDetail(string $invoiceNumber, float $amount, int $pharmacyId, string $date, string $paymentMethod, bool $withOrderItem): array
    {
        $orderItemId = null;
        if ($withOrderItem) {
            $orderId = DB::table('orders')->insertGetId([
                'pharmacy_id' => $pharmacyId,
                'status' => 2,
                'created_at' => "{$date} 08:00:00",
                'updated_at' => "{$date} 08:00:00",
            ]);
            $orderItemId = DB::table('order_items')->insertGetId([
                'order_id' => $orderId,
                'medicine_id' => 1,
                'creditor_code' => 'PBF-A',
                'price' => $amount,
                'created_at' => "{$date} 08:00:00",
                'updated_at' => "{$date} 08:00:00",
            ]);
        }

        $recId = DB::table('receiving')->insertGetId([
            'pharmacy_id' => $pharmacyId,
            'code' => 'RCV-' . $invoiceNumber,
            'date' => $date,
            'status' => 1,
            'created_at' => "{$date} 09:00:00",
            'updated_at' => "{$date} 09:00:00",
        ]);

        $detailId = DB::table('receiving_details')->insertGetId([
            'receiving_id' => $recId,
            'invoice_number' => $invoiceNumber,
            'receiving_details_code' => 'RD-' . $invoiceNumber,
            'invoice_date' => $date,
            'invoice_due' => Carbon::parse($date)->addDays(30)->toDateString(),
            'creditor_code' => 'PBF-A',
            'invoice_ppn' => 'TANPA',
            'invoice_payment' => $paymentMethod,
            'is_submitted' => 0,
            'created_at' => "{$date} 09:00:00",
            'updated_at' => "{$date} 09:00:00",
        ]);

        DB::table('receiving_items')->insert([
            'receiving_details_id' => $detailId,
            'order_items_id' => $orderItemId,
            'batches_id' => 1,
            'qty_received' => 1,
            'qty' => 1,
            'raw_price' => $amount,
            'total' => $amount,
            'discount' => 0,
            'extra_discount' => 0,
            'created_at' => "{$date} 09:00:00",
            'updated_at' => "{$date} 09:00:00",
        ]);

        return [$detailId, $recId];
    }

    private function createCreditSaleTransaction(string $code, float $amount, string $createdAt): int
    {
        return (int) DB::table('medicine_transactions')->insertGetId([
            'pharmacy_id' => 1,
            'transaction_code' => $code,
            'transaction_type' => 'KREDIT',
            'payment_method' => 'KREDIT',
            'debtor_id' => 10,
            'subtotal' => $amount,
            'discount' => 0,
            'paid' => 0,
            'total_price' => (string) $amount,
            'final_price' => (string) $amount,
            'status' => 1,
            'is_submitted' => 0,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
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
            $table->string('username')->nullable();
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

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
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

        Schema::create('finance_opening_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('type')->default('HUTANG');
            $table->string('invoice_number')->nullable();
            $table->string('creditor_code')->nullable();
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('amount', 18, 2)->default(0);
            $table->text('notes')->nullable();
            $table->integer('is_submitted')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->string('creditor_code')->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('code')->nullable();
            $table->string('date')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('receiving_details_code')->nullable();
            $table->string('invoice_date')->nullable();
            $table->string('invoice_due')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_ppn')->nullable();
            $table->string('invoice_payment')->nullable();
            $table->integer('is_submitted')->default(0);
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id')->nullable();
            $table->unsignedBigInteger('order_items_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->decimal('qty_received', 15, 2)->default(0);
            $table->decimal('qty', 15, 2)->default(0);
            $table->decimal('raw_price', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('extra_discount', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->string('ppn_type')->nullable();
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

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('transaction_code')->nullable();
            $table->string('transaction_type')->nullable();
            $table->string('service_invoice_type')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('transfer_bank_name')->nullable();
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('paid', 15, 2)->default(0);
            $table->string('total_price')->default('0');
            $table->string('final_price')->default('0');
            $table->integer('status')->default(1);
            $table->integer('is_submitted')->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_cart', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->decimal('quantity', 15, 2)->default(0);
            $table->decimal('item_price', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->string('package')->nullable();
            $table->decimal('total_price', 15, 2)->default(0);
            $table->decimal('final_price', 15, 2)->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('retur', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->decimal('qty_retur', 15, 2)->default(0);
            $table->decimal('total_retur', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('return_no')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_return_id')->nullable();
            $table->string('medicine_name')->nullable();
            $table->string('batch_number')->nullable();
            $table->date('expired_date')->nullable();
            $table->decimal('qty', 15, 2)->default(0);
            $table->string('unit')->nullable();
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->string('status')->nullable();
            $table->date('status_date')->nullable();
            $table->date('deduction_date')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->string('unit')->nullable();
            $table->string('raw_price')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->decimal('stock', 15, 2)->default(0);
            $table->decimal('raw_price', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->decimal('qty', 15, 2)->default(0);
            $table->integer('status')->default(1);
            $table->string('source_type')->nullable();
            $table->timestamps();
        });

        Schema::create('items_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transaction_code')->nullable();
            $table->string('type')->nullable();
            $table->integer('status')->default(1);
            $table->string('date')->nullable();
            $table->decimal('qty', 15, 2)->default(0);
            $table->decimal('qty_before', 15, 2)->default(0);
            $table->decimal('qty_after', 15, 2)->default(0);
            $table->string('total')->nullable();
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

        Schema::create('finance_cashbonds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->string('borrower_name')->nullable();
            $table->decimal('amount', 18, 2)->default(0);
            $table->date('transaction_date')->nullable();
            $table->text('purpose')->nullable();
            $table->string('status')->default('BELUM LUNAS');
            $table->date('settlement_date')->nullable();
            $table->text('settlement_notes')->nullable();
            $table->string('proof_image')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('settled_by')->nullable();
            $table->timestamps();
        });
    }
}

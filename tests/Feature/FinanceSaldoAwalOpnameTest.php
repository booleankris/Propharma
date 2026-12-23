<?php

namespace Tests\Feature;

use App\Models\FinanceAccount;
use App\Models\FinanceBalanceAdjustment;
use App\Models\FinancePayment;
use App\Models\User;
use App\Support\FinanceAccountBalanceResolver;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinanceSaldoAwalOpnameTest extends TestCase
{
    private User $financeUser;
    private FinanceAccount $kasAccount;
    private FinanceAccount $bankAccount;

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
            'balance' => 0,
            'is_active' => true,
        ]);

        $this->bankAccount = FinanceAccount::create([
            'code' => '1-10002',
            'pharmacy_id' => 1,
            'name' => 'Rekening BCA',
            'category' => 'Kas & Bank',
            'account_type' => 'bank',
            'balance' => 0,
            'is_active' => true,
        ]);
    }

    public function test_calculate_from_opening_subtracts_opname_out_and_retur_penjualan(): void
    {
        $opening = FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-11-01',
            'amount' => 1000000,
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-11-02',
            'amount' => 500000,
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'RETUR PENJUALAN',
            'payment_date' => '2026-11-03',
            'amount' => 75000,
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENYESUAIAN SALDO',
            'payment_date' => '2026-11-04',
            'amount' => 125000,
            'reference_number' => 'OPNAME-OUT-20261104-001',
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENYESUAIAN SALDO',
            'payment_date' => '2026-11-05',
            'amount' => 25000,
            'reference_number' => 'OPNAME-IN-20261105-001',
            'created_by' => $this->financeUser->id,
        ]);

        // 1,000,000 + 500,000 - 75,000 - 125,000 + 25,000 = 1,325,000
        $balance = FinanceAccountBalanceResolver::calculateFromOpening(
            $this->kasAccount->id,
            $opening,
            '2026-11-10'
        );

        $this->assertSame(1325000.0, $balance);
    }

    public function test_opening_balance_rolls_forward_from_latest_opname_when_saldo_awal_is_missing(): void
    {
        FinanceBalanceAdjustment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'system_balance' => 0,
            'real_balance' => 2500000,
            'difference' => 2500000,
            'adjustment_date' => '2026-10-31',
            'adjusted_at' => '2026-10-31 18:00:00',
            'notes' => 'Opname akhir Oktober',
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-11-02',
            'amount' => 300000,
            'created_by' => $this->financeUser->id,
        ]);

        $novOpening = FinanceAccountBalanceResolver::resolveOpeningBalanceForPeriod(
            $this->kasAccount->id,
            '2026-11-01',
            '2026-11-30'
        );
        $decOpening = FinanceAccountBalanceResolver::resolveOpeningBalanceForPeriod(
            $this->kasAccount->id,
            '2026-12-01',
            '2026-12-31'
        );

        $this->assertSame(2500000.0, $novOpening);
        $this->assertSame(2800000.0, $decOpening);
    }

    public function test_estimate_opening_for_account_back_calculates_from_opname_and_excludes_penyesuaian_saldo(): void
    {
        // Simulasi: Opname tanggal 2026-11-10 menemukan saldo riil Rp 5.000.000
        // Antara 2026-11-01..2026-11-10: Masuk Rp 3.000.000, Keluar Rp 1.000.000
        // Maka Saldo Awal per 2026-11-01 = 5.000.000 - 3.000.000 + 1.000.000 = 3.000.000
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-11-05',
            'amount' => 3000000,
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'BIAYA',
            'payment_date' => '2026-11-06',
            'amount' => 1000000,
            'created_by' => $this->financeUser->id,
        ]);

        $opnamePayment = FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENYESUAIAN SALDO',
            'payment_date' => '2026-11-10',
            'amount' => 3000000,
            'reference_number' => 'OPNAME-IN-20261110-001',
            'created_by' => $this->financeUser->id,
        ]);

        FinanceBalanceAdjustment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'system_balance' => 2000000,
            'real_balance' => 5000000,
            'difference' => 3000000,
            'adjustment_date' => '2026-11-10',
            'adjusted_at' => '2026-11-10 17:00:00',
            'notes' => 'Opname fisik kas',
            'finance_payment_id' => $opnamePayment->id,
            'created_by' => $this->financeUser->id,
        ]);

        $estimate = FinanceAccountBalanceResolver::estimateOpeningForAccount(
            $this->kasAccount,
            '2026-11-01',
            'auto'
        );

        $this->assertSame('opname', $estimate['anchor_source']);
        $this->assertSame('2026-11-10', $estimate['anchor_date']);
        $this->assertSame(5000000.0, $estimate['anchor_balance']);
        $this->assertSame(3000000.0, $estimate['inflow']);
        $this->assertSame(1000000.0, $estimate['outflow']);
        $this->assertSame(1, $estimate['opname_payment_count']);
        $this->assertSame(3000000.0, $estimate['raw_estimated_opening']);
        $this->assertSame(3000000.0, $estimate['suggested_opening']);
        $this->assertFalse($estimate['is_negative']);
    }

    public function test_bulk_store_saldo_awal_clears_old_opname_payments_while_preserving_adjustment_logs(): void
    {
        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-11-05',
            'amount' => 3000000,
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'BIAYA',
            'payment_date' => '2026-11-06',
            'amount' => 1000000,
            'created_by' => $this->financeUser->id,
        ]);

        $opnamePayment = FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENYESUAIAN SALDO',
            'payment_date' => '2026-11-10',
            'amount' => 3000000,
            'reference_number' => 'OPNAME-IN-20261110-001',
            'created_by' => $this->financeUser->id,
        ]);

        $log = FinanceBalanceAdjustment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'system_balance' => 2000000,
            'real_balance' => 5000000,
            'difference' => 3000000,
            'adjustment_date' => '2026-11-10',
            'adjusted_at' => '2026-11-10 17:00:00',
            'notes' => 'Opname fisik kas',
            'finance_payment_id' => $opnamePayment->id,
            'created_by' => $this->financeUser->id,
        ]);

        $response = $this->post('/finance/saldo-awal', [
            'payment_date' => '2026-11-01',
            'clear_prior_opname_payments' => true,
            'items' => [
                [
                    'account_id' => $this->kasAccount->id,
                    'amount' => 3000000,
                    'notes' => 'Hitung mundur dari Opname 2026-11-10',
                    'clear_until_date' => '2026-11-10',
                ],
                [
                    'account_id' => $this->bankAccount->id,
                    'amount' => 12000000,
                    'notes' => 'Saldo awal bank',
                    'clear_until_date' => '2026-11-10',
                ],
            ],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseMissing('finance_payments', ['id' => $opnamePayment->id]);
        $this->assertDatabaseHas('finance_balance_adjustments', ['id' => $log->id]);

        // Kas: 3,000,000 + 3,000,000 - 1,000,000 = 5,000,000 (tepat sama dengan hasil opname!)
        $this->assertSame(5000000.0, (float) $this->kasAccount->fresh()->balance);
        $this->assertSame(12000000.0, (float) $this->bankAccount->fresh()->balance);
    }

    public function test_adjust_balance_with_as_opening_balance_sets_saldo_awal_and_recalculates_live_balance(): void
    {
        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->bankAccount->id,
            'payment_type' => 'PENJUALAN NON TUNAI',
            'payment_date' => '2026-11-03',
            'amount' => 750000,
            'created_by' => $this->financeUser->id,
        ]);

        $response = $this->post('/finance/kas-bank/adjust-balance', [
            'account_id' => $this->bankAccount->id,
            'real_balance' => 10000000,
            'adjustment_date' => '2026-11-01',
            'as_opening_balance' => true,
            'notes' => 'Cut-off m-Banking awal November',
        ]);

        $response->assertRedirect();

        $opening = FinancePayment::where('account_id', $this->bankAccount->id)
            ->where('payment_type', 'SALDO AWAL')
            ->first();

        $this->assertNotNull($opening);
        $this->assertSame(10000000.0, (float) $opening->amount);
        $this->assertSame('2026-11-01', $opening->payment_date->format('Y-m-d'));

        // Live balance = 10,000,000 (saldo awal 2026-11-01) + 750,000 (penjualan 2026-11-03) = 10,750,000
        $this->assertSame(10750000.0, (float) $this->bankAccount->fresh()->balance);

        $log = FinanceBalanceAdjustment::where('account_id', $this->bankAccount->id)->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('[Cut-off Saldo Awal]', (string) $log->notes);
    }

    public function test_neraca_opening_and_closing_back_calculate_from_book_balance_when_saldo_awal_is_missing(): void
    {
        // Reproduksi kasus nyata: Kas Apotek saldo buku hari ini Rp 65.688.000, belum ada SALDO AWAL / Opname,
        // mutasi bulan November 2026: Masuk Rp 548.000, Keluar Rp 72.000 (net +Rp 476.000).
        $this->kasAccount->update(['balance' => 65688000]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-11-10',
            'amount' => 548000,
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'BIAYA',
            'payment_date' => '2026-11-12',
            'amount' => 72000,
            'created_by' => $this->financeUser->id,
        ]);

        $openingNov = FinanceAccountBalanceResolver::resolveOpeningBalanceAtStartDate(
            $this->kasAccount,
            '2026-11-01',
            '2026-11-21'
        );
        $closingNov = FinanceAccountBalanceResolver::resolveClosingBalanceAsOf(
            $this->kasAccount,
            '2026-11-21',
            '2026-11-21'
        );
        $closingOct = FinanceAccountBalanceResolver::resolveClosingBalanceAsOf(
            $this->kasAccount,
            '2026-10-31',
            '2026-11-21'
        );

        $this->assertSame(65212000.0, $openingNov);
        $this->assertSame(65688000.0, $closingNov);
        $this->assertSame(65212000.0, $closingOct);
        $this->assertSame(476000.0, round($closingNov - $openingNov, 2));
    }

    public function test_backdated_opname_saldo_akhir_with_saldo_awal_excludes_later_transactions_and_preserves_live_balance(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 14, 15, 0));

        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-11-01',
            'amount' => 6870400,
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-11-15',
            'amount' => 5151913,
            'created_by' => $this->financeUser->id,
        ]);

        // Transaksi berjalan tanggal 1 Desember sudah ada (net +1.200.000)
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-12-01',
            'amount' => 1500000,
            'created_by' => $this->financeUser->id,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'BIAYA',
            'payment_date' => '2026-12-01',
            'amount' => 300000,
            'created_by' => $this->financeUser->id,
        ]);

        // Saldo sistem Nov 30 = 12.022.313, Saldo live Des 1 = 13.222.313
        $this->kasAccount->update(['balance' => 13222313]);

        $response = $this->post('/finance/kas-bank/adjust-balance', [
            'account_id' => $this->kasAccount->id,
            'real_balance' => 2614000,
            'adjustment_date' => '2026-11-30',
            'as_opening_balance' => false,
            'notes' => 'Opname akhir November per rekening koran',
        ]);

        $response->assertRedirect();

        $opnamePayment = FinancePayment::where('account_id', $this->kasAccount->id)
            ->where('payment_type', 'PENYESUAIAN SALDO')
            ->first();

        $this->assertNotNull($opnamePayment);
        $this->assertSame('2026-11-30', $opnamePayment->payment_date->format('Y-m-d'));
        $this->assertSame('OPNAME-OUT', $opnamePayment->reference_number);
        // Selisih dihitung dari 12.022.313 (akhir Nov), bukan 13.222.313 (Des 1)
        $this->assertSame(9408313.0, (float) $opnamePayment->amount);

        $log = FinanceBalanceAdjustment::where('account_id', $this->kasAccount->id)->first();
        $this->assertNotNull($log);
        $this->assertSame(12022313.0, (float) $log->system_balance);
        $this->assertSame(2614000.0, (float) $log->real_balance);
        $this->assertSame(-9408313.0, (float) $log->difference);

        // Saldo live Des 1 wajib = 2.614.000 + 1.500.000 - 300.000 = 3.814.000 (transaksi Des 1 tidak terhapus!)
        $freshKas = $this->kasAccount->fresh();
        $this->assertSame(3814000.0, (float) $freshKas->balance);

        // Neraca Nov AKHIR dan Neraca Des AWAL sama-sama = 2.614.000
        $this->assertSame(
            2614000.0,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($freshKas, '2026-11-30', '2026-12-01')
        );
        $this->assertSame(
            2614000.0,
            FinanceAccountBalanceResolver::resolveOpeningBalanceAtStartDate($freshKas, '2026-12-01', '2026-12-01')
        );
    }

    public function test_backdated_opname_saldo_akhir_without_saldo_awal_preserves_running_transactions(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 14, 15, 0));

        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->bankAccount->id,
            'payment_type' => 'PENJUALAN NON TUNAI',
            'payment_date' => '2026-12-01',
            'amount' => 1200000,
            'created_by' => $this->financeUser->id,
        ]);

        // Akhir Nov = 10.000.000, + Des 1 1.200.000 = 11.200.000
        $this->bankAccount->update(['balance' => 11200000]);

        $response = $this->post('/finance/kas-bank/adjust-balance', [
            'account_id' => $this->bankAccount->id,
            'real_balance' => 4000000,
            'adjustment_date' => '2026-11-30',
            'as_opening_balance' => false,
        ]);

        $response->assertRedirect();

        $opnamePayment = FinancePayment::where('account_id', $this->bankAccount->id)
            ->where('payment_type', 'PENYESUAIAN SALDO')
            ->first();
        $this->assertNotNull($opnamePayment);
        $this->assertSame(6000000.0, (float) $opnamePayment->amount);
        $this->assertSame('OPNAME-OUT', $opnamePayment->reference_number);

        $freshBank = $this->bankAccount->fresh();
        $this->assertSame(5200000.0, (float) $freshBank->balance);
        $this->assertSame(
            4000000.0,
            FinanceAccountBalanceResolver::resolveOpeningBalanceAtStartDate($freshBank, '2026-12-01', '2026-12-01')
        );
    }

    public function test_cutoff_saldo_awal_on_dec_1_cleans_duplicates_and_avoids_double_counting(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 14, 15, 0));

        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);

        // Duplikat SALDO AWAL lama yang harus dibersihkan
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-11-01',
            'amount' => 5000000,
            'created_by' => $this->financeUser->id,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-11-01',
            'amount' => 1000000,
            'created_by' => $this->financeUser->id,
        ]);

        // Transaksi berjalan 1 Desember
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-12-01',
            'amount' => 2000000,
            'created_by' => $this->financeUser->id,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'BIAYA',
            'payment_date' => '2026-12-01',
            'amount' => 500000,
            'created_by' => $this->financeUser->id,
        ]);

        // Penyesuaian hari yang sama harus terhapus saat cut-off
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENYESUAIAN SALDO',
            'payment_date' => '2026-12-01',
            'amount' => 999999,
            'reference_number' => 'OPNAME-IN',
            'created_by' => $this->financeUser->id,
        ]);

        $this->kasAccount->update(['balance' => 7499999]);

        $response = $this->post('/finance/kas-bank/adjust-balance', [
            'account_id' => $this->kasAccount->id,
            'real_balance' => '2,614,000',
            'adjustment_date' => '2026-12-01',
            'as_opening_balance' => true,
            'notes' => 'Cut-off awal Desember',
        ]);

        $response->assertRedirect();

        $openings = FinancePayment::where('account_id', $this->kasAccount->id)
            ->where('payment_type', 'SALDO AWAL')
            ->get();
        $this->assertCount(1, $openings);
        $this->assertSame(2614000.0, (float) $openings->first()->amount);
        $this->assertSame('2026-12-01', $openings->first()->payment_date->format('Y-m-d'));

        $this->assertSame(
            0,
            FinancePayment::where('account_id', $this->kasAccount->id)
                ->where('payment_type', 'PENYESUAIAN SALDO')
                ->whereDate('payment_date', '2026-12-01')
                ->count()
        );

        // Live balance = 2.614.000 + 2.000.000 - 500.000 = 4.114.000
        $this->assertSame(4114000.0, (float) $this->kasAccount->fresh()->balance);
    }

    public function test_adjust_balance_blocks_cross_branch_accounts_and_normalizes_currency_formats(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 14, 15, 0));

        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);

        $otherBranchKas = FinanceAccount::create([
            'code' => '1-10001',
            'pharmacy_id' => 2,
            'name' => 'Kas Mulawarman',
            'category' => 'Kas & Bank',
            'account_type' => 'kas_apotek',
            'balance' => 5555555,
            'is_active' => true,
        ]);

        // Cross-branch target ditolak dan saldo cabang lain tidak tersentuh
        $blocked = $this->post('/finance/kas-bank/adjust-balance', [
            'account_id' => $otherBranchKas->id,
            'real_balance' => 1000,
            'adjustment_date' => '2026-12-01',
            'as_opening_balance' => false,
        ]);
        $blocked->assertSessionHasErrors('account_id');
        $this->assertSame(5555555.0, (float) $otherBranchKas->fresh()->balance);

        // Bulk opname dengan campuran format koma ribuan US & format rupiah Indonesia
        $ok = $this->post('/finance/kas-bank/adjust-balance', [
            'adjustment_date' => '2026-12-01',
            'as_opening_balance' => false,
            'adjustments' => [
                ['account_id' => $this->kasAccount->id, 'real_balance' => '29,278,624'],
                ['account_id' => $this->bankAccount->id, 'real_balance' => 'Rp 16.531.925,50'],
                ['account_id' => $otherBranchKas->id, 'real_balance' => 999],
            ],
        ]);
        $ok->assertRedirect();

        $this->assertSame(29278624.0, (float) $this->kasAccount->fresh()->balance);
        $this->assertSame(16531925.5, (float) $this->bankAccount->fresh()->balance);
        $this->assertSame(5555555.0, (float) $otherBranchKas->fresh()->balance);
    }

    public function test_opname_preview_endpoint_returns_date_scoped_balances_and_running_net(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 14, 15, 0));

        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);

        $otherBranchKas = FinanceAccount::create([
            'code' => '1-10001',
            'pharmacy_id' => 2,
            'name' => 'Kas Mulawarman',
            'category' => 'Kas & Bank',
            'account_type' => 'kas_apotek',
            'balance' => 9999999,
            'is_active' => true,
        ]);

        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'SALDO AWAL',
            'payment_date' => '2026-11-01',
            'amount' => 10000000,
            'created_by' => $this->financeUser->id,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-12-01',
            'amount' => 2500000,
            'created_by' => $this->financeUser->id,
        ]);
        $this->kasAccount->update(['balance' => 12500000]);

        $resBackdate = $this->getJson('/finance/kas-bank/opname-preview?date=2026-11-30&as_opening_balance=0');
        $resBackdate->assertOk()
            ->assertJsonPath("accounts.{$this->kasAccount->id}.system_balance", 10000000)
            ->assertJsonPath("accounts.{$this->kasAccount->id}.running_net_after", 2500000)
            ->assertJsonMissingPath("accounts.{$otherBranchKas->id}");

        $resCutoff = $this->getJson('/finance/kas-bank/opname-preview?date=2026-12-01&as_opening_balance=1');
        $resCutoff->assertOk()
            ->assertJsonPath("accounts.{$this->kasAccount->id}.system_balance", 10000000)
            ->assertJsonPath("accounts.{$this->kasAccount->id}.running_net_after", 2500000);
    }

    public function test_same_day_transactions_created_after_opname_affect_closing_and_match_live_balance(): void
    {
        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);

        $expenseAccount = FinanceAccount::create([
            'code' => '6-10001',
            'pharmacy_id' => null,
            'name' => 'Biaya Operasional',
            'category' => 'Beban Operasional',
            'account_type' => 'bank',
            'balance' => 0,
            'is_active' => true,
        ]);

        // 1. Mutasi pra-opname pagi hari (21 Des jam 09:00): sudah masuk angka opname, tidak boleh double-count
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 9, 0, 0));
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->bankAccount->id,
            'payment_type' => 'PENJUALAN NON TUNAI',
            'payment_date' => '2026-12-21',
            'amount' => 2000000,
            'created_by' => $this->financeUser->id,
        ]);
        $this->kasAccount->update(['balance' => 1000000]);
        $this->bankAccount->update(['balance' => 2000000]);

        // 2. Opname pada 21 Des jam 11:07 -> saldo riil Rp 30.374.441
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 11, 7, 26));
        $this->post('/finance/kas-bank/adjust-balance', [
            'account_id' => $this->bankAccount->id,
            'real_balance' => 30374441,
            'adjustment_date' => '2026-12-21',
            'as_opening_balance' => false,
        ])->assertRedirect();

        $freshBank = $this->bankAccount->fresh();
        $this->assertSame(30374441.0, (float) $freshBank->balance);
        $this->assertSame(
            30374441.0,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($freshBank, '2026-12-21', '2026-12-21')
        );

        // 3. Penjualan & setoran di tanggal SAMA (21 Des jam 15:00) sesudah jam opname (+8.377.413 & +500.000)
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 15, 0, 0));
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->bankAccount->id,
            'payment_type' => 'PENJUALAN NON TUNAI',
            'payment_date' => '2026-12-21',
            'amount' => 8377413,
            'created_by' => $this->financeUser->id,
        ]);
        $this->bankAccount->increment('balance', 8377413);

        $this->post('/finance/setoran', [
            'transfer_account_id' => $this->bankAccount->id,
            'payment_date' => '2026-12-21',
            'amount' => 500000,
        ])->assertRedirect();

        // 4. Keesokan harinya (22 Des jam 13:36): pengeluaran diinput dengan tanggal bayar 21 Des (21.348.323,07)
        // serta pengeluaran historis pra-opname bertanggal 19 Des (1.000.000) yang tidak boleh memotong saldo opname
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 13, 36, 20));
        $this->post('/finance/biaya', [
            'account_id' => $this->bankAccount->id,
            'expense_account_id' => $expenseAccount->id,
            'payment_date' => '2026-12-21',
            'amount' => 21348323.07,
        ])->assertRedirect();

        $this->post('/finance/biaya', [
            'account_id' => $this->bankAccount->id,
            'expense_account_id' => $expenseAccount->id,
            'payment_date' => '2026-12-19',
            'amount' => 1000000,
        ])->assertRedirect();

        // Harapan: 30.374.441 + 8.377.413 + 500.000 - 21.348.323,07 = 17.903.530,93 (db_balance === Saldo 22/12 === Saldo 21/12)
        $freshBank = $this->bankAccount->fresh();
        $expectedBalance = 17903530.93;
        $this->assertSame($expectedBalance, (float) $freshBank->balance);
        $this->assertSame(
            $expectedBalance,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($freshBank, '2026-12-22', '2026-12-22')
        );
        $this->assertSame(
            $expectedBalance,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($freshBank, '2026-12-21', '2026-12-22')
        );
        $this->assertSame(
            $expectedBalance,
            FinanceAccountBalanceResolver::resolveOpeningBalanceAtStartDate($freshBank, '2026-12-22', '2026-12-22')
        );
    }

    public function test_zero_diff_opname_uses_cutoff_timestamp_for_same_day_post_opname_transactions(): void
    {
        $this->withoutMiddleware();
        $this->actingAs($this->financeUser);

        $expenseAccount = FinanceAccount::create([
            'code' => '6-10002',
            'pharmacy_id' => null,
            'name' => 'Biaya Listrik',
            'category' => 'Beban Operasional',
            'account_type' => 'bank',
            'balance' => 0,
            'is_active' => true,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0));
        FinancePayment::create([
            'pharmacy_id' => 1,
            'account_id' => $this->bankAccount->id,
            'payment_type' => 'PENJUALAN NON TUNAI',
            'payment_date' => '2026-12-22',
            'amount' => 1000000,
            'created_by' => $this->financeUser->id,
        ]);
        $this->bankAccount->update(['balance' => 1000000]);

        // Opname diff = 0 (finance_payment_id = null) pada jam 10:05:00
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 5, 0));
        $this->post('/finance/kas-bank/adjust-balance', [
            'account_id' => $this->bankAccount->id,
            'real_balance' => 1000000,
            'adjustment_date' => '2026-12-22',
            'as_opening_balance' => false,
        ])->assertRedirect();

        // Pengeluaran sesudah opname pada tanggal yang sama (jam 14:00:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 14, 0, 0));
        $this->post('/finance/biaya', [
            'account_id' => $this->bankAccount->id,
            'expense_account_id' => $expenseAccount->id,
            'payment_date' => '2026-12-22',
            'amount' => 250000,
        ])->assertRedirect();

        $freshBank = $this->bankAccount->fresh();
        $this->assertSame(750000.0, (float) $freshBank->balance);
        $this->assertSame(
            750000.0,
            FinanceAccountBalanceResolver::resolveClosingBalanceAsOf($freshBank, '2026-12-22', '2026-12-22')
        );
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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

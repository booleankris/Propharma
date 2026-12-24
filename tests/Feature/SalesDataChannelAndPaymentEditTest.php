<?php

namespace Tests\Feature;

use App\Exports\Report\LiphOnlineExport;
use App\Models\FinanceAccount;
use App\Models\FinancePayment;
use App\Models\MedicineCart;
use App\Models\Medicines;
use App\Models\MedicineTransactions;
use App\Models\Pharmacies;
use App\Models\User;
use App\Services\Finance\MonitoringPenjualanService;
use App\Support\PermissionCatalog;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SalesDataChannelAndPaymentEditTest extends TestCase
{
    private User $adminUser;
    private User $gmUser;
    private User $hoUser;
    private User $koordinatorUser;
    private User $kasirUser;
    private User $digitalUser;
    private User $shopeeUser;
    private FinanceAccount $kasAccount;
    private FinanceAccount $mandiriAccount;
    private int $patientId;
    private int $medicineId;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        $this->createSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Pharmacies::create(['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1]);
        Pharmacies::create(['id' => 3, 'name' => 'SAHABAT MIM', 'status' => 1]);

        $roleAdmin = Role::create(['name' => 'administrator', 'guard_name' => 'web']);
        $roleGm = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
        $roleHo = Role::create(['name' => 'HO', 'guard_name' => 'web']);
        $roleKoord = Role::create(['name' => 'Koordinator', 'guard_name' => 'web']);
        $roleKasir = Role::create(['name' => 'Kasir', 'guard_name' => 'web']);
        $roleFinance = Role::create(['name' => 'Finance', 'guard_name' => 'web']);
        $roleDigital = Role::create(['name' => 'Digital', 'guard_name' => 'web']);
        $roleShopee = Role::create(['name' => 'Online Shopee', 'guard_name' => 'web']);

        PermissionCatalog::ensureSynced();

        $this->adminUser = User::create(['name' => 'Admin Sistem', 'username' => 'admin_sys', 'pharmacy_id' => 1]);
        $this->adminUser->assignRole($roleAdmin);

        $this->gmUser = User::create(['name' => 'GM Apotek', 'username' => 'gm_user', 'pharmacy_id' => 1]);
        $this->gmUser->assignRole($roleGm);

        $this->hoUser = User::create(['name' => 'LINA HO', 'username' => 'lina_ho', 'pharmacy_id' => 1]);
        $this->hoUser->assignRole($roleHo);

        $this->koordinatorUser = User::create(['name' => 'Koordinator PMI', 'username' => 'koord_pmi', 'pharmacy_id' => 1]);
        $this->koordinatorUser->assignRole($roleKoord);

        $this->kasirUser = User::create(['name' => 'Kasir Offline', 'username' => 'kasir_off', 'pharmacy_id' => 1]);
        $this->kasirUser->assignRole($roleKasir);

        $this->digitalUser = User::create(['name' => 'Akun Digital', 'username' => 'akun_digital', 'pharmacy_id' => 1]);
        $this->digitalUser->assignRole($roleDigital);

        $this->shopeeUser = User::create(['name' => 'Akun Shopee', 'username' => 'akun_shopee', 'pharmacy_id' => 1]);
        $this->shopeeUser->assignRole($roleShopee);

        // Role Finance hanya untuk verifikasi baseline permission
        User::create(['name' => 'Staf Finance', 'username' => 'staf_finance', 'pharmacy_id' => 1])->assignRole($roleFinance);

        $this->kasAccount = FinanceAccount::create([
            'code' => '1-10001',
            'pharmacy_id' => 1,
            'name' => 'Kas Apotek',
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

        $this->patientId = DB::table('patients')->insertGetId(['name' => 'NY. DEA']);
        $med = Medicines::create(['code' => 'MED-001', 'name' => 'PARACETAMOL', 'stock' => 100]);
        $this->medicineId = $med->id;

        $this->withoutMiddleware();
        session(['ho_pharmacy_id' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_permission_catalog_registers_update_channel_for_gm_admin_ho_koordinator_only(): void
    {
        $perm = Permission::where('name', 'sales.update_channel')->first();
        $this->assertNotNull($perm);

        $grouped = PermissionCatalog::groupedForView(Permission::all());
        $salesPerms = collect($grouped['sales']['items'] ?? [])->pluck('name')->all();
        $this->assertContains('sales.update_channel', $salesPerms);
        $this->assertContains('sales.update_payment', $salesPerms);

        $this->assertTrue(hasFeatureAccess('sales.update_channel', [], $this->gmUser));
        $this->assertTrue(hasFeatureAccess('sales.update_channel', [], $this->adminUser));
        $this->assertTrue(hasFeatureAccess('sales.update_channel', [], $this->hoUser));
        $this->assertTrue(hasFeatureAccess('sales.update_channel', [], $this->koordinatorUser));

        $this->assertFalse(hasFeatureAccess('sales.update_channel', [], $this->kasirUser));
        $this->assertFalse(hasFeatureAccess('sales.update_channel', [], $this->digitalUser));
        $this->assertFalse(hasFeatureAccess('sales.update_channel', [], $this->shopeeUser));

        // Payment edits stay strictly on GM & administrator
        $this->assertTrue(hasFeatureAccess('sales.update_payment', [], $this->gmUser));
        $this->assertFalse(hasFeatureAccess('sales.update_payment', [], $this->hoUser));
        $this->assertFalse(hasFeatureAccess('sales.update_payment', [], $this->koordinatorUser));
    }

    public function test_ho_and_koordinator_can_bulk_move_digital_credit_and_cash_sales_to_shopee_without_altering_finance(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 13:30:00'));

        $createdIds = [];
        // Buat 9 transaksi KREDIT (UK) salah login menggunakan akun Digital
        for ($i = 1; $i <= 9; $i++) {
            $tx = MedicineTransactions::create([
                'pharmacy_id' => 1,
                'user_id' => $this->digitalUser->id,
                'patient_id' => $this->patientId,
                'shift_logs_id' => 77,
                'transaction_type' => 'KREDIT',
                'transaction_code' => '26124157' . $i . '01',
                'subtotal' => 50000,
                'discount' => 0,
                'paid' => 0,
                'changes' => 0,
                'payment_method' => 'KREDIT',
                'status' => 1,
                'created_at' => Carbon::parse('2026-12-24 13:0' . min($i, 9) . ':00'),
                'updated_at' => Carbon::parse('2026-12-24 13:0' . min($i, 9) . ':00'),
            ]);
            MedicineCart::create([
                'user_id' => $this->digitalUser->id,
                'transaction_id' => $tx->id,
                'medicine_id' => $this->medicineId,
                'quantity' => 1,
                'item_price' => 50000,
                'discount' => 0,
                'total_price' => 50000,
                'final_price' => 50000,
                'cart_type' => 'UK',
                'status' => 1,
            ]);
            $createdIds[] = $tx->id;
        }

        // Tambah 1 transaksi Split Bill yang juga salah akun (Digital -> Shopee) untuk memastikan Split Bill & saldo Kas/Bank tidak tersentuh
        $splitTx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->digitalUser->id,
            'patient_id' => $this->patientId,
            'shift_logs_id' => 78,
            'transaction_type' => 'UPDS',
            'transaction_code' => '26122159901',
            'subtotal' => 530000,
            'discount' => 0,
            'paid' => 530000,
            'changes' => 0,
            'payment_method' => 'DEBIT',
            'transfer_bank_name' => 'Mandiri',
            'is_split_bill' => true,
            'split_cash_amount' => 30000,
            'split_bank_amount' => 500000,
            'status' => 1,
            'created_at' => Carbon::parse('2026-12-24 14:00:00'),
            'updated_at' => Carbon::parse('2026-12-24 14:00:00'),
        ]);
        MedicineCart::create([
            'user_id' => $this->digitalUser->id,
            'transaction_id' => $splitTx->id,
            'medicine_id' => $this->medicineId,
            'quantity' => 1,
            'item_price' => 530000,
            'discount' => 0,
            'total_price' => 530000,
            'final_price' => 530000,
            'cart_type' => 'UP',
            'status' => 1,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $splitTx->id,
            'account_id' => $this->mandiriAccount->id,
            'payment_type' => 'PENJUALAN NON TUNAI',
            'payment_date' => '2026-12-24',
            'amount' => 500000,
            'reference_number' => $splitTx->transaction_code,
            'notes' => 'Penerimaan penjualan split bill (DEBIT melalui Mandiri)',
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $splitTx->id,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-12-24',
            'amount' => 30000,
            'reference_number' => $splitTx->transaction_code,
            'notes' => 'Penerimaan penjualan split bill (Tunai, pendamping DEBIT Mandiri)',
        ]);

        $allTargetIds = array_merge($createdIds, [$splitTx->id]);

        // HO user tidak boleh akses update-payment (403)
        $this->actingAs($this->hoUser)
            ->postJson("/data/sales/{$createdIds[0]}/update-payment", [
                'payment_method' => 'KREDIT',
                'user_id' => $this->shopeeUser->id,
            ])->assertStatus(403);

        // HO user BISA melakukan bulk update-channel untuk memindahkan ke 10 transaksi sekaligus ke Online Shopee
        $res = $this->actingAs($this->hoUser)
            ->postJson('/data/sales/bulk-update-channel', [
                'transaction_ids' => $allTargetIds,
                'user_id' => $this->shopeeUser->id,
            ]);

        $res->assertOk()->assertJson([
            'success' => true,
            'data' => [
                'updated_count' => 10,
                'user_id' => $this->shopeeUser->id,
                'channel_key' => 'shopee',
                'channel_label' => 'Shopee',
            ],
        ]);

        // Verifikasi seluruh header & cart berpindah ke Shopee tanpa mengubah shift_logs_id, timestamp, pembayaran, ataupun saldo
        foreach ($allTargetIds as $id) {
            $trx = MedicineTransactions::findOrFail($id);
            $this->assertSame($this->shopeeUser->id, (int) $trx->user_id);
            $cartUserIds = MedicineCart::where('transaction_id', $id)->pluck('user_id')->unique()->all();
            $this->assertSame([$this->shopeeUser->id], array_map('intval', $cartUserIds));
        }

        $splitTx->refresh();
        $this->assertSame(78, (int) $splitTx->shift_logs_id);
        $this->assertSame('DEBIT', $splitTx->payment_method);
        $this->assertSame('Mandiri', $splitTx->transfer_bank_name);
        $this->assertTrue((bool) $splitTx->is_split_bill);
        $this->assertSame(30000.0, (float) $splitTx->split_cash_amount);
        $this->assertSame(500000.0, (float) $splitTx->split_bank_amount);
        $this->assertSame(1000000.0, (float) $this->kasAccount->fresh()->balance);
        $this->assertSame(2000000.0, (float) $this->mandiriAccount->fresh()->balance);
        $this->assertSame(2, FinancePayment::where('medicine_transaction_id', $splitTx->id)->count());

        // Verifikasi filter Data Penjualan AJAX: Digital kosong, Shopee berisi ke-10 transaksi
        $digitalRows = $this->actingAs($this->hoUser)
            ->getJson(route('salesdata.index', ['channel' => 'digital']), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');
        $this->assertCount(0, $digitalRows);

        $shopeeRows = $this->actingAs($this->hoUser)
            ->getJson(route('salesdata.index', ['channel' => 'shopee']), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');
        $this->assertCount(10, $shopeeRows);
        $this->assertStringContainsString('Shopee', $shopeeRows[0]['channel']);
        $this->assertStringNotContainsString('Digital', $shopeeRows[0]['channel']);

        // Verifikasi MonitoringPenjualanService tidak double-count dan langsung berpindah ke onlineShopee
        $monitoring = app(MonitoringPenjualanService::class)->build([1], '2026-12-24', '2026-12-24');
        $daySales = $monitoring[0]['morning']['sales'];
        $this->assertSame(0.0, (float) $daySales['onlineDigital']);
        $this->assertSame(980000.0, (float) $daySales['onlineShopee']); // (9 * 50.000) + 530.000

        // Verifikasi LIPH Online sheet Digital = 0 lembar / Rp 0 & Shopee = 10 lembar / Rp 980.000 (tidak dobel)
        $liphOnline = new LiphOnlineExport(1, '2026-12-24', '2026-12-24', 'SAHABAT PMI', 'Jl. PMI');
        $sheets = $liphOnline->sheets();
        $digitalGrand = collect($sheets[4]->array())->first(fn ($row) => ($row[1] ?? null) === 'Grand Total');
        $shopeeGrand = collect($sheets[3]->array())->first(fn ($row) => ($row[1] ?? null) === 'Grand Total');
        $this->assertSame(0, (int) ($digitalGrand[2] ?? -1));
        $this->assertSame(0, (int) ($digitalGrand[9] ?? -1));
        $this->assertSame(10, (int) ($shopeeGrand[2] ?? -1));
        $this->assertSame(980000, (int) ($shopeeGrand[9] ?? -1));

        // Koordinator juga bisa melakukan update satuan (mis. memindahkan balik 1 transaksi ke Kasir Offline)
        $this->actingAs($this->koordinatorUser)
            ->postJson("/data/sales/{$createdIds[0]}/update-channel", [
                'user_id' => $this->kasirUser->id,
            ])->assertOk()->assertJson([
                'success' => true,
                'data' => ['channel_key' => 'kasir'],
            ]);
    }

    public function test_update_channel_fixes_mixed_header_and_cart_users_atomically_and_rejects_unauthorized_or_cross_branch(): void
    {
        // Kasus campuran: header memakai Digital, cart memakai Kasir (harus disamakan ke Shopee)
        $mixedTx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->digitalUser->id,
            'patient_id' => $this->patientId,
            'transaction_type' => 'KREDIT',
            'transaction_code' => '26124158901',
            'subtotal' => 75000,
            'payment_method' => 'KREDIT',
            'status' => 1,
        ]);
        MedicineCart::create([
            'user_id' => $this->kasirUser->id,
            'transaction_id' => $mixedTx->id,
            'medicine_id' => $this->medicineId,
            'quantity' => 1,
            'item_price' => 75000,
            'total_price' => 75000,
            'final_price' => 75000,
            'status' => 1,
        ]);
        MedicineCart::create([
            'user_id' => $this->digitalUser->id,
            'transaction_id' => $mixedTx->id,
            'medicine_id' => $this->medicineId,
            'quantity' => 1,
            'item_price' => 0,
            'total_price' => 0,
            'final_price' => 0,
            'status' => 1,
        ]);

        // Transaksi cabang lain (MIM = 3)
        $otherBranchTx = MedicineTransactions::create([
            'pharmacy_id' => 3,
            'user_id' => $this->digitalUser->id,
            'patient_id' => $this->patientId,
            'transaction_type' => 'UPDS',
            'transaction_code' => '26122159903',
            'subtotal' => 25000,
            'payment_method' => 'CASH',
            'status' => 1,
        ]);

        // Kasir & role Online tidak diizinkan mengubah channel
        $this->actingAs($this->kasirUser)
            ->postJson("/data/sales/{$mixedTx->id}/update-channel", ['user_id' => $this->shopeeUser->id])
            ->assertStatus(403);
        $this->actingAs($this->shopeeUser)
            ->postJson("/data/sales/{$mixedTx->id}/update-channel", ['user_id' => $this->kasirUser->id])
            ->assertStatus(403);

        // Bulk update yang memuat transaksi cabang lain ditolak 403 secara atomik (mixedTx tidak ikut berubah)
        $this->actingAs($this->hoUser)
            ->postJson('/data/sales/bulk-update-channel', [
                'transaction_ids' => [$mixedTx->id, $otherBranchTx->id],
                'user_id' => $this->shopeeUser->id,
            ])->assertStatus(403);
        $this->assertSame($this->digitalUser->id, (int) $mixedTx->fresh()->user_id);

        // Draft (status = 0) dan baris retur ditolak 422
        $draftTx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->digitalUser->id,
            'transaction_type' => 'UPDS',
            'status' => 0,
        ]);
        $returTx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->digitalUser->id,
            'transaction_type' => 'RETUR JUAL',
            'transaction_code' => 'RT',
            'status' => 1,
        ]);
        $this->actingAs($this->hoUser)
            ->postJson("/data/sales/{$draftTx->id}/update-channel", ['user_id' => $this->shopeeUser->id])
            ->assertStatus(422);
        $this->actingAs($this->hoUser)
            ->postJson("/data/sales/{$returTx->id}/update-channel", ['user_id' => $this->shopeeUser->id])
            ->assertStatus(422);

        // Perbaikan campuran Digital + Kasir -> Shopee menyamakan header dan semua baris cart
        $this->actingAs($this->hoUser)
            ->postJson("/data/sales/{$mixedTx->id}/update-channel", ['user_id' => $this->shopeeUser->id])
            ->assertOk();

        $this->assertSame($this->shopeeUser->id, (int) $mixedTx->fresh()->user_id);
        $this->assertSame(
            [$this->shopeeUser->id],
            MedicineCart::where('transaction_id', $mixedTx->id)->pluck('user_id')->map(fn ($v) => (int) $v)->unique()->values()->all()
        );
    }

    public function test_gm_update_payment_preserves_split_bill_when_method_unchanged_and_protects_credit_and_settled_piutang(): void
    {
        // 1. Split Bill DEBIT Mandiri 500k + Tunai 30k, lalu GM edit hanya user_id ke Shopee (tanpa ubah metode bayar/bank)
        $splitTx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->digitalUser->id,
            'patient_id' => $this->patientId,
            'transaction_type' => 'UPDS',
            'transaction_code' => '26122170001',
            'subtotal' => 530000,
            'discount' => 0,
            'paid' => 530000,
            'changes' => 0,
            'payment_method' => 'DEBIT',
            'transfer_bank_name' => 'Mandiri',
            'is_split_bill' => true,
            'split_cash_amount' => 30000,
            'split_bank_amount' => 500000,
            'status' => 1,
        ]);
        MedicineCart::create([
            'user_id' => $this->digitalUser->id,
            'transaction_id' => $splitTx->id,
            'medicine_id' => $this->medicineId,
            'quantity' => 1,
            'item_price' => 530000,
            'total_price' => 530000,
            'final_price' => 530000,
            'status' => 1,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $splitTx->id,
            'account_id' => $this->mandiriAccount->id,
            'payment_type' => 'PENJUALAN NON TUNAI',
            'payment_date' => '2026-12-24',
            'amount' => 500000,
            'reference_number' => $splitTx->transaction_code,
            'notes' => 'Penerimaan penjualan split bill (DEBIT melalui Mandiri)',
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $splitTx->id,
            'account_id' => $this->kasAccount->id,
            'payment_type' => 'PENJUALAN TUNAI',
            'payment_date' => '2026-12-24',
            'amount' => 30000,
            'reference_number' => $splitTx->transaction_code,
            'notes' => 'Penerimaan penjualan split bill (Tunai, pendamping DEBIT Mandiri)',
        ]);

        $this->actingAs($this->gmUser)
            ->postJson("/data/sales/{$splitTx->id}/update-payment", [
                'payment_method' => 'DEBIT',
                'bank_name' => 'Mandiri',
                'user_id' => $this->shopeeUser->id,
            ])->assertOk()->assertJson(['success' => true]);

        $splitTx->refresh();
        $this->assertTrue((bool) $splitTx->is_split_bill);
        $this->assertSame(30000.0, (float) $splitTx->split_cash_amount);
        $this->assertSame(500000.0, (float) $splitTx->split_bank_amount);
        $this->assertSame($this->shopeeUser->id, (int) $splitTx->user_id);
        $this->assertSame(2, FinancePayment::where('medicine_transaction_id', $splitTx->id)->count());
        $this->assertSame(1000000.0, (float) $this->kasAccount->fresh()->balance);
        $this->assertSame(2000000.0, (float) $this->mandiriAccount->fresh()->balance);

        // 2. Transaksi RESEP KREDIT / KREDIT ditolak jika coba diubah metode bayarnya jadi CASH
        $kreditTx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->digitalUser->id,
            'patient_id' => $this->patientId,
            'transaction_type' => 'RESEP KREDIT',
            'transaction_code' => '26124170001',
            'subtotal' => 90000,
            'payment_method' => 'KREDIT',
            'status' => 1,
        ]);
        $this->actingAs($this->gmUser)
            ->postJson("/data/sales/{$kreditTx->id}/update-payment", [
                'payment_method' => 'CASH',
                'user_id' => $this->shopeeUser->id,
            ])->assertStatus(422);

        $this->actingAs($this->gmUser)
            ->postJson("/data/sales/{$kreditTx->id}/update-payment", [
                'payment_method' => 'KREDIT',
                'user_id' => $this->shopeeUser->id,
            ])->assertOk();
        $this->assertSame($this->shopeeUser->id, (int) $kreditTx->fresh()->user_id);

        // 3. Transaksi BELUM BAYAR yang sudah dilunasi lewat modul Piutang (payment_type = PIUTANG) dicegah ubah metode ke CASH
        $piutangTx = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'user_id' => $this->digitalUser->id,
            'patient_id' => $this->patientId,
            'transaction_type' => 'UPDS',
            'transaction_code' => '26122170002',
            'subtotal' => 45000,
            'payment_method' => 'BELUM BAYAR',
            'status' => 1,
        ]);
        FinancePayment::create([
            'pharmacy_id' => 1,
            'medicine_transaction_id' => $piutangTx->id,
            'account_id' => $this->mandiriAccount->id,
            'payment_type' => 'PIUTANG',
            'payment_date' => '2026-12-24',
            'amount' => 45000,
            'reference_number' => $piutangTx->transaction_code,
        ]);

        $this->actingAs($this->gmUser)
            ->postJson("/data/sales/{$piutangTx->id}/update-payment", [
                'payment_method' => 'CASH',
                'user_id' => $this->shopeeUser->id,
            ])->assertStatus(422);

        // Tapi edit channel-nya saja tetap aman dilakukan tanpa menyentuh pembayaran Piutang
        $this->actingAs($this->hoUser)
            ->postJson("/data/sales/{$piutangTx->id}/update-channel", [
                'user_id' => $this->shopeeUser->id,
            ])->assertOk();
        $this->assertSame($this->shopeeUser->id, (int) $piutangTx->fresh()->user_id);

        // 4. Pastikan opsi EDC dan UI bulk channel ada di Blade view
        $blade = file_get_contents(resource_path('views/sales/salesdata.blade.php'));
        $this->assertStringContainsString('<option value="EDC">EDC</option>', $blade);
        $this->assertStringContainsString('Ubah Akun / Channel Massal', $blade);
    }

    public function test_sales_data_view_flags_and_blade_compilation_for_each_role(): void
    {
        $controller = app(\App\Http\Controllers\Sales\SalesDataController::class);

        foreach ([
            ['user' => $this->hoUser, 'channel' => true, 'payment' => false],
            ['user' => $this->koordinatorUser, 'channel' => true, 'payment' => false],
            ['user' => $this->gmUser, 'channel' => true, 'payment' => true],
            ['user' => $this->adminUser, 'channel' => true, 'payment' => true],
            ['user' => $this->kasirUser, 'channel' => false, 'payment' => false],
            ['user' => $this->shopeeUser, 'channel' => false, 'payment' => false],
        ] as $case) {
            $this->actingAs($case['user']);
            $view = $controller->index(new \Illuminate\Http\Request());
            $data = $view->getData();
            $this->assertSame($case['channel'], (bool) $data['canEditChannel']);
            $this->assertSame($case['payment'], (bool) $data['canEditPayment']);
            $this->assertArrayHasKey((string) $this->shopeeUser->id, $data['cashierChannelMeta']);
            $this->assertSame('Shopee', $data['cashierChannelMeta'][(string) $this->shopeeUser->id]['channel_label']);
        }

        // Pastikan Blade salesdata terkompilasi tanpa syntax error PHP
        $compiled = \Illuminate\Support\Facades\Blade::compileString(
            file_get_contents(resource_path('views/sales/salesdata.blade.php'))
        );
        $tmpFile = sys_get_temp_dir() . '/salesdata_compiled_' . uniqid('', true) . '.php';
        file_put_contents($tmpFile, $compiled);
        exec('php -l ' . escapeshellarg($tmpFile), $output, $exitCode);
        @unlink($tmpFile);
        $this->assertSame(0, $exitCode, 'Compiled Blade syntax error: ' . implode("\n", $output));
    }

    private function createSchema(): void
    {
        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique()->nullable();
            $table->string('password')->nullable();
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
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->double('stock')->default(0);
            $table->timestamps();
        });

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('shift_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->string('shift_name')->nullable();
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
            $table->dateTime('kwitansi_printed_at')->nullable();
            $table->integer('status')->default(1);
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
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('transaction_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transaction_id');
            $table->string('service_name')->nullable();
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
            $table->unsignedBigInteger('medicine_transaction_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->string('payment_type');
            $table->date('payment_date');
            $table->decimal('amount', 18, 2)->default(0);
            $table->string('reference_number')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('retur', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->decimal('total_retur', 15, 2)->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });
    }
}

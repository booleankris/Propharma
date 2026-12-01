<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class HomeDashboardPurchasesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0));

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        $this->createSchema();
        Cache::flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['Kasir', 'Online', 'Gudang PMI', 'HO'] as $roleName) {
            Role::create(['name' => $roleName, 'guard_name' => 'web']);
        }

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT PMI'],
            ['id' => 2, 'name' => 'SAHABAT MULAWARMAN'],
            ['id' => 3, 'name' => 'SAHABAT CABANG 3'],
            ['id' => 9, 'name' => 'GUDANG PMI'],
        ]);

        DB::table('shift')->insert([
            'id' => 1,
            'code' => 'P',
            'name' => 'Pagi',
            'status' => 1,
        ]);

        DB::table('creditors')->insert([
            ['id' => 1, 'code' => 'SUP-01', 'name' => 'PT PBF Utama'],
        ]);

        DB::table('medicines')->insert([
            ['id' => 1, 'code' => 'MED-01', 'name' => 'Paracetamol 500mg', 'packaging' => 'Box', 'unit' => 'Strip'],
        ]);

        DB::table('orders')->insert([
            ['id' => 1, 'pharmacy_id' => 2, 'code' => 'SP-01', 'status' => 2],
        ]);

        DB::table('order_items')->insert([
            ['id' => 1, 'order_id' => 1, 'medicine_id' => 1, 'creditor_code' => 'SUP-01', 'price' => 100000, 'pack' => 1, 'quantity' => 1, 'total' => 100000],
        ]);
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
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('password')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->boolean('is_fixed')->default(false);
            $table->rememberToken();
            $table->timestamps();
        });

        (require database_path('migrations/2024_01_30_060118_create_permission_tables.php'))->up();

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->string('shift_in')->nullable();
            $table->string('shift_out')->nullable();
            $table->decimal('total_retur', 15, 2)->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('shift_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_id')->default(1);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamp('clock_in')->nullable();
            $table->timestamp('clock_out')->nullable();
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('code')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('debtors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->string('transaction_type')->nullable();
            $table->string('transaction_code')->nullable();
            $table->decimal('paid', 15, 2)->default(0);
            $table->decimal('changes', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('payment_method')->nullable();
            $table->unsignedBigInteger('shift_logs_id')->nullable();
            $table->string('transfer_bank_name')->nullable();
            $table->boolean('has_doctor_shipping_fee')->default(false);
            $table->decimal('doctor_shipping_fee', 15, 2)->default(0);
            $table->string('doctor_shipping_payment_method')->nullable();
            $table->string('doctor_shipping_bank_name')->nullable();
            $table->boolean('is_submitted')->default(true);
            $table->string('service_invoice_type')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_cart', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('embalase', 15, 2)->default(0);
            $table->string('cart_type')->nullable();
            $table->string('package')->nullable();
            $table->string('dosage_r')->nullable();
            $table->decimal('item_price', 15, 2)->default(0);
            $table->decimal('raw_total', 15, 2)->default(0);
            $table->decimal('total_price', 15, 2)->default(0);
            $table->decimal('final_price', 15, 2)->default(0);
            $table->integer('status')->default(1);
            $table->integer('recipe_status')->default(0);
            $table->string('recipe_number')->nullable();
            $table->string('medicine_type')->nullable();
            $table->decimal('service_fee', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('packaging')->nullable();
            $table->string('unit')->nullable();
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->string('name')->nullable();
            $table->decimal('stock', 15, 3)->default(0);
            $table->date('expired_date')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('code')->nullable();
            $table->date('date')->nullable();
            $table->integer('status')->default(2);
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->string('creditor_code')->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->integer('pack')->default(1);
            $table->decimal('quantity', 15, 3)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id');
            $table->string('code')->nullable();
            $table->date('date')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->string('sp_code')->nullable();
            $table->string('receiving_details_code')->nullable();
            $table->unsignedBigInteger('receiving_id');
            $table->string('creditor_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->integer('invoice_times')->nullable();
            $table->date('invoice_due')->nullable();
            $table->string('invoice_payment')->nullable();
            $table->string('invoice_ppn')->nullable();
            $table->boolean('is_submitted')->default(true);
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->decimal('raw_price', 15, 2)->default(0);
            $table->unsignedBigInteger('receiving_details_id');
            $table->unsignedBigInteger('order_items_id');
            $table->decimal('qty_received', 15, 3)->default(0);
            $table->decimal('qty', 15, 3)->default(0);
            $table->integer('receipt_is_pack')->default(0);
            $table->decimal('stock_unit_factor', 15, 3)->default(1);
            $table->decimal('discount', 8, 2)->default(0);
            $table->decimal('extra_discount', 8, 2)->default(0);
            $table->date('expired_date')->nullable();
            $table->string('batch')->nullable();
            $table->string('location')->nullable();
            $table->string('etalase')->nullable();
            $table->decimal('total', 15, 2)->default(0);
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->timestamps();
        });

        Schema::create('reject', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->date('date')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->string('medicine_name')->nullable();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->string('unit')->nullable();
            $table->decimal('total', 15, 2)->default(0);
            $table->string('reason')->nullable();
            $table->string('location')->nullable();
            $table->string('source_type')->nullable();
            $table->string('doctor_name')->nullable();
            $table->string('stock_status')->nullable();
            $table->string('equivalent')->nullable();
            $table->string('follow_up')->nullable();
            $table->string('follow_up_note')->nullable();
            $table->timestamp('follow_up_update')->nullable();
            $table->timestamps();
        });
    }

    private function makeUser(string $name, string $role, int $pharmacyId): User
    {
        $user = User::create([
            'name' => $name,
            'username' => strtolower(str_replace(' ', '_', $name)),
            'pharmacy_id' => $pharmacyId,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function seedInvoice(
        int $id,
        int $receivingId,
        string $createdAt,
        string $payment,
        string $ppn,
        float $rawPrice,
        float $qty,
        float $discount = 0,
        ?int $batchesId = 100
    ): void {
        $invoiceDate = substr($createdAt, 0, 10);

        DB::table('receiving_details')->insert([
            'id' => $id,
            'receiving_details_code' => 'NT-' . $id,
            'receiving_id' => $receivingId,
            'creditor_code' => 'SUP-01',
            'invoice_number' => 'INV-' . $id,
            'invoice_date' => $invoiceDate,
            'invoice_payment' => $payment,
            'invoice_ppn' => $ppn,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $lineNet = $rawPrice * $qty * (1 - ($discount / 100));

        DB::table('receiving_items')->insert([
            'id' => $id,
            'receiving_details_id' => $id,
            'order_items_id' => 1,
            'batches_id' => $batchesId,
            'qty_received' => $qty,
            'qty' => $qty,
            'raw_price' => $rawPrice,
            'discount' => $discount,
            'extra_discount' => 0,
            'total' => $lineNet,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    public function test_branch_cashier_dashboard_shows_today_month_and_accumulated_posted_purchases(): void
    {
        $user = $this->makeUser('Kasir Cabang', 'Kasir', 2);

        DB::table('receiving')->insert([
            ['id' => 1, 'pharmacy_id' => 2, 'code' => 'RCV-2', 'date' => '2026-12-10'],
            ['id' => 2, 'pharmacy_id' => 3, 'code' => 'RCV-3', 'date' => '2026-12-10'],
        ]);

        // Hari ini (10 Dec 2026):
        // 1) KREDIT EXCLUDE dengan 2 item dalam 1 faktur:
        //    Item A: 2 * 100.000 * 0.9 = 180.000 + Item B: 1 * 20.000 = 20.000 -> DPP 200.000 + PPN 22.000 = 222.000
        $this->seedInvoice(1, 1, '2026-12-10 09:00:00', 'KREDIT', 'EXCLUDE', 100000, 2, 10, 101);
        DB::table('receiving_items')->insert([
            'id' => 101,
            'receiving_details_id' => 1,
            'order_items_id' => 1,
            'batches_id' => 110,
            'qty_received' => 1,
            'qty' => 1,
            'raw_price' => 20000,
            'discount' => 0,
            'extra_discount' => 0,
            'total' => 20000,
            'created_at' => '2026-12-10 09:00:00',
            'updated_at' => '2026-12-10 09:00:00',
        ]);
        // 2) KONSINYASI TANPA: 1 * 50.000 = 50.000 (total hari ini = 272.000, tetap 2 faktur distinct)
        $this->seedInvoice(2, 1, '2026-12-10 11:30:00', 'KONSINYASI', 'TANPA', 50000, 1, 0, 102);
        // 3) Draft item hari ini (batches_id = null) -> harus diabaikan
        $this->seedInvoice(3, 1, '2026-12-10 12:00:00', 'KREDIT', 'TANPA', 999000, 1, 0, null);
        // Bulan berjalan sebelum hari ini (03 Dec 2026): TUNAI = 300.000 (total bulan ini = 572.000)
        $this->seedInvoice(4, 1, '2026-12-03 14:00:00', 'TUNAI', 'TANPA', 300000, 1, 0, 103);
        // Bulan lalu (25 Nov 2026): KREDIT = 1.000.000 (masuk Total Akumulasi = 1.572.000)
        $this->seedInvoice(5, 1, '2026-11-25 16:00:00', 'KREDIT', 'TANPA', 1000000, 1, 0, 104);
        // Cabang lain hari ini -> harus diabaikan
        $this->seedInvoice(6, 2, '2026-12-10 09:30:00', 'KREDIT', 'TANPA', 750000, 1, 0, 105);

        $response = $this->actingAs($user)->get(route('home'));

        $response->assertOk()
            ->assertViewHas('today_orders_rp', 'Rp 272.000')
            ->assertViewHas('today_qty_orders', 2)
            ->assertViewHas('month_orders_rp', 'Rp 572.000')
            ->assertViewHas('total_orders_rp', 'Rp 1.572.000')
            ->assertViewMissing('total_reject_rp')
            ->assertSee('lg:grid-cols-4')
            ->assertSee('Penjualan Hari Ini')
            ->assertSee('Penjualan Bulan Ini (Dec 2026)')
            ->assertSee('Pembelian Hari Ini')
            ->assertSee('Rp 272.000')
            ->assertSee('2 Faktur')
            ->assertSee('Pembelian Bulan Ini (Dec 2026)')
            ->assertSee('Rp 572.000')
            ->assertSee('Total Akumulasi:')
            ->assertSee('Rp 1.572.000')
            ->assertDontSee('Total Pembelian')
            ->assertDontSee('Total Retur')
            ->assertDontSee('xl:grid-cols-5');
    }

    public function test_pmi_cashier_dashboard_aggregates_pmi_and_gudang_pmi_purchases(): void
    {
        $user = $this->makeUser('Kasir PMI', 'Kasir', 1);

        DB::table('receiving')->insert([
            ['id' => 1, 'pharmacy_id' => 1, 'code' => 'RCV-PMI', 'date' => '2026-12-10'],
            ['id' => 2, 'pharmacy_id' => 9, 'code' => 'RCV-GDG', 'date' => '2026-12-10'],
            ['id' => 3, 'pharmacy_id' => 2, 'code' => 'RCV-CBG', 'date' => '2026-12-10'],
        ]);

        // Hari ini di PMI (1) & Gudang PMI (9)
        $this->seedInvoice(1, 1, '2026-12-10 08:00:00', 'KREDIT', 'TANPA', 100000, 1, 0, 201);
        $this->seedInvoice(2, 2, '2026-12-10 09:00:00', 'KONSINYASI', 'TANPA', 250000, 1, 0, 202);
        // Awal bulan di Gudang PMI (9)
        $this->seedInvoice(3, 2, '2026-12-02 10:00:00', 'TUNAI', 'TANPA', 150000, 1, 0, 203);
        // Cabang 2 tidak ikut dihitung
        $this->seedInvoice(4, 3, '2026-12-10 09:30:00', 'KREDIT', 'TANPA', 500000, 1, 0, 204);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertViewHas('today_orders_rp', 'Rp 350.000')
            ->assertViewHas('today_qty_orders', 2)
            ->assertViewHas('month_orders_rp', 'Rp 500.000')
            ->assertViewHas('total_orders_rp', 'Rp 500.000');
    }

    public function test_online_cashier_dashboard_keeps_penjualan_only_without_pembelian_cards(): void
    {
        $user = $this->makeUser('Kasir Online', 'Online', 1);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Penjualan Hari Ini')
            ->assertSee('Penjualan Bulan Ini (Dec 2026)')
            ->assertSee('Total Transaksi')
            ->assertDontSee('Pembelian Hari Ini')
            ->assertDontSee('Pembelian Bulan Ini');
    }
}

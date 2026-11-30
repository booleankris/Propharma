<?php

namespace Tests\Unit;

use App\Http\Controllers\SuppliesController;
use App\Models\Batches;
use App\Models\ItemsLog;
use App\Models\Medicines;
use App\Models\Pharmacies;
use App\Models\User;
use App\Services\StockDataReportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StockDataReportServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::dropAllTables();

        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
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

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('shift_in')->nullable();
            $table->string('shift_out')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('shift_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->dateTime('clock_in')->nullable();
            $table->dateTime('clock_out')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->default('PCS');
            $table->double('raw_price')->default(0);
            $table->double('stock')->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('name');
            $table->date('expired_date')->nullable();
            $table->string('stock')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->unsignedBigInteger('source_pharmacy_id')->nullable();
            $table->unsignedBigInteger('destination_pharmacy_id')->nullable();
            $table->integer('status')->default(1);
            $table->boolean('is_request')->default(false);
            $table->integer('request_status')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transfer_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('source_batches_id')->nullable();
            $table->unsignedBigInteger('requested_medicine_id')->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('etalases_id')->nullable();
            $table->decimal('qty', 15, 3)->default(0);
            $table->decimal('original_qty', 15, 3)->nullable();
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

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->integer('status')->default(2);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id');
            $table->string('invoice_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->string('invoice_payment')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->double('quantity')->default(0);
            $table->integer('pack')->default(0);
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id');
            $table->unsignedBigInteger('order_items_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->double('qty_received')->default(0);
            $table->double('qty')->default(0);
            $table->double('total')->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Pharmacies::create(['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1]);
        Pharmacies::create(['id' => 2, 'name' => 'SAHABAT MULAWARMAN', 'status' => 1]);
        Pharmacies::create(['id' => 9, 'name' => 'GUDANG PMI', 'status' => 1]);
    }

    public function test_data_stok_includes_null_batch_rev_del_and_untracked_sales_while_excluding_internal_transfers(): void
    {
        $user = User::create(['id' => 92, 'name' => 'Kasir Mulawarman', 'pharmacy_id' => 2]);
        Auth::login($user);
        session(['active_pharmacy_id' => 2]);

        $med = Medicines::create([
            'code' => '023200467',
            'name' => '-NURSE CAP ONEMED @100',
            'unit' => 'PCS',
            'stock' => 0,
            'status' => 1,
        ]);

        $pmiBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 1,
            'name' => 'PMI-DEST',
            'expired_date' => '2030-11-01',
            'stock' => 0,
        ]);
        $opnBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 2,
            'name' => 'OPN-20301101',
            'expired_date' => '2030-11-01',
            'stock' => 0,
        ]);
        $buyBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 2,
            'name' => '0',
            'expired_date' => '2030-01-01',
            'stock' => 0,
        ]);

        // Transfer internal opname (src_null=1, dst_null=1, same pharmacy 2) TIDAK boleh dihitung MUTASI KELUAR
        $internalMtId = DB::table('medicine_transfers')->insertGetId([
            'code' => '2610MUT3920',
            'user_id' => $user->id,
            'source_pharmacy_id' => null,
            'destination_pharmacy_id' => null,
            'status' => 1,
            'is_request' => false,
            'created_at' => '2026-10-02 11:47:47',
            'updated_at' => '2026-10-02 11:47:47',
        ]);
        DB::table('medicine_transfer_items')->insert([
            'medicine_transfer_id' => $internalMtId,
            'batches_id' => $opnBatch->id,
            'source_batches_id' => $opnBatch->id,
            'source_type' => 'pelayanan',
            'qty' => 80,
            'original_qty' => null,
            'status' => 1,
            'created_at' => '2026-10-02 11:47:47',
            'updated_at' => '2026-10-02 11:47:47',
        ]);

        // Mutasi lintas cabang lama (dst_null=1, tapi src=2 -> dst=1) TETAP harus dihitung
        $legacyCrossMtId = DB::table('medicine_transfers')->insertGetId([
            'code' => '2610MUT9999',
            'user_id' => $user->id,
            'source_pharmacy_id' => null,
            'destination_pharmacy_id' => null,
            'status' => 1,
            'is_request' => false,
            'created_at' => '2026-10-08 10:00:00',
            'updated_at' => '2026-10-08 10:00:00',
        ]);
        DB::table('medicine_transfer_items')->insert([
            'medicine_transfer_id' => $legacyCrossMtId,
            'batches_id' => $pmiBatch->id,
            'source_batches_id' => $opnBatch->id,
            'source_type' => 'pelayanan',
            'qty' => 25,
            'original_qty' => 25,
            'status' => 1,
            'created_at' => '2026-10-08 10:00:00',
            'updated_at' => '2026-10-08 10:00:00',
        ]);

        ItemsLog::create([
            'transaction_code' => 'SO-26104023',
            'code' => '2610LOG-0001',
            'type' => 'SO-SALDO-AWAL',
            'medicine_id' => $med->id,
            'qty' => 0,
            'qty_before' => 209,
            'qty_after' => 209,
            'total' => '0',
            'date' => '2026-09-26 23:59:59',
            'status' => 5,
            'batches_id' => $opnBatch->id,
            'user_id' => $user->id,
        ]);
        ItemsLog::create([
            'transaction_code' => 'REV-ADD-5014',
            'code' => '2610LOG-0002',
            'type' => 'RV',
            'medicine_id' => $med->id,
            'qty' => 300,
            'qty_before' => 0,
            'qty_after' => 300,
            'total' => '120000',
            'date' => '2026-10-05 22:20:00',
            'status' => 8,
            'batches_id' => $buyBatch->id,
            'user_id' => $user->id,
        ]);
        // REV-DEL dengan batches_id = NULL (-100) harus mengurangi qty_orders menjadi 200 (+100 OR = 300)
        ItemsLog::create([
            'transaction_code' => 'REV-DEL-5013',
            'code' => '2610LOG-0003',
            'type' => 'RV',
            'medicine_id' => $med->id,
            'qty' => -100,
            'qty_before' => 300,
            'qty_after' => 200,
            'total' => '0',
            'date' => '2026-10-05 22:20:12',
            'status' => 9,
            'batches_id' => null,
            'user_id' => $user->id,
        ]);
        ItemsLog::create([
            'transaction_code' => '2610RE0813',
            'code' => '2610LOG-0004',
            'type' => 'OR',
            'medicine_id' => $med->id,
            'qty' => 100,
            'qty_before' => 0,
            'qty_after' => 100,
            'total' => '58000',
            'date' => '2026-10-16 16:30:20',
            'status' => 2,
            'batches_id' => $buyBatch->id,
            'user_id' => $user->id,
        ]);
        // Penjualan reguler (400) + untracked batches_id = NULL (4) = 404
        ItemsLog::create([
            'transaction_code' => 'POS-REG-1',
            'code' => '2610LOG-0005',
            'type' => 'UP',
            'medicine_id' => $med->id,
            'qty' => 400,
            'qty_before' => 509,
            'qty_after' => 109,
            'total' => '100000',
            'date' => '2026-10-20 10:00:00',
            'status' => 1,
            'batches_id' => $buyBatch->id,
            'user_id' => $user->id,
        ]);
        ItemsLog::create([
            'transaction_code' => 'POS-UNT-2',
            'code' => '2610LOG-0006',
            'type' => 'UP',
            'medicine_id' => $med->id,
            'qty' => 4,
            'qty_before' => 109,
            'qty_after' => 105,
            'total' => '4000',
            'date' => '2026-10-21 10:00:00',
            'status' => 1,
            'batches_id' => null,
            'user_id' => $user->id,
        ]);

        $metrics = app(StockDataReportService::class)->computeMetrics([$med->id], 2)[$med->id];

        $this->assertSame(209, $metrics['qty_start']);
        $this->assertSame(300, $metrics['qty_orders']); // 300 + 100 - 100 (REV-DEL null batch ikut terhitung!)
        $this->assertSame(404, $metrics['qty_sales']);  // 400 + 4 (untracked null batch ikut terhitung!)
        $this->assertSame(25, $metrics['qty_transferred']); // hanya 2610MUT9999 (25), 2610MUT3920 (80) tidak ikut!
        $this->assertSame(25, $metrics['qty_transferred_branch']);
        $this->assertSame(80, $metrics['qty_counter']); // etalase aktif di opnBatch
        $this->assertSame(80, $metrics['qty_now']);

        // Modal Riwayat Mutasi di SuppliesController harus sama persis dengan qty_transferred (25, bukan 105)
        $historyRes = app(SuppliesController::class)
            ->stockDataMutationHistory($med->id, Request::create('/stock-data/mutations/' . $med->id, 'GET'))
            ->getData(true);

        $this->assertTrue($historyRes['success']);
        $this->assertSame(25, (int) $historyRes['total_qty']);
        $this->assertCount(1, $historyRes['logs']);
        $this->assertSame('2610MUT9999', $historyRes['logs'][0]['transfer_code']);
        $this->assertSame('Pelayanan (PMI)', $historyRes['logs'][0]['formatted_destination']);
    }

    public function test_warehouse_mode_keeps_legacy_pmi_transfers_excludes_returns_and_includes_null_batch_rev_del(): void
    {
        $user = User::create(['id' => 48, 'name' => 'GUSTI', 'pharmacy_id' => 9]);
        Auth::login($user);
        session(['active_pharmacy_id' => 9]);

        $med = Medicines::create([
            'code' => '041700022',
            'name' => '-MY BABY WIPES',
            'unit' => 'PCS',
            'stock' => 118,
            'status' => 1,
        ]);

        $whBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'WH-01',
            'expired_date' => '2028-01-01',
            'stock' => 98,
        ]);
        $pmiBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 1,
            'name' => 'PMI-01',
            'expired_date' => '2028-01-01',
            'stock' => 0,
        ]);

        // Legacy Gudang(9) -> PMI(1) dengan dst_pharmacy_id = NULL harus masuk qty_transferred_pmi
        $whToPmiMt = DB::table('medicine_transfers')->insertGetId([
            'code' => '2608MUT0226',
            'user_id' => $user->id,
            'source_pharmacy_id' => null,
            'destination_pharmacy_id' => null,
            'status' => 1,
            'is_request' => false,
            'created_at' => '2026-10-18 10:00:00',
        ]);
        DB::table('medicine_transfer_items')->insert([
            'medicine_transfer_id' => $whToPmiMt,
            'batches_id' => $pmiBatch->id,
            'source_batches_id' => $whBatch->id,
            'source_type' => 'gudang',
            'qty' => 20,
            'original_qty' => 20,
            'status' => 1,
        ]);

        // Retur PMI(1) -> Gudang(9) dengan dst_pharmacy_id = NULL harus tetap dikecualikan
        $returToWhMt = DB::table('medicine_transfers')->insertGetId([
            'code' => '2610MUT-RET-WH',
            'user_id' => $user->id,
            'source_pharmacy_id' => null,
            'destination_pharmacy_id' => null,
            'status' => 1,
            'is_request' => false,
            'created_at' => '2026-10-19 10:00:00',
        ]);
        DB::table('medicine_transfer_items')->insert([
            'medicine_transfer_id' => $returToWhMt,
            'batches_id' => $whBatch->id,
            'source_batches_id' => $pmiBatch->id,
            'source_type' => 'pelayanan',
            'qty' => 5,
            'original_qty' => 5,
            'status' => 1,
        ]);

        ItemsLog::create([
            'transaction_code' => 'SO-261014030',
            'code' => '2610LOG-0001',
            'type' => 'SO-SALDO-AWAL',
            'medicine_id' => $med->id,
            'qty' => 0,
            'qty_before' => 100,
            'qty_after' => 100,
            'total' => '0',
            'date' => '2026-10-11 23:59:59',
            'status' => 5,
            'batches_id' => $whBatch->id,
            'user_id' => $user->id,
        ]);
        ItemsLog::create([
            'transaction_code' => '2610RE0900',
            'code' => '2610LOG-0002',
            'type' => 'OR',
            'medicine_id' => $med->id,
            'qty' => 30,
            'qty_before' => 100,
            'qty_after' => 130,
            'total' => '30000',
            'date' => '2026-10-14 10:00:00',
            'status' => 2,
            'batches_id' => $whBatch->id,
            'user_id' => $user->id,
        ]);
        ItemsLog::create([
            'transaction_code' => 'REV-DEL-6914',
            'code' => '2610LOG-0003',
            'type' => 'RV',
            'medicine_id' => $med->id,
            'qty' => -12,
            'qty_before' => 130,
            'qty_after' => 118,
            'total' => '0',
            'date' => '2026-10-15 21:28:10',
            'status' => 9,
            'batches_id' => null,
            'user_id' => $user->id,
        ]);
        ItemsLog::create([
            'transaction_code' => '2608MUT0226',
            'code' => '2610LOG-0004',
            'type' => 'MU',
            'medicine_id' => $med->id,
            'qty' => 20,
            'qty_before' => 118,
            'qty_after' => 98,
            'total' => '0',
            'date' => '2026-10-18 10:00:00',
            'status' => 7,
            'batches_id' => $whBatch->id,
            'user_id' => $user->id,
        ]);
        ItemsLog::create([
            'transaction_code' => '2608MUT0226',
            'code' => '2610LOG-0005',
            'type' => 'MU',
            'medicine_id' => $med->id,
            'qty' => 20,
            'qty_before' => 0,
            'qty_after' => 20,
            'total' => '0',
            'date' => '2026-10-18 10:00:00',
            'status' => 7,
            'batches_id' => $pmiBatch->id,
            'user_id' => $user->id,
        ]);

        $metrics = app(StockDataReportService::class)->computeMetrics([$med->id], 9)[$med->id];

        $this->assertSame(100, $metrics['qty_start']);
        $this->assertSame(18, $metrics['qty_orders']); // 30 - 12 (REV-DEL-6914)
        $this->assertSame(20, $metrics['qty_transferred_pmi']);
        $this->assertSame(0, $metrics['qty_transferred_branch']);
        $this->assertSame(20, $metrics['qty_transferred']);
    }
}

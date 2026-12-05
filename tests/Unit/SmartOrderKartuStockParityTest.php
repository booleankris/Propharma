<?php

namespace Tests\Unit;

use App\Exports\Export\OrdersExport as ExportOrdersExport;
use App\Http\Controllers\Orders\OrdersController;
use App\Models\Batches;
use App\Models\Creditor;
use App\Models\MedicineCart;
use App\Models\Medicines;
use App\Models\MedicineTransactions;
use App\Models\MedicineTransferItems;
use App\Models\Order;
use App\Models\OrderItems;
use App\Models\Pharmacies;
use App\Models\User;
use App\Services\StockLedgerService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SmartOrderKartuStockParityTest extends TestCase
{
    private User $branchUser;
    private User $hoUser;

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
            $table->string('name');
            $table->string('username')->nullable();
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

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->default('BTL');
            $table->string('packaging')->default('BTL');
            $table->integer('content')->default(1);
            $table->double('stock')->default(0);
            $table->double('raw_price')->default(10000);
            $table->integer('minimal_stock')->default(0);
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->unsignedBigInteger('creditors_id')->nullable();
            $table->text('notes')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_creditors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id');
            $table->string('creditor_code');
            $table->double('discount')->default(0);
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('pharmacy_id');
            $table->string('name');
            $table->date('expired_date')->nullable();
            $table->double('stock')->default(0);
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transfer_id')->nullable();
            $table->unsignedBigInteger('batches_id');
            $table->unsignedBigInteger('etalases_id')->nullable();
            $table->string('source_type')->nullable();
            $table->double('qty')->default(0);
            $table->double('original_qty')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('code');
            $table->string('date')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('medicine_id');
            $table->string('order_items_code')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('branch_creditor_code')->nullable();
            $table->unsignedBigInteger('creditor_updated_by')->nullable();
            $table->string('creditor_set_by_role')->nullable();
            $table->timestamp('creditor_updated_at')->nullable();
            $table->boolean('pack')->default(false);
            $table->double('price')->default(0);
            $table->double('quantity')->default(0);
            $table->double('total')->default(0);
            $table->text('note')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id');
            $table->string('transaction_code')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_cart', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('medicine_id');
            $table->double('quantity')->default(0);
            $table->timestamps();
        });

        Pharmacies::create(['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1]);
        Pharmacies::create(['id' => 2, 'name' => 'SAHABAT MULAWARMAN', 'status' => 1]);
        Pharmacies::create(['id' => 9, 'name' => 'GUDANG PMI', 'status' => 1]);

        $kasirRoleId = DB::table('roles')->insertGetId([
            'name' => 'Kasir',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $hoRoleId = DB::table('roles')->insertGetId([
            'name' => 'HO',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->branchUser = User::create([
            'name' => 'Kasir Mulawarman',
            'username' => 'kasir_mlw',
            'password' => 'secret',
            'pharmacy_id' => 2,
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => $kasirRoleId,
            'model_type' => User::class,
            'model_id' => $this->branchUser->id,
        ]);

        $this->hoUser = User::create([
            'name' => 'Admin HO',
            'username' => 'admin_ho',
            'password' => 'secret',
            'pharmacy_id' => 1,
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => $hoRoleId,
            'model_type' => User::class,
            'model_id' => $this->hoUser->id,
        ]);

        Creditor::create(['code' => 'PBF-1', 'name' => 'PT PBF SATU']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        session()->forget('ho_pharmacy_id');
        parent::tearDown();
    }

    public function test_branch_smart_order_and_order_exports_match_kartu_stock_even_when_branch_batch_stock_is_negative(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 0, 0));

        // Reproduksi persis kasus production:
        // Kartu Stock cabang (Mulawarman, id=2): AWAL 4 + BELI 4 - RT BELI 4 - JUAL 1 => STOK ETALASE = 3, SALDO = 3
        // Retur beli sebelumnya juga mengurangi batches.stock menjadi -4 di batch cabang.
        $med = Medicines::create([
            'code' => '052400015',
            'name' => '-NATURES PRIDE GINKO BILOBA 40MG @30',
            'unit' => 'BTL',
            'packaging' => 'BTL',
            'content' => 1,
            'minimal_stock' => 0,
            'raw_price' => 100000,
        ]);

        $branchBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 2,
            'name' => 'NP-BATCH-01',
            'stock' => -4,
            'status' => 0,
        ]);

        MedicineTransferItems::create([
            'batches_id' => $branchBatch->id,
            'etalases_id' => 1,
            'qty' => 3,
            'original_qty' => 7,
            'status' => 1,
        ]);

        // Baris retur_gudang wajib diabaikan sama seperti Kartu Stock
        MedicineTransferItems::create([
            'batches_id' => $branchBatch->id,
            'etalases_id' => 1,
            'source_type' => 'retur_gudang',
            'qty' => 99,
            'status' => 1,
        ]);

        // Penjualan cabang kemarin (1 pcs)
        $trx = MedicineTransactions::create([
            'pharmacy_id' => 2,
            'transaction_code' => 'TRX-MLW-01',
            'status' => 1,
            'created_at' => Carbon::create(2026, 12, 4, 15, 0, 0),
            'updated_at' => Carbon::create(2026, 12, 4, 15, 0, 0),
        ]);
        MedicineCart::create([
            'transaction_id' => $trx->id,
            'medicine_id' => $med->id,
            'quantity' => 1,
        ]);

        $branchOrder = Order::create([
            'pharmacy_id' => 2,
            'user_id' => $this->branchUser->id,
            'code' => '2612OI0001',
            'date' => '05/12/2026',
            'status' => 0,
        ]);

        $this->actingAs($this->branchUser);

        $ledgerStock = app(StockLedgerService::class)->calculateRealtimeStock($med->id, 2, 'total');
        $this->assertSame(3, $ledgerStock);

        $controller = app(OrdersController::class);

        foreach (['name_asc', 'stock_asc', 'sold_desc_stock_asc'] as $sortMode) {
            $res = $controller->smartMedicines(new Request([
                'order_id' => $branchOrder->id,
                'date_from' => '2026-12-04',
                'date_to' => '2026-12-04',
                'sort' => $sortMode,
            ]))->getData(true);

            $this->assertCount(1, $res['data']);
            $this->assertSame(3, (int) $res['data'][0]['stocks'], "Sort {$sortMode} must match Kartu Stock (3), not -1");
            $this->assertSame(1, (int) $res['data'][0]['total_sold']);
        }

        // Verifikasi juga ketika user HO/admin membuka BPBA milik cabang tanpa switch session ho_pharmacy_id
        $this->actingAs($this->hoUser);
        $resHoOpeningBranchOrder = $controller->smartMedicines(new Request([
            'order_id' => $branchOrder->id,
            'date_from' => '2026-12-04',
            'date_to' => '2026-12-04',
        ]))->getData(true);

        $this->assertCount(1, $resHoOpeningBranchOrder['data']);
        $this->assertSame(3, (int) $resHoOpeningBranchOrder['data'][0]['stocks']);
        $this->assertSame(1, (int) $resHoOpeningBranchOrder['data'][0]['total_sold']);

        // Tambahkan item ke order cabang -> verifikasi OrderItems() dan Export OrdersExport menampilkan sisa = 3
        OrderItems::create([
            'order_id' => $branchOrder->id,
            'medicine_id' => $med->id,
            'order_items_code' => 'SP-MLW-01',
            'creditor_code' => 'PBF-1',
            'pack' => false,
            'price' => 100000,
            'quantity' => 2,
            'total' => 200000,
            'status' => 0,
        ]);

        $orderItemsPayload = $controller->OrderItems(new Request([
            'order_id' => $branchOrder->id,
        ]))->getData(true);
        $this->assertSame(3, (int) $orderItemsPayload['data'][0]['medicines']['stock']);

        $excelRows = (new ExportOrdersExport($branchOrder->id))->array();
        $dataRow = collect($excelRows)->first(fn($r) => isset($r[1]) && $r[1] === '-NATURES PRIDE GINKO BILOBA 40MG @30');
        $this->assertNotNull($dataRow);
        $this->assertSame(3, (int) $dataRow[8]);
    }

    public function test_warehouse_smart_order_and_order_exports_combine_warehouse_storage_and_pmi_counter_stock(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 0, 0));

        $med = Medicines::create([
            'code' => 'MED-PMI-1',
            'name' => 'PARACETAMOL 500 MG',
            'unit' => 'TAB',
            'packaging' => 'BOX',
            'content' => 10,
            'minimal_stock' => 5,
            'raw_price' => 1000,
        ]);

        // Gudang PMI (id=9) punya stok 20 di batches
        Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'GUD-01',
            'stock' => 20,
            'status' => 0,
        ]);

        // Pelayanan PMI (id=1) punya stok etalase 5 (dan baris retur_gudang 50 harus diabaikan)
        $pmiBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 1,
            'name' => 'PMI-01',
            'stock' => 99,
            'status' => 0,
        ]);
        MedicineTransferItems::create([
            'batches_id' => $pmiBatch->id,
            'etalases_id' => 1,
            'qty' => 5,
            'status' => 1,
        ]);
        MedicineTransferItems::create([
            'batches_id' => $pmiBatch->id,
            'etalases_id' => 1,
            'source_type' => 'retur_gudang',
            'qty' => 50,
            'status' => 1,
        ]);

        // Cabang 2 stok tidak boleh ikut terhitung pada order Gudang PMI
        $otherBranchBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 2,
            'name' => 'MLW-01',
            'stock' => 100,
            'status' => 0,
        ]);
        MedicineTransferItems::create([
            'batches_id' => $otherBranchBatch->id,
            'etalases_id' => 1,
            'qty' => 100,
            'status' => 1,
        ]);

        $trxPmi = MedicineTransactions::create([
            'pharmacy_id' => 1,
            'transaction_code' => 'TRX-PMI-01',
            'status' => 1,
            'created_at' => Carbon::create(2026, 12, 4, 14, 0, 0),
            'updated_at' => Carbon::create(2026, 12, 4, 14, 0, 0),
        ]);
        MedicineCart::create([
            'transaction_id' => $trxPmi->id,
            'medicine_id' => $med->id,
            'quantity' => 3,
        ]);

        $warehouseOrder = Order::create([
            'pharmacy_id' => 9,
            'user_id' => $this->hoUser->id,
            'code' => '2612OI0099',
            'date' => '05/12/2026',
            'status' => 0,
        ]);

        $this->actingAs($this->hoUser);

        $ledgerStock = app(StockLedgerService::class)->calculateRealtimeStock($med->id, 9, 'total');
        $this->assertSame(25, $ledgerStock);

        $controller = app(OrdersController::class);
        $res = $controller->smartMedicines(new Request([
            'order_id' => $warehouseOrder->id,
            'date_from' => '2026-12-04',
            'date_to' => '2026-12-04',
            'sort' => 'stock_asc',
        ]))->getData(true);

        $this->assertCount(1, $res['data']);
        $this->assertSame(25, (int) $res['data'][0]['stocks']);

        OrderItems::create([
            'order_id' => $warehouseOrder->id,
            'medicine_id' => $med->id,
            'order_items_code' => 'SP-PMI-01',
            'creditor_code' => 'PBF-1',
            'pack' => false,
            'price' => 1000,
            'quantity' => 10,
            'total' => 10000,
            'status' => 0,
        ]);

        $orderItemsPayload = $controller->OrderItems(new Request([
            'order_id' => $warehouseOrder->id,
        ]))->getData(true);
        $this->assertSame(25, (int) $orderItemsPayload['data'][0]['medicines']['stock']);

        $excelRows = (new ExportOrdersExport($warehouseOrder->id))->array();
        $dataRow = collect($excelRows)->first(fn($r) => isset($r[1]) && $r[1] === 'PARACETAMOL 500 MG');
        $this->assertNotNull($dataRow);
        $this->assertSame(25, (int) $dataRow[8]);
    }
}

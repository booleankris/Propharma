<?php

namespace Tests\Unit;

use App\Exports\Orders\SmartOrderExport;
use App\Exports\Orders\SmartOrderRecapExport;
use App\Http\Controllers\Orders\OrdersController;
use App\Models\Batches;
use App\Models\MedicineCart;
use App\Models\Medicines;
use App\Models\MedicineTransactions;
use App\Models\MedicineTransferItems;
use App\Models\Order;
use App\Models\Pharmacies;
use App\Models\User;
use App\Services\StockDataReportService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SmartOrderSplitStockTest extends TestCase
{
    private User $hoUser;
    private User $branchUser;

    protected function setUp(): void
    {
        parent::setUp();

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

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->default('TAB');
            $table->string('packaging')->default('BOX');
            $table->integer('content')->default(10);
            $table->double('stock')->default(0);
            $table->double('raw_price')->default(10000);
            $table->integer('minimal_stock')->default(5);
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->integer('status')->default(1);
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

        Schema::create('medicine_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('source_pharmacy_id')->nullable();
            $table->unsignedBigInteger('destination_pharmacy_id')->nullable();
            $table->boolean('is_request')->nullable();
            $table->integer('request_status')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transfer_id')->nullable();
            $table->unsignedBigInteger('source_batches_id')->nullable();
            $table->unsignedBigInteger('batches_id');
            $table->unsignedBigInteger('requested_medicine_id')->nullable();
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
            $table->double('price')->default(0);
            $table->double('quantity')->default(0);
            $table->double('total')->default(0);
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id');
            $table->date('invoice_date')->nullable();
            $table->string('invoice_payment')->nullable();
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id');
            $table->unsignedBigInteger('order_items_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->timestamps();
        });

        Schema::create('items_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('type')->nullable();
            $table->integer('status')->default(1);
            $table->string('date')->nullable();
            $table->double('qty')->default(0);
            $table->double('qty_before')->default(0);
            $table->double('qty_after')->default(0);
            $table->string('total')->nullable();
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

        $hoRoleId = DB::table('roles')->insertGetId(['name' => 'HO', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        $kasirRoleId = DB::table('roles')->insertGetId(['name' => 'Kasir', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

        $this->hoUser = User::create(['name' => 'HO PMI', 'username' => 'ho_pmi', 'password' => 'secret', 'pharmacy_id' => 1]);
        DB::table('model_has_roles')->insert(['role_id' => $hoRoleId, 'model_type' => User::class, 'model_id' => $this->hoUser->id]);

        $this->branchUser = User::create(['name' => 'Kasir MLW', 'username' => 'kasir_mlw', 'password' => 'secret', 'pharmacy_id' => 2]);
        DB::table('model_has_roles')->insert(['role_id' => $kasirRoleId, 'model_type' => User::class, 'model_id' => $this->branchUser->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        session()->forget('ho_pharmacy_id');
        parent::tearDown();
    }

    public function test_pmi_smart_order_splits_warehouse_and_counter_stock_and_sum_matches_data_stok(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 11, 30, 0));

        $med = Medicines::create([
            'code' => 'OBT-PMI-01',
            'name' => 'PARACETAMOL 500 MG',
            'unit' => 'TAB',
            'packaging' => 'BOX',
            'content' => 10,
            'minimal_stock' => 5,
            'raw_price' => 1000,
        ]);

        // Gudang PMI (9): batch +20 & batch minus -3 -> netto Gudang = 17
        Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'GUD-POS', 'stock' => 20, 'status' => 0]);
        Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'GUD-NEG', 'stock' => -3, 'status' => 0]);

        // Pelayanan PMI (1): etalase +5, minus -2, dan retur_gudang +50 -> netto Etalase = 3
        $pmiBatch = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 1, 'name' => 'PMI-01', 'stock' => 99, 'status' => 0]);
        MedicineTransferItems::create(['batches_id' => $pmiBatch->id, 'etalases_id' => 1, 'qty' => 5, 'status' => 1]);
        MedicineTransferItems::create(['batches_id' => $pmiBatch->id, 'etalases_id' => 1, 'qty' => -2, 'status' => 1]);
        MedicineTransferItems::create(['batches_id' => $pmiBatch->id, 'etalases_id' => 1, 'source_type' => 'retur_gudang', 'qty' => 50, 'status' => 1]);

        // Cabang 2 stok tidak boleh ikut ke PMI
        $branchBatch = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 2, 'name' => 'MLW-01', 'stock' => 100, 'status' => 0]);
        MedicineTransferItems::create(['batches_id' => $branchBatch->id, 'etalases_id' => 1, 'qty' => 100, 'status' => 1]);

        $trx = new MedicineTransactions([
            'pharmacy_id' => 1,
            'transaction_code' => 'TRX-PMI-01',
            'status' => 1,
        ]);
        $trx->created_at = Carbon::create(2026, 12, 11, 14, 0, 0);
        $trx->updated_at = Carbon::create(2026, 12, 11, 14, 0, 0);
        $trx->save();

        MedicineCart::create(['transaction_id' => $trx->id, 'medicine_id' => $med->id, 'quantity' => 3]);

        $warehouseOrder = Order::create([
            'pharmacy_id' => 9,
            'user_id' => $this->hoUser->id,
            'code' => '2612OI0099',
            'date' => '12/12/2026',
            'status' => 0,
        ]);

        $this->actingAs($this->hoUser);

        // 1. Verifikasi Data Stok & Kartu Stok sama-sama netto
        $dataStok = app(StockDataReportService::class)->computeMetrics([$med->id], 9);
        $this->assertSame(17, $dataStok[$med->id]['qty_storage']);
        $this->assertSame(3, $dataStok[$med->id]['qty_counter']);
        $this->assertSame(20, $dataStok[$med->id]['qty_now']);
        $this->assertSame(20, app(\App\Services\StockLedgerService::class)->calculateRealtimeStock($med->id, 9, 'total'));

        // 2. Verifikasi Smart Order JSON API memisah Stok Gudang & Stok Pelayanan dan jumlahnya sama dengan Data Stok & Kartu Stok
        $controller = app(OrdersController::class);
        $smartJson = $controller->smartMedicines(new Request([
            'order_id' => $warehouseOrder->id,
            'date_from' => '2026-12-11',
            'date_to' => '2026-12-11',
            'sort' => 'stock_asc',
        ]))->getData(true);

        $this->assertTrue($smartJson['is_warehouse']);
        $this->assertCount(1, $smartJson['data']);
        $item = $smartJson['data'][0];
        $this->assertTrue($item['is_warehouse']);
        $this->assertSame(17, (int) $item['storage_stock']);
        $this->assertSame(3, (int) $item['counter_stock']);
        $this->assertSame($dataStok[$med->id]['qty_now'], $item['storage_stock'] + $item['counter_stock']);

        // 3. Verifikasi Export Harian Smart Order memisah kolom Stok Gudang & Stok Pelayanan
        $dailyExport = new SmartOrderExport(
            [array_merge($item, ['factory_name' => '-'])],
            ['is_warehouse' => true, 'date_from' => '2026-12-11', 'date_to' => '2026-12-11']
        );
        $dailyRows = $dailyExport->array();
        $this->assertSame('Stok Gudang', $dailyRows[5][7]);
        $this->assertSame('Stok Pelayanan', $dailyRows[5][8]);
        $this->assertSame(17, $dailyRows[6][7]);
        $this->assertSame(3, $dailyRows[6][8]);
        $this->assertSame(17, $dailyRows[7][7]);
        $this->assertSame(3, $dailyRows[7][8]);

        // 4. Verifikasi Export Rekap Smart Order memisah kolom Stok Gudang & Stok Pelayanan
        $recapExport = new SmartOrderRecapExport(
            [array_merge($item, ['factory_name' => '-'])],
            ['is_warehouse' => true, 'date_from' => '2026-12-11', 'date_to' => '2026-12-11']
        );
        $recapRows = $recapExport->array();
        $this->assertSame('Stok Gudang', $recapRows[5][6]);
        $this->assertSame('Stok Pelayanan', $recapRows[5][7]);
        $this->assertSame(17, $recapRows[6][6]);
        $this->assertSame(3, $recapRows[6][7]);
        $this->assertSame(17, $recapRows[7][6]);
        $this->assertSame(3, $recapRows[7][7]);

        // Verifikasi juga StockDataReportService helper yang dipakai exportSmartOrderRecap menghasilkan split map yang persis sama
        $recapMaps = app(StockDataReportService::class)->getSplitStockMaps([$med->id], 9, false, true);
        $this->assertSame(17, (int) $recapMaps['storage'][$med->id]);
        $this->assertSame(3, (int) $recapMaps['counter'][$med->id]);
    }

    public function test_branch_smart_order_keeps_single_stock_column_matching_data_stok_positive_qty(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 11, 30, 0));

        $med = Medicines::create([
            'code' => 'OBT-MLW-01',
            'name' => 'BALSEM LANG 20G',
            'unit' => 'PCS',
            'packaging' => 'BOX',
            'content' => 1,
            'minimal_stock' => 2,
            'raw_price' => 7750,
        ]);

        $branchBatch = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 2, 'name' => 'MLW-01', 'stock' => -4, 'status' => 0]);
        MedicineTransferItems::create(['batches_id' => $branchBatch->id, 'etalases_id' => 1, 'qty' => 10, 'status' => 1]);
        MedicineTransferItems::create(['batches_id' => $branchBatch->id, 'etalases_id' => 1, 'qty' => -3, 'status' => 1]);

        $trx = new MedicineTransactions([
            'pharmacy_id' => 2,
            'transaction_code' => 'TRX-MLW-01',
            'status' => 1,
        ]);
        $trx->created_at = Carbon::create(2026, 12, 11, 15, 0, 0);
        $trx->updated_at = Carbon::create(2026, 12, 11, 15, 0, 0);
        $trx->save();

        MedicineCart::create(['transaction_id' => $trx->id, 'medicine_id' => $med->id, 'quantity' => 2]);

        $branchOrder = Order::create([
            'pharmacy_id' => 2,
            'user_id' => $this->branchUser->id,
            'code' => '2612OI0001',
            'date' => '12/12/2026',
            'status' => 0,
        ]);

        $this->actingAs($this->branchUser);

        $dataStok = app(StockDataReportService::class)->computeMetrics([$med->id], 2);
        $this->assertSame(0, $dataStok[$med->id]['qty_storage']);
        $this->assertSame(7, $dataStok[$med->id]['qty_counter']);
        $this->assertSame(7, $dataStok[$med->id]['qty_now']);
        $this->assertSame(7, app(\App\Services\StockLedgerService::class)->calculateRealtimeStock($med->id, 2, 'total'));

        $controller = app(OrdersController::class);
        $smartJson = $controller->smartMedicines(new Request([
            'order_id' => $branchOrder->id,
            'date_from' => '2026-12-11',
            'date_to' => '2026-12-11',
        ]))->getData(true);

        $this->assertFalse($smartJson['is_warehouse']);
        $this->assertCount(1, $smartJson['data']);
        $item = $smartJson['data'][0];
        $this->assertFalse($item['is_warehouse']);
        $this->assertSame(0, (int) $item['storage_stock']);
        $this->assertSame(7, (int) $item['counter_stock']);
        $this->assertSame($dataStok[$med->id]['qty_now'], (int) $item['stocks']);

        $dailyExport = new SmartOrderExport([$item], ['is_warehouse' => false]);
        $dailyRows = $dailyExport->array();
        $this->assertSame('Sisa Stok', $dailyRows[5][7]);
        $this->assertSame(7, $dailyRows[6][7]);

        $recapExport = new SmartOrderRecapExport([$item], ['is_warehouse' => false]);
        $recapRows = $recapExport->array();
        $this->assertSame('Sisa Stok', $recapRows[5][6]);
        $this->assertSame(7, $recapRows[6][6]);

        // Verifikasi kasus murni minus (-8) seperti KETOCONAZOLE CR 2% 10 G KF
        $negMed = Medicines::create([
            'code' => '000600216',
            'name' => 'KETOCONAZOLE CR 2% 10 G KF',
            'unit' => 'TUBE',
            'packaging' => 'BOX',
            'content' => 25,
            'minimal_stock' => 0,
            'raw_price' => 5000,
        ]);
        $negBatch = Batches::create(['medicine_id' => $negMed->id, 'pharmacy_id' => 2, 'name' => 'MINUS-AUTO', 'stock' => 0, 'status' => 0]);
        MedicineTransferItems::create(['batches_id' => $negBatch->id, 'etalases_id' => 1, 'qty' => -8, 'status' => 1]);
        MedicineCart::create(['transaction_id' => $trx->id, 'medicine_id' => $negMed->id, 'quantity' => 8]);

        $negDataStok = app(StockDataReportService::class)->computeMetrics([$negMed->id], 2);
        $this->assertSame(-8, $negDataStok[$negMed->id]['qty_now']);
        $this->assertSame(-8, app(\App\Services\StockLedgerService::class)->calculateRealtimeStock($negMed->id, 2, 'total'));

        $negSmart = $controller->smartMedicines(new Request([
            'order_id' => $branchOrder->id,
            'date_from' => '2026-12-11',
            'date_to' => '2026-12-11',
            'search' => 'KETOCONAZOLE',
        ]))->getData(true);
        $this->assertCount(1, $negSmart['data']);
        $this->assertSame(-8, (int) $negSmart['data'][0]['counter_stock']);
        $this->assertSame(-8, (int) $negSmart['data'][0]['stocks']);
    }

    public function test_order_blade_renders_split_stock_headers_for_pmi_and_single_header_for_branch(): void
    {
        $source = file_get_contents(resource_path('views/orders/order.blade.php'));
        $source = str_replace([
            "@extends('layouts.app')",
            "@section('title', 'Pembuatan Order')",
            "@section('title', 'Sales Data')",
            "@section('style')",
            "@section('content')",
            "@section('scripts')",
            '@endsection',
        ], '', $source);

        // Find any @section('title', ...) safely
        $source = preg_replace('/@section\([^\)]+\)/', '', $source);

        $baseData = [
            'order_code' => '2612OI0001',
            'order_id' => 1,
            'now' => '12/12/2026',
            'd_price' => 0,
            'd_ppn' => 0,
            'd_total' => 0,
            'otherDrafts' => collect(),
        ];

        $pmiHtml = Blade::render($source, array_merge($baseData, ['isWarehouseStockScope' => true]));
        $this->assertStringContainsString('>Stok Gudang</th>', $pmiHtml);
        $this->assertStringContainsString('>Stok Pelayanan</th>', $pmiHtml);
        $this->assertStringNotContainsString('>Sisa Stok</th>', $pmiHtml);
        $this->assertStringContainsString('let smartIsWarehouse = true;', $pmiHtml);

        $branchHtml = Blade::render($source, array_merge($baseData, ['isWarehouseStockScope' => false]));
        $this->assertStringContainsString('>Sisa Stok</th>', $branchHtml);
        $this->assertStringNotContainsString('>Stok Gudang</th>', $branchHtml);
        $this->assertStringContainsString('let smartIsWarehouse = false;', $branchHtml);
    }
}

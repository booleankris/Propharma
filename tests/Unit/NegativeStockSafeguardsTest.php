<?php

namespace Tests\Unit;

use App\Http\Controllers\Finance\PurchaseReturnController;
use App\Http\Controllers\StockRevisionController;
use App\Models\Batches;
use App\Models\MedicineTransferItems;
use App\Models\Medicines;
use App\Models\User;
use App\Services\NegativeStockService;
use App\Services\StockLedgerService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class NegativeStockSafeguardsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createSchema();

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT PMI'],
            ['id' => 2, 'name' => 'SAHABAT MIM'],
            ['id' => 9, 'name' => 'GUDANG PMI'],
        ]);
        DB::table('users')->insert([
            'id' => 1,
            'name' => 'Admin',
            'username' => 'admin',
            'pharmacy_id' => 9,
        ]);
        $this->actingAs(User::find(1));
    }

    protected function createSchema(): void
    {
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
            $table->string('name')->nullable();
            $table->string('username')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });
        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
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
            $table->string('ppn_type')->default('TANPA');
            $table->timestamps();
        });
        Schema::create('return_policies', function (Blueprint $table) {
            $table->id();
            $table->string('creditor_code')->nullable();
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->string('factory_name')->nullable();
            $table->integer('min_months_before_ed')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->string('code')->nullable();
            $table->string('barcode')->nullable();
            $table->string('name');
            $table->string('unit')->nullable();
            $table->string('packaging')->nullable();
            $table->string('content')->nullable();
            $table->decimal('raw_price', 15, 2)->default(0);
            $table->decimal('stock', 15, 3)->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });
        Schema::create('etalases', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('name')->nullable();
            $table->string('expired_date')->nullable();
            $table->decimal('stock', 15, 3)->default(0);
            $table->integer('status')->default(0);
            $table->timestamps();
        });
        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transfer_id')->nullable();
            $table->unsignedBigInteger('batches_id');
            $table->unsignedBigInteger('etalases_id')->nullable();
            $table->decimal('qty', 15, 3)->default(0);
            $table->decimal('original_qty', 15, 3)->nullable();
            $table->string('source_type')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });
        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->integer('status')->default(2);
            $table->timestamps();
        });
        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id');
            $table->string('creditor_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('invoice_date')->nullable();
            $table->string('invoice_ppn')->nullable();
            $table->timestamps();
        });
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->boolean('pack')->default(false);
            $table->timestamps();
        });
        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id');
            $table->unsignedBigInteger('order_items_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->string('batch')->nullable();
            $table->string('expired_date')->nullable();
            $table->decimal('qty_received', 15, 2)->default(0);
            $table->decimal('qty', 15, 2)->default(0);
            $table->decimal('raw_price', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('extra_discount', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->boolean('receipt_is_pack')->nullable();
            $table->integer('stock_unit_factor')->nullable();
            $table->timestamps();
        });
        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('invoice_date')->nullable();
            $table->string('received_date')->nullable();
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status')->default('dikonfirmasi');
            $table->string('status_date')->nullable();
            $table->string('confirmed_date')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_manual')->default(false);
            $table->timestamps();
        });
        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_return_id');
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->string('medicine_name')->nullable();
            $table->string('unit')->nullable();
            $table->string('retur_type')->default('unit');
            $table->integer('stock_unit_factor')->default(1);
            $table->string('batch_number')->nullable();
            $table->string('expired_date')->nullable();
            $table->decimal('qty', 15, 2)->default(0);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->string('status')->default('dikonfirmasi');
            $table->string('status_date')->nullable();
            $table->string('confirmed_date')->nullable();
            $table->boolean('stock_deducted')->default(true);
            $table->string('reason')->nullable();
            $table->string('pickup_date')->nullable();
            $table->string('deduction_note')->nullable();
            $table->timestamps();
        });
        Schema::create('items_log', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code')->nullable();
            $table->string('code')->nullable();
            $table->string('type')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->decimal('qty', 15, 3)->default(0);
            $table->decimal('qty_before', 15, 3)->default(0);
            $table->decimal('qty_after', 15, 3)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->string('date')->nullable();
            $table->integer('status')->default(4);
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
    }

    public function test_settle_negative_warehouse_stock_offsets_zero_sum_and_prioritizes_minus_auto(): void
    {
        $med = Medicines::create(['code' => '000200060', 'name' => 'INTERDOXIN KAPS 100 MG @20', 'unit' => 'KAPS', 'stock' => 16]);
        $minusAuto = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'MINUS-AUTO', 'expired_date' => '2029-01-01', 'stock' => -4]);
        $opnOld = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'OPN-20270101', 'expired_date' => '2027-01-01', 'stock' => 60]);
        $wrongReturnNeg = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'K0650002', 'expired_date' => '2027-01-31', 'stock' => -60]);
        $incoming = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'K065P001', 'expired_date' => '2028-01-31', 'stock' => 20]);

        // Unrelated branch negative batch must stay untouched
        $otherBranch = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 2, 'name' => 'BR-NEG', 'stock' => -5]);

        $settled = DB::transaction(function () use ($med, $incoming) {
            return app(StockLedgerService::class)->settleNegativeWarehouseStock($med->id, 9, $incoming, 20);
        });

        // MINUS-AUTO (-4) is settled, while unrelated real batch K0650002 (-60, ED 2027) is NOT eaten by new K065P001 (ED 2028)
        $this->assertSame(4.0, $settled);
        $this->assertSame(0.0, (float) $minusAuto->fresh()->stock);
        $this->assertSame(-60.0, (float) $wrongReturnNeg->fresh()->stock);
        $this->assertSame(60.0, (float) $opnOld->fresh()->stock);
        $this->assertSame(16.0, (float) $incoming->fresh()->stock);
        $this->assertSame(-5.0, (float) $otherBranch->fresh()->stock);

        // Same batch name arriving later DOES settle K0650002
        $sameBatchArriving = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'K0650002', 'expired_date' => '2027-01-31 00:00:00', 'stock' => 60]);
        $settledSame = DB::transaction(function () use ($med, $sameBatchArriving) {
            return app(StockLedgerService::class)->settleNegativeWarehouseStock($med->id, 9, $sameBatchArriving, 60);
        });
        $this->assertSame(60.0, $settledSame);
        $this->assertSame(0.0, (float) $wrongReturnNeg->fresh()->stock);
        $this->assertSame(0.0, (float) $sameBatchArriving->fresh()->stock);

        // Calling on non-warehouse pharmacy returns 0
        $this->assertSame(0.0, app(StockLedgerService::class)->settleNegativeWarehouseStock($med->id, 2, $incoming, 10));
    }

    public function test_negative_stock_service_classifies_safe_vs_deficit_and_rebalances_zero_sum(): void
    {
        $medSafe = Medicines::create(['code' => '000600107', 'name' => 'CHLORAMFECORT-H CR 10 G', 'unit' => 'TUBE']);
        $bNeg = Batches::create(['medicine_id' => $medSafe->id, 'pharmacy_id' => 9, 'name' => 'F51592J', 'expired_date' => '2027-06-01', 'stock' => -14]);
        $bPos = Batches::create(['medicine_id' => $medSafe->id, 'pharmacy_id' => 9, 'name' => 'OPN-20270801', 'expired_date' => '2027-08-01', 'stock' => 28]);

        $medDeficit = Medicines::create(['code' => '000600216', 'name' => 'KETOCONAZOLE CR 2% 10 G KF', 'unit' => 'TUBE']);
        $bDef = Batches::create(['medicine_id' => $medDeficit->id, 'pharmacy_id' => 2, 'name' => 'MINUS-AUTO', 'stock' => 0]);
        MedicineTransferItems::create(['batches_id' => $bDef->id, 'qty' => -8, 'status' => 1]);

        $service = app(NegativeStockService::class);
        $report = $service->getSummaryAndGroups(null, 'all', 'all', '');

        $this->assertSame(2, $report['summary']['total_groups']);
        $this->assertSame(1, $report['summary']['safe_groups']);
        $this->assertSame(1, $report['summary']['deficit_groups']);
        $this->assertSame(-22.0, (float) $report['summary']['total_negative_qty']);

        // Rebalancing deficit group must throw
        try {
            $service->rebalanceGroup('etalase', 2, $medDeficit->id);
            $this->fail('Expected RuntimeException for deficit group');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak dapat di-rebalance', $e->getMessage());
        }

        // Rebalance all safe only updates CHLORAMFECORT-H (total remains 14)
        $bulk = $service->rebalanceAllSafe(null, 'all');
        $this->assertSame(1, $bulk['processed_groups']);
        $this->assertSame(2, $bulk['updated_rows']);
        $this->assertSame(0.0, (float) $bNeg->fresh()->stock);
        $this->assertSame(14.0, (float) $bPos->fresh()->stock);

        // Deficit stays untouched
        $this->assertSame(-8.0, (float) MedicineTransferItems::where('batches_id', $bDef->id)->value('qty'));
    }

    public function test_purchase_return_invoice_items_and_search_return_positive_alternative_batches(): void
    {
        DB::table('creditors')->insert(['code' => 'SMF', 'name' => 'SEJAHTERA MULIA FARMA', 'ppn_type' => 'TANPA']);
        DB::table('factories')->insert(['id' => 1, 'name' => 'KIMIA FARMA']);

        $med = Medicines::create([
            'factory_id' => 1,
            'code' => '000600107',
            'name' => 'CHLORAMFECORT-H CR 10 G',
            'unit' => 'TUBE',
            'packaging' => 'BOX',
            'content' => 1,
            'raw_price' => 10000,
        ]);

        // Invoice batch has 0 stock, while OPN-20270801 has 28 stock
        $invBatch = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'F51592J', 'expired_date' => '2027-06-01', 'stock' => 0]);
        Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'OPN-20270801', 'expired_date' => '2027-08-01', 'stock' => 28]);

        // Branch outlet stock lives in medicine_transfer_items (not batches.stock)
        $branchBatch = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 2, 'name' => 'MIM-B1', 'expired_date' => '2027-09-01', 'stock' => 0]);
        MedicineTransferItems::create(['batches_id' => $branchBatch->id, 'qty' => 12, 'status' => 1]);

        $recId = DB::table('receiving')->insertGetId(['pharmacy_id' => 9, 'status' => 2]);
        $rdId = DB::table('receiving_details')->insertGetId([
            'receiving_id' => $recId,
            'creditor_code' => 'SMF',
            'invoice_number' => 'INV-001',
            'invoice_date' => '2026-12-01',
            'invoice_ppn' => 'TANPA',
        ]);
        DB::table('receiving_items')->insert([
            'receiving_details_id' => $rdId,
            'batches_id' => $invBatch->id,
            'batch' => 'F51592J',
            'expired_date' => '2027-06-01',
            'qty_received' => 14,
            'qty' => 14,
            'raw_price' => 10000,
            'total' => 140000,
        ]);

        $controller = app(PurchaseReturnController::class);
        $invoiceRes = $controller->getInvoiceItems($rdId)->getData(true);
        $this->assertCount(1, $invoiceRes['items']);
        $this->assertSame(0.0, (float) $invoiceRes['items'][0]['current_stock_unit']);
        $this->assertCount(1, $invoiceRes['items'][0]['available_batches']);
        $this->assertSame('OPN-20270801', $invoiceRes['items'][0]['available_batches'][0]['name']);
        $this->assertSame(28.0, (float) $invoiceRes['items'][0]['available_batches'][0]['stock']);

        // Branch searchMedicines returns transfer item positive batch MIM-B1 (12)
        DB::table('users')->where('id', 1)->update(['pharmacy_id' => 2]);
        $this->actingAs(User::find(1));
        $searchRes = $controller->searchMedicines(new Request(['query' => 'CHLORAMFECORT']))->getData(true);
        $this->assertCount(1, $searchRes);
        $this->assertCount(1, $searchRes[0]['available_batches']);
        $this->assertSame('MIM-B1', $searchRes[0]['available_batches'][0]['name']);
        $this->assertSame(12.0, (float) $searchRes[0]['available_batches'][0]['stock']);
    }

    public function test_negative_stock_controller_paginates_groups_and_clamps_page(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $med = Medicines::create([
                'code' => sprintf('NEG%03d', $i),
                'name' => sprintf('OBAT MINUS %02d', $i),
                'unit' => 'TAB',
            ]);
            Batches::create([
                'medicine_id' => $med->id,
                'pharmacy_id' => 9,
                'name' => 'B' . $i,
                'stock' => -$i,
            ]);
        }

        $controller = app(\App\Http\Controllers\NegativeStockController::class);
        $service = app(NegativeStockService::class);

        $reqPage2 = Request::create('/stock-negative', 'GET', ['per_page' => 10, 'page' => 2]);
        $this->app->instance('request', $reqPage2);
        $view2 = $controller->index($reqPage2, $service);
        $groups2 = $view2->getData()['groups'];

        $this->assertInstanceOf(\Illuminate\Pagination\LengthAwarePaginator::class, $groups2);
        $this->assertSame(12, $groups2->total());
        $this->assertSame(10, $groups2->perPage());
        $this->assertSame(2, $groups2->currentPage());
        $this->assertCount(2, $groups2->items());
        $this->assertSame(12, $view2->getData()['summary']['total_groups']);

        $reqOverflow = Request::create('/stock-negative', 'GET', ['per_page' => 10, 'page' => 99]);
        $this->app->instance('request', $reqOverflow);
        $viewOverflow = $controller->index($reqOverflow, $service);
        $this->assertSame(2, $viewOverflow->getData()['groups']->currentPage());
        $this->assertCount(2, $viewOverflow->getData()['groups']->items());
    }

    public function test_negative_stock_service_tags_wrong_batch_returns_and_ignores_cancelled_returns(): void
    {
        // 1. Wrong-batch return (total = 0 >= 0) -> is_return_wrong_batch = true
        $medWrong = Medicines::create(['code' => 'OSF01', 'name' => 'OSFIT PLATINUM TAB @30', 'unit' => 'TAB']);
        $bWrong = Batches::create(['medicine_id' => $medWrong->id, 'pharmacy_id' => 9, 'name' => 'TK0SNA53241', 'stock' => -60]);
        Batches::create(['medicine_id' => $medWrong->id, 'pharmacy_id' => 9, 'name' => 'OPN-20270701', 'stock' => 60]);

        $prWrong = DB::table('purchase_returns')->insertGetId([
            'return_no' => 'RET-2612/0047',
            'pharmacy_id' => 9,
            'invoice_number' => 'INV-047',
            'status' => 'dikonfirmasi',
        ]);
        DB::table('purchase_return_items')->insert([
            'purchase_return_id' => $prWrong,
            'medicine_id' => $medWrong->id,
            'batch_id' => $bWrong->id,
            'medicine_name' => $medWrong->name,
            'qty' => 2,
            'unit' => 'BOX',
            'status' => 'dikonfirmasi',
            'stock_deducted' => 1,
        ]);

        // 2. Deficit return (total = -10 < 0) -> has_return_deduction = true, is_return_wrong_batch = false
        $medDef = Medicines::create(['code' => 'DEF01', 'name' => 'OBAT RETUR KURANG', 'unit' => 'TAB']);
        $bDef = Batches::create(['medicine_id' => $medDef->id, 'pharmacy_id' => 9, 'name' => 'DEF-B1', 'stock' => -10]);
        $prDef = DB::table('purchase_returns')->insertGetId([
            'return_no' => 'RET-2612/0091',
            'pharmacy_id' => 9,
            'invoice_number' => 'INV-091',
            'status' => 'dikonfirmasi',
        ]);
        DB::table('purchase_return_items')->insert([
            'purchase_return_id' => $prDef,
            'medicine_id' => $medDef->id,
            'batch_id' => $bDef->id,
            'medicine_name' => $medDef->name,
            'qty' => 10,
            'unit' => 'TAB',
            'status' => 'dikonfirmasi',
            'stock_deducted' => 1,
        ]);

        // 3. Cancelled / barang_kembali_pmi return must NOT be flagged
        $medCancel = Medicines::create(['code' => 'CAN01', 'name' => 'OBAT BATAL RETUR', 'unit' => 'TAB']);
        $bCancel = Batches::create(['medicine_id' => $medCancel->id, 'pharmacy_id' => 9, 'name' => 'CAN-B1', 'stock' => -5]);
        Batches::create(['medicine_id' => $medCancel->id, 'pharmacy_id' => 9, 'name' => 'OPN-CAN', 'stock' => 5]);
        $prCancel = DB::table('purchase_returns')->insertGetId([
            'return_no' => 'RET-2612/0092',
            'pharmacy_id' => 9,
            'invoice_number' => 'INV-092',
            'status' => 'dibatalkan',
        ]);
        DB::table('purchase_return_items')->insert([
            'purchase_return_id' => $prCancel,
            'medicine_id' => $medCancel->id,
            'batch_id' => $bCancel->id,
            'medicine_name' => $medCancel->name,
            'qty' => 5,
            'unit' => 'TAB',
            'status' => 'barang_kembali_pmi',
            'stock_deducted' => 1,
        ]);

        // 4. Non-return safe group (e.g. sales MINUS-AUTO while OPN stock exists) -> other_safe_groups
        $medOtherSafe = Medicines::create(['code' => 'OTH01', 'name' => 'OBAT BEDA BATCH NON RETUR', 'unit' => 'TAB']);
        Batches::create(['medicine_id' => $medOtherSafe->id, 'pharmacy_id' => 9, 'name' => 'MINUS-AUTO', 'stock' => -4]);
        Batches::create(['medicine_id' => $medOtherSafe->id, 'pharmacy_id' => 9, 'name' => 'OPN-OTH', 'stock' => 10]);

        $service = app(NegativeStockService::class);
        $all = $service->getSummaryAndGroups([9], 'batches', 'all', '');
        $this->assertSame(4, $all['summary']['total_groups']);
        $this->assertSame(1, $all['summary']['return_wrong_batch_groups']);
        $this->assertSame(2, $all['summary']['other_safe_groups']);
        $this->assertSame(1, $all['summary']['deficit_groups']);
        $this->assertSame(2, $all['summary']['return_any_groups']);

        $onlyOtherSafe = $service->getSummaryAndGroups([9], 'batches', 'other_safe', 'OTH01');
        $this->assertCount(1, $onlyOtherSafe['groups']);
        $this->assertNotEmpty($onlyOtherSafe['groups'][0]['rebalance_preview']);
        $this->assertSame(-4.0, (float) $onlyOtherSafe['groups'][0]['rebalance_preview'][0]['old']);
        $this->assertSame(0.0, (float) $onlyOtherSafe['groups'][0]['rebalance_preview'][0]['new']);

        $onlyWrong = $service->getSummaryAndGroups([9], 'batches', 'return_wrong_batch', 'RET-2612/0047');
        $this->assertCount(1, $onlyWrong['groups']);
        $g = $onlyWrong['groups'][0];
        $this->assertSame('OSFIT PLATINUM TAB @30', $g['medicine_name']);
        $this->assertTrue($g['is_return_wrong_batch']);
        $this->assertTrue($g['has_return_deduction']);
        $this->assertSame('RET-2612/0047', $g['return_refs'][0]['return_no']);
        $this->assertCount(2, $g['rebalance_preview']);

        $negChip = collect($g['batches'])->firstWhere('batch_name', 'TK0SNA53241');
        $this->assertNotEmpty($negChip['return_refs']);

        $onlyDef = $service->getSummaryAndGroups([9], 'batches', 'return_any', 'RET-2612/0091');
        $this->assertCount(1, $onlyDef['groups']);
        $this->assertTrue($onlyDef['groups'][0]['has_return_deduction']);
        $this->assertFalse($onlyDef['groups'][0]['is_return_wrong_batch']);
    }

    public function test_settle_negative_counter_stock_protects_new_batch_from_unrelated_negative_real_batches(): void
    {
        $med = Medicines::create(['code' => 'CNT01', 'name' => 'INTERDOXIN KAPS 100 MG @20', 'unit' => 'KAPS']);
        $opnB = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 2, 'name' => 'OPN-20270101', 'expired_date' => '2027-01-01', 'stock' => 0]);
        $wrongB = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 2, 'name' => 'K0650002', 'expired_date' => '2027-01-31', 'stock' => 0]);
        $minusB = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 2, 'name' => 'MINUS-AUTO', 'stock' => 0]);
        $initB = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 2, 'name' => 'INITIAL_INSERT', 'stock' => 0]);
        $newB = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 2, 'name' => 'K065P001', 'expired_date' => '2028-01-31', 'stock' => 0]);

        MedicineTransferItems::create(['batches_id' => $opnB->id, 'qty' => 60, 'status' => 1]);
        $wrongMti = MedicineTransferItems::create(['batches_id' => $wrongB->id, 'qty' => -60, 'status' => 1]);
        $minusMti = MedicineTransferItems::create(['batches_id' => $minusB->id, 'qty' => -3, 'status' => 1]);
        $initMti = MedicineTransferItems::create(['batches_id' => $initB->id, 'qty' => -10, 'status' => 1]);
        $incomingMti = MedicineTransferItems::create(['batches_id' => $newB->id, 'qty' => 20, 'status' => 1]);

        $settled = DB::transaction(fn () => app(StockLedgerService::class)->settleNegativeCounterStock($med->id, 2, $incomingMti));

        // Only MINUS-AUTO (-3) is offset; wrong real batch K0650002 (-60) and INITIAL_INSERT (-10 alongside positive OPN) are NOT eaten
        $this->assertSame(3.0, $settled);
        $this->assertSame(0.0, (float) $minusMti->fresh()->qty);
        $this->assertSame(-60.0, (float) $wrongMti->fresh()->qty);
        $this->assertSame(-10.0, (float) $initMti->fresh()->qty);
        $this->assertSame(17.0, (float) $incomingMti->fresh()->qty);
        $this->assertSame(20.0, (float) $incomingMti->fresh()->original_qty);
    }

    public function test_purchase_return_store_blocks_empty_batch_when_positive_batch_exists_and_allows_switched_or_only_batch(): void
    {
        DB::table('creditors')->insert(['code' => 'PBF-ENS', 'name' => 'ENSEVAL', 'ppn_type' => 'TANPA']);
        $med = Medicines::create([
            'code' => '000200060',
            'name' => 'INTERDOXIN KAPS 100 MG @20',
            'unit' => 'KAPS',
            'packaging' => 'BOX',
            'content' => '20',
            'raw_price' => 100000,
            'stock' => 60,
        ]);

        $emptyBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'K0650002',
            'expired_date' => '2027-01-31',
            'stock' => 0,
        ]);
        $opnBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'OPN-20270101',
            'expired_date' => '2027-01-01',
            'stock' => 60,
        ]);

        $controller = app(PurchaseReturnController::class);

        $blockedReq = Request::create('/finance/purchase-returns', 'POST', [
            'invoice_number' => 'INV-ENS-01',
            'creditor_code' => 'PBF-ENS',
            'source' => 'manual',
            'items' => [[
                'medicine_id' => $med->id,
                'batch_id' => $emptyBatch->id,
                'batch_number' => $emptyBatch->name,
                'medicine_name' => $med->name,
                'unit' => 'BOX',
                'retur_type' => 'packaging',
                'stock_unit_factor' => 20,
                'qty' => 3,
                'unit_price' => 100000,
            ]],
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);

        $blockedResp = $controller->store($blockedReq);
        $this->assertSame(422, $blockedResp->getStatusCode());
        $this->assertStringContainsString('OPN-20270101', $blockedResp->getData(true)['message']);
        $this->assertSame(0.0, (float) $emptyBatch->fresh()->stock);
        $this->assertSame(60.0, (float) $opnBatch->fresh()->stock);

        $okReq = Request::create('/finance/purchase-returns', 'POST', [
            'invoice_number' => 'INV-ENS-01',
            'creditor_code' => 'PBF-ENS',
            'source' => 'manual',
            'items' => [[
                'medicine_id' => $med->id,
                'batch_id' => $opnBatch->id,
                'batch_number' => $opnBatch->name,
                'medicine_name' => $med->name,
                'unit' => 'BOX',
                'retur_type' => 'packaging',
                'stock_unit_factor' => 20,
                'qty' => 3,
                'unit_price' => 100000,
            ]],
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);

        $okResp = $controller->store($okReq);
        $this->assertSame(200, $okResp->getStatusCode());
        $this->assertSame(0.0, (float) $opnBatch->fresh()->stock);
        $this->assertSame(0.0, (float) $emptyBatch->fresh()->stock);

        // When NO other positive batch exists in the branch, returning against the batch is still permitted
        $onlyMed = Medicines::create([
            'code' => 'ONLY01',
            'name' => 'SINGLE BATCH MED',
            'unit' => 'PCS',
            'packaging' => 'PCS',
            'content' => '1',
            'raw_price' => 5000,
            'stock' => 0,
        ]);
        $onlyBatch = Batches::create([
            'medicine_id' => $onlyMed->id,
            'pharmacy_id' => 9,
            'name' => 'SINGLE-ZERO',
            'expired_date' => '2027-06-01',
            'stock' => 0,
        ]);

        $fallbackReq = Request::create('/finance/purchase-returns', 'POST', [
            'invoice_number' => 'INV-ENS-02',
            'creditor_code' => 'PBF-ENS',
            'source' => 'manual',
            'items' => [[
                'medicine_id' => $onlyMed->id,
                'batch_id' => $onlyBatch->id,
                'batch_number' => $onlyBatch->name,
                'medicine_name' => $onlyMed->name,
                'unit' => 'PCS',
                'retur_type' => 'unit',
                'stock_unit_factor' => 1,
                'qty' => 5,
                'unit_price' => 5000,
            ]],
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);

        $fallbackResp = $controller->store($fallbackReq);
        $this->assertSame(200, $fallbackResp->getStatusCode());
        $this->assertSame(-5.0, (float) $onlyBatch->fresh()->stock);
    }

    public function test_stock_revision_index_honors_target_mode_query_parameter(): void
    {
        $controller = app(StockRevisionController::class);

        $pelayananView = $controller->index(Request::create('/supplies/revision', 'GET', [
            'medicine_id' => 123,
            'target_mode' => 'pelayanan',
        ]));
        $pelayananData = $pelayananView->getData();
        $this->assertSame('pelayanan', $pelayananData['defaultMode']);
        $this->assertSame(123, $pelayananData['preselectedMedId']);

        $defaultView = $controller->index(Request::create('/supplies/revision', 'GET', [
            'medicine_id' => 123,
        ]));
        $this->assertSame('gudang', $defaultView->getData()['defaultMode']);
    }
}

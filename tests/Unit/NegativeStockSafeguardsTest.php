<?php

namespace Tests\Unit;

use App\Http\Controllers\Finance\PurchaseReturnController;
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
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('status')->default('dikonfirmasi');
            $table->timestamps();
        });
        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_return_id');
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->string('medicine_name')->nullable();
            $table->timestamps();
        });
    }

    public function test_settle_negative_warehouse_stock_offsets_zero_sum_and_prioritizes_minus_auto(): void
    {
        $med = Medicines::create(['code' => '000600107', 'name' => 'CHLORAMFECORT-H CR 10 G', 'unit' => 'TUBE', 'stock' => 6]);
        $minusAuto = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'MINUS-AUTO', 'expired_date' => '2029-01-01', 'stock' => -4]);
        $negOld = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'F51592J', 'expired_date' => '2027-06-01', 'stock' => -10]);
        $incoming = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 9, 'name' => 'NEW-2028', 'expired_date' => '2028-06-01', 'stock' => 20]);

        // Unrelated branch negative batch must stay untouched
        $otherBranch = Batches::create(['medicine_id' => $med->id, 'pharmacy_id' => 2, 'name' => 'BR-NEG', 'stock' => -5]);

        $settled = DB::transaction(function () use ($med, $incoming) {
            return app(StockLedgerService::class)->settleNegativeWarehouseStock($med->id, 9, $incoming, 20);
        });

        $this->assertSame(14.0, $settled);
        $this->assertSame(0.0, (float) $minusAuto->fresh()->stock);
        $this->assertSame(0.0, (float) $negOld->fresh()->stock);
        $this->assertSame(6.0, (float) $incoming->fresh()->stock);
        $this->assertSame(-5.0, (float) $otherBranch->fresh()->stock);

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
}

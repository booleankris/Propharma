<?php

namespace Tests\Unit;

use App\Http\Controllers\Finance\PurchaseReturnController;
use App\Models\Batches;
use App\Models\ItemsLog;
use App\Models\Medicines;
use App\Models\MedicineTransferItems;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PurchaseReturnStockSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->default('BTL');
            $table->string('packaging')->nullable();
            $table->integer('content')->default(1);
            $table->double('stock')->nullable()->default(0);
            $table->double('raw_price')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('name');
            $table->date('expired_date')->nullable();
            $table->double('stock')->nullable()->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transfer_id')->nullable();
            $table->unsignedBigInteger('batches_id');
            $table->unsignedBigInteger('source_batches_id')->nullable();
            $table->string('source_type')->nullable();
            $table->double('qty')->default(0);
            $table->double('original_qty')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no');
            $table->string('invoice_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('received_date')->nullable();
            $table->string('creditor_code')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->double('total_amount')->default(0);
            $table->string('status')->default('dikonfirmasi');
            $table->date('status_date')->nullable();
            $table->date('confirmed_date')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_manual')->default(true);
            $table->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_return_id');
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->string('medicine_name');
            $table->string('unit')->default('BTL');
            $table->string('retur_type')->default('unit');
            $table->integer('stock_unit_factor')->default(1);
            $table->string('batch_number')->nullable();
            $table->date('expired_date')->nullable();
            $table->double('qty')->default(1);
            $table->double('unit_price')->default(0);
            $table->double('subtotal')->default(0);
            $table->string('status')->default('dikonfirmasi');
            $table->date('status_date')->nullable();
            $table->date('confirmed_date')->nullable();
            $table->boolean('stock_deducted')->default(false);
            $table->string('reason')->nullable();
            $table->date('pickup_date')->nullable();
            $table->date('deduction_date')->nullable();
            $table->string('deduction_note')->nullable();
            $table->text('notes')->nullable();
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
            $table->double('total')->default(0);
            $table->dateTime('date')->nullable();
            $table->integer('status')->default(4);
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_payments', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number')->nullable();
            $table->double('amount')->default(0);
            $table->timestamps();
        });
    }

    public function test_sync_command_reconciles_ret_2610_0007_multi_batch_discrepancy(): void
    {
        $med = Medicines::create([
            'code' => 'FIESTA01',
            'name' => '-FIESTA INTIM WARM GEL 70 ML',
            'unit' => 'BTL',
            'content' => 1,
            'stock' => -4,
        ]);

        $batch215 = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 1,
            'name' => 'LWJ24215',
            'expired_date' => '2027-04-01',
            'stock' => -1, // terpotong 2x (-1 dan -1) padahal seharusnya hanya -1
            'status' => 1,
        ]);

        $batch260 = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 1,
            'name' => 'LWJ24260',
            'expired_date' => '2027-06-01',
            'stock' => 0, // awalnya 3, sudah terpotong 3
            'status' => 1,
        ]);

        $batch346 = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 1,
            'name' => 'LWJ24346',
            'expired_date' => '2027-09-01',
            'stock' => 6, // belum terpotong sama sekali karena jatuh ke LWJ24215
            'status' => 1,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2610/0007',
            'invoice_number' => 'D261430965',
            'creditor_code' => 'AMS',
            'pharmacy_id' => 1,
            'total_amount' => 346696,
            'status' => 'sudah_diambil',
            'status_date' => '2026-10-20',
            'confirmed_date' => '2026-10-20',
            'is_manual' => true,
        ]);

        // Baris 1: LWJ24215 (Qty: 1)
        $item1 = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => $batch215->id,
            'medicine_name' => $med->name,
            'unit' => 'BTL',
            'batch_number' => 'LWJ24215',
            'expired_date' => '2027-04-01',
            'qty' => 1,
            'unit_price' => 49528,
            'subtotal' => 49528,
            'status' => 'sudah_diambil',
            'stock_deducted' => true,
        ]);

        // Baris 2: LWJ24260 (Qty: 3)
        $item2 = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => $batch260->id,
            'medicine_name' => $med->name,
            'unit' => 'BTL',
            'batch_number' => 'LWJ24260',
            'expired_date' => '2027-06-01',
            'qty' => 3,
            'unit_price' => 49528,
            'subtotal' => 148584,
            'status' => 'sudah_diambil',
            'stock_deducted' => true,
        ]);

        // Baris 3: LWJ24346 (Qty: 3), tetapi batch_id masih menunjuk ke LWJ24215 dan log hanya memotong 1
        $item3 = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => $batch215->id,
            'medicine_name' => $med->name,
            'unit' => 'BTL',
            'batch_number' => 'LWJ24346',
            'expired_date' => '2027-09-01',
            'qty' => 3,
            'unit_price' => 49528,
            'subtotal' => 148584,
            'status' => 'sudah_diambil',
            'stock_deducted' => true,
        ]);

        // Kondisi ItemsLog di production sebelum sinkronisasi:
        // Log 1: LWJ24215, Qty 1
        ItemsLog::create([
            'transaction_code' => 'RET-2610/0007',
            'code' => '2610LOG-0001',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 1,
            'qty_before' => 1,
            'qty_after' => 0,
            'total' => 49528,
            'date' => '2026-10-20 12:30:05',
            'status' => 4,
            'batches_id' => $batch215->id,
        ]);

        // Log 2: LWJ24215, Qty 1 (seharusnya LWJ24346, Qty 3)
        $log2 = ItemsLog::create([
            'transaction_code' => 'RET-2610/0007',
            'code' => '2610LOG-0002',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 1,
            'qty_before' => 0,
            'qty_after' => -1,
            'total' => 49528,
            'date' => '2026-10-20 12:30:20',
            'status' => 4,
            'batches_id' => $batch215->id,
        ]);

        // Log 3: LWJ24260, Qty 3
        ItemsLog::create([
            'transaction_code' => 'RET-2610/0007',
            'code' => '2610LOG-0003',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 3,
            'qty_before' => -1,
            'qty_after' => -4,
            'total' => 148584,
            'date' => '2026-10-20 12:30:32',
            'status' => 4,
            'batches_id' => $batch260->id,
        ]);

        $exitCode = Artisan::call('retur:sync-manual-stock', [
            '--return-no' => 'RET-2610/0007',
        ]);

        $this->assertSame(0, $exitCode);

        $item1->refresh();
        $item2->refresh();
        $item3->refresh();
        $batch215->refresh();
        $batch260->refresh();
        $batch346->refresh();
        $med->refresh();
        $log2->refresh();

        // Item 3 sekarang terhubung ke batch LWJ24346
        $this->assertSame($batch346->id, (int) $item3->batch_id);
        $this->assertSame('LWJ24346', $item3->batch_number);

        // Log 2 sekarang mencatat LWJ24346 dengan Qty 3
        $this->assertSame($batch346->id, (int) $log2->batches_id);
        $this->assertEquals(3.0, (float) $log2->qty);

        // Stok batch LWJ24215 kembali +1 (dari -1 menjadi 0), LWJ24260 tetap 0, LWJ24346 berkurang 3 (dari 6 menjadi 3)
        $this->assertEquals(0.0, (float) $batch215->stock);
        $this->assertEquals(0.0, (float) $batch260->stock);
        $this->assertEquals(3.0, (float) $batch346->stock);

        // Stok master obat disesuaikan selisih -2 (dari -4 menjadi -6)
        $this->assertEquals(-6.0, (float) $med->stock);
    }

    public function test_update_item_adjusts_stock_and_items_log_when_already_deducted(): void
    {
        $med = Medicines::create([
            'code' => 'FIESTA01',
            'name' => '-FIESTA INTIM WARM GEL 70 ML',
            'unit' => 'BTL',
            'content' => 1,
            'stock' => 9,
        ]);

        $batch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 1,
            'name' => 'LWJ24346',
            'expired_date' => '2027-09-01',
            'stock' => 5,
            'status' => 1,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2610/0008',
            'invoice_number' => 'D261430965',
            'creditor_code' => 'AMS',
            'pharmacy_id' => 1,
            'total_amount' => 49528,
            'status' => 'dikonfirmasi',
            'status_date' => '2026-10-20',
            'confirmed_date' => '2026-10-20',
            'is_manual' => true,
        ]);

        $item = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => $batch->id,
            'medicine_name' => $med->name,
            'unit' => 'BTL',
            'batch_number' => 'LWJ24346',
            'expired_date' => '2027-09-01',
            'qty' => 1,
            'unit_price' => 49528,
            'subtotal' => 49528,
            'status' => 'dikonfirmasi',
            'stock_deducted' => true,
        ]);

        $log = ItemsLog::create([
            'transaction_code' => 'RET-2610/0008',
            'code' => '2610LOG-0009',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 1,
            'qty_before' => 10,
            'qty_after' => 9,
            'total' => 49528,
            'date' => '2026-10-20 12:30:20',
            'status' => 4,
            'batches_id' => $batch->id,
        ]);

        $controller = new class extends PurchaseReturnController {
            public function __construct()
            {
                // Bypass auth middleware for unit testing updateItem logic
            }
        };

        $request = Request::create("/finance/purchase-returns/items/{$item->id}", 'PUT', [
            'qty' => 3,
            'unit_price' => 49528,
            'reason' => 'Salah Pesan',
        ]);
        $request->headers->set('Accept', 'application/json');

        $response = $controller->updateItem($request, $item->id);
        $this->assertSame(200, $response->getStatusCode());

        $item->refresh();
        $batch->refresh();
        $med->refresh();
        $log->refresh();
        $pr->refresh();

        $this->assertEquals(3.0, (float) $item->qty);
        $this->assertEquals(148584.0, (float) $item->subtotal);
        $this->assertEquals(148584.0, (float) $pr->total_amount);

        // Selisih +2 ekstra dipotong dari stok obat (9 -> 7) dan batch (5 -> 3)
        $this->assertEquals(7.0, (float) $med->stock);
        $this->assertEquals(3.0, (float) $batch->stock);

        // Log kartu stok ikut ter-update ke qty = 3 dan qty_after = 7
        $this->assertEquals(3.0, (float) $log->qty);
        $this->assertEquals(7.0, (float) $log->qty_after);
        $this->assertEquals(148584.0, (float) $log->total);
    }

    public function test_get_item_batches_and_switch_batch_rebalances_warehouse_stock_and_rejects_invalid_batch(): void
    {
        $med = Medicines::create([
            'code' => 'OSFIT01',
            'name' => 'OSFIT PLATINUM TAB @30',
            'unit' => 'TAB',
            'packaging' => 'BOX',
            'content' => 30,
            'stock' => 0,
        ]);
        $otherMed = Medicines::create([
            'code' => 'OTHER01',
            'name' => 'OBAT LAIN',
            'unit' => 'TAB',
            'content' => 1,
            'stock' => 10,
        ]);

        // Simulasi kasus RET-2612/0047 di Gudang PMI (pharmacy_id = 9)
        $wrongBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'TK0SNA53241',
            'expired_date' => '2027-06-01',
            'stock' => -60,
            'status' => 1,
        ]);
        $opnBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'OPN-20270701',
            'expired_date' => '2027-07-01',
            'stock' => 60,
            'status' => 1,
        ]);
        $otherMedBatch = Batches::create([
            'medicine_id' => $otherMed->id,
            'pharmacy_id' => 9,
            'name' => 'FOREIGN-01',
            'expired_date' => '2027-08-01',
            'stock' => 100,
            'status' => 1,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2612/0047',
            'invoice_number' => 'INV-OSFIT',
            'creditor_code' => 'MSA',
            'pharmacy_id' => 9,
            'total_amount' => 180000,
            'status' => 'dikonfirmasi',
            'status_date' => '2026-12-21',
            'confirmed_date' => '2026-12-21',
            'is_manual' => false,
        ]);

        $item = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => $wrongBatch->id,
            'medicine_name' => $med->name,
            'unit' => 'BOX',
            'retur_type' => 'packaging',
            'stock_unit_factor' => 30,
            'batch_number' => 'TK0SNA53241',
            'expired_date' => '2027-06-01',
            'qty' => 2,
            'unit_price' => 90000,
            'subtotal' => 180000,
            'status' => 'dikonfirmasi',
            'stock_deducted' => true,
        ]);

        $log = ItemsLog::create([
            'transaction_code' => 'RET-2612/0047',
            'code' => '2612LOG-0047',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 60,
            'qty_before' => 60,
            'qty_after' => 0,
            'total' => 180000,
            'date' => '2026-12-21 13:22:14',
            'status' => 4,
            'batches_id' => $wrongBatch->id,
        ]);

        $controller = new class extends PurchaseReturnController {
            public function __construct()
            {
                // Bypass auth middleware for unit testing
            }
        };

        // 1. Endpoint batches mengurutkan batch positif lebih dulu dan tetap menyertakan batch minus saat ini
        $batchPayload = $controller->getItemBatches($item->id)->getData(true);
        $this->assertTrue($batchPayload['success']);
        $this->assertTrue($batchPayload['stock_deducted']);
        $this->assertSame(60.0, (float) $batchPayload['current_deducted_qty']);
        $this->assertCount(2, $batchPayload['batches']);
        $this->assertSame('OPN-20270701', $batchPayload['batches'][0]['name']);
        $this->assertSame(60.0, (float) $batchPayload['batches'][0]['stock']);
        $this->assertFalse($batchPayload['batches'][0]['is_current']);
        $this->assertSame('TK0SNA53241', $batchPayload['batches'][1]['name']);
        $this->assertSame(-60.0, (float) $batchPayload['batches'][1]['stock']);
        $this->assertTrue($batchPayload['batches'][1]['is_current']);

        // 2. Tolak batch milik obat lain (422)
        $badReq = Request::create("/finance/purchase-returns/items/{$item->id}", 'PUT', [
            'batch_id' => $otherMedBatch->id,
            'batch_number' => 'FOREIGN-01',
        ]);
        $badReq->headers->set('Accept', 'application/json');
        $badRes = $controller->updateItem($badReq, $item->id);
        $this->assertSame(422, $badRes->getStatusCode());

        // 3. Pindahkan batch ke OPN-20270701 -> TK0SNA53241 balik 0, OPN-20270701 terpotong jadi 0
        $switchReq = Request::create("/finance/purchase-returns/items/{$item->id}", 'PUT', [
            'batch_id' => $opnBatch->id,
            'batch_number' => 'OPN-20270701',
            'expired_date' => '2027-07-01',
            'qty' => 2,
            'unit_price' => 90000,
        ]);
        $switchReq->headers->set('Accept', 'application/json');
        $switchRes = $controller->updateItem($switchReq, $item->id);
        $this->assertSame(200, $switchRes->getStatusCode());

        $this->assertSame(0.0, (float) $wrongBatch->fresh()->stock);
        $this->assertSame(0.0, (float) $opnBatch->fresh()->stock);
        $this->assertSame(0.0, (float) $med->fresh()->stock);
        $this->assertSame($opnBatch->id, (int) $item->fresh()->batch_id);
        $this->assertSame('OPN-20270701', $item->fresh()->batch_number);
        $this->assertSame('2027-07-01', substr((string) $item->fresh()->expired_date, 0, 10));
        $this->assertSame($opnBatch->id, (int) $log->fresh()->batches_id);
    }

    public function test_get_item_batches_reads_outlet_transfer_stock_for_non_warehouse(): void
    {
        $med = Medicines::create([
            'code' => 'OUTLET01',
            'name' => 'OBAT OUTLET',
            'unit' => 'TAB',
            'content' => 1,
            'stock' => 20,
        ]);
        $batchA = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 1,
            'name' => 'RET-BATCH',
            'expired_date' => '2027-06-01',
            'stock' => 0,
            'status' => 1,
        ]);
        $batchB = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 1,
            'name' => 'OPN-OUTLET',
            'expired_date' => '2027-09-01',
            'stock' => 0,
            'status' => 1,
        ]);
        MedicineTransferItems::create([
            'batches_id' => $batchA->id,
            'qty' => -5,
            'status' => 1,
        ]);
        MedicineTransferItems::create([
            'batches_id' => $batchB->id,
            'qty' => 25,
            'status' => 1,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2612/0099',
            'invoice_number' => 'INV-OUTLET',
            'creditor_code' => 'MSA',
            'pharmacy_id' => 1,
            'total_amount' => 50000,
            'status' => 'dikonfirmasi',
            'is_manual' => false,
        ]);
        $item = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => $batchA->id,
            'medicine_name' => $med->name,
            'unit' => 'TAB',
            'batch_number' => 'RET-BATCH',
            'qty' => 5,
            'unit_price' => 10000,
            'subtotal' => 50000,
            'status' => 'dikonfirmasi',
            'stock_deducted' => true,
        ]);

        $controller = new class extends PurchaseReturnController {
            public function __construct()
            {
            }
        };

        $payload = $controller->getItemBatches($item->id)->getData(true);
        $this->assertSame('OPN-OUTLET', $payload['batches'][0]['name']);
        $this->assertSame(25.0, (float) $payload['batches'][0]['stock']);
        $this->assertSame('RET-BATCH', $payload['batches'][1]['name']);
        $this->assertSame(-5.0, (float) $payload['batches'][1]['stock']);
        $this->assertTrue($payload['batches'][1]['is_current']);
    }

    public function test_update_item_preserves_expired_date_finance_payment_and_restores_new_batch_after_switch(): void
    {
        $med = Medicines::create([
            'code' => 'PRES01',
            'name' => 'OBAT SAFETY CHECK',
            'unit' => 'TAB',
            'content' => 1,
            'stock' => 20,
        ]);

        $batchOld = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'OLD-B',
            'expired_date' => '2027-05-01',
            'stock' => -10,
            'status' => 1,
        ]);
        $batchNew = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'NEW-OPN',
            'expired_date' => '2027-09-01',
            'stock' => 30,
            'status' => 1,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2612/0555',
            'invoice_number' => 'INV-555',
            'creditor_code' => 'MSA',
            'pharmacy_id' => 9,
            'total_amount' => 100000,
            'status' => 'sudah_potong',
            'status_date' => '2026-12-20',
            'confirmed_date' => '2026-12-20',
            'is_manual' => false,
        ]);
        $item = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => $batchOld->id,
            'medicine_name' => $med->name,
            'unit' => 'TAB',
            'batch_number' => 'OLD-B',
            'expired_date' => '2027-05-01',
            'qty' => 10,
            'unit_price' => 10000,
            'subtotal' => 100000,
            'status' => 'sudah_potong',
            'stock_deducted' => true,
        ]);
        $log = ItemsLog::create([
            'transaction_code' => 'RET-2612/0555',
            'code' => '2612LOG-0555',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 10,
            'qty_before' => 30,
            'qty_after' => 20,
            'total' => 100000,
            'date' => '2026-12-20 10:00:00',
            'status' => 4,
            'batches_id' => $batchOld->id,
        ]);
        \App\Models\FinancePayment::create([
            'reference_number' => 'RET-2612/0555-ITEM-' . $item->id,
            'amount' => 100000,
        ]);

        $controller = new class extends PurchaseReturnController {
            public function __construct() {}
            public function restoreForTest(PurchaseReturnItem $it, string $date): void
            {
                $this->restoreStockForItem($it, $date);
                $it->save();
            }
        };

        // 1. Edit non-batch field with expired_date: null -> MUST keep existing expired_date & stock untouched
        $metaReq = Request::create("/finance/purchase-returns/items/{$item->id}", 'PUT', [
            'batch_id' => $batchOld->id,
            'batch_number' => 'OLD-B',
            'expired_date' => null,
            'deduction_note' => 'CN-SAFE-555',
        ]);
        $metaReq->headers->set('Accept', 'application/json');
        $this->assertSame(200, $controller->updateItem($metaReq, $item->id)->getStatusCode());

        $this->assertSame('2027-05-01', substr((string) $item->fresh()->expired_date, 0, 10));
        $this->assertSame(-10.0, (float) $batchOld->fresh()->stock);
        $this->assertSame(30.0, (float) $batchNew->fresh()->stock);
        $this->assertSame(20.0, (float) $med->fresh()->stock);

        // 2. Switch batch from OLD-B -> NEW-OPN while status sudah_potong
        $switchReq = Request::create("/finance/purchase-returns/items/{$item->id}", 'PUT', [
            'batch_id' => $batchNew->id,
            'batch_number' => 'NEW-OPN',
            'expired_date' => '2027-09-01',
            'qty' => 10,
            'unit_price' => 10000,
        ]);
        $switchReq->headers->set('Accept', 'application/json');
        $this->assertSame(200, $controller->updateItem($switchReq, $item->id)->getStatusCode());

        $this->assertSame(0.0, (float) $batchOld->fresh()->stock);
        $this->assertSame(20.0, (float) $batchNew->fresh()->stock);
        $this->assertSame(20.0, (float) $med->fresh()->stock);
        $this->assertSame($batchNew->id, (int) $log->fresh()->batches_id);
        $this->assertSame(100000.0, (float) \App\Models\FinancePayment::where('reference_number', 'RET-2612/0555-ITEM-' . $item->id)->value('amount'));

        // 3. Subsequent restore (barang kembali PMI) MUST restore NEW-OPN (20 -> 30), NOT OLD-B
        $item->refresh();
        $controller->restoreForTest($item, '2026-12-21');

        $this->assertSame(0.0, (float) $batchOld->fresh()->stock);
        $this->assertSame(30.0, (float) $batchNew->fresh()->stock);
        $this->assertSame(30.0, (float) $med->fresh()->stock);
        $this->assertFalse((bool) $item->fresh()->stock_deducted);
    }

    public function test_update_item_handles_null_batch_stock_and_assigns_unbatched_deducted_return(): void
    {
        $med = Medicines::create([
            'code' => 'NULL01',
            'name' => 'OBAT NULL STOK',
            'unit' => 'TAB',
            'content' => 1,
            'stock' => 10,
        ]);
        $nullStockBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'NEW-NULL-STK',
            'expired_date' => '2028-01-01',
            'stock' => null,
            'status' => 1,
        ]);
        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2612/0556',
            'invoice_number' => 'INV-556',
            'creditor_code' => 'MSA',
            'pharmacy_id' => 9,
            'total_amount' => 50000,
            'status' => 'dikonfirmasi',
            'is_manual' => true,
        ]);
        $item = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => null,
            'medicine_name' => $med->name,
            'unit' => 'TAB',
            'batch_number' => '-',
            'qty' => 5,
            'unit_price' => 10000,
            'subtotal' => 50000,
            'status' => 'dikonfirmasi',
            'stock_deducted' => true,
        ]);
        $log = ItemsLog::create([
            'transaction_code' => 'RET-2612/0556',
            'code' => '2612LOG-0556',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 5,
            'qty_before' => 15,
            'qty_after' => 10,
            'total' => 50000,
            'date' => '2026-12-20 10:00:00',
            'status' => 4,
            'batches_id' => null,
        ]);

        $controller = new class extends PurchaseReturnController {
            public function __construct() {}
        };

        $req = Request::create("/finance/purchase-returns/items/{$item->id}", 'PUT', [
            'batch_id' => $nullStockBatch->id,
            'batch_number' => 'NEW-NULL-STK',
            'qty' => 5,
            'unit_price' => 10000,
        ]);
        $req->headers->set('Accept', 'application/json');
        $this->assertSame(200, $controller->updateItem($req, $item->id)->getStatusCode());

        $this->assertSame(-5.0, (float) $nullStockBatch->fresh()->stock);
        $this->assertSame(10.0, (float) $med->fresh()->stock);
        $this->assertSame($nullStockBatch->id, (int) $log->fresh()->batches_id);
        $this->assertSame('2028-01-01', substr((string) $item->fresh()->expired_date, 0, 10));
    }

    public function test_resolve_batch_ignores_stale_batch_id_when_batch_number_differs(): void
    {
        $med = Medicines::create([
            'code' => 'FIESTA01',
            'name' => '-FIESTA INTIM WARM GEL 70 ML',
            'unit' => 'BTL',
            'content' => 1,
            'stock' => 10,
        ]);

        $staleBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 1,
            'name' => 'LWJ24215',
            'expired_date' => '2027-04-01',
            'stock' => 1,
            'status' => 1,
        ]);

        $otherPharmacyBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'LWJ24346',
            'expired_date' => '2027-09-01',
            'stock' => 6,
            'status' => 1,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2610/0010',
            'invoice_number' => 'D261430965',
            'creditor_code' => 'AMS',
            'pharmacy_id' => 1,
            'total_amount' => 148584,
            'status' => 'dikonfirmasi',
            'status_date' => '2026-10-20',
            'is_manual' => true,
        ]);

        $item = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => $staleBatch->id, // batch_id bawaan menunjuk LWJ24215, tetapi batch_number LWJ24346
            'medicine_name' => $med->name,
            'unit' => 'BTL',
            'batch_number' => 'LWJ24346',
            'expired_date' => '2027-09-01',
            'qty' => 3,
            'unit_price' => 49528,
            'subtotal' => 148584,
            'status' => 'dikonfirmasi',
            'stock_deducted' => false,
        ]);

        $controller = new class extends PurchaseReturnController {
            public function __construct() {}
            public function resolveForTest(PurchaseReturnItem $item, Medicines $med, int $pharmacyId): Batches
            {
                return $this->resolveBatchForItem($item, $med, $pharmacyId);
            }
        };

        $resolved = $controller->resolveForTest($item, $med, 1);

        $this->assertNotSame($staleBatch->id, (int) $resolved->id);
        $this->assertNotSame($otherPharmacyBatch->id, (int) $resolved->id);
        $this->assertSame(1, (int) $resolved->pharmacy_id);
        $this->assertSame('LWJ24346', $resolved->name);
    }

    public function test_sync_dry_run_does_not_create_missing_batches_or_mutate_stock(): void
    {
        $med = Medicines::create([
            'code' => 'FIESTA01',
            'name' => '-FIESTA INTIM WARM GEL 70 ML',
            'unit' => 'BTL',
            'content' => 1,
            'stock' => 6,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2610/0011',
            'invoice_number' => 'D261430965',
            'creditor_code' => 'AMS',
            'pharmacy_id' => 1,
            'total_amount' => 148584,
            'status' => 'dikonfirmasi',
            'status_date' => '2026-10-20',
            'is_manual' => true,
        ]);

        PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => null,
            'medicine_name' => $med->name,
            'unit' => 'BTL',
            'batch_number' => 'LWJ99999',
            'expired_date' => '2027-09-01',
            'qty' => 2,
            'unit_price' => 49528,
            'subtotal' => 99056,
            'status' => 'dikonfirmasi',
            'stock_deducted' => false,
        ]);

        $exitCode = Artisan::call('retur:sync-manual-stock', [
            '--return-no' => 'RET-2610/0011',
            '--dry-run' => true,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertSame(0, Batches::count());
        $this->assertSame(0, ItemsLog::count());
        $this->assertEquals(6.0, (float) $med->fresh()->stock);
    }

    public function test_outlet_return_with_new_invoice_batch_falls_back_to_opname_transfer_stock(): void
    {
        $med = Medicines::create([
            'code' => 'ATEVIR01',
            'name' => 'ATEVIR TAB 0.5 MG @30',
            'unit' => 'TAB',
            'packaging' => 'BOX',
            'content' => 30,
            'stock' => 30,
        ]);

        // Batch hasil Stock Opname di Cabang Mulawarman (pharmacy_id = 3)
        $opnameBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 3,
            'name' => 'OPN-20270201',
            'expired_date' => '2027-02-01',
            'stock' => 0,
            'status' => 1,
        ]);

        $opnameTransfer = MedicineTransferItems::create([
            'batches_id' => $opnameBatch->id,
            'source_batches_id' => $opnameBatch->id,
            'source_type' => 'pelayanan',
            'qty' => 30,
            'original_qty' => 30,
            'status' => 1,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2611/0035',
            'invoice_number' => '0012112',
            'creditor_code' => 'MSA',
            'pharmacy_id' => 3,
            'total_amount' => 33333,
            'status' => 'sudah_diambil',
            'status_date' => '2026-11-13',
            'confirmed_date' => '2026-11-13',
            'is_manual' => true,
        ]);

        $item = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => null,
            'medicine_name' => $med->name,
            'unit' => 'BOX',
            'retur_type' => 'packaging',
            'stock_unit_factor' => 30,
            'batch_number' => '56C0440',
            'expired_date' => '2027-02-01',
            'qty' => 1,
            'unit_price' => 33333,
            'subtotal' => 33333,
            'status' => 'sudah_diambil',
            'stock_deducted' => false,
        ]);

        $controller = new class extends PurchaseReturnController {
            public function __construct() {}
            public function deductForTest(PurchaseReturnItem $item, string $date): void
            {
                $this->deductStockForItem($item, $date);
                $item->save();
            }
        };

        $controller->deductForTest($item, '2026-11-14');

        $opnameTransfer->refresh();
        $this->assertEquals(0.0, (float) $opnameTransfer->qty);

        // Total stok etalase cabang turun dari 30 -> 0, sehingga SALDO AWAL = 0 - (-30) = 30 (tidak berubah jadi 60)
        $counterStock = (float) MedicineTransferItems::whereHas('batches', function ($q) use ($med) {
            $q->where('medicine_id', $med->id)->where('pharmacy_id', 3);
        })->where('status', 1)->sum('qty');
        $this->assertEquals(0.0, $counterStock);
        $this->assertEquals(30.0, $counterStock - (-30.0));
    }

    public function test_outlet_return_allows_negative_transfer_stock_when_active_stock_insufficient_and_restores_cleanly(): void
    {
        $med = Medicines::create([
            'code' => 'EVOFION01',
            'name' => 'EVOFION TAB 500 MG @30',
            'unit' => 'TAB',
            'packaging' => 'BOX',
            'content' => 30,
            'stock' => 10,
        ]);

        $opnameBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 3,
            'name' => 'OPN-20270201',
            'expired_date' => '2027-02-01',
            'stock' => 0,
            'status' => 1,
        ]);

        $opnameTransfer = MedicineTransferItems::create([
            'batches_id' => $opnameBatch->id,
            'source_batches_id' => $opnameBatch->id,
            'source_type' => 'pelayanan',
            'qty' => 10,
            'original_qty' => 10,
            'status' => 1,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2611/0037',
            'invoice_number' => '009988',
            'creditor_code' => 'UDC',
            'pharmacy_id' => 3,
            'total_amount' => 50000,
            'status' => 'dikonfirmasi',
            'status_date' => '2026-11-14',
            'confirmed_date' => '2026-11-14',
            'is_manual' => true,
        ]);

        $item = PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => null,
            'medicine_name' => $med->name,
            'unit' => 'BOX',
            'retur_type' => 'packaging',
            'stock_unit_factor' => 30,
            'batch_number' => '01952',
            'expired_date' => '2027-02-01',
            'qty' => 1,
            'unit_price' => 50000,
            'subtotal' => 50000,
            'status' => 'dikonfirmasi',
            'stock_deducted' => false,
        ]);

        $controller = new class extends PurchaseReturnController {
            public function __construct() {}
            public function deductForTest(PurchaseReturnItem $item, string $date): void
            {
                $this->deductStockForItem($item, $date);
                $item->save();
            }
            public function restoreForTest(PurchaseReturnItem $item, string $date): void
            {
                $this->restoreStockForItem($item, $date);
                $item->save();
            }
        };

        $controller->deductForTest($item, '2026-11-14');

        $opnameTransfer->refresh();
        $this->assertEquals(0.0, (float) $opnameTransfer->qty);

        $returnBatch = Batches::where('medicine_id', $med->id)->where('name', '01952')->first();
        $this->assertNotNull($returnBatch);

        $returnTransfer = MedicineTransferItems::where('batches_id', $returnBatch->id)->first();
        $this->assertNotNull($returnTransfer);
        $this->assertEquals(-20.0, (float) $returnTransfer->qty);

        // Total stok etalase cabang turun penuh sebesar -30 (dari 10 menjadi -20), SALDO AWAL tetap 10
        $counterStockAfterDeduct = (float) MedicineTransferItems::whereHas('batches', function ($q) use ($med) {
            $q->where('medicine_id', $med->id)->where('pharmacy_id', 3);
        })->where('status', 1)->sum('qty');
        $this->assertEquals(-20.0, $counterStockAfterDeduct);
        $this->assertEquals(10.0, $counterStockAfterDeduct - (-30.0));

        // Saat retur dibatalkan / barang kembali, baris minus kembali ke 0 dan OPN kembali ke 10
        $controller->restoreForTest($item, '2026-11-15');

        $opnameTransfer->refresh();
        $returnTransfer->refresh();
        $this->assertEquals(0.0, (float) $returnTransfer->qty);
        $this->assertEquals(10.0, (float) $opnameTransfer->qty);
    }

    public function test_sync_command_deducts_unapplied_outlet_transfer_stock_for_already_synced_return(): void
    {
        $med = Medicines::create([
            'code' => 'ATEVIR01',
            'name' => 'ATEVIR TAB 0.5 MG @30',
            'unit' => 'TAB',
            'packaging' => 'BOX',
            'content' => 30,
            'stock' => 0,
        ]);

        $opnameBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 3,
            'name' => 'OPN-20270201',
            'expired_date' => '2027-02-01',
            'stock' => 0,
            'status' => 1,
        ]);

        $returnBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 3,
            'name' => '56C0440',
            'expired_date' => '2027-02-01',
            'stock' => -30,
            'status' => 1,
        ]);

        $opnameTransfer = MedicineTransferItems::create([
            'batches_id' => $opnameBatch->id,
            'source_batches_id' => $opnameBatch->id,
            'source_type' => 'pelayanan',
            'qty' => 30,
            'original_qty' => 30,
            'status' => 1,
        ]);

        ItemsLog::create([
            'transaction_code' => 'SO-26100364',
            'code' => '2610LOG-0001',
            'type' => 'SO-SALDO-AWAL',
            'medicine_id' => $med->id,
            'qty' => 0,
            'qty_before' => 30,
            'qty_after' => 30,
            'total' => 0,
            'date' => '2026-09-26 23:59:59',
            'status' => 5,
            'batches_id' => $opnameBatch->id,
        ]);

        ItemsLog::create([
            'transaction_code' => 'RET-2611/0035',
            'code' => '2611LOG-0035',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 30,
            'qty_before' => 30,
            'qty_after' => 0,
            'total' => 33333,
            'date' => '2026-11-14 21:04:23',
            'status' => 4,
            'batches_id' => $returnBatch->id,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2611/0035',
            'invoice_number' => '0012112',
            'creditor_code' => 'MSA',
            'pharmacy_id' => 3,
            'total_amount' => 33333,
            'status' => 'sudah_diambil',
            'status_date' => '2026-11-13',
            'confirmed_date' => '2026-11-13',
            'is_manual' => true,
        ]);

        PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => $returnBatch->id,
            'medicine_name' => $med->name,
            'unit' => 'BOX',
            'retur_type' => 'packaging',
            'stock_unit_factor' => 30,
            'batch_number' => '56C0440',
            'expired_date' => '2027-02-01',
            'qty' => 1,
            'unit_price' => 33333,
            'subtotal' => 33333,
            'status' => 'sudah_diambil',
            'stock_deducted' => true,
        ]);

        $exitCode = Artisan::call('retur:sync-manual-stock', [
            '--return-no' => 'RET-2611/0035',
        ]);

        $this->assertSame(0, $exitCode);
        $opnameTransfer->refresh();
        $this->assertEquals(0.0, (float) $opnameTransfer->qty);
    }

    public function test_sync_command_is_safe_when_medicine_already_has_sales_or_other_transactions(): void
    {
        $med = Medicines::create([
            'code' => 'ATEVIR02',
            'name' => 'ATEVIR TAB 0.5 MG @30',
            'unit' => 'TAB',
            'packaging' => 'BOX',
            'content' => 30,
            'stock' => -10,
        ]);

        $opnameBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 3,
            'name' => 'OPN-20270201',
            'expired_date' => '2027-02-01',
            'stock' => 0,
            'status' => 1,
        ]);

        $returnBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 3,
            'name' => '56C0440',
            'expired_date' => '2027-02-01',
            'stock' => -30,
            'status' => 1,
        ]);

        // Awalnya 30, lalu sudah terjual 10 di kasir sehingga sisa di OPN tinggal 20
        $opnameTransfer = MedicineTransferItems::create([
            'batches_id' => $opnameBatch->id,
            'source_batches_id' => $opnameBatch->id,
            'source_type' => 'pelayanan',
            'qty' => 20,
            'original_qty' => 30,
            'status' => 1,
        ]);

        ItemsLog::create([
            'transaction_code' => 'SO-26100364',
            'code' => '2610LOG-0001',
            'type' => 'SO-SALDO-AWAL',
            'medicine_id' => $med->id,
            'qty' => 0,
            'qty_before' => 30,
            'qty_after' => 30,
            'total' => 0,
            'date' => '2026-09-26 23:59:59',
            'status' => 5,
            'batches_id' => $opnameBatch->id,
        ]);

        // Transaksi penjualan 10 tablet
        ItemsLog::create([
            'transaction_code' => 'INV-26110001',
            'code' => '2611LOG-0010',
            'type' => 'UMUM',
            'medicine_id' => $med->id,
            'qty' => 10,
            'qty_before' => 30,
            'qty_after' => 20,
            'total' => 15000,
            'date' => '2026-11-10 10:00:00',
            'status' => 1,
            'batches_id' => $opnameBatch->id,
        ]);

        // Retur 30 tablet yang log-nya sudah tercatat tapi etalase belum terpotong
        ItemsLog::create([
            'transaction_code' => 'RET-2611/0035',
            'code' => '2611LOG-0035',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 30,
            'qty_before' => 20,
            'qty_after' => -10,
            'total' => 33333,
            'date' => '2026-11-14 21:04:23',
            'status' => 4,
            'batches_id' => $returnBatch->id,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RET-2611/0035',
            'invoice_number' => '0012112',
            'creditor_code' => 'MSA',
            'pharmacy_id' => 3,
            'total_amount' => 33333,
            'status' => 'sudah_diambil',
            'status_date' => '2026-11-13',
            'confirmed_date' => '2026-11-13',
            'is_manual' => true,
        ]);

        PurchaseReturnItem::create([
            'purchase_return_id' => $pr->id,
            'medicine_id' => $med->id,
            'batch_id' => $returnBatch->id,
            'medicine_name' => $med->name,
            'unit' => 'BOX',
            'retur_type' => 'packaging',
            'stock_unit_factor' => 30,
            'batch_number' => '56C0440',
            'expired_date' => '2027-02-01',
            'qty' => 1,
            'unit_price' => 33333,
            'subtotal' => 33333,
            'status' => 'sudah_diambil',
            'stock_deducted' => true,
        ]);

        $exitCode = Artisan::call('retur:sync-manual-stock', [
            '--return-no' => 'RET-2611/0035',
        ]);

        $this->assertSame(0, $exitCode);

        // OPN (sisa 20) habis dipotong 20 -> 0, dan sisanya (-10) masuk ke batch retur 56C0440
        $opnameTransfer->refresh();
        $this->assertEquals(0.0, (float) $opnameTransfer->qty);

        $returnTransfer = MedicineTransferItems::where('batches_id', $returnBatch->id)->first();
        $this->assertNotNull($returnTransfer);
        $this->assertEquals(-10.0, (float) $returnTransfer->qty);

        // Total stok etalase = -10, Total mutasi = -10 (jual) - 30 (retur) = -40 -> SALDO AWAL = -10 - (-40) = 30 (tetap akurat!)
        $counterStock = (float) MedicineTransferItems::whereHas('batches', function ($q) use ($med) {
            $q->where('medicine_id', $med->id)->where('pharmacy_id', 3);
        })->where('status', 1)->sum('qty');
        $this->assertEquals(-10.0, $counterStock);
        $this->assertEquals(30.0, $counterStock - (-40.0));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Batches;
use App\Models\Creditor;
use App\Models\Medicines;
use App\Models\MedicineTransferItems;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Receiving;
use App\Models\ReceivingDetails;
use App\Models\ReceivingItems;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PurchaseReturnDuplicateInvoiceTest extends TestCase
{
    private User $user;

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
            ['id' => 2, 'name' => 'SAHABAToutlet', 'status' => 1],
            ['id' => 9, 'name' => 'GUDANG PMI', 'status' => 1],
        ]);

        $this->user = User::create([
            'name' => 'GUDANG USER',
            'username' => 'gudang_test',
            'password' => bcrypt('secret'),
            'secret_pin' => '1234',
            'pharmacy_id' => 2,
        ]);

        Creditor::create([
            'code' => 'KR0346',
            'name' => 'MARKETING',
        ]);

        DB::table('factories')->insert([
            ['id' => 1, 'name' => 'LAINNYA'],
        ]);

        $this->withoutMiddleware();
        $this->withoutExceptionHandling();
        $this->actingAs($this->user);
        session(['ho_pharmacy_id' => 2]);
    }

    public function test_different_receiving_with_same_invoice_number_is_not_locked_and_outlet_stock_is_resolved(): void
    {
        $asamUrat = Medicines::create([
            'code' => 'M001',
            'name' => 'CEK KESEHATAN ASAM URAT',
            'unit' => 'PCS',
            'content' => 1,
            'factory_id' => 1,
            'stock' => 2,
            'raw_price' => 5855,
        ]);

        $gula = Medicines::create([
            'code' => 'M002',
            'name' => 'CEK KESEHATAN GULA',
            'unit' => 'PCS',
            'content' => 1,
            'factory_id' => 1,
            'stock' => 25,
            'raw_price' => 5036,
        ]);

        $kolesterol = Medicines::create([
            'code' => 'M003',
            'name' => 'CEK KESEHATAN KOLESTEROL',
            'unit' => 'PCS',
            'content' => 1,
            'factory_id' => 1,
            'stock' => 10,
            'raw_price' => 18155,
        ]);

        $batch0288 = Batches::create([
            'medicine_id' => $asamUrat->id,
            'pharmacy_id' => 2,
            'name' => '00000',
            'expired_date' => '2029-01-01',
            'stock' => 0,
            'status' => 1,
        ]);

        // Outlet menyimpan stok fisik di medicine_transfer_items (batches.stock = 0)
        $batch0302Asam = Batches::create([
            'medicine_id' => $asamUrat->id,
            'pharmacy_id' => 2,
            'name' => '0',
            'expired_date' => '2029-01-01',
            'stock' => 0,
            'status' => 1,
        ]);
        $batch0302Gula = Batches::create([
            'medicine_id' => $gula->id,
            'pharmacy_id' => 2,
            'name' => '0',
            'expired_date' => '2029-01-01',
            'stock' => 0,
            'status' => 1,
        ]);

        MedicineTransferItems::create([
            'batches_id' => $batch0302Asam->id,
            'qty' => 2,
            'original_qty' => 25,
            'status' => 1,
        ]);
        MedicineTransferItems::create([
            'batches_id' => $batch0302Gula->id,
            'qty' => 25,
            'original_qty' => 25,
            'status' => 1,
        ]);

        $rec0288 = Receiving::create(['pharmacy_id' => 2, 'code' => 'RE-0288', 'status' => 1]);
        $rec0302 = Receiving::create(['pharmacy_id' => 2, 'code' => 'RE-0302', 'status' => 1]);

        $rd0288 = ReceivingDetails::create([
            'receiving_id' => $rec0288->id,
            'receiving_details_code' => 'NT-26-11/0288',
            'creditor_code' => 'KR0346',
            'invoice_number' => '1234567',
            'invoice_date' => '2026-11-18',
            'invoice_ppn' => 'EXCLUDE',
        ]);

        $rd0302 = ReceivingDetails::create([
            'receiving_id' => $rec0302->id,
            'receiving_details_code' => 'NT-26-11/0302',
            'creditor_code' => 'KR0346',
            'invoice_number' => '1234567',
            'invoice_date' => '2026-11-18',
            'invoice_ppn' => 'EXCLUDE',
        ]);

        $oiAsam = DB::table('order_items')->insertGetId(['medicine_id' => $asamUrat->id, 'pack' => 0]);
        $oiGula = DB::table('order_items')->insertGetId(['medicine_id' => $gula->id, 'pack' => 0]);
        $oiKol = DB::table('order_items')->insertGetId(['medicine_id' => $kolesterol->id, 'pack' => 0]);

        ReceivingItems::create([
            'receiving_details_id' => $rd0288->id,
            'order_items_id' => $oiAsam,
            'batches_id' => $batch0288->id,
            'batch' => '00000',
            'expired_date' => '2029-01-01',
            'qty_received' => 25,
            'qty' => 25,
            'raw_price' => 5855,
            'total' => 146375,
            'status' => 1,
        ]);

        // Item 1 & 2 linked directly; Item 3 sengaja batches_id=NULL untuk menguji resolusi batch outlet via nama
        ReceivingItems::create([
            'receiving_details_id' => $rd0302->id,
            'order_items_id' => $oiAsam,
            'batches_id' => $batch0302Asam->id,
            'batch' => '0',
            'expired_date' => '2029-01-01',
            'qty_received' => 25,
            'qty' => 25,
            'raw_price' => 5855,
            'total' => 146375,
            'status' => 1,
        ]);
        ReceivingItems::create([
            'receiving_details_id' => $rd0302->id,
            'order_items_id' => $oiGula,
            'batches_id' => $batch0302Gula->id,
            'batch' => '0',
            'expired_date' => '2029-01-01',
            'qty_received' => 25,
            'qty' => 25,
            'raw_price' => 5036,
            'total' => 125900,
            'status' => 1,
        ]);
        ReceivingItems::create([
            'receiving_details_id' => $rd0302->id,
            'order_items_id' => $oiKol,
            'batches_id' => null,
            'batch' => '0',
            'expired_date' => '2029-01-01',
            'qty_received' => 10,
            'qty' => 10,
            'raw_price' => 18155,
            'total' => 181550,
            'status' => 1,
        ]);

        // Faktur NT-26-11/0288 sudah diretur dengan nomor faktur '1234567'
        $pr0288 = PurchaseReturn::create([
            'return_no' => 'RET-2611/0288',
            'invoice_number' => '1234567',
            'invoice_date' => '2026-11-18',
            'creditor_code' => 'KR0346',
            'pharmacy_id' => 2,
            'user_id' => $this->user->id,
            'receiving_id' => $rd0288->id,
            'total_amount' => 146375,
            'status' => 'dikonfirmasi',
            'is_manual' => false,
        ]);
        PurchaseReturnItem::create([
            'purchase_return_id' => $pr0288->id,
            'medicine_id' => $asamUrat->id,
            'batch_id' => $batch0288->id,
            'medicine_name' => $asamUrat->name,
            'qty' => 25,
            'unit_price' => 5855,
            'subtotal' => 146375,
            'status' => 'dikonfirmasi',
        ]);

        // 1. Faktur 0288 tetap terkunci karena benar-benar sudah diretur
        $res0288 = $this->getJson("/finance/purchase-returns/invoice-items/{$rd0288->id}")->assertOk();
        $this->assertTrue($res0288->json('items.0.is_already_returned'));

        // 2. Faktur 0302 TIDAK boleh terkunci meskipun invoice_number sama-sama '1234567', dan stok outlet terbaca benar
        $res0302 = $this->getJson("/finance/purchase-returns/invoice-items/{$rd0302->id}")->assertOk();
        $items0302 = $res0302->json('items');
        $this->assertCount(3, $items0302);
        foreach ($items0302 as $item) {
            $this->assertFalse($item['is_already_returned']);
        }
        $this->assertEquals(2.0, (float) $items0302[0]['current_stock_unit']);
        $this->assertEquals(25.0, (float) $items0302[1]['current_stock_unit']);

        // 3. Submit retur untuk NT-26-11/0302 harus berhasil disimpan
        $storeRes = $this->postJson('/finance/purchase-returns', [
            'source' => 'invoice',
            'receiving_id' => $rd0302->id,
            'invoice_number' => '1234567',
            'invoice_date' => '2026-11-18',
            'creditor_code' => 'KR0346',
            'items' => [
                [
                    'medicine_id' => $asamUrat->id,
                    'batch_id' => $batch0302Asam->id,
                    'medicine_name' => $asamUrat->name,
                    'unit' => 'PCS',
                    'retur_type' => 'unit',
                    'stock_unit_factor' => 1,
                    'batch_number' => '0',
                    'expired_date' => '2029-01-01',
                    'qty' => 25,
                    'unit_price' => 5855,
                    'reason' => 'ED DEKAT',
                ],
                [
                    'medicine_id' => $gula->id,
                    'batch_id' => $batch0302Gula->id,
                    'medicine_name' => $gula->name,
                    'unit' => 'PCS',
                    'retur_type' => 'unit',
                    'stock_unit_factor' => 1,
                    'batch_number' => '0',
                    'expired_date' => '2029-01-01',
                    'qty' => 25,
                    'unit_price' => 5036,
                    'reason' => 'ED DEKAT',
                ],
            ],
        ]);
        $storeRes->assertOk()->assertJson(['success' => true]);

        // 4. Setelah 0302 diretur, item yang baru diretur terkunci di 0302, sedangkan item ke-3 (KOLESTEROL) belum terkunci
        $res0302After = $this->getJson("/finance/purchase-returns/invoice-items/{$rd0302->id}")->assertOk();
        $this->assertTrue($res0302After->json('items.0.is_already_returned'));
        $this->assertTrue($res0302After->json('items.1.is_already_returned'));
        $this->assertFalse($res0302After->json('items.2.is_already_returned'));

        // 5. Submit ulang item yang sama pada faktur 0302 harus ditolak (422)
        $dupRes = $this->withExceptionHandling()->postJson('/finance/purchase-returns', [
            'source' => 'invoice',
            'receiving_id' => $rd0302->id,
            'invoice_number' => '1234567',
            'invoice_date' => '2026-11-18',
            'creditor_code' => 'KR0346',
            'items' => [
                [
                    'medicine_id' => $asamUrat->id,
                    'batch_id' => $batch0302Asam->id,
                    'medicine_name' => $asamUrat->name,
                    'unit' => 'PCS',
                    'retur_type' => 'unit',
                    'stock_unit_factor' => 1,
                    'batch_number' => '0',
                    'expired_date' => '2029-01-01',
                    'qty' => 25,
                    'unit_price' => 5855,
                    'reason' => 'ED DEKAT',
                ],
            ],
        ]);
        $dupRes->assertStatus(422);
    }

    public function test_legacy_manual_return_without_receiving_id_still_locks_matching_creditor_and_pharmacy_only(): void
    {
        $med = Medicines::create([
            'code' => 'M010',
            'name' => 'OBAT LEGACY',
            'unit' => 'PCS',
            'content' => 1,
            'factory_id' => 1,
            'stock' => 10,
            'raw_price' => 1000,
        ]);

        $batch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 2,
            'name' => 'B001',
            'expired_date' => '2028-01-01',
            'stock' => 10,
            'status' => 1,
        ]);

        $recBranch2 = Receiving::create(['pharmacy_id' => 2, 'code' => 'RE-B2', 'status' => 1]);
        $recBranch9 = Receiving::create(['pharmacy_id' => 9, 'code' => 'RE-B9', 'status' => 1]);

        $rdBranch2 = ReceivingDetails::create([
            'receiving_id' => $recBranch2->id,
            'receiving_details_code' => 'NT-26-11/9001',
            'creditor_code' => 'KR0346',
            'invoice_number' => 'MAN-001',
            'invoice_date' => '2026-11-18',
            'invoice_ppn' => 'EXCLUDE',
        ]);
        $rdBranch9 = ReceivingDetails::create([
            'receiving_id' => $recBranch9->id,
            'receiving_details_code' => 'NT-26-11/9002',
            'creditor_code' => 'KR0346',
            'invoice_number' => 'MAN-001',
            'invoice_date' => '2026-11-18',
            'invoice_ppn' => 'EXCLUDE',
        ]);

        $oi = DB::table('order_items')->insertGetId(['medicine_id' => $med->id, 'pack' => 0]);

        ReceivingItems::create([
            'receiving_details_id' => $rdBranch2->id,
            'order_items_id' => $oi,
            'batches_id' => $batch->id,
            'batch' => 'B001',
            'expired_date' => '2028-01-01',
            'qty_received' => 5,
            'qty' => 5,
            'raw_price' => 1000,
            'total' => 5000,
            'status' => 1,
        ]);
        ReceivingItems::create([
            'receiving_details_id' => $rdBranch9->id,
            'order_items_id' => $oi,
            'batches_id' => $batch->id,
            'batch' => 'B001',
            'expired_date' => '2028-01-01',
            'qty_received' => 5,
            'qty' => 5,
            'raw_price' => 1000,
            'total' => 5000,
            'status' => 1,
        ]);

        // Retur manual (receiving_id = NULL) untuk MAN-001 di cabang 2
        $manualPr = PurchaseReturn::create([
            'return_no' => 'RET-2611/9001',
            'invoice_number' => 'MAN-001',
            'invoice_date' => '2026-11-18',
            'creditor_code' => 'KR0346',
            'pharmacy_id' => 2,
            'user_id' => $this->user->id,
            'receiving_id' => null,
            'total_amount' => 5000,
            'status' => 'dikonfirmasi',
            'is_manual' => true,
        ]);
        PurchaseReturnItem::create([
            'purchase_return_id' => $manualPr->id,
            'medicine_id' => $med->id,
            'medicine_name' => $med->name,
            'qty' => 5,
            'unit_price' => 1000,
            'subtotal' => 5000,
            'status' => 'dikonfirmasi',
        ]);

        // Cabang 2 & KR0346 sama -> tetap terkunci
        $resB2 = $this->getJson("/finance/purchase-returns/invoice-items/{$rdBranch2->id}")->assertOk();
        $this->assertTrue($resB2->json('items.0.is_already_returned'));

        // Cabang 9 dengan nomor faktur sama -> TIDAK terkunci
        $resB9 = $this->getJson("/finance/purchase-returns/invoice-items/{$rdBranch9->id}")->assertOk();
        $this->assertFalse($resB9->json('items.0.is_already_returned'));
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

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->default('PCS');
            $table->string('packaging')->nullable();
            $table->integer('content')->default(1);
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->double('stock')->default(0);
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
            $table->double('stock')->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('source_pharmacy_id')->nullable();
            $table->unsignedBigInteger('destination_pharmacy_id')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transfer_id')->nullable();
            $table->unsignedBigInteger('batches_id');
            $table->unsignedBigInteger('source_batches_id')->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('etalases_id')->nullable();
            $table->double('qty')->default(0);
            $table->double('original_qty')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('etalases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('name')->default('Etalase');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('code')->nullable();
            $table->date('date')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('receiving_details_code')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->string('invoice_ppn')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id');
            $table->boolean('pack')->default(false);
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id')->nullable();
            $table->unsignedBigInteger('order_items_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->string('batch')->nullable();
            $table->date('expired_date')->nullable();
            $table->double('qty_received')->nullable();
            $table->double('qty')->nullable();
            $table->double('raw_price')->nullable();
            $table->double('discount')->default(0);
            $table->double('extra_discount')->default(0);
            $table->double('total')->nullable();
            $table->boolean('receipt_is_pack')->nullable();
            $table->integer('stock_unit_factor')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('return_policies', function (Blueprint $table) {
            $table->id();
            $table->string('creditor_code');
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->string('factory_name')->nullable();
            $table->boolean('is_returnable')->default(true);
            $table->integer('months_before_ed')->default(3);
            $table->integer('months_after_ed')->default(0);
            $table->text('notes')->nullable();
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
            $table->string('unit')->default('PCS');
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
            $table->string('deduction_note')->nullable();
            $table->timestamps();
        });

        Schema::create('items_log', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code')->nullable();
            $table->string('code')->nullable();
            $table->string('type')->nullable();
            $table->unsignedBigInteger('medicine_id');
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
    }
}

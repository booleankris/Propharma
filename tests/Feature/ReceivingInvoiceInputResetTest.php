<?php

namespace Tests\Feature;

use App\Http\Controllers\Orders\ReceivingController;
use App\Models\Creditor;
use App\Models\Medicines;
use App\Models\Order;
use App\Models\OrderItems;
use App\Models\Receiving;
use App\Models\ReceivingDetails;
use App\Models\ReceivingItems;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReceivingInvoiceInputResetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('ppn_type')->nullable();
            $table->integer('credit_time')->default(30);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('packaging')->nullable();
            $table->string('unit')->nullable();
            $table->integer('content')->default(1);
            $table->double('stock')->default(0);
            $table->double('raw_price')->default(10000);
            $table->double('het_price')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('code')->nullable();
            $table->string('date')->nullable();
            $table->integer('status')->default(1);
            $table->boolean('is_consolidation')->default(false);
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('medicine_id');
            $table->string('order_items_code')->nullable();
            $table->string('creditor_code')->nullable();
            $table->double('quantity')->default(0);
            $table->double('original_quantity')->nullable();
            $table->double('price')->default(0);
            $table->double('total')->default(0);
            $table->boolean('pack')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('order_item_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('source_order_item_id')->nullable();
            $table->unsignedBigInteger('target_order_item_id')->nullable();
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('name');
            $table->date('expired_date')->nullable();
            $table->double('stock')->default(0);
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->unsignedBigInteger('creditors_id')->nullable();
            $table->string('code')->nullable();
            $table->string('date')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id');
            $table->string('sp_code')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('receiving_details_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('invoice_due')->nullable();
            $table->integer('invoice_times')->default(0);
            $table->string('invoice_payment')->nullable();
            $table->string('invoice_ppn')->nullable();
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id');
            $table->unsignedBigInteger('order_items_id');
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->double('qty_received')->default(0);
            $table->double('qty')->default(0);
            $table->boolean('receipt_is_pack')->nullable();
            $table->integer('stock_unit_factor')->default(1);
            $table->double('raw_price')->default(0);
            $table->double('discount')->default(0);
            $table->double('extra_discount')->default(0);
            $table->double('total')->default(0);
            $table->string('batch')->nullable();
            $table->string('expired_date')->nullable();
            $table->string('location')->nullable();
            $table->string('etalase')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transfer_id');
            $table->unsignedBigInteger('batches_id');
            $table->unsignedBigInteger('receiving_items_id')->nullable();
            $table->unsignedBigInteger('etalases_id')->default(99);
            $table->double('qty')->default(0);
            $table->double('original_qty')->default(0);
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
            $table->double('total')->default(0);
            $table->string('date')->nullable();
            $table->integer('status')->default(2);
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT MULAWARMAN', 'address' => 'Jl. Mulawarman'],
            ['id' => 9, 'name' => 'GUDANG PMI', 'address' => 'Jl. PMI'],
        ]);

        Creditor::create([
            'code' => 'PBF-BSP',
            'name' => 'BINA SAN PRIMA, PT',
            'ppn_type' => 'EXCLUDE',
            'credit_time' => 30,
            'status' => 1,
        ]);

        Medicines::create([
            'id' => 1,
            'code' => 'OBT-001',
            'name' => 'SANORINE BIRU 80 ML',
            'packaging' => 'BOTOL',
            'unit' => 'BOTOL',
            'content' => 1,
            'stock' => 0,
            'raw_price' => 10250,
        ]);
    }

    public function test_receiving_view_starts_with_empty_invoice_and_does_not_autofill_existing_faktur(): void
    {
        $order = Order::create([
            'pharmacy_id' => 1,
            'code' => '2612OR0083',
            'date' => '12/12/2026',
            'status' => 2,
            'is_consolidation' => false,
        ]);

        $creditor = Creditor::first();
        $transaction = (object) [
            'id' => 10,
            'invoice_number' => 'LEGACY-HEADER-INV',
            'invoice_date' => '12/12/2026',
            'invoice_times' => 30,
            'invoice_due' => '2027-01-11',
        ];
        $allFakturs = collect([
            (object) [
                'id' => 55,
                'creditor_code' => $creditor->code,
                'receiving_details_code' => 'NT-26-12/0003',
                'sp_code' => 'SP-001',
                'invoice_number' => 'IOJD93929392',
            ],
        ]);

        $source = file_get_contents(resource_path('views/orders/receiving.blade.php'));
        $source = str_replace([
            "@extends('layouts.app')",
            "@section('title', 'Sales Data')",
            "@section('style')",
            "@section('content')",
            "@section('scripts')",
            '@endsection',
        ], '', $source);

        $html = Blade::render($source, [
            'id' => $order->id,
            'order_id' => $order->id,
            'order_code' => $order->code,
            'receiving_id' => 10,
            'receiving_code' => 'RCV-2612-0010',
            'transaction' => $transaction,
            'creditorOption' => collect([$creditor]),
            'allFakturs' => $allFakturs,
            'hasSavedBatches' => true,
            'draftFakturSummaries' => [],
            'd_price' => 0,
            'd_ppn' => 0,
            'd_total' => 0,
            'now' => '12/12/2026',
            'datenow' => '2026-12-12',
        ]);

        // Input Nomor Faktur * wajib kosong saat render awal (tidak mengambil legacy/existing faktur)
        $this->assertMatchesRegularExpression('/<input[^>]*id="invoice_number"[^>]*value=""/', $html);
        $this->assertStringNotContainsString('value="LEGACY-HEADER-INV"', $html);
        $this->assertStringNotContainsString('value="IOJD93929392"', $html);

        // Selecting Cari Kreditur * must clear Nomor Faktur * and not auto-pick old faktur
        $this->assertStringContainsString('clearActiveInvoiceInput();', $html);
        $this->assertStringNotContainsString('$printFaktur.val(lastVisibleOptionVal).trigger(\'change\')', $html);

        // #print_faktur change handler must not overwrite #invoice_number
        $this->assertDoesNotMatchRegularExpression('/\$\(\'#print_faktur\'\)\.on\(\'change\',\s*function\s*\(\)\s*\{[^}]*invoice_number/s', $html);

        // saveOrder success must clear draftFakturSummaries, rebuild options, and clear active invoice input
        $this->assertMatchesRegularExpression('/resetInputs\(\);\s*draftFakturSummaries = \{\};.*?clearActiveInvoiceInput\(\);/s', $html);
    }

    public function test_save_order_returns_all_fakturs_and_posts_draft_items_to_stock(): void
    {
        $order = Order::create([
            'id' => 1,
            'pharmacy_id' => 9,
            'code' => '2612OR0083',
            'date' => '12/12/2026',
            'status' => 2,
            'is_consolidation' => false,
        ]);

        $orderItem = OrderItems::create([
            'id' => 1,
            'order_id' => $order->id,
            'medicine_id' => 1,
            'order_items_code' => 'SP-001',
            'creditor_code' => 'PBF-BSP',
            'quantity' => 5,
            'price' => 10250,
            'total' => 51250,
            'pack' => 0,
            'status' => 1,
        ]);

        $receiving = Receiving::create([
            'id' => 10,
            'pharmacy_id' => 9,
            'code' => 'RCV-2612-0010',
            'date' => '12/12/2026',
            'status' => 0,
        ]);
        $order->update(['receiving_id' => $receiving->id]);

        $existingDetail = ReceivingDetails::create([
            'receiving_id' => $receiving->id,
            'sp_code' => 'SP-001',
            'creditor_code' => 'PBF-BSP',
            'receiving_details_code' => 'NT-26-12/0003',
            'invoice_number' => 'IOJD93929392',
            'invoice_date' => '2026-12-10',
            'invoice_due' => '2027-01-09',
            'invoice_times' => 30,
            'invoice_payment' => 'KREDIT',
            'invoice_ppn' => 'EXCLUDE',
        ]);
        $existingBatchId = DB::table('batches')->insertGetId([
            'medicine_id' => 1,
            'pharmacy_id' => 9,
            'name' => 'BATCH-OLD',
            'expired_date' => '2028-01-01',
            'stock' => 2,
            'status' => 0,
        ]);
        ReceivingItems::create([
            'receiving_details_id' => $existingDetail->id,
            'order_items_id' => $orderItem->id,
            'batches_id' => $existingBatchId,
            'qty_received' => 2,
            'qty' => 2,
            'raw_price' => 10250,
            'batch' => 'BATCH-OLD',
            'expired_date' => '2028-01-01',
            'status' => 'Diterima Kurang',
        ]);

        $draftDetail = ReceivingDetails::create([
            'receiving_id' => $receiving->id,
            'sp_code' => 'SP-001',
            'creditor_code' => 'PBF-BSP',
            'receiving_details_code' => 'NT-26-12/0004',
            'invoice_number' => 'INV-BARU-2026',
            'invoice_date' => '2026-12-12',
            'invoice_due' => '2027-01-11',
            'invoice_times' => 30,
            'invoice_payment' => 'KREDIT',
            'invoice_ppn' => 'EXCLUDE',
        ]);
        $draftItem = ReceivingItems::create([
            'receiving_details_id' => $draftDetail->id,
            'order_items_id' => $orderItem->id,
            'batches_id' => null,
            'qty_received' => 1,
            'qty' => 1,
            'raw_price' => 10250,
            'batch' => 'BATCH-NEW',
            'expired_date' => '2028-06-01',
            'status' => 'Diterima Kurang',
        ]);

        $controller = app(ReceivingController::class);
        $response = $controller->saveOrder(new Request([
            'receivingid' => $receiving->id,
            'orderid' => $order->id,
        ]));

        $payload = $response->getData(true);
        $this->assertTrue($payload['success']);
        $this->assertNotNull($draftItem->fresh()->batches_id);
        $this->assertArrayHasKey('all_fakturs', $payload);
        $this->assertSame(
            ['IOJD93929392', 'INV-BARU-2026'],
            array_column($payload['all_fakturs'], 'invoice_number')
        );
    }
}

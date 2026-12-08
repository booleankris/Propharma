<?php

namespace Tests\Unit;

use App\Http\Controllers\Orders\ReceivingController;
use App\Http\Controllers\StockRevisionController;
use App\Models\Batches;
use App\Models\Creditor;
use App\Models\Etalases;
use App\Models\ItemsLog;
use App\Models\Medicines;
use App\Models\MedicineTransferItems;
use App\Models\MedicineTransfers;
use App\Models\Order;
use App\Models\OrderItems;
use App\Models\Pharmacies;
use App\Models\Receiving;
use App\Models\ReceivingDetails;
use App\Models\ReceivingItems;
use App\Models\User;
use App\Services\StockLedgerService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReceivingUnreversedDeletionGuardTest extends TestCase
{
    private Pharmacies $branch;
    private User $user;
    private Creditor $creditorA;
    private Creditor $creditorB;
    private Medicines $medicine;
    private Etalases $etalase99;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        DB::connection('sqlite')->getPdo()->sqliteCreateFunction(
            'CONCAT',
            static fn (...$parts) => implode('', array_map(static fn ($v) => (string) $v, $parts))
        );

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
            $table->string('email')->nullable();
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

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('ppn_type')->nullable();
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->default('TAB');
            $table->string('packaging')->nullable();
            $table->integer('content')->default(30);
            $table->double('stock')->default(0);
            $table->double('raw_price')->default(0);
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
            $table->unsignedBigInteger('pharmacy_id')->default(2);
            $table->string('name');
            $table->date('expired_date')->nullable();
            $table->double('stock')->default(0);
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(2);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('code')->nullable();
            $table->string('date')->nullable();
            $table->integer('status')->default(1);
            $table->boolean('is_consolidation')->default(false);
            $table->string('consolidation_key')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('medicine_id');
            $table->string('order_items_code')->nullable();
            $table->string('creditor_code')->nullable();
            $table->boolean('pack')->default(true);
            $table->double('price')->default(0);
            $table->double('quantity')->default(0);
            $table->double('total')->default(0);
            $table->text('note')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(2);
            $table->string('code')->nullable();
            $table->string('date')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id');
            $table->string('sp_code')->nullable();
            $table->string('receiving_details_code')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->integer('invoice_times')->nullable();
            $table->date('invoice_due')->nullable();
            $table->string('invoice_payment')->default('KREDIT');
            $table->string('invoice_ppn')->nullable();
            $table->boolean('is_submitted')->default(false);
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
            $table->integer('stock_unit_factor')->nullable();
            $table->double('raw_price')->default(0);
            $table->double('discount')->default(0);
            $table->double('extra_discount')->default(0);
            $table->double('subtotal')->default(0);
            $table->double('total')->default(0);
            $table->string('batch')->nullable();
            $table->date('expired_date')->nullable();
            $table->string('status')->default('Diterima Lengkap');
            $table->timestamps();
        });

        Schema::create('medicine_transfer_sequences', function (Blueprint $table) {
            $table->string('prefix', 16)->primary();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('source_pharmacy_id')->nullable();
            $table->unsignedBigInteger('destination_pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transfer_id');
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('receiving_items_id')->nullable();
            $table->unsignedBigInteger('source_batches_id')->nullable();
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
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->double('qty')->default(0);
            $table->double('qty_before')->default(0);
            $table->double('qty_after')->default(0);
            $table->string('total')->default('0');
            $table->dateTime('date')->nullable();
            $table->integer('status')->default(0);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->unsignedBigInteger('receiving_detail_id')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('revision_code');
            $table->unsignedBigInteger('pharmacy_id');
            $table->string('target_mode');
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('user_id');
            $table->string('reason');
            $table->text('notes')->nullable();
            $table->integer('db_stock_before')->default(0);
            $table->integer('db_stock_after')->default(0);
            $table->integer('ledger_balance_before')->default(0);
            $table->integer('ledger_balance_after')->default(0);
            $table->integer('ledger_delta')->default(0);
            $table->text('batch_details')->nullable();
            $table->unsignedBigInteger('items_log_id')->nullable();
            $table->timestamps();
        });

        $this->branch = Pharmacies::create([
            'id' => 2,
            'name' => 'SAHABAT MULAWARMAN',
            'status' => 1,
        ]);

        $this->user = User::create([
            'id' => 10,
            'name' => 'Admin Mulawarman',
            'pharmacy_id' => 2,
        ]);
        $role = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
        $perm = Permission::create(['name' => 'supplies.revision', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);
        $this->user->assignRole($role);
        Auth::login($this->user);
        session(['active_pharmacy_id' => 2]);

        $this->etalase99 = Etalases::create([
            'id' => 99,
            'name' => 'Penerimaan Cabang',
            'pharmacy_id' => 2,
            'status' => 1,
        ]);

        $this->creditorA = Creditor::create([
            'code' => 'AAM',
            'name' => 'ANUGRAH ARGON MEDICA, PT',
            'ppn_type' => 'EXCLUDE',
        ]);
        $this->creditorB = Creditor::create([
            'code' => 'MSA',
            'name' => 'MAHAKAM SEJAHTERA ABADI, PT',
            'ppn_type' => 'EXCLUDE',
        ]);

        $this->medicine = Medicines::create([
            'id' => 1963,
            'code' => 'FST40',
            'name' => 'FESTARIC TAB 40 MG @30',
            'unit' => 'TAB',
            'packaging' => 'BOX',
            'content' => 30,
            'stock' => 30,
        ]);
    }

    private function makeReceivingController(): ReceivingController
    {
        return new class extends ReceivingController {
            private int $seq = 1;

            public function generateTransfersCode()
            {
                return now()->format('ym') . 'MUT' . str_pad((string) ($this->seq++), 5, '0', STR_PAD_LEFT);
            }
        };
    }

    public function test_delete_legacy_mismatched_unit_receipt_caps_at_logged_ledger_qty_and_records_zero_unreversed(): void
    {
        $batch = Batches::create([
            'medicine_id' => $this->medicine->id,
            'pharmacy_id' => 2,
            'name' => 'F0711',
            'expired_date' => '2027-07-01',
            'stock' => 0,
        ]);

        $order = Order::create(['pharmacy_id' => 2, 'code' => '2610OR0001', 'status' => 2]);
        $orderItem = OrderItems::create([
            'order_id' => $order->id,
            'medicine_id' => $this->medicine->id,
            'order_items_code' => 'SP-100',
            'creditor_code' => $this->creditorA->code,
            'pack' => 1,
            'price' => 157500,
            'quantity' => 1,
            'total' => 157500,
            'status' => 2,
        ]);
        $receiving = Receiving::create(['pharmacy_id' => 2, 'code' => '2610RE1004', 'date' => '2026-10-19', 'status' => 2]);
        $detail = ReceivingDetails::create([
            'receiving_id' => $receiving->id,
            'sp_code' => 'SP-100',
            'receiving_details_code' => 'NT-26-10/0100',
            'creditor_code' => $this->creditorA->code,
            'invoice_number' => 'INV-OLD-1',
        ]);
        // Legacy bug state: qty_received=30 (pcs) while backfilled stock_unit_factor=30 -> 30*30 = 900,
        // even though items_log ONLY ever received 1 + 29 = 30 units.
        $item = ReceivingItems::create([
            'receiving_details_id' => $detail->id,
            'order_items_id' => $orderItem->id,
            'batches_id' => $batch->id,
            'qty_received' => 30,
            'qty' => 30,
            'receipt_is_pack' => 1,
            'stock_unit_factor' => 30,
            'total' => 157500,
            'batch' => 'F0711',
            'expired_date' => '2027-07-01',
        ]);

        $trf = MedicineTransfers::create(['code' => 'TRF-1', 'status' => 1]);
        MedicineTransferItems::create([
            'medicine_transfer_id' => $trf->id,
            'batches_id' => $batch->id,
            'receiving_items_id' => $item->id,
            'etalases_id' => 99,
            'qty' => 30,
            'original_qty' => 30,
            'status' => 1,
        ]);

        ItemsLog::create([
            'transaction_code' => '2610RE1004',
            'code' => '2610LOG-0001',
            'type' => 'OR',
            'medicine_id' => $this->medicine->id,
            'batches_id' => $batch->id,
            'qty' => 1,
            'qty_before' => 0,
            'qty_after' => 1,
            'total' => '157500',
            'date' => '2026-10-19 20:49:00',
            'status' => 2,
            'user_id' => $this->user->id,
        ]);
        ItemsLog::create([
            'transaction_code' => 'REV-' . $item->id,
            'code' => '2610LOG-0002',
            'type' => 'RV',
            'medicine_id' => $this->medicine->id,
            'batches_id' => $batch->id,
            'qty' => 29,
            'qty_before' => 1,
            'qty_after' => 30,
            'total' => '0',
            'date' => '2026-10-19 21:28:19',
            'status' => 8,
            'user_id' => $this->user->id,
        ]);

        $res = $this->makeReceivingController()->deleteReceivingItem($item->id);
        $this->assertSame(200, $res->getStatusCode());

        $delLog = ItemsLog::where('transaction_code', 'REV-DEL-' . $item->id)->first();
        $this->assertNotNull($delLog);
        $this->assertSame(-30.0, (float) $delLog->qty);
        $this->assertSame(0.0, (float) $delLog->total);
    }

    public function test_unrelated_new_bpba_save_order_is_never_absorbed_by_prior_deleted_receipt_debt(): void
    {
        $oldBatch = Batches::create([
            'medicine_id' => $this->medicine->id,
            'pharmacy_id' => 2,
            'name' => 'F0711',
            'expired_date' => '2027-07-01',
            'stock' => 0,
        ]);

        // Order 1 (Creditor A) created & deleted leaving unreversed total = 30
        $order1 = Order::create(['pharmacy_id' => 2, 'code' => '2610OR0001', 'status' => 2]);
        $rec1 = Receiving::create(['pharmacy_id' => 2, 'code' => '2610RE1004', 'date' => '2026-10-19', 'status' => 2]);
        $order1->update(['receiving_id' => $rec1->id]);
        ReceivingDetails::create([
            'receiving_id' => $rec1->id,
            'sp_code' => 'SP-OLD',
            'receiving_details_code' => 'NT-26-10/0100',
            'creditor_code' => $this->creditorA->code,
            'invoice_number' => 'INV-OLD',
        ]);
        ItemsLog::create([
            'transaction_code' => '2610RE1004',
            'code' => '2610LOG-0001',
            'type' => 'OR',
            'medicine_id' => $this->medicine->id,
            'batches_id' => $oldBatch->id,
            'qty' => 30,
            'qty_before' => 0,
            'qty_after' => 30,
            'total' => '157500',
            'date' => '2026-10-19 10:00:00',
            'status' => 2,
            'user_id' => $this->user->id,
        ]);
        $revDel = ItemsLog::create([
            'transaction_code' => 'REV-DEL-7547',
            'code' => '2611LOG-0010',
            'type' => 'RV',
            'medicine_id' => $this->medicine->id,
            'batches_id' => $oldBatch->id,
            'qty' => 0,
            'qty_before' => 0,
            'qty_after' => 0,
            'total' => '30',
            'date' => '2026-11-17 16:17:58',
            'status' => 9,
            'user_id' => $this->user->id,
        ]);

        // Unrelated new Order 2 (Creditor B / F18524, 2 boxes = 60 tabs)
        $order2 = Order::create(['pharmacy_id' => 2, 'code' => '2611OR0143', 'status' => 1]);
        $rec2 = Receiving::create(['pharmacy_id' => 2, 'code' => '2611RE1125', 'date' => '2026-11-19', 'status' => 0]);
        $order2->update(['receiving_id' => $rec2->id]);
        $oi2 = OrderItems::create([
            'order_id' => $order2->id,
            'medicine_id' => $this->medicine->id,
            'order_items_code' => 'SP-2611',
            'creditor_code' => $this->creditorB->code,
            'pack' => 1,
            'price' => 151200,
            'quantity' => 2,
            'total' => 302400,
            'status' => 1,
        ]);
        $rd2 = ReceivingDetails::create([
            'receiving_id' => $rec2->id,
            'sp_code' => 'SP-2611',
            'receiving_details_code' => 'NT-26-11/0297',
            'creditor_code' => $this->creditorB->code,
            'invoice_number' => 'F18524',
            'invoice_date' => '2026-11-18',
        ]);
        $ri2 = ReceivingItems::create([
            'receiving_details_id' => $rd2->id,
            'order_items_id' => $oi2->id,
            'batches_id' => null,
            'qty_received' => 2,
            'qty' => 2,
            'receipt_is_pack' => 1,
            'stock_unit_factor' => 30,
            'total' => 302400,
            'batch' => '0711',
            'expired_date' => '2027-07-01',
        ]);

        $res = $this->makeReceivingController()->saveOrder(new Request([
            'receivingid' => $rec2->id,
            'orderid' => $order2->id,
        ]));
        $this->assertTrue($res->getData(true)['success']);

        $mti2 = MedicineTransferItems::where('receiving_items_id', $ri2->id)->first();
        $this->assertNotNull($mti2);
        $this->assertSame(60.0, (float) $mti2->original_qty);
        $this->assertSame(60.0, (float) $mti2->qty);

        $log2 = ItemsLog::where('transaction_code', '2611RE1125')
            ->where('medicine_id', $this->medicine->id)
            ->first();
        $this->assertNotNull($log2);
        $this->assertSame(60.0, (float) $log2->qty);
        $this->assertSame(30.0, (float) $revDel->fresh()->total);
    }

    public function test_same_order_replacement_still_absorbs_before_reconciliation_and_clears_on_revision(): void
    {
        $batch = Batches::create([
            'medicine_id' => $this->medicine->id,
            'pharmacy_id' => 2,
            'name' => 'B-SAME',
            'expired_date' => '2027-07-01',
            'stock' => 0,
        ]);

        $order = Order::create(['pharmacy_id' => 2, 'code' => '2611OR0010', 'status' => 1]);
        $rec = Receiving::create(['pharmacy_id' => 2, 'code' => '2611RE0010', 'date' => '2026-11-10', 'status' => 0]);
        $order->update(['receiving_id' => $rec->id]);
        $oi = OrderItems::create([
            'order_id' => $order->id,
            'medicine_id' => $this->medicine->id,
            'order_items_code' => 'SP-SAME',
            'creditor_code' => $this->creditorA->code,
            'pack' => 1,
            'price' => 151200,
            'quantity' => 2,
            'total' => 302400,
            'status' => 1,
        ]);
        $rd = ReceivingDetails::create([
            'receiving_id' => $rec->id,
            'sp_code' => 'SP-SAME',
            'receiving_details_code' => 'NT-26-11/0010',
            'creditor_code' => $this->creditorA->code,
            'invoice_number' => 'INV-SAME',
        ]);
        ItemsLog::create([
            'transaction_code' => '2611RE0010',
            'code' => '2611LOG-0001',
            'type' => 'OR',
            'medicine_id' => $this->medicine->id,
            'batches_id' => $batch->id,
            'qty' => 60,
            'qty_before' => 0,
            'qty_after' => 60,
            'total' => '302400',
            'date' => '2026-11-10 10:00:00',
            'status' => 2,
            'user_id' => $this->user->id,
        ]);
        // Suppose 20 sold, 40 reversed -> unreversed 20 remains
        $revDel = ItemsLog::create([
            'transaction_code' => 'REV-DEL-10',
            'code' => '2611LOG-0002',
            'type' => 'RV',
            'medicine_id' => $this->medicine->id,
            'batches_id' => $batch->id,
            'qty' => -40,
            'qty_before' => 40,
            'qty_after' => 0,
            'total' => '20',
            'date' => '2026-11-10 12:00:00',
            'status' => 9,
            'user_id' => $this->user->id,
        ]);

        // Re-adding on the SAME order absorbs the 20 unreversed units and adds 40
        $riReplacement = ReceivingItems::create([
            'receiving_details_id' => $rd->id,
            'order_items_id' => $oi->id,
            'batches_id' => null,
            'qty_received' => 2,
            'qty' => 2,
            'receipt_is_pack' => 1,
            'stock_unit_factor' => 30,
            'total' => 302400,
            'batch' => 'B-SAME',
            'expired_date' => '2027-07-01',
        ]);

        $res = $this->makeReceivingController()->saveOrder(new Request([
            'receivingid' => $rec->id,
            'orderid' => $order->id,
        ]));
        $this->assertTrue($res->getData(true)['success']);

        $mtiRep = MedicineTransferItems::where('receiving_items_id', $riReplacement->id)->first();
        $this->assertSame(60.0, (float) $mtiRep->original_qty);
        $this->assertSame(40.0, (float) $mtiRep->qty);
        $this->assertSame(0.0, (float) $revDel->fresh()->total);

        // If another status=9 debt existed BEFORE a Stock Revision, StockRevisionController clears it
        $staleDel = ItemsLog::create([
            'transaction_code' => 'REV-DEL-11',
            'code' => '2611LOG-0003',
            'type' => 'RV',
            'medicine_id' => $this->medicine->id,
            'batches_id' => $batch->id,
            'qty' => 0,
            'qty_before' => 40,
            'qty_after' => 40,
            'total' => '50',
            'date' => '2026-11-11 09:00:00',
            'status' => 9,
            'user_id' => $this->user->id,
        ]);

        $nonNumericDel = ItemsLog::create([
            'transaction_code' => 'REV-DEL-12',
            'code' => '2611LOG-0004',
            'type' => 'RV',
            'medicine_id' => $this->medicine->id,
            'batches_id' => $batch->id,
            'qty' => 0,
            'qty_before' => 40,
            'qty_after' => 40,
            'total' => '-',
            'date' => '2026-11-11 09:05:00',
            'status' => 9,
            'user_id' => $this->user->id,
        ]);

        $summary = app(StockLedgerService::class)->getMedicineLedgerSummary($this->medicine->id, 2, 'pelayanan');
        $revRes = app(StockRevisionController::class)->store(Request::create('/stock-revision', 'POST', [
            'medicine_id' => $this->medicine->id,
            'target_mode' => 'pelayanan',
            'reason' => 'Rekonsiliasi stok pasca penghapusan penerimaan',
            'expected_db_stock' => $summary['db_stock'],
            'expected_ledger_balance' => $summary['ledger_balance'],
            'batches' => [
                ['batch_id' => $batch->id, 'new_qty' => 40],
            ],
        ]));
        $this->assertSame(200, $revRes->getStatusCode());
        $this->assertSame(0.0, (float) $staleDel->fresh()->total);
        $this->assertSame('-', $nonNumericDel->fresh()->total);
    }
}

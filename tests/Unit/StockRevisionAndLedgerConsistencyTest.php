<?php

namespace Tests\Unit;

use App\Http\Controllers\StockRevisionController;
use App\Models\Batches;
use App\Models\Etalases;
use App\Models\ItemsLog;
use App\Models\Medicines;
use App\Models\MedicineTransfers;
use App\Models\MedicineTransferItems;
use App\Models\Pharmacies;
use App\Models\StockRevision;
use App\Models\User;
use App\Services\ConsignmentService;
use App\Services\Finance\NeracaReportService;
use App\Services\StockLedgerService;
use App\Support\PermissionCatalog;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StockRevisionAndLedgerConsistencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        // SQLite lacks MySQL's CONCAT() used by StockLedgerService::effectiveDateSql()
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

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->string('shift_in')->nullable();
            $table->string('shift_out')->nullable();
            $table->integer('total_retur')->default(0);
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

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->default('TAB');
            $table->string('packaging')->nullable();
            $table->integer('content')->default(1);
            $table->double('raw_price')->default(0);
            $table->double('stock')->default(0);
            $table->integer('status')->default(1);
            $table->string('barcode')->nullable();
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

        Schema::create('etalases', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->integer('status')->default(1);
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

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->integer('status')->default(1);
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

        Schema::create('items_log', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code')->nullable();
            $table->string('code')->nullable();
            $table->string('type')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->double('qty')->default(0);
            $table->double('qty_before')->default(0);
            $table->double('qty_after')->default(0);
            $table->double('total')->default(0);
            $table->dateTime('date')->nullable();
            $table->integer('status')->default(6);
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('revision_code', 50);
            $table->unsignedBigInteger('pharmacy_id');
            $table->string('target_mode', 20)->default('pelayanan');
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('reason', 255);
            $table->text('notes')->nullable();
            $table->integer('db_stock_before')->default(0);
            $table->integer('db_stock_after')->default(0);
            $table->integer('ledger_balance_before')->default(0);
            $table->integer('ledger_balance_after')->default(0);
            $table->integer('ledger_delta')->default(0);
            $table->json('batch_details')->nullable();
            $table->unsignedBigInteger('items_log_id')->nullable();
            $table->timestamps();
        });

        Pharmacies::create(['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1]);
        Pharmacies::create(['id' => 3, 'name' => 'SAHABAT MULAWARMAN', 'status' => 1]);
        Pharmacies::create(['id' => 9, 'name' => 'GUDANG PMI', 'status' => 1]);
    }

    public function test_ledger_locks_opening_stock_from_so_saldo_awal_even_when_warehouse_batches_are_negative(): void
    {
        $med = Medicines::create([
            'code' => 'FIESTA01',
            'name' => '-FIESTA INTIM WARM GEL 70 ML',
            'unit' => 'BTL',
            'stock' => -8,
        ]);

        $opnBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'OPN-20281015',
            'expired_date' => '2028-10-15',
            'stock' => 0,
        ]);
        $b346 = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'LWJ24346',
            'expired_date' => '2027-09-01',
            'stock' => -6,
        ]);
        $b260 = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'LWJ24260',
            'expired_date' => '2027-06-01',
            'stock' => -3,
        ]);
        $b215 = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'LWJ24215',
            'expired_date' => '2027-04-01',
            'stock' => 1,
        ]);

        $recId = DB::table('receiving')->insertGetId([
            'pharmacy_id' => 9,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ItemsLog::create([
            'transaction_code' => 'SO-26101375',
            'code' => '2610LOG-0001',
            'type' => 'SO-SALDO-AWAL',
            'medicine_id' => $med->id,
            'qty' => 0,
            'qty_before' => 0,
            'qty_after' => 0,
            'total' => 0,
            'date' => '2026-10-11 23:59:59',
            'status' => 5,
            'batches_id' => $opnBatch->id,
        ]);
        ItemsLog::create([
            'transaction_code' => '2610RE0957',
            'code' => '2610LOG-0002',
            'type' => 'OR',
            'medicine_id' => $med->id,
            'receiving_id' => $recId,
            'qty' => 10,
            'qty_before' => 0,
            'qty_after' => 10,
            'date' => '2026-10-19 16:50:56',
            'status' => 2,
            'batches_id' => $b346->id,
        ]);
        ItemsLog::create([
            'transaction_code' => 'RET-2610/0007',
            'code' => '2610LOG-0003',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 7,
            'qty_before' => 10,
            'qty_after' => 3,
            'date' => '2026-10-20 12:30:05',
            'status' => 4,
            'batches_id' => $b215->id,
        ]);
        ItemsLog::create([
            'transaction_code' => '2610MUT14796',
            'code' => '2610LOG-0004',
            'type' => 'MU',
            'medicine_id' => $med->id,
            'qty' => 1,
            'qty_before' => 3,
            'qty_after' => 2,
            'date' => '2026-10-22 11:24:41',
            'status' => 7,
            'batches_id' => $b346->id,
        ]);
        ItemsLog::create([
            'transaction_code' => '2611MUT01417',
            'code' => '2611LOG-0005',
            'type' => 'MU',
            'medicine_id' => $med->id,
            'qty' => 1,
            'qty_before' => 2,
            'qty_after' => 1,
            'date' => '2026-11-14 14:25:36',
            'status' => 7,
            'batches_id' => $b215->id,
        ]);

        $service = app(StockLedgerService::class);
        $summary = $service->getMedicineLedgerSummary($med->id, 9, 'gudang');

        $this->assertTrue($summary['has_opening_anchor']);
        $this->assertSame(0, $summary['opening_stock']);
        $this->assertSame(1, $summary['ledger_balance']);
        $this->assertSame(-8, $summary['db_stock']);
        $this->assertSame(-9, $summary['discrepancy']);
    }

    public function test_stock_revision_reconciles_negative_warehouse_batches_into_kartu_stok_without_shifting_opening(): void
    {
        $user = User::create(['id' => 10, 'name' => 'GM', 'pharmacy_id' => 9]);
        $role = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
        $perm = Permission::create(['name' => 'supplies.revision', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);
        $user->assignRole($role);
        Auth::login($user);
        session(['active_pharmacy_id' => 9]);

        $med = Medicines::create([
            'code' => 'FIESTA01',
            'name' => '-FIESTA INTIM WARM GEL 70 ML',
            'unit' => 'BTL',
            'stock' => -8,
        ]);

        $opnBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'OPN-20281015',
            'expired_date' => '2028-10-15',
            'stock' => 0,
        ]);
        $b346 = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'LWJ24346',
            'expired_date' => '2027-09-01',
            'stock' => -6,
        ]);
        $b260 = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'LWJ24260',
            'expired_date' => '2027-06-01',
            'stock' => -3,
        ]);
        $b215 = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'LWJ24215',
            'expired_date' => '2027-04-01',
            'stock' => 1,
        ]);

        $recId = DB::table('receiving')->insertGetId(['pharmacy_id' => 9, 'status' => 1]);
        ItemsLog::create([
            'transaction_code' => 'SO-26101375',
            'code' => '2610LOG-0001',
            'type' => 'SO-SALDO-AWAL',
            'medicine_id' => $med->id,
            'qty' => 0,
            'qty_before' => 0,
            'qty_after' => 0,
            'total' => 0,
            'date' => '2026-10-11 23:59:59',
            'status' => 5,
            'batches_id' => $opnBatch->id,
        ]);
        ItemsLog::create([
            'transaction_code' => '2610RE0957',
            'code' => '2610LOG-0002',
            'type' => 'OR',
            'medicine_id' => $med->id,
            'receiving_id' => $recId,
            'qty' => 10,
            'qty_before' => 0,
            'qty_after' => 10,
            'date' => '2026-10-19 16:50:56',
            'status' => 2,
            'batches_id' => $b346->id,
        ]);
        ItemsLog::create([
            'transaction_code' => 'RET-2610/0007',
            'code' => '2610LOG-0003',
            'type' => 'RT',
            'medicine_id' => $med->id,
            'qty' => 7,
            'qty_before' => 10,
            'qty_after' => 3,
            'date' => '2026-10-20 12:30:05',
            'status' => 4,
            'batches_id' => $b215->id,
        ]);
        ItemsLog::create([
            'transaction_code' => '2611MUT01417',
            'code' => '2611LOG-0004',
            'type' => 'MU',
            'medicine_id' => $med->id,
            'qty' => 2,
            'qty_before' => 3,
            'qty_after' => 1,
            'date' => '2026-11-14 14:25:36',
            'status' => 7,
            'batches_id' => $b215->id,
        ]);

        $controller = app(StockRevisionController::class);
        $request = Request::create('/stock-revision', 'POST', [
            'medicine_id' => $med->id,
            'target_mode' => 'gudang',
            'reason' => 'Koreksi batch minus / selisih stok DB',
            'notes' => 'Perbaikan RET-2610/0007',
            'batches' => [
                ['batch_id' => $opnBatch->id, 'new_qty' => 0],
                ['batch_id' => $b346->id, 'new_qty' => 1],
                ['batch_id' => $b260->id, 'new_qty' => 0],
                ['batch_id' => $b215->id, 'new_qty' => 0],
            ],
        ]);
        $request->headers->set('Accept', 'application/json');

        $response = $controller->store($request);
        $this->assertSame(200, $response->getStatusCode());

        $b346->refresh();
        $b260->refresh();
        $b215->refresh();
        $this->assertEquals(1.0, (float) $b346->stock);
        $this->assertEquals(0.0, (float) $b260->stock);
        $this->assertEquals(0.0, (float) $b215->stock);

        $log = ItemsLog::where('type', 'REVISI STOK')->first();
        $this->assertNotNull($log);
        $this->assertSame(6, (int) $log->status);
        $this->assertSame(0, (int) $log->qty);
        $this->assertSame(1, (int) $log->qty_before);
        $this->assertSame(1, (int) $log->qty_after);

        $rev = StockRevision::first();
        $this->assertNotNull($rev);
        $this->assertSame(-8, (int) $rev->db_stock_before);
        $this->assertSame(1, (int) $rev->db_stock_after);
        $this->assertSame(1, (int) $rev->ledger_balance_before);
        $this->assertSame(1, (int) $rev->ledger_balance_after);
        $this->assertSame(0, (int) $rev->ledger_delta);

        $summaryAfter = app(StockLedgerService::class)->getMedicineLedgerSummary($med->id, 9, 'gudang');
        $this->assertSame(0, $summaryAfter['opening_stock']);
        $this->assertSame(1, $summaryAfter['ledger_balance']);
        $this->assertSame(1, $summaryAfter['db_stock']);
        $this->assertSame(0, $summaryAfter['discrepancy']);
    }

    public function test_stock_revision_on_outlet_updates_etalase_and_records_kartu_stok_delta(): void
    {
        $user = User::create(['id' => 11, 'name' => 'Koordinator', 'pharmacy_id' => 3]);
        $role = Role::create(['name' => 'Koordinator', 'guard_name' => 'web']);
        $perm = Permission::create(['name' => 'supplies.revision', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);
        $user->assignRole($role);
        Auth::login($user);
        session(['active_pharmacy_id' => 3]);

        Etalases::create(['id' => 1, 'name' => 'ETALASE A', 'pharmacy_id' => 3, 'status' => 1]);

        $med = Medicines::create([
            'code' => 'ATEVIR01',
            'name' => 'ATEVIR TAB 0.5 MG @30',
            'unit' => 'TAB',
            'stock' => 0,
        ]);

        $opnBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 3,
            'name' => 'OPN-20270201',
            'expired_date' => '2027-02-01',
            'stock' => 0,
        ]);
        $retBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 3,
            'name' => '56C0440',
            'expired_date' => '2027-02-01',
            'stock' => -30,
        ]);

        $mtiOpn = MedicineTransferItems::create([
            'batches_id' => $opnBatch->id,
            'source_batches_id' => $opnBatch->id,
            'source_type' => 'pelayanan',
            'etalases_id' => 1,
            'qty' => 0,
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
            'batches_id' => $opnBatch->id,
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
            'batches_id' => $retBatch->id,
        ]);

        $controller = app(StockRevisionController::class);
        $request = Request::create('/stock-revision', 'POST', [
            'medicine_id' => $med->id,
            'target_mode' => 'pelayanan',
            'reason' => 'Penyesuaian stok fisik rak',
            'notes' => '1 box fisik masih ada di rak',
            'batches' => [
                ['batch_id' => $opnBatch->id, 'new_qty' => 30],
                ['batch_id' => $retBatch->id, 'new_qty' => 0],
            ],
        ]);
        $request->headers->set('Accept', 'application/json');

        $response = $controller->store($request);
        $this->assertSame(200, $response->getStatusCode());

        $mtiOpn->refresh();
        $this->assertEquals(30.0, (float) $mtiOpn->qty);

        $log = ItemsLog::where('type', 'REVISI STOK')->first();
        $this->assertNotNull($log);
        $this->assertSame(6, (int) $log->status);
        $this->assertSame(30, (int) $log->qty);
        $this->assertSame(0, (int) $log->qty_before);
        $this->assertSame(30, (int) $log->qty_after);

        $summaryAfter = app(StockLedgerService::class)->getMedicineLedgerSummary($med->id, 3, 'pelayanan');
        $this->assertSame(30, $summaryAfter['opening_stock']);
        $this->assertSame(30, $summaryAfter['ledger_balance']);
        $this->assertSame(30, $summaryAfter['db_stock']);
        $this->assertSame(0, $summaryAfter['discrepancy']);
    }

    public function test_stock_revision_can_add_new_batch_and_rejects_duplicate_name(): void
    {
        $user = User::create(['id' => 12, 'name' => 'GM', 'pharmacy_id' => 9]);
        $role = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
        $perm = Permission::create(['name' => 'supplies.revision', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);
        $user->assignRole($role);
        Auth::login($user);
        session(['active_pharmacy_id' => 9]);

        $med = Medicines::create([
            'code' => 'NEWB01',
            'name' => 'OBAT BARU BATCH',
            'unit' => 'TAB',
            'stock' => 10,
        ]);

        $existingBatch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 9,
            'name' => 'OPN-20261101',
            'expired_date' => '2028-01-01',
            'stock' => 10,
        ]);

        ItemsLog::create([
            'transaction_code' => 'SO-26110001',
            'code' => '2611LOG-0001',
            'type' => 'SO-SALDO-AWAL',
            'medicine_id' => $med->id,
            'qty' => 0,
            'qty_before' => 10,
            'qty_after' => 10,
            'total' => 0,
            'date' => '2026-11-01 23:59:59',
            'status' => 5,
            'batches_id' => $existingBatch->id,
        ]);

        $controller = app(StockRevisionController::class);

        // Tambah batch baru
        $createReq = Request::create('/stock-revision', 'POST', [
            'medicine_id' => $med->id,
            'target_mode' => 'gudang',
            'reason' => 'Penyesuaian stok fisik rak',
            'batches' => [
                ['batch_id' => $existingBatch->id, 'new_qty' => 10],
            ],
            'new_batches' => [
                ['name' => 'BATCH-BARU-99', 'expired_date' => '2028-05-01', 'new_qty' => 15],
            ],
        ]);
        $createReq->headers->set('Accept', 'application/json');

        $res = $controller->store($createReq);
        $this->assertSame(200, $res->getStatusCode());

        $newBatch = Batches::where('medicine_id', $med->id)->where('name', 'BATCH-BARU-99')->first();
        $this->assertNotNull($newBatch);
        $this->assertEquals(15.0, (float) $newBatch->stock);

        $log = ItemsLog::where('type', 'REVISI STOK')->first();
        $this->assertNotNull($log);
        $this->assertSame(15, (int) $log->qty);
        $this->assertSame(10, (int) $log->qty_before);
        $this->assertSame(25, (int) $log->qty_after);

        // Tolak nama batch yang sudah ada (duplikat)
        $dupReq = Request::create('/stock-revision', 'POST', [
            'medicine_id' => $med->id,
            'target_mode' => 'gudang',
            'reason' => 'Penyesuaian stok fisik rak',
            'new_batches' => [
                ['name' => 'batch-baru-99', 'expired_date' => '2028-05-01', 'new_qty' => 5],
            ],
        ]);
        $dupReq->headers->set('Accept', 'application/json');
        $dupRes = $controller->store($dupReq);
        $this->assertSame(422, $dupRes->getStatusCode());
    }

    public function test_supplies_revision_permission_is_registered_for_role_management_and_restricted_to_koordinator_and_gm(): void
    {
        $koordinatorRole = Role::create(['name' => 'Koordinator', 'guard_name' => 'web']);
        $gmRole = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
        $hoRole = Role::create(['name' => 'HO', 'guard_name' => 'web']);
        $gudangRole = Role::create(['name' => 'Gudang PMI', 'guard_name' => 'web']);
        $kasirRole = Role::create(['name' => 'Kasir', 'guard_name' => 'web']);

        PermissionCatalog::ensureSynced();

        $perm = Permission::where('name', 'supplies.revision')->first();
        $this->assertNotNull($perm);

        $grouped = PermissionCatalog::groupedForView(Permission::all());
        $inventoryPerms = collect($grouped['inventory']['items'] ?? [])->pluck('name')->all();
        $this->assertContains('supplies.revision', $inventoryPerms);

        $this->assertTrue($koordinatorRole->fresh()->hasPermissionTo('supplies.revision'));
        $this->assertTrue($gmRole->fresh()->hasPermissionTo('supplies.revision'));
        $this->assertFalse($hoRole->fresh()->hasPermissionTo('supplies.revision'));
        $this->assertFalse($gudangRole->fresh()->hasPermissionTo('supplies.revision'));
        $this->assertFalse($kasirRole->fresh()->hasPermissionTo('supplies.revision'));
    }

    public function test_inspect_orders_minus_auto_and_null_ed_last_and_blocks_positive_qty_on_minus_auto(): void
    {
        $user = User::create(['id' => 21, 'name' => 'GM', 'pharmacy_id' => 3]);
        $role = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
        $perm = Permission::create(['name' => 'supplies.revision', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);
        $user->assignRole($role);
        Auth::login($user);
        session(['active_pharmacy_id' => 3]);

        Etalases::create(['id' => 1, 'name' => 'ETALASE A', 'pharmacy_id' => 3, 'status' => 1]);
        $med = Medicines::create(['code' => 'MINAUTO01', 'name' => 'OBAT MINUS AUTO', 'unit' => 'TAB', 'stock' => 5]);

        $minusBatch = Batches::create([
            'medicine_id'  => $med->id,
            'pharmacy_id'  => 3,
            'name'         => 'MINUS-AUTO',
            'expired_date' => null,
            'stock'        => 0,
            'status'       => 0,
        ]);
        $nullEdBatch = Batches::create([
            'medicine_id'  => $med->id,
            'pharmacy_id'  => 3,
            'name'         => 'NO-ED-BATCH',
            'expired_date' => null,
            'stock'        => 0,
        ]);
        $realBatch = Batches::create([
            'medicine_id'  => $med->id,
            'pharmacy_id'  => 3,
            'name'         => 'REAL-2027',
            'expired_date' => '2027-03-01',
            'stock'        => 0,
        ]);

        MedicineTransferItems::create([
            'batches_id' => $minusBatch->id,
            'etalases_id' => 1,
            'qty' => -5,
            'status' => 1,
        ]);
        MedicineTransferItems::create([
            'batches_id' => $realBatch->id,
            'etalases_id' => 1,
            'qty' => 10,
            'status' => 1,
        ]);

        $controller = app(StockRevisionController::class);
        $inspectRes = $controller->inspectMedicine(
            Request::create('/stock-revision/medicine/' . $med->id, 'GET', ['target_mode' => 'pelayanan']),
            $med->id
        );
        $payload = $inspectRes->getData(true);

        $names = array_column($payload['batches'], 'name');
        $this->assertSame(['REAL-2027', 'NO-ED-BATCH', 'MINUS-AUTO'], $names);
        $this->assertTrue($payload['batches'][2]['is_minus_auto']);
        $this->assertFalse($payload['batches'][0]['is_minus_auto']);

        // Tolak pengisian qty > 0 ke batch MINUS-AUTO
        $badReq = Request::create('/stock-revision', 'POST', [
            'medicine_id' => $med->id,
            'target_mode' => 'pelayanan',
            'reason' => 'Koreksi batch minus / selisih stok DB',
            'batches' => [
                ['batch_id' => $minusBatch->id, 'new_qty' => 10],
                ['batch_id' => $realBatch->id, 'new_qty' => 0],
            ],
        ]);
        $badReq->headers->set('Accept', 'application/json');
        $badRes = $controller->store($badReq);
        $this->assertSame(422, $badRes->getStatusCode());

        // Tolak membuat batch baru bernama MINUS-AUTO
        $badNewReq = Request::create('/stock-revision', 'POST', [
            'medicine_id' => $med->id,
            'target_mode' => 'pelayanan',
            'reason' => 'Penyesuaian stok fisik rak',
            'new_batches' => [
                ['name' => 'minus-auto', 'new_qty' => 5],
            ],
        ]);
        $badNewReq->headers->set('Accept', 'application/json');
        $this->assertSame(422, $controller->store($badNewReq)->getStatusCode());

        // Meng-nol-kan MINUS-AUTO dari -5 menjadi 0 diizinkan
        $okReq = Request::create('/stock-revision', 'POST', [
            'medicine_id' => $med->id,
            'target_mode' => 'pelayanan',
            'reason' => 'Koreksi batch minus / selisih stok DB',
            'batches' => [
                ['batch_id' => $realBatch->id, 'new_qty' => 10],
                ['batch_id' => $minusBatch->id, 'new_qty' => 0],
            ],
        ]);
        $okReq->headers->set('Accept', 'application/json');
        $okRes = $controller->store($okReq);
        $this->assertSame(200, $okRes->getStatusCode());
        $this->assertEquals(0.0, (float) MedicineTransferItems::where('batches_id', $minusBatch->id)->value('qty'));
        $this->assertEquals(10.0, (float) MedicineTransferItems::where('batches_id', $realBatch->id)->value('qty'));
    }

    public function test_store_rejects_stale_snapshot_with_409_when_stock_changed_concurrently(): void
    {
        $user = User::create(['id' => 22, 'name' => 'GM', 'pharmacy_id' => 3]);
        $role = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
        $perm = Permission::create(['name' => 'supplies.revision', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);
        $user->assignRole($role);
        Auth::login($user);
        session(['active_pharmacy_id' => 3]);

        Etalases::create(['id' => 1, 'name' => 'ETALASE A', 'pharmacy_id' => 3, 'status' => 1]);
        $med = Medicines::create(['code' => 'RACE01', 'name' => 'OBAT CONCURRENCY', 'unit' => 'TAB', 'stock' => 8]);
        $batch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 3,
            'name' => 'B-RACE',
            'expired_date' => '2027-06-01',
            'stock' => 0,
        ]);
        MedicineTransferItems::create([
            'batches_id' => $batch->id,
            'etalases_id' => 1,
            'qty' => 8, // Kasir baru saja menjual 2 dari snapshot awal 10
            'status' => 1,
        ]);
        ItemsLog::create([
            'transaction_code' => 'SO-26110002',
            'code' => '2611LOG-0001',
            'type' => 'SO-SALDO-AWAL',
            'medicine_id' => $med->id,
            'qty' => 0,
            'qty_before' => 10,
            'qty_after' => 10,
            'total' => 0,
            'date' => '2026-11-01 23:59:59',
            'status' => 5,
            'batches_id' => $batch->id,
        ]);
        ItemsLog::create([
            'transaction_code' => 'POS-001',
            'code' => '2611LOG-0002',
            'type' => 'UP',
            'medicine_id' => $med->id,
            'qty' => 2,
            'qty_before' => 10,
            'qty_after' => 8,
            'date' => '2026-11-10 12:00:00',
            'status' => 1,
            'batches_id' => $batch->id,
        ]);

        $controller = app(StockRevisionController::class);
        $req = Request::create('/stock-revision', 'POST', [
            'medicine_id' => $med->id,
            'target_mode' => 'pelayanan',
            'reason' => 'Penyesuaian stok fisik rak',
            'expected_db_stock' => 10,
            'expected_ledger_balance' => 10,
            'batches' => [
                ['batch_id' => $batch->id, 'new_qty' => 10],
            ],
        ]);
        $req->headers->set('Accept', 'application/json');

        $res = $controller->store($req);
        $this->assertSame(409, $res->getStatusCode());
        $this->assertEquals(8.0, (float) MedicineTransferItems::where('batches_id', $batch->id)->value('qty'));
        $this->assertSame(0, ItemsLog::where('type', 'REVISI STOK')->count());
    }

    public function test_mixed_consignment_and_regular_revision_splits_items_log_for_neraca_accuracy(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-30 14:00:00'));
        try {
            $user = User::create(['id' => 23, 'name' => 'GM', 'pharmacy_id' => 3]);
            $role = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
            $perm = Permission::create(['name' => 'supplies.revision', 'guard_name' => 'web']);
            $role->givePermissionTo($perm);
            $user->assignRole($role);
            Auth::login($user);
            session(['active_pharmacy_id' => 3]);

            Etalases::create(['id' => 1, 'name' => 'ETALASE A', 'pharmacy_id' => 3, 'status' => 1]);
            $med = Medicines::create([
                'code' => 'MIXED01',
                'name' => 'OBAT CAMPUR KONSINYASI',
                'unit' => 'TAB',
                'raw_price' => 1000,
                'stock' => 20,
                'status' => 1,
            ]);

            $regBatch = Batches::create([
                'medicine_id' => $med->id,
                'pharmacy_id' => 3,
                'name' => 'REG-01',
                'expired_date' => '2027-08-01',
                'stock' => 0,
            ]);
            $consBatch = Batches::create([
                'medicine_id' => $med->id,
                'pharmacy_id' => 3,
                'name' => 'KONS-01',
                'expired_date' => '2027-09-01',
                'stock' => 0,
            ]);

            $recId = DB::table('receiving')->insertGetId([
                'code' => '2611RE0001',
                'pharmacy_id' => 3,
                'status' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $rdRegId = DB::table('receiving_details')->insertGetId([
                'receiving_id' => $recId,
                'invoice_number' => 'INV-REG-1',
                'invoice_date' => '2026-11-05',
                'invoice_payment' => 'KREDIT',
            ]);
            $rdConsId = DB::table('receiving_details')->insertGetId([
                'receiving_id' => $recId,
                'invoice_number' => 'INV-KONS-1',
                'invoice_date' => '2026-11-06',
                'invoice_payment' => 'KONSINYASI',
            ]);
            $oiId = DB::table('order_items')->insertGetId([
                'order_id' => 1,
                'medicine_id' => $med->id,
                'quantity' => 20,
                'pack' => 0,
            ]);
            DB::table('receiving_items')->insert([
                [
                    'receiving_details_id' => $rdRegId,
                    'order_items_id' => $oiId,
                    'batches_id' => $regBatch->id,
                    'qty_received' => 20,
                    'qty' => 20,
                    'total' => 20000,
                    'status' => 1,
                ],
                [
                    'receiving_details_id' => $rdConsId,
                    'order_items_id' => $oiId,
                    'batches_id' => $consBatch->id,
                    'qty_received' => 0,
                    'qty' => 0,
                    'total' => 0,
                    'status' => 1,
                ],
            ]);

            MedicineTransferItems::create([
                'batches_id' => $regBatch->id,
                'etalases_id' => 1,
                'qty' => 20,
                'status' => 1,
            ]);
            MedicineTransferItems::create([
                'batches_id' => $consBatch->id,
                'etalases_id' => 1,
                'qty' => 0,
                'status' => 1,
            ]);

            ItemsLog::create([
                'transaction_code' => 'SO-26110010',
                'code' => '2611LOG-0001',
                'type' => 'SO-SALDO-AWAL',
                'medicine_id' => $med->id,
                'qty' => 0,
                'qty_before' => 20,
                'qty_after' => 20,
                'total' => 0,
                'date' => '2026-11-01 23:59:59',
                'status' => 5,
                'batches_id' => $regBatch->id,
            ]);

            // Pindahkan 10 stok dari Reguler -> Konsinyasi (total DB tetap 20, tetapi stok reguler turun 10)
            $controller = app(StockRevisionController::class);
            $req = Request::create('/stock-revision', 'POST', [
                'medicine_id' => $med->id,
                'target_mode' => 'pelayanan',
                'reason' => 'Koreksi salah input batch / mutasi',
                'batches' => [
                    ['batch_id' => $regBatch->id, 'new_qty' => 10],
                    ['batch_id' => $consBatch->id, 'new_qty' => 10],
                ],
            ]);
            $req->headers->set('Accept', 'application/json');

            $res = $controller->store($req);
            $this->assertSame(200, $res->getStatusCode());

            $revLogs = ItemsLog::where('type', 'REVISI STOK')->orderBy('id')->get();
            $this->assertCount(2, $revLogs);

            $regLog = $revLogs->firstWhere('batches_id', $regBatch->id);
            $consLog = $revLogs->firstWhere('batches_id', $consBatch->id);
            $this->assertNotNull($regLog);
            $this->assertNotNull($consLog);
            $this->assertSame(-10, (int) $regLog->qty_after - (int) $regLog->qty_before);
            $this->assertSame(10, (int) $consLog->qty_after - (int) $consLog->qty_before);

            $summary = app(StockLedgerService::class)->getMedicineLedgerSummary($med->id, 3, 'pelayanan');
            $this->assertSame(20, $summary['ledger_balance']);
            $this->assertSame(20, $summary['db_stock']);
            $this->assertSame(0, $summary['discrepancy']);

            // Neraca per 2026-11-30 hanya menghitung stok reguler (10 * 1000 * 1.11 = 11100),
            // dan rollback historis ke 2026-11-29 memulihkan tepat ke 20 reguler (22200).
            $neraca = app(NeracaReportService::class);
            $this->assertEqualsWithDelta(11100.0, $neraca->inventoryValuationAtDate([3], '2026-11-30'), 0.01);
            $this->assertEqualsWithDelta(22200.0, $neraca->inventoryValuationAtDate([3], '2026-11-29'), 0.01);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_same_day_revision_after_so_saldo_awal_end_of_day_sorts_after_anchor(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-30 14:00:00'));
        try {
            $user = User::create(['id' => 24, 'name' => 'GM', 'pharmacy_id' => 3]);
            $role = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
            $perm = Permission::create(['name' => 'supplies.revision', 'guard_name' => 'web']);
            $role->givePermissionTo($perm);
            $user->assignRole($role);
            Auth::login($user);
            session(['active_pharmacy_id' => 3]);

            Etalases::create(['id' => 1, 'name' => 'ETALASE A', 'pharmacy_id' => 3, 'status' => 1]);
            $med = Medicines::create(['code' => 'ANCHOR01', 'name' => 'OBAT SAME DAY ANCHOR', 'unit' => 'TAB', 'stock' => 10]);
            $batch = Batches::create([
                'medicine_id' => $med->id,
                'pharmacy_id' => 3,
                'name' => 'OPN-20280101',
                'expired_date' => '2028-01-01',
                'stock' => 0,
            ]);
            MedicineTransferItems::create([
                'batches_id' => $batch->id,
                'etalases_id' => 1,
                'qty' => 10,
                'status' => 1,
            ]);

            // SO-SALDO-AWAL pada hari yang sama memakai jam 23:59:59
            ItemsLog::create([
                'transaction_code' => 'SO-26110099',
                'code' => '2611LOG-0001',
                'type' => 'SO-SALDO-AWAL',
                'medicine_id' => $med->id,
                'qty' => 0,
                'qty_before' => 15,
                'qty_after' => 15,
                'total' => 0,
                'date' => '2026-11-30 23:59:59',
                'status' => 5,
                'batches_id' => $batch->id,
            ]);

            $controller = app(StockRevisionController::class);
            $req = Request::create('/stock-revision', 'POST', [
                'medicine_id' => $med->id,
                'target_mode' => 'pelayanan',
                'reason' => 'Koreksi batch minus / selisih stok DB',
                'batches' => [
                    ['batch_id' => $batch->id, 'new_qty' => 10],
                ],
            ]);
            $req->headers->set('Accept', 'application/json');

            $res = $controller->store($req);
            $this->assertSame(200, $res->getStatusCode());

            $revLog = ItemsLog::where('type', 'REVISI STOK')->first();
            $this->assertNotNull($revLog);
            $this->assertSame('2026-11-30 23:59:59', $revLog->date->format('Y-m-d H:i:s'));

            $summary = app(StockLedgerService::class)->getMedicineLedgerSummary($med->id, 3, 'pelayanan');
            $this->assertSame(15, $summary['opening_stock']);
            $this->assertSame(10, $summary['ledger_balance']);
            $this->assertSame(10, $summary['db_stock']);
            $this->assertSame(0, $summary['discrepancy']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_store_rejects_new_batch_with_zero_qty(): void
    {
        $user = User::create(['id' => 25, 'name' => 'GM', 'pharmacy_id' => 9]);
        $role = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
        $perm = Permission::create(['name' => 'supplies.revision', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);
        $user->assignRole($role);
        Auth::login($user);
        session(['active_pharmacy_id' => 9]);

        $med = Medicines::create(['code' => 'ZERO01', 'name' => 'OBAT ZERO BATCH', 'unit' => 'TAB', 'stock' => 0]);

        $controller = app(StockRevisionController::class);
        $req = Request::create('/stock-revision', 'POST', [
            'medicine_id' => $med->id,
            'target_mode' => 'gudang',
            'reason' => 'Penyesuaian stok fisik rak',
            'new_batches' => [
                ['name' => 'KOSONG-01', 'expired_date' => '2028-01-01', 'new_qty' => 0],
            ],
        ]);
        $req->headers->set('Accept', 'application/json');

        $rejected = false;
        try {
            $controller->store($req);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'new_batches dengan new_qty = 0 harus ditolak oleh validasi.');
        $this->assertSame(0, Batches::where('medicine_id', $med->id)->count());
    }

    public function test_anomalies_detects_null_batch_rev_del_discrepancy_and_revision_resyncs_negative_ledger_to_zero(): void
    {
        $user = User::create(['id' => 26, 'name' => 'GM', 'pharmacy_id' => 3]);
        $role = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
        $perm = Permission::create(['name' => 'supplies.revision', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);
        $user->assignRole($role);
        Auth::login($user);
        session(['active_pharmacy_id' => 3]);

        Etalases::create(['id' => 1, 'name' => 'ETALASE A', 'pharmacy_id' => 3, 'status' => 1]);
        $med = Medicines::create(['code' => '023200467', 'name' => '-NURSE CAP ONEMED @100', 'unit' => 'PCS', 'stock' => 0]);
        $batch = Batches::create([
            'medicine_id' => $med->id,
            'pharmacy_id' => 3,
            'name' => 'OPN-20301101',
            'expired_date' => '2030-11-01',
            'stock' => 0,
        ]);
        MedicineTransferItems::create([
            'batches_id' => $batch->id,
            'etalases_id' => 1,
            'qty' => 0,
            'status' => 1,
        ]);

        ItemsLog::create([
            'transaction_code' => 'SO-26104023',
            'code' => '2610LOG-0001',
            'type' => 'SO-SALDO-AWAL',
            'medicine_id' => $med->id,
            'qty' => 0,
            'qty_before' => 100,
            'qty_after' => 100,
            'total' => 0,
            'date' => '2026-10-01 23:59:59',
            'status' => 5,
            'batches_id' => $batch->id,
        ]);
        ItemsLog::create([
            'transaction_code' => 'REV-DEL-5013',
            'code' => '2610LOG-0002',
            'type' => 'RV',
            'medicine_id' => $med->id,
            'qty' => -100,
            'qty_before' => 100,
            'qty_after' => 0,
            'total' => 0,
            'date' => now()->subDays(5)->toDateTimeString(),
            'status' => 9,
            'batches_id' => null,
            'user_id' => $user->id,
        ]);
        ItemsLog::create([
            'transaction_code' => 'SO-26110513',
            'code' => '2611LOG-0003',
            'type' => 'SO',
            'medicine_id' => $med->id,
            'qty' => 100,
            'qty_before' => 100,
            'qty_after' => 0,
            'total' => -100,
            'date' => now()->subHours(2)->toDateTimeString(),
            'status' => 6,
            'batches_id' => $batch->id,
            'user_id' => $user->id,
        ]);

        $controller = app(StockRevisionController::class);
        $anomalies = $controller->anomalies(
            Request::create('/stock-revision/anomalies', 'GET', ['target_mode' => 'pelayanan'])
        )->getData(true);

        $found = collect($anomalies)->firstWhere('medicine_id', $med->id);
        $this->assertNotNull($found);
        $this->assertSame(-100, (int) $found['ledger_balance']);
        $this->assertSame(0, (int) $found['db_stock']);
        $this->assertSame(100, (int) $found['discrepancy']);

        // Simpan revisi dengan stok batch tetap 0 untuk menarik Saldo Kartu Stok -100 -> 0
        $res = $controller->store(Request::create('/stock-revision', 'POST', [
            'medicine_id' => $med->id,
            'target_mode' => 'pelayanan',
            'reason' => 'Sinkronisasi saldo Kartu Stock pasca REV-DEL & SO',
            'expected_db_stock' => 0,
            'expected_ledger_balance' => -100,
            'batches' => [
                ['batch_id' => $batch->id, 'new_qty' => 0],
            ],
        ]));

        $this->assertSame(200, $res->getStatusCode());
        $summaryAfter = app(StockLedgerService::class)->getMedicineLedgerSummary($med->id, 3, 'pelayanan');
        $this->assertSame(0, $summaryAfter['db_stock']);
        $this->assertSame(0, $summaryAfter['ledger_balance']);
        $this->assertSame(0, $summaryAfter['discrepancy']);
    }
}

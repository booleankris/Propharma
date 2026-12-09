<?php

namespace Tests\Feature;

use App\Exports\Orders\BuyPriceHistoryExport;
use App\Exports\Orders\PriceHistoryExport;
use App\Http\Controllers\Orders\ReceivingController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\ProcessBuyPriceHistoryExport;
use App\Models\Batches;
use App\Models\Creditor;
use App\Models\ExportJob;
use App\Models\MedicinePriceHistory;
use App\Models\Medicines;
use App\Models\Order;
use App\Models\OrderItems;
use App\Models\Pharmacies;
use App\Models\Receiving;
use App\Models\ReceivingDetails;
use App\Models\ReceivingItems;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PriceHistoryAndBranchSwitchTest extends TestCase
{
    private Pharmacies $pmi;
    private Pharmacies $mulawarman;
    private Pharmacies $gudangPmi;
    private User $koordinatorUser;
    private User $mulawarmanStaff;
    private Creditor $creditor;
    private Medicines $medicineA;
    private Medicines $medicineB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        config()->set('logging.default', 'stderr');
        config()->set('cache.default', 'array');

        $compiledViewsDir = sys_get_temp_dir() . '/propharma-test-views';
        if (!is_dir($compiledViewsDir)) {
            @mkdir($compiledViewsDir, 0777, true);
        }
        config()->set('view.compiled', $compiledViewsDir);
        if ($this->app->resolved('blade.compiler')) {
            $blade = $this->app->make('blade.compiler');
            $ref = new \ReflectionProperty(\Illuminate\View\Compilers\Compiler::class, 'cachePath');
            $ref->setAccessible(true);
            $ref->setValue($blade, $compiledViewsDir);
        }

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        DB::connection('sqlite')->getPdo()->sqliteCreateFunction(
            'CONCAT',
            static fn (...$parts) => implode('', array_map(static fn ($v) => (string) $v, $parts))
        );

        Schema::dropAllTables();

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('shift_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->timestamp('clock_in')->nullable();
            $table->timestamp('clock_out')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('code')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('username')->nullable();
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
            $table->string('unit')->default('BOX');
            $table->integer('content')->default(1);
            $table->unsignedBigInteger('creditors_id')->nullable();
            $table->double('raw_price')->default(10000);
            $table->double('het_price')->default(15000);
            $table->integer('status')->default(1);
            $table->timestamps();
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

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('code')->nullable();
            $table->string('date')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('medicine_id');
            $table->string('creditor_code')->nullable();
            $table->boolean('pack')->default(false);
            $table->double('price')->default(10000);
            $table->double('quantity')->default(1);
            $table->double('total')->default(10000);
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('code')->nullable();
            $table->string('date')->nullable();
            $table->integer('status')->default(2);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id');
            $table->string('receiving_details_code')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('invoice_date')->nullable();
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id');
            $table->unsignedBigInteger('order_items_id');
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->double('qty_received')->default(1);
            $table->double('qty')->default(1);
            $table->double('raw_price')->default(12000);
            $table->double('discount')->default(0);
            $table->double('extra_discount')->default(0);
            $table->double('total')->default(12000);
            $table->string('batch')->nullable();
            $table->string('status')->default('Diterima Lengkap');
            $table->timestamps();
        });

        Schema::create('medicine_price_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('source_receiving_item_id')->nullable();
            $table->string('old_price')->nullable();
            $table->string('old_het_price')->nullable();
            $table->string('new_price');
            $table->string('new_het_price')->nullable();
            $table->timestamps();
        });

        Schema::create('export_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('status')->default('pending');
            $table->integer('progress')->default(0);
            $table->string('file_path')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->pmi = Pharmacies::create(['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1]);
        $this->mulawarman = Pharmacies::create(['id' => 2, 'name' => 'SAHABAT MULAWARMAN', 'status' => 1]);
        $this->gudangPmi = Pharmacies::create(['id' => 9, 'name' => 'GUDANG PMI', 'status' => 1]);

        $permSwitch = Permission::create(['name' => 'branch.switch_and_filter', 'guard_name' => 'web']);
        $roleKoordinator = Role::create(['name' => 'Koordinator', 'guard_name' => 'web']);
        $roleKoordinator->givePermissionTo($permSwitch);

        Role::create(['name' => 'Kasir', 'guard_name' => 'web']);

        $this->koordinatorUser = User::create([
            'name' => 'Koordinator User',
            'username' => 'koor',
            'pharmacy_id' => $this->pmi->id,
        ]);
        $this->koordinatorUser->assignRole($roleKoordinator);

        $this->mulawarmanStaff = User::create([
            'name' => 'Staff Mulawarman',
            'username' => 'staff2',
            'pharmacy_id' => $this->mulawarman->id,
        ]);
        $this->mulawarmanStaff->assignRole('Kasir');

        $this->creditor = Creditor::create([
            'code' => 'PBF01',
            'name' => 'PT PBF UTAMA',
        ]);

        $this->medicineA = Medicines::create([
            'code' => 'OBT-A',
            'name' => 'Paracetamol Test',
            'unit' => 'BOX',
            'content' => 1,
            'raw_price' => 10000,
            'het_price' => 15000,
        ]);

        $this->medicineB = Medicines::create([
            'code' => 'OBT-B',
            'name' => 'Amoxicillin Test',
            'unit' => 'BOX',
            'content' => 1,
            'raw_price' => 20000,
            'het_price' => 30000,
        ]);
    }

    public function test_koordinator_can_switch_branch_and_strip_stale_query_param(): void
    {
        $response = $this->actingAs($this->koordinatorUser)
            ->from('/finance?pharmacy_id=1&tab=summary')
            ->post('/pharmacy/switch', ['pharmacy_id' => $this->mulawarman->id]);

        $response->assertRedirect('/finance?tab=summary');
        $this->assertSame($this->mulawarman->id, session('ho_pharmacy_id'));
        $this->assertSame($this->mulawarman->id, getActivePharmacyId());

        $request = Request::create('/finance', 'GET');
        $request->setUserResolver(fn () => $this->koordinatorUser);
        $shared = (new HandleInertiaRequests())->share($request);

        $this->assertTrue($shared['branchContext']['canSwitchBranch']);
        $this->assertCount(3, $shared['branchContext']['branches']);
        $this->assertSame($this->mulawarman->id, $shared['branchContext']['activePharmacy']['id']);
    }

    public function test_unauthorized_role_cannot_switch_branch(): void
    {
        $response = $this->actingAs($this->mulawarmanStaff)
            ->post('/pharmacy/switch', ['pharmacy_id' => $this->pmi->id]);

        $this->assertTrue(in_array($response->getStatusCode(), [302, 403], true));
        $this->assertNull(session('ho_pharmacy_id'));
    }

    public function test_price_history_filters_by_date_range_and_pharmacy_including_master_updates(): void
    {
        [$recItemMulawarman] = $this->createReceivingItem(
            pharmacyId: $this->mulawarman->id,
            medicine: $this->medicineB,
            invoiceDate: '2026-12-03',
            createdAt: '2026-12-03 10:00:00',
            rawPrice: 25000
        );

        // Master Obat update oleh user PMI pada tanggal 2026-12-01
        $masterHistoryPmi = MedicinePriceHistory::create([
            'user_id' => $this->koordinatorUser->id,
            'medicine_id' => $this->medicineA->id,
            'source_receiving_item_id' => null,
            'old_price' => '10000',
            'new_price' => '11000',
            'old_het_price' => '15000',
            'new_het_price' => '15000',
        ]);
        DB::table('medicine_price_history')
            ->where('id', $masterHistoryPmi->id)
            ->update(['created_at' => '2026-12-01 09:00:00']);

        // Update harga hasil penerimaan cabang Mulawarman oleh koordinator (user pharmacy_id=1) pada 2026-12-05
        $receivingHistoryMulawarman = MedicinePriceHistory::create([
            'user_id' => $this->koordinatorUser->id,
            'medicine_id' => $this->medicineB->id,
            'source_receiving_item_id' => $recItemMulawarman->id,
            'old_price' => '20000',
            'new_price' => '25000',
            'old_het_price' => '30000',
            'new_het_price' => '32000',
        ]);
        DB::table('medicine_price_history')
            ->where('id', $receivingHistoryMulawarman->id)
            ->update(['created_at' => '2026-12-05 14:30:00']);

        // Halaman menampilkan kontrol filter tanggal Dari/Sampai, preset cepat, dan dropdown cabang
        $pageResponse = $this->actingAs($this->koordinatorUser)
            ->withSession(['ho_pharmacy_id' => $this->mulawarman->id])
            ->get('/receiving/history');
        $this->assertHtmlOk($pageResponse);
        $pageResponse->assertSee('id="startDate"', false);
        $pageResponse->assertSee('id="endDate"', false);
        $pageResponse->assertSee('id="filterPharmacy"', false);
        $pageResponse->assertSee('data-date-preset="today"', false);
        $pageResponse->assertSee('id="btnExportExcel"', false);

        // Switch ke cabang Mulawarman: hanya row Mulawarman (meski diinput oleh user PMI)
        $resBranch = $this->actingAs($this->koordinatorUser)
            ->withSession(['ho_pharmacy_id' => $this->mulawarman->id])
            ->getJson('/receiving/gethistory');
        $resBranch->assertOk();
        $rowsBranch = collect($resBranch->json('data'));
        $this->assertCount(1, $rowsBranch);
        $this->assertSame($this->medicineB->code, $rowsBranch->first()['medicine_code']);

        // Semua cabang + filter tanggal tunggal 2026-12-01: hanya row tanggal 2026-12-01
        $resSingleDay = $this->actingAs($this->koordinatorUser)
            ->getJson('/receiving/gethistory?pharmacy_id=all&start_date=2026-12-01&end_date=2026-12-01');
        $resSingleDay->assertOk();
        $rowsSingleDay = collect($resSingleDay->json('data'));
        $this->assertCount(1, $rowsSingleDay);
        $this->assertSame($this->medicineA->code, $rowsSingleDay->first()['medicine_code']);
        $this->assertStringContainsString('SAHABAT PMI', $rowsSingleDay->first()['source_pharmacy']);

        // User cabang tanpa permission switch tidak dapat mem-bypass ke cabang lain via parameter
        $resLocked = $this->actingAs($this->mulawarmanStaff)
            ->getJson('/receiving/gethistory?pharmacy_id=' . $this->pmi->id);
        $resLocked->assertOk();
        $rowsLocked = collect($resLocked->json('data'));
        $this->assertCount(1, $rowsLocked);
        $this->assertSame($this->medicineB->code, $rowsLocked->first()['medicine_code']);
        $this->assertStringContainsString($this->creditor->name, $rowsLocked->first()['purchase_pbf']);
    }

    public function test_price_history_displays_pbf_when_price_increases_for_master_and_receiving_entries(): void
    {
        $creditorMaster = Creditor::create([
            'code' => 'PBF-MASTER',
            'name' => 'PT PBF MASTER FALLBACK',
        ]);
        $creditorFuture = Creditor::create([
            'code' => 'PBF-FUTURE',
            'name' => 'PT PBF MASA DEPAN',
        ]);

        // Obat A sebelumnya dibeli dari PBF01 sebelum kenaikan harga
        $this->createReceivingItem(
            pharmacyId: $this->pmi->id,
            medicine: $this->medicineA,
            invoiceDate: '2026-12-01',
            createdAt: '2026-12-01 08:00:00',
            rawPrice: 12000,
            creditorCode: $this->creditor->code
        );

        // Pembelian setelah tanggal kenaikan harga tidak boleh muncul untuk riwayat 2026-12-02
        $this->createReceivingItem(
            pharmacyId: $this->pmi->id,
            medicine: $this->medicineA,
            invoiceDate: '2026-12-08',
            createdAt: '2026-12-08 08:00:00',
            rawPrice: 13000,
            creditorCode: $creditorFuture->code
        );

        // Kenaikan harga dari Master Obat (source_receiving_item_id NULL) -> harus tampilkan PT PBF UTAMA
        $masterIncrease = MedicinePriceHistory::create([
            'user_id' => $this->koordinatorUser->id,
            'medicine_id' => $this->medicineA->id,
            'source_receiving_item_id' => null,
            'old_price' => '10000',
            'new_price' => '12000',
            'old_het_price' => '15000',
            'new_het_price' => '15000',
        ]);
        DB::table('medicine_price_history')
            ->where('id', $masterIncrease->id)
            ->update(['created_at' => '2026-12-02 10:00:00']);

        // Harga turun dari Master Obat -> tidak perlu tampilkan PBF pembelian
        $masterDecrease = MedicinePriceHistory::create([
            'user_id' => $this->koordinatorUser->id,
            'medicine_id' => $this->medicineA->id,
            'source_receiving_item_id' => null,
            'old_price' => '12000',
            'new_price' => '11000',
            'old_het_price' => '15000',
            'new_het_price' => '15000',
        ]);
        DB::table('medicine_price_history')
            ->where('id', $masterDecrease->id)
            ->update(['created_at' => '2026-12-03 10:00:00']);

        // Obat C belum punya riwayat penerimaan tapi punya PBF Master Obat
        $medicineC = Medicines::create([
            'code' => 'OBT-C',
            'name' => 'Cetirizine Test',
            'unit' => 'BOX',
            'content' => 1,
            'creditors_id' => $creditorMaster->id,
            'raw_price' => 5000,
            'het_price' => 8000,
        ]);
        $masterFallback = MedicinePriceHistory::create([
            'user_id' => $this->koordinatorUser->id,
            'medicine_id' => $medicineC->id,
            'source_receiving_item_id' => null,
            'old_price' => '5000',
            'new_price' => '6000',
            'old_het_price' => '8000',
            'new_het_price' => '8000',
        ]);
        DB::table('medicine_price_history')
            ->where('id', $masterFallback->id)
            ->update(['created_at' => '2026-12-04 10:00:00']);

        $resUpOnly = $this->actingAs($this->koordinatorUser)
            ->getJson('/receiving/gethistory?pharmacy_id=all&change_type=naik');
        $resUpOnly->assertOk();
        $rows = collect($resUpOnly->json('data'));
        $this->assertCount(2, $rows);

        $rowMasterA = $rows->firstWhere('medicine_code', 'OBT-A');
        $this->assertStringContainsString($this->creditor->name, $rowMasterA['purchase_pbf']);
        $this->assertStringContainsString('Pembelian terakhir', $rowMasterA['purchase_pbf']);
        $this->assertStringNotContainsString($creditorFuture->name, $rowMasterA['purchase_pbf']);

        $rowMasterC = $rows->firstWhere('medicine_code', 'OBT-C');
        $this->assertStringContainsString($creditorMaster->name, $rowMasterC['purchase_pbf']);
        $this->assertStringContainsString('PBF Master Obat', $rowMasterC['purchase_pbf']);

        $resDown = $this->actingAs($this->koordinatorUser)
            ->getJson('/receiving/gethistory?pharmacy_id=all&start_date=2026-12-03&end_date=2026-12-03');
        $resDown->assertOk();
        $this->assertStringContainsString('—', collect($resDown->json('data'))->first()['purchase_pbf']);

        // Global DataTables Cari: harus dapat mencari nama PBF maupun nama obat
        $resSearchPbf = $this->actingAs($this->koordinatorUser)
            ->getJson('/receiving/gethistory?pharmacy_id=all&' . http_build_query([
                'search' => ['value' => 'MASTER FALLBACK'],
            ]));
        $resSearchPbf->assertOk();
        $rowsSearch = collect($resSearchPbf->json('data'));
        $this->assertCount(1, $rowsSearch);
        $this->assertSame('OBT-C', $rowsSearch->first()['medicine_code']);

        // Urutan Tanggal ASC pada DataTables harus membalik urutan dari yang paling lama ke terbaru
        $resAsc = $this->actingAs($this->koordinatorUser)
            ->getJson('/receiving/gethistory?pharmacy_id=all&' . http_build_query([
                'order' => [['column' => 1, 'dir' => 'asc']],
            ]));
        $resAsc->assertOk();
        $codesAsc = collect($resAsc->json('data'))->pluck('medicine_code')->all();
        $this->assertSame(['OBT-A', 'OBT-A', 'OBT-C'], $codesAsc);
    }

    public function test_buy_price_history_and_export_filter_by_effective_date_and_pharmacy(): void
    {
        // Faktur Mulawarman dengan invoice_date 2026-11-28 namun diinput 2026-12-04 (harus TIDAK masuk filter Des)
        [$riNovInvoice] = $this->createReceivingItem(
            pharmacyId: $this->mulawarman->id,
            medicine: $this->medicineA,
            invoiceDate: '2026-11-28',
            createdAt: '2026-12-04 11:00:00',
            rawPrice: 12500
        );

        // Faktur Mulawarman dengan invoice_date 2026-12-04 (harus masuk filter Des untuk Mulawarman)
        [$riDecMulawarman] = $this->createReceivingItem(
            pharmacyId: $this->mulawarman->id,
            medicine: $this->medicineB,
            invoiceDate: '2026-12-04',
            createdAt: '2026-12-05 08:00:00',
            rawPrice: 24000
        );

        // Faktur PMI dengan invoice_date NULL (fallback created_at = 2026-12-04)
        [$riDecPmi] = $this->createReceivingItem(
            pharmacyId: $this->pmi->id,
            medicine: $this->medicineA,
            invoiceDate: null,
            createdAt: '2026-12-04 16:00:00',
            rawPrice: 13000
        );

        $pageResponse = $this->actingAs($this->koordinatorUser)
            ->withSession(['ho_pharmacy_id' => $this->mulawarman->id])
            ->get('/receiving/buy-price-history');
        $this->assertHtmlOk($pageResponse);
        $pageResponse->assertSee('id="filterPharmacy"', false);
        $pageResponse->assertSee('id="startDate"', false);
        $pageResponse->assertSee('id="endDate"', false);

        // Filter 2026-12-01..2026-12-05 pada Semua Cabang: hanya riDecMulawarman & riDecPmi
        $controller = new ReceivingController();
        $this->actingAs($this->koordinatorUser);

        $reqAllDec = Request::create('/receiving/get-buy-price-history', 'GET', [
            'pharmacy_id' => 'all',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-05',
        ]);
        $method = new \ReflectionMethod(ReceivingController::class, 'buildBuyPriceHistoryQuery');
        $method->setAccessible(true);

        $idsAllDec = $method->invoke($controller, $reqAllDec)->pluck('receiving_items.id')->all();
        sort($idsAllDec);
        $expectedAllDec = [$riDecMulawarman->id, $riDecPmi->id];
        sort($expectedAllDec);
        $this->assertSame($expectedAllDec, $idsAllDec);
        $this->assertNotContains($riNovInvoice->id, $idsAllDec);

        // Filter cabang aktif Mulawarman tanpa override param
        session(['ho_pharmacy_id' => $this->mulawarman->id]);
        $reqBranchDec = Request::create('/receiving/get-buy-price-history', 'GET', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-05',
        ]);
        $idsBranchDec = $method->invoke($controller, $reqBranchDec)->pluck('receiving_items.id')->all();
        $this->assertSame([$riDecMulawarman->id], $idsBranchDec);

        // Export job dengan price_diff + filter tanggal + cabang tidak boleh throw ambiguous created_at error
        Storage::fake('public');
        $exportJob = ExportJob::create([
            'type' => 'buy_price_history',
            'status' => 'pending',
            'progress' => 0,
        ]);

        $job = new ProcessBuyPriceHistoryExport(
            $exportJob->id,
            [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-05',
                'pharmacy_id' => (string) $this->mulawarman->id,
                'price_diff' => 'naik',
            ],
            $this->koordinatorUser->id
        );
        $job->handle();

        $exportJob->refresh();
        $this->assertSame('completed', $exportJob->status);
        $this->assertNull($exportJob->error_message);

        $export = new BuyPriceHistoryExport(collect(), [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-05',
            'pharmacy_id' => (string) $this->mulawarman->id,
        ]);
        $sheetRows = $export->array();
        $this->assertStringContainsString('Cabang: SAHABAT MULAWARMAN', (string) ($sheetRows[1][0] ?? ''));
    }

    public function test_price_history_and_buy_price_history_handle_dmy_slash_dates_without_crashing(): void
    {
        $this->assertSame('2026-10-23', ReceivingController::formatFlexibleDate('23/10/2026', 'Y-m-d'));
        $this->assertSame('23/10/2026', ReceivingController::formatFlexibleDate('23/10/2026', 'd/m/Y'));
        $this->assertNull(ReceivingController::formatFlexibleDate('0000-00-00', 'd/m/Y'));
        $this->assertNull(ReceivingController::formatFlexibleDate('invalid-date', 'Y-m-d'));
        $this->assertSame('invalid-date', ReceivingController::formatFlexibleDate('invalid-date', 'd/m/Y', true));

        $legacyCreditor = Creditor::create([
            'code' => 'PBF-DMY',
            'name' => 'PT LEGACY TANGGAL DMY',
        ]);
        $newerCreditor = Creditor::create([
            'code' => 'PBF-NEWER',
            'name' => 'PT PEMBELIAN NOV',
        ]);

        // 1. Source item langsung memiliki invoice_date berformat d/m/Y ('23/10/2026')
        [$riDirectDmy] = $this->createReceivingItem(
            pharmacyId: $this->pmi->id,
            medicine: $this->medicineA,
            invoiceDate: '23/10/2026',
            createdAt: '2026-10-23 10:00:00',
            rawPrice: 12500,
            creditorCode: $this->creditor->code
        );
        $directHistory = MedicinePriceHistory::create([
            'user_id' => $this->koordinatorUser->id,
            'medicine_id' => $this->medicineA->id,
            'source_receiving_item_id' => $riDirectDmy->id,
            'old_price' => '10000',
            'new_price' => '12500',
            'old_het_price' => '15000',
            'new_het_price' => '16000',
        ]);
        DB::table('medicine_price_history')
            ->where('id', $directHistory->id)
            ->update(['created_at' => '2026-10-23 10:05:00']);

        // 2. Fallback 1 pada Obat B: ada invoice_date '23/10/2026' (diinput belakangan) dan '2026-11-15' -> 15/11/2026 tetap harus menang
        $this->createReceivingItem(
            pharmacyId: $this->pmi->id,
            medicine: $this->medicineB,
            invoiceDate: '23/10/2026',
            createdAt: '2026-11-20 09:00:00',
            rawPrice: 11000,
            creditorCode: $legacyCreditor->code
        );
        $this->createReceivingItem(
            pharmacyId: $this->pmi->id,
            medicine: $this->medicineB,
            invoiceDate: '2026-11-15',
            createdAt: '2026-11-15 09:00:00',
            rawPrice: 13000,
            creditorCode: $newerCreditor->code
        );
        $masterB = MedicinePriceHistory::create([
            'user_id' => $this->koordinatorUser->id,
            'medicine_id' => $this->medicineB->id,
            'source_receiving_item_id' => null,
            'old_price' => '10000',
            'new_price' => '13000',
            'old_het_price' => '14000',
            'new_het_price' => '14000',
        ]);
        DB::table('medicine_price_history')
            ->where('id', $masterB->id)
            ->update(['created_at' => '2026-11-25 10:00:00']);

        // 3. Fallback 1 hanya memiliki invoice_date '23/10/2026' (kasus persis crash production line 985)
        $medicineDmyOnly = Medicines::create([
            'code' => 'OBT-DMY',
            'name' => 'Obat Legacy DMY',
            'unit' => 'BOX',
            'content' => 1,
            'raw_price' => 7000,
            'het_price' => 9000,
        ]);
        $this->createReceivingItem(
            pharmacyId: $this->pmi->id,
            medicine: $medicineDmyOnly,
            invoiceDate: '23/10/2026',
            createdAt: '2026-10-23 11:00:00',
            rawPrice: 7000,
            creditorCode: $legacyCreditor->code
        );
        $masterDmyOnly = MedicinePriceHistory::create([
            'user_id' => $this->koordinatorUser->id,
            'medicine_id' => $medicineDmyOnly->id,
            'source_receiving_item_id' => null,
            'old_price' => '6000',
            'new_price' => '7000',
            'old_het_price' => '9000',
            'new_het_price' => '9000',
        ]);
        DB::table('medicine_price_history')
            ->where('id', $masterDmyOnly->id)
            ->update(['created_at' => '2026-11-25 11:00:00']);

        // 4. Fallback 2 order terakhir dengan order.date berformat '23/10/2026'
        $medicineOrderDmy = Medicines::create([
            'code' => 'OBT-ORD-DMY',
            'name' => 'Obat Order DMY',
            'unit' => 'BOX',
            'content' => 1,
            'raw_price' => 8000,
            'het_price' => 10000,
        ]);
        $orderDmy = Order::create([
            'pharmacy_id' => $this->pmi->id,
            'code' => 'ORD-DMY-1',
            'date' => '23/10/2026',
            'status' => 0,
        ]);
        $oiDmy = OrderItems::create([
            'order_id' => $orderDmy->id,
            'medicine_id' => $medicineOrderDmy->id,
            'creditor_code' => $legacyCreditor->code,
            'pack' => false,
            'price' => 8000,
            'quantity' => 1,
            'total' => 8000,
        ]);
        DB::table('order_items')
            ->where('id', $oiDmy->id)
            ->update(['created_at' => '2026-10-23 12:00:00', 'updated_at' => '2026-10-23 12:00:00']);
        $masterOrderDmy = MedicinePriceHistory::create([
            'user_id' => $this->koordinatorUser->id,
            'medicine_id' => $medicineOrderDmy->id,
            'source_receiving_item_id' => null,
            'old_price' => '7500',
            'new_price' => '8000',
            'old_het_price' => '10000',
            'new_het_price' => '10000',
        ]);
        DB::table('medicine_price_history')
            ->where('id', $masterOrderDmy->id)
            ->update(['created_at' => '2026-11-25 12:00:00']);

        $historyRes = $this->actingAs($this->koordinatorUser)
            ->getJson('/receiving/gethistory?pharmacy_id=all');
        $historyRes->assertOk();

        $historyRows = collect($historyRes->json('data'));
        $this->assertStringContainsString('23/10/2026', (string) ($historyRows->firstWhere('medicine_code', 'OBT-A')['purchase_pbf'] ?? ''));

        $rowB = $historyRows->firstWhere('medicine_code', 'OBT-B');
        $this->assertStringContainsString($newerCreditor->name, (string) ($rowB['purchase_pbf'] ?? ''));
        $this->assertStringContainsString('15/11/2026', (string) ($rowB['purchase_pbf'] ?? ''));

        $rowDmyOnly = $historyRows->firstWhere('medicine_code', 'OBT-DMY');
        $this->assertStringContainsString($legacyCreditor->name, (string) ($rowDmyOnly['purchase_pbf'] ?? ''));
        $this->assertStringContainsString('23/10/2026', (string) ($rowDmyOnly['purchase_pbf'] ?? ''));

        $rowOrderDmy = $historyRows->firstWhere('medicine_code', 'OBT-ORD-DMY');
        $this->assertStringContainsString($legacyCreditor->name, (string) ($rowOrderDmy['purchase_pbf'] ?? ''));
        $this->assertStringContainsString('23/10/2026', (string) ($rowOrderDmy['purchase_pbf'] ?? ''));

        $buyRes = $this->actingAs($this->koordinatorUser)
            ->getJson('/receiving/get-buy-price-history?pharmacy_id=all');
        $buyRes->assertOk();
        $buyRows = collect($buyRes->json('data'));
        $this->assertTrue($buyRows->contains(fn ($r) => ($r['medicine_code'] ?? '') === 'OBT-A' && ($r['date'] ?? '') === '23/10/2026'));

        $riDirectDmy->load([
            'receiving_details.receiving.pharmacy',
            'receiving_details.creditor',
            'order_items.medicines',
            'order_items.creditors',
        ]);
        $dmyExportRows = (new BuyPriceHistoryExport(collect([$riDirectDmy]), []))->array();
        $this->assertTrue(collect($dmyExportRows)->contains(fn ($cols) => in_array('23/10/2026', $cols, true)));

        // Export Excel langsung pada halaman History Perubahan Harga (/receiving/history/export)
        $priceHistoryExportRows = (new PriceHistoryExport(
            collect([$directHistory->load([
                'medicines.creditor',
                'user.pharmacy',
                'sourceReceivingItem.receiving_details.receiving.pharmacy',
                'sourceReceivingItem.receiving_details.creditor',
                'sourceReceivingItem.order_items.creditors',
            ])]),
            [
                'start_date' => '23/10/2026',
                'end_date' => '2026-11-30',
                'change_type' => 'naik',
                'pharmacy_id' => (string) $this->pmi->id,
            ]
        ))->array();
        $this->assertStringContainsString('Periode: 23/10/2026 s/d 30/11/2026', (string) ($priceHistoryExportRows[1][0] ?? ''));
        $this->assertSame('PT PBF UTAMA', $priceHistoryExportRows[4][4] ?? null);
        $this->assertStringContainsString('23/10/2026', (string) ($priceHistoryExportRows[4][5] ?? ''));

        $exportResponse = $this->actingAs($this->koordinatorUser)
            ->get('/receiving/history/export?pharmacy_id=all&change_type=naik&search=' . urlencode('PBF UTAMA') . '&order_dir=asc');
        $exportResponse->assertOk();
        $this->assertStringContainsString(
            'history_perubahan_harga_',
            (string) $exportResponse->headers->get('content-disposition')
        );
    }

    /**
     * @return array{0: ReceivingItems}
     */
    private function createReceivingItem(
        int $pharmacyId,
        Medicines $medicine,
        ?string $invoiceDate,
        string $createdAt,
        float $rawPrice,
        ?string $creditorCode = null
    ): array {
        $resolvedCreditorCode = $creditorCode ?? $this->creditor->code;

        $order = Order::create([
            'pharmacy_id' => $pharmacyId,
            'code' => 'ORD-' . uniqid(),
            'date' => Carbon::parse($createdAt)->format('Y-m-d'),
            'status' => 2,
        ]);

        $orderItem = OrderItems::create([
            'order_id' => $order->id,
            'medicine_id' => $medicine->id,
            'creditor_code' => $resolvedCreditorCode,
            'pack' => false,
            'price' => $rawPrice,
            'quantity' => 1,
            'total' => $rawPrice,
        ]);

        $receiving = Receiving::create([
            'pharmacy_id' => $pharmacyId,
            'code' => 'NT-' . uniqid(),
            'date' => Carbon::parse($createdAt)->format('Y-m-d'),
            'status' => 2,
        ]);

        $details = ReceivingDetails::create([
            'receiving_id' => $receiving->id,
            'receiving_details_code' => 'RCD-' . uniqid(),
            'creditor_code' => $resolvedCreditorCode,
            'invoice_number' => 'INV-' . uniqid(),
            'invoice_date' => $invoiceDate,
        ]);

        $batch = Batches::create([
            'medicine_id' => $medicine->id,
            'pharmacy_id' => $pharmacyId,
            'name' => 'B-' . uniqid(),
            'stock' => 10,
            'status' => 1,
        ]);

        $item = ReceivingItems::create([
            'receiving_details_id' => $details->id,
            'order_items_id' => $orderItem->id,
            'batches_id' => $batch->id,
            'qty_received' => 1,
            'qty' => 1,
            'raw_price' => $rawPrice,
            'total' => $rawPrice,
            'batch' => $batch->name,
        ]);

        DB::table('receiving_items')
            ->where('id', $item->id)
            ->update(['created_at' => $createdAt, 'updated_at' => $createdAt]);

        $item->refresh();

        return [$item];
    }

    private function assertHtmlOk($response): void
    {
        $ex = $response->exception;
        $detail = $ex
            ? get_class($ex) . ': ' . $ex->getMessage() . ' at ' . $ex->getFile() . ':' . $ex->getLine()
            : 'Expected HTTP 200';
        $this->assertSame(200, $response->getStatusCode(), $detail);
    }
}

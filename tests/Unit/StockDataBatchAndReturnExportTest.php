<?php

namespace Tests\Unit;

use App\Exports\Stocks\StockDataBatchSheetExport;
use App\Exports\Stocks\StockDataExport;
use App\Exports\Stocks\StockDataSheetExport;
use App\Http\Controllers\SuppliesController;
use App\Models\ExportJob;
use App\Services\StockDataReportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class StockDataBatchAndReturnExportTest extends TestCase
{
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
            $table->string('name')->nullable();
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

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('etalases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->default('PCS');
            $table->double('content')->default(1);
            $table->string('raw_price')->default('0');
            $table->double('stock')->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('name')->nullable();
            $table->string('expired_date')->nullable();
            $table->string('stock')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('source_pharmacy_id')->nullable();
            $table->unsignedBigInteger('destination_pharmacy_id')->nullable();
            $table->integer('status')->default(1);
            $table->boolean('is_request')->default(false);
            $table->integer('request_status')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transfer_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('source_batches_id')->nullable();
            $table->unsignedBigInteger('receiving_items_id')->nullable();
            $table->unsignedBigInteger('requested_medicine_id')->nullable();
            $table->unsignedBigInteger('etalases_id')->nullable();
            $table->string('source_type')->nullable();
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
            $table->double('qty')->default(0);
            $table->double('qty_before')->default(0);
            $table->double('qty_after')->default(0);
            $table->string('total')->nullable();
            $table->dateTime('date')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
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
            $table->string('invoice_payment')->nullable();
            $table->date('invoice_date')->nullable();
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id')->nullable();
            $table->unsignedBigInteger('order_items_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->string('qty_received')->nullable();
            $table->string('qty')->nullable();
            $table->string('raw_price')->nullable();
            $table->string('discount')->nullable();
            $table->string('extra_discount')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->double('price')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('consignment_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_item_id')->nullable();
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

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1],
            ['id' => 2, 'name' => 'SAHABAT MULAWARMAN', 'status' => 1],
            ['id' => 9, 'name' => 'GUDANG PMI', 'status' => 1],
        ]);
        DB::table('factories')->insert(['id' => 1, 'name' => 'PT SANBE']);
        DB::table('etalases')->insert([
            ['id' => 10, 'pharmacy_id' => 1, 'name' => 'Rak Pelayanan', 'status' => 1],
            ['id' => 20, 'pharmacy_id' => 2, 'name' => 'Rak Depan', 'status' => 1],
        ]);

        Cache::flush();
    }

    public function test_three_warehouse_export_modes_and_returns_accuracy(): void
    {
        $userId = DB::table('users')->insertGetId(['name' => 'Gudang User', 'pharmacy_id' => 9]);
        $hoUserId = DB::table('users')->insertGetId(['name' => 'HO User', 'pharmacy_id' => 2]);

        $medAkilen = DB::table('medicines')->insertGetId([
            'factory_id' => 1,
            'code' => '000300392',
            'name' => 'AKILEN EYE DROP',
            'unit' => 'BTL',
            'content' => 1,
            'raw_price' => '50000',
            'status' => 1,
        ]);
        $medEmpty = DB::table('medicines')->insertGetId([
            'factory_id' => 1,
            'code' => '000300999',
            'name' => 'OBAT KOSONG',
            'unit' => 'TAB',
            'content' => 10,
            'raw_price' => '1000',
            'status' => 1,
        ]);

        // AKILEN batches: Gudang batchA = 12, Gudang empty = 0, Gudang minus = -5, Pelayanan batchB = 51
        $bA = DB::table('batches')->insertGetId([
            'medicine_id' => $medAkilen, 'pharmacy_id' => 9, 'name' => 'batchA', 'expired_date' => '2027-06-01', 'stock' => '12',
        ]);
        $bZero = DB::table('batches')->insertGetId([
            'medicine_id' => $medAkilen, 'pharmacy_id' => 9, 'name' => 'batchZero', 'expired_date' => '2027-08-01', 'stock' => '0',
        ]);
        DB::table('batches')->insert([
            'medicine_id' => $medAkilen, 'pharmacy_id' => 9, 'name' => 'batchMinus', 'expired_date' => '2026-12-01', 'stock' => '-5',
        ]);
        $bB = DB::table('batches')->insertGetId([
            'medicine_id' => $medAkilen, 'pharmacy_id' => 1, 'name' => 'batchB', 'expired_date' => '2028-01-01', 'stock' => '0',
        ]);
        DB::table('medicine_transfer_items')->insert([
            'batches_id' => $bB,
            'source_batches_id' => $bA,
            'etalases_id' => 10,
            'qty' => 51,
            'original_qty' => 51,
            'status' => 1,
        ]);

        // Purchase discount setup: batchA = 5% + 2.5% = 7.5% (inherited by Pelayanan batchB via source_batches_id),
        // batchZero = 0% (explicit zero purchase discount), batchMinus = no purchase ('-')
        DB::table('receiving_items')->insert([
            [
                'batches_id' => $bA,
                'qty_received' => '10',
                'raw_price' => '50000',
                'discount' => '5',
                'extra_discount' => '2.5',
            ],
            [
                'batches_id' => $bZero,
                'qty_received' => '5',
                'raw_price' => '50000',
                'discount' => '0',
                'extra_discount' => '0',
            ],
        ]);

        // Ledger movements (no date filter, no SO):
        // Beli 70, Retur Beli 5, Jual 4, Retur Jual 2 => Net Masuk = 65, Net Jual = 2 => Qty Awal = 63 - 65 + 2 = 0
        DB::table('items_log')->insert([
            [
                'transaction_code' => '2612RE001',
                'type' => 'OR',
                'medicine_id' => $medAkilen,
                'qty' => 70,
                'date' => '2026-12-01 10:00:00',
                'status' => 2,
                'batches_id' => $bA,
                'user_id' => $userId,
            ],
            [
                'transaction_code' => 'RET-2612-001',
                'type' => 'RT',
                'medicine_id' => $medAkilen,
                'qty' => 5,
                'date' => '2026-12-02 10:00:00',
                'status' => 4,
                'batches_id' => $bA,
                'user_id' => $userId,
            ],
            [
                'transaction_code' => 'POS-2612-001',
                'type' => 'UP',
                'medicine_id' => $medAkilen,
                'qty' => 4,
                'date' => '2026-12-03 10:00:00',
                'status' => 1,
                'batches_id' => $bB,
                'user_id' => $userId,
            ],
            [
                'transaction_code' => 'POS-2612-001',
                'type' => 'RT',
                'medicine_id' => $medAkilen,
                'qty' => 2,
                'date' => '2026-12-04 10:00:00',
                'status' => 3,
                'batches_id' => null, // unbatched return resolved via medicine_transactions
                'user_id' => $hoUserId,
            ],
        ]);
        DB::table('medicine_transactions')->insert([
            'transaction_code' => 'POS-2612-001',
            'pharmacy_id' => 1,
        ]);

        // 1. Export barang (mode = 'item') -> 2 sheets, sheet 1 includes Retur Beli & Retur Jual + balanced ledger
        $itemExport = new StockDataExport(new Request(), 1, 'item');
        $itemSheets = $itemExport->sheets();
        $this->assertCount(2, $itemSheets);
        $this->assertInstanceOf(StockDataSheetExport::class, $itemSheets[0]);

        $rows1 = $itemSheets[0]->array();
        $this->assertSame('QTY RETUR BELI', $rows1[4][9]);
        $this->assertSame('QTY RETUR JUAL', $rows1[4][11]);
        $akilen1 = collect($rows1)->slice(5)->firstWhere(1, '000300392');
        $this->assertNotNull($akilen1);
        $this->assertSame(-5, $akilen1[7]);  // QTY AWAL = 58 - (70-5) + (4-2) = -5
        $this->assertSame(70, $akilen1[8]); // QTY BELI PBF (gross)
        $this->assertSame(5, $akilen1[9]);  // QTY RETUR BELI
        $this->assertSame(4, $akilen1[10]); // QTY JUAL (gross)
        $this->assertSame(2, $akilen1[11]); // QTY RETUR JUAL
        $this->assertSame(7, $akilen1[15]);  // STOK GUDANG (net: 12 + (-5) = 7)
        $this->assertSame(51, $akilen1[16]); // STOK PELAYANAN
        $this->assertSame(58, $akilen1[17]); // TOTAL STOK (net: 7 + 51 = 58)

        // 2. Export barang & batch stok tersedia (mode = 'batch_available')
        $availExport = new StockDataExport(new Request(), 1, 'batch_available');
        $availSheets = $availExport->sheets();
        $this->assertCount(1, $availSheets);
        $this->assertInstanceOf(StockDataBatchSheetExport::class, $availSheets[0]);
        $this->assertSame('Stok Batch Tersedia', $availSheets[0]->title());

        $rows2 = $availSheets[0]->array();
        $this->assertSame('DISC BELI (%)', $rows2[4][12]);
        $dataRows2 = collect($rows2)->slice(5, -1)->values();
        // OBAT KOSONG does not appear in batch_available; AKILEN shows batchA (12) and batchB (51)
        $this->assertCount(2, $dataRows2);
        $this->assertSame('000300392', $dataRows2[0][1]);
        $this->assertSame('Gudang PMI', $dataRows2[0][7]);
        $this->assertSame('batchA (ED: 01/06/2027)', $dataRows2[0][9]);
        $this->assertEquals(12.0, $dataRows2[0][11]);
        $this->assertSame(7.5, $dataRows2[0][12]); // DISC BELI (%)
        $this->assertSame(5, $dataRows2[0][13]);   // QTY RETUR BELI (1st row only)
        $this->assertSame(2, $dataRows2[0][14]);   // QTY RETUR JUAL (1st row only)
        $this->assertSame(7, $dataRows2[0][15]);   // STOK GUDANG (OBAT, net: 12 + (-5) = 7)
        $this->assertSame(51, $dataRows2[0][16]);  // STOK PELAYANAN (OBAT)
        $this->assertSame(58, $dataRows2[0][17]);  // TOTAL STOK (OBAT, net: 7 + 51 = 58)

        $this->assertSame('Pelayanan PMI', $dataRows2[1][7]);
        $this->assertSame('Rak Pelayanan', $dataRows2[1][8]);
        $this->assertSame('batchB (ED: 01/01/2028)', $dataRows2[1][9]);
        $this->assertEquals(51.0, $dataRows2[1][11]);
        $this->assertSame(7.5, $dataRows2[1][12]); // inherited via source_batches_id
        $this->assertSame('', $dataRows2[1][13]);  // no double counting on 2nd batch row
        $this->assertSame('', $dataRows2[1][17]);

        $totalRow2 = $rows2[count($rows2) - 1];
        $this->assertSame('TOTAL KESELURUHAN', $totalRow2[0]);
        $this->assertEquals(63.0, $totalRow2[11]); // sum(STOK BATCH tersedia > 0) = 12 + 51 = 63
        $this->assertSame('', $totalRow2[12]);     // DISC BELI (%) blank in total row
        $this->assertSame(5, $totalRow2[13]);
        $this->assertSame(2, $totalRow2[14]);
        $this->assertSame(58, $totalRow2[17]);     // TOTAL STOK (net, sesuai Kartu Stok & Data Stok)

        // 3. Export barang & batch semua (mode = 'batch_all')
        $allExport = new StockDataExport(new Request(), 1, 'batch_all');
        $allSheets = $allExport->sheets();
        $this->assertCount(1, $allSheets);
        $this->assertSame('Semua Batch Stok', $allSheets[0]->title());

        $rows3 = $allSheets[0]->array();
        $dataRows3 = collect($rows3)->slice(5, -1)->values();
        // AKILEN (4 batches: batchMinus -5, batchA 12, batchZero 0, batchB 51) + OBAT KOSONG (1 placeholder '-')
        $this->assertCount(5, $dataRows3);
        $akilenBatches3 = $dataRows3->where(1, '000300392')->pluck(11, 9)->all();
        $this->assertSame([
            'batchMinus (ED: 01/12/2026)' => -5.0,
            'batchA (ED: 01/06/2027)' => 12.0,
            'batchZero (ED: 01/08/2027)' => 0.0,
            'batchB (ED: 01/01/2028)' => 51.0,
        ], $akilenBatches3);
        $akilenDiscs3 = $dataRows3->where(1, '000300392')->pluck(12, 9)->all();
        $this->assertSame([
            'batchMinus (ED: 01/12/2026)' => '-',
            'batchA (ED: 01/06/2027)' => 7.5,
            'batchZero (ED: 01/08/2027)' => 0.0,
            'batchB (ED: 01/01/2028)' => 7.5,
        ], $akilenDiscs3);
        $kosongRow = $dataRows3->firstWhere(1, '000300999');
        $this->assertNotNull($kosongRow);
        $this->assertSame('-', $kosongRow[9]);
        $this->assertEquals(0.0, $kosongRow[11]);
        $this->assertSame('-', $kosongRow[12]);

        $totalRow3 = $rows3[count($rows3) - 1];
        $this->assertEquals(58.0, $totalRow3[11]); // 12 + 0 - 5 + 51 = 58 raw batch sum
        $this->assertSame('', $totalRow3[12]);
        $this->assertSame(5, $totalRow3[13]);
        $this->assertSame(2, $totalRow3[14]);
        $this->assertSame(58, $totalRow3[17]); // net Data Stok total = 58 (matches raw batch sum)

        // Full XLSX generation across all 3 modes
        $this->assertNotEmpty(Excel::raw(new StockDataExport(new Request(), 1, 'item'), \Maatwebsite\Excel\Excel::XLSX));
        $this->assertNotEmpty(Excel::raw(new StockDataExport(new Request(), 1, 'batch_available'), \Maatwebsite\Excel\Excel::XLSX));
        $this->assertNotEmpty(Excel::raw(new StockDataExport(new Request(), 1, 'batch_all'), \Maatwebsite\Excel\Excel::XLSX));
    }

    public function test_branch_mode_uses_etalase_batches_and_separates_returns(): void
    {
        $branchUserId = DB::table('users')->insertGetId(['name' => 'Branch User', 'pharmacy_id' => 2]);

        $med = DB::table('medicines')->insertGetId([
            'factory_id' => 1,
            'code' => '002700089',
            'name' => 'AB VASK TAB',
            'unit' => 'TAB',
            'content' => 30,
            'raw_price' => '2000',
            'status' => 1,
        ]);

        // Warehouse batch should NOT bleed into branch 2
        DB::table('batches')->insert([
            'medicine_id' => $med, 'pharmacy_id' => 9, 'name' => 'WH-ONLY', 'expired_date' => '2028-01-01', 'stock' => '99',
        ]);

        // Branch 2 batches (stock lives in medicine_transfer_items, NOT batches.stock)
        $b1 = DB::table('batches')->insertGetId([
            'medicine_id' => $med, 'pharmacy_id' => 2, 'name' => 'BR-01', 'expired_date' => '2027-05-01', 'stock' => '0',
        ]);
        $b2 = DB::table('batches')->insertGetId([
            'medicine_id' => $med, 'pharmacy_id' => 2, 'name' => 'BR-02', 'expired_date' => '2027-09-01', 'stock' => '0',
        ]);
        // Direct branch receiving linked via mti.receiving_items_id with nominal (>100) + % extra_discount:
        // gross = 2 * 20000 = 40000; disc = 8000 (20%) + extra = 5% (2000) => total 10000 => 25%
        $riBr1 = DB::table('receiving_items')->insertGetId([
            'qty_received' => '2',
            'raw_price' => '20000',
            'discount' => '8000',
            'extra_discount' => '5',
        ]);
        DB::table('medicine_transfer_items')->insert([
            ['batches_id' => $b1, 'receiving_items_id' => $riBr1, 'etalases_id' => 20, 'qty' => 20, 'original_qty' => 20, 'status' => 1],
            ['batches_id' => $b2, 'receiving_items_id' => null, 'etalases_id' => 20, 'qty' => 0, 'original_qty' => 10, 'status' => 1],
        ]);

        DB::table('items_log')->insert([
            [
                'transaction_code' => 'RET-BR-1',
                'type' => 'RT',
                'medicine_id' => $med,
                'qty' => 3,
                'date' => '2026-12-05 09:00:00',
                'status' => 4,
                'batches_id' => $b1,
                'user_id' => $branchUserId,
            ],
            [
                'transaction_code' => 'POS-BR-1',
                'type' => 'RT',
                'medicine_id' => $med,
                'qty' => 1,
                'date' => '2026-12-06 09:00:00',
                'status' => 3,
                'batches_id' => $b1,
                'user_id' => $branchUserId,
            ],
        ]);

        $metrics = app(StockDataReportService::class)->computeMetrics([$med], 2)[$med];
        $this->assertSame(3, $metrics['qty_return_buy']);
        $this->assertSame(1, $metrics['qty_return_sell']);
        $this->assertSame(20, $metrics['qty_now']);

        $availRows = (new StockDataExport(new Request(), 2, 'batch_available'))->sheets()[0]->array();
        $availData = collect($availRows)->slice(5, -1)->values();
        $this->assertCount(1, $availData); // Only BR-01 (20), not WH-ONLY or BR-02 (0)
        $this->assertSame('BR-01 (ED: 01/05/2027)', $availData[0][9]);
        $this->assertEquals(20.0, $availData[0][11]);
        $this->assertSame(25.0, $availData[0][12]);
        $this->assertSame(3, $availData[0][13]);
        $this->assertSame(1, $availData[0][14]);
        $this->assertSame(20, $availData[0][15]);

        $allRows = (new StockDataExport(new Request(), 2, 'batch_all'))->sheets()[0]->array();
        $allData = collect($allRows)->slice(5, -1)->values();
        $this->assertCount(2, $allData); // BR-01 (20) and BR-02 (0)
        $this->assertSame([
            'BR-01 (ED: 01/05/2027)' => 20.0,
            'BR-02 (ED: 01/09/2027)' => 0.0,
        ], $allData->pluck(11, 9)->all());
        $this->assertSame([
            'BR-01 (ED: 01/05/2027)' => 25.0,
            'BR-02 (ED: 01/09/2027)' => '-',
        ], $allData->pluck(12, 9)->all());
    }

    public function test_export_stock_data_job_processes_all_modes_cleanly(): void
    {
        Storage::fake('public');
        config()->set('queue.default', 'sync');

        $userId = DB::table('users')->insertGetId(['name' => 'Staff', 'pharmacy_id' => 1]);
        $user = new \App\Models\User(['name' => 'Staff', 'pharmacy_id' => 1]);
        $user->id = $userId;
        $this->be($user);

        $med = DB::table('medicines')->insertGetId([
            'factory_id' => 1,
            'code' => '001122',
            'name' => 'PARACETAMOL',
            'unit' => 'TAB',
            'content' => 10,
            'raw_price' => '1500',
            'status' => 1,
        ]);
        $b = DB::table('batches')->insertGetId([
            'medicine_id' => $med, 'pharmacy_id' => 9, 'name' => 'B-JOB-1', 'expired_date' => '2028-03-01', 'stock' => '25',
        ]);
        DB::table('items_log')->insert([
            'transaction_code' => 'RET-JOB-1',
            'type' => 'RT',
            'medicine_id' => $med,
            'qty' => 4,
            'date' => '2026-12-10 10:00:00',
            'status' => 4,
            'batches_id' => $b,
            'user_id' => $userId,
        ]);

        $controller = app(SuppliesController::class);
        $startRes = $controller->exportStockData(Request::create('/stock-data/export', 'GET', [
            'export_mode' => 'batch_available',
            'pharmacy_id' => 1,
        ]))->getData(true);

        $this->assertArrayHasKey('job_id', $startRes);
        $job = ExportJob::findOrFail($startRes['job_id']);
        $this->assertSame('completed', $job->status, 'Job failed with error: ' . ($job->error_message ?? 'none'));
        $this->assertStringStartsWith('exports/Data_Stok_Batch_Tersedia_', $job->file_path);
        Storage::disk('public')->assertExists($job->file_path);

        $statusRes = $controller->exportStockDataStatus($job->id)->getData(true);
        $this->assertSame('completed', $statusRes['status']);
        $this->assertSame(100, $statusRes['progress']);
        $this->assertNotEmpty($statusRes['file']);

        // Simulasikan eksekusi langsung worker queue tanpa user/session aktif
        app('auth')->forgetGuards();
        $workerJob = ExportJob::create(['type' => 'stock_data', 'status' => 'pending', 'progress' => 0]);
        (new \App\Jobs\ProcessStockDataExport($workerJob->id, [
            'export_mode' => 'batch_all',
            'active_pharmacy_id' => 9,
        ]))->handle();
        $workerJob->refresh();
        $this->assertSame('completed', $workerJob->status, 'Worker job error: ' . ($workerJob->error_message ?? 'none'));
        $this->assertStringStartsWith('exports/Data_Stok_Semua_Batch_', $workerJob->file_path);
        Storage::disk('public')->assertExists($workerJob->file_path);
    }

    public function test_batch_buy_discount_handles_multi_hop_mutations_latest_receiving_and_opname(): void
    {
        $med = DB::table('medicines')->insertGetId([
            'factory_id' => 1,
            'code' => '009900001',
            'name' => 'MULTIHOP TAB',
            'unit' => 'TAB',
            'content' => 10,
            'raw_price' => '1000',
            'status' => 1,
        ]);

        // Gudang batch with TWO receiving items (latest ri must win: 12%) + order_items.price fallback
        $bGudang = DB::table('batches')->insertGetId([
            'medicine_id' => $med, 'pharmacy_id' => 9, 'name' => 'MH-01', 'expired_date' => '2028-05-01', 'stock' => '50',
        ]);
        $bOpname = DB::table('batches')->insertGetId([
            'medicine_id' => $med, 'pharmacy_id' => 9, 'name' => 'OPN-20280101', 'expired_date' => '2028-01-01', 'stock' => '10',
        ]);

        $oiId = DB::table('order_items')->insertGetId([
            'medicine_id' => $med,
            'price' => 10000,
        ]);
        DB::table('receiving_items')->insert([
            [
                'batches_id' => $bGudang,
                'order_items_id' => $oiId,
                'qty_received' => '1',
                'raw_price' => null, // fallback to order_items.price = 10000
                'discount' => '3',
                'extra_discount' => '0',
            ],
            [
                'batches_id' => $bGudang,
                'order_items_id' => $oiId,
                'qty_received' => '1',
                'raw_price' => null, // fallback to order_items.price = 10000
                'discount' => '1000', // nominal 1000 / 10000 = 10%
                'extra_discount' => '2', // + 2% = 12%
            ],
        ]);

        // Hop 1: Gudang -> Pelayanan PMI (plus a self-loop opname mti row that must be ignored)
        $bPelayanan = DB::table('batches')->insertGetId([
            'medicine_id' => $med, 'pharmacy_id' => 1, 'name' => 'MH-01', 'expired_date' => '2028-05-01', 'stock' => '0',
        ]);
        DB::table('medicine_transfer_items')->insert([
            ['batches_id' => $bPelayanan, 'source_batches_id' => $bGudang, 'etalases_id' => 10, 'qty' => 20, 'status' => 1],
            ['batches_id' => $bPelayanan, 'source_batches_id' => $bPelayanan, 'etalases_id' => 10, 'qty' => 5, 'status' => 1],
        ]);

        // Hop 2: Pelayanan PMI -> Cabang Mulawarman
        $bBranch = DB::table('batches')->insertGetId([
            'medicine_id' => $med, 'pharmacy_id' => 2, 'name' => 'MH-01', 'expired_date' => '2028-05-01', 'stock' => '0',
        ]);
        DB::table('medicine_transfer_items')->insert([
            ['batches_id' => $bBranch, 'source_batches_id' => $bPelayanan, 'etalases_id' => 20, 'qty' => 15, 'status' => 1],
        ]);

        $service = app(StockDataReportService::class);
        $whBatches = collect($service->getBatchStockRows([$med], 1, 'batch_available')[$med] ?? []);
        $this->assertCount(3, $whBatches);

        $gudangRow = $whBatches->firstWhere('batch_id', $bGudang);
        $pelayananRow = $whBatches->firstWhere('batch_id', $bPelayanan);
        $opnameRow = $whBatches->firstWhere('batch_id', $bOpname);
        $this->assertSame(12.0, $gudangRow['buy_discount_percent']);
        $this->assertSame(12.0, $pelayananRow['buy_discount_percent']);
        $this->assertNull($opnameRow['buy_discount_percent']);

        $branchBatches = collect($service->getBatchStockRows([$med], 2, 'batch_available')[$med] ?? []);
        $this->assertCount(1, $branchBatches);
        $this->assertSame(12.0, $branchBatches[0]['buy_discount_percent']);
    }
}

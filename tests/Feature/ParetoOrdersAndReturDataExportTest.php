<?php

namespace Tests\Feature;

use App\Exports\Export\ParetoExport;
use App\Exports\Report\ReturDataExport;
use App\Models\Medicines;
use App\Models\Patients;
use App\Models\Pharmacies;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ParetoOrdersAndReturDataExportTest extends TestCase
{
    private int $pharmacyId;
    private int $userId;
    private int $patientId;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('packaging')->nullable();
            $table->string('unit')->nullable();
            $table->string('content')->nullable();
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('medicine_id');
            $table->decimal('stock', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id');
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('medicine_id');
            $table->boolean('pack')->default(true);
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id')->nullable();
            $table->unsignedBigInteger('order_items_id');
            $table->decimal('qty_received', 12, 2)->nullable();
            $table->decimal('qty', 12, 2)->default(0);
            $table->boolean('receipt_is_pack')->nullable();
            $table->unsignedInteger('stock_unit_factor')->nullable();
            $table->decimal('total', 16, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->string('transaction_code')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('items_log', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->decimal('qty', 12, 2)->default(0);
            $table->decimal('total', 16, 2)->default(0);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        $pharmacy = Pharmacies::create(['name' => 'APOTEK TEST', 'address' => 'Jl. Test']);
        $user = User::create(['pharmacy_id' => $pharmacy->id, 'name' => 'Petugas Retur', 'username' => 'petugas1']);
        $patient = Patients::create(['name' => 'Pasien Budi']);

        $this->pharmacyId = $pharmacy->id;
        $this->userId = $user->id;
        $this->patientId = $patient->id;
    }

    public function test_pareto_pembelian_converts_pack_qty_to_smallest_content_unit(): void
    {
        $medPack = Medicines::create([
            'code' => '005800043',
            'name' => 'ADALAT OROS TAB 30 MG @30',
            'packaging' => 'BOX',
            'unit' => 'TAB',
            'content' => '30',
        ]);
        $medLegacyPack = Medicines::create([
            'code' => '001700039',
            'name' => 'NOCID TAB @100',
            'packaging' => 'BOX',
            'unit' => 'TAB',
            'content' => '100',
        ]);
        $medLoose = Medicines::create([
            'code' => '028400008',
            'name' => 'SARUNG TANGAN @25',
            'packaging' => 'BOX',
            'unit' => 'PCS',
            'content' => '25',
        ]);

        $orderId = DB::table('orders')->insertGetId([
            'pharmacy_id' => $this->pharmacyId,
            'created_at' => '2026-11-10 10:00:00',
        ]);

        // 1. Modern pack receipt: 10 BOX * 30 = 300 TAB
        $oi1 = DB::table('order_items')->insertGetId([
            'order_id' => $orderId,
            'medicine_id' => $medPack->id,
            'pack' => 1,
        ]);
        DB::table('receiving_items')->insert([
            'receiving_details_id' => 1,
            'order_items_id' => $oi1,
            'qty_received' => 10,
            'qty' => 10,
            'receipt_is_pack' => 1,
            'stock_unit_factor' => 30,
            'total' => 2924805,
            'created_at' => '2026-11-15 10:00:00',
        ]);

        // 2. Legacy pack receipt without stock_unit_factor: 3 BOX * 100 = 300 TAB
        $oi2 = DB::table('order_items')->insertGetId([
            'order_id' => $orderId,
            'medicine_id' => $medLegacyPack->id,
            'pack' => 1,
        ]);
        DB::table('receiving_items')->insert([
            'receiving_details_id' => 2,
            'order_items_id' => $oi2,
            'qty_received' => null,
            'qty' => 3,
            'receipt_is_pack' => null,
            'stock_unit_factor' => null,
            'total' => 2096220,
            'created_at' => '2026-11-16 10:00:00',
        ]);

        // 3. Loose receipt (pack = 0, factor = 1): 280 PCS stays 280 PCS
        $oi3 = DB::table('order_items')->insertGetId([
            'order_id' => $orderId,
            'medicine_id' => $medLoose->id,
            'pack' => 0,
        ]);
        DB::table('receiving_items')->insert([
            'receiving_details_id' => 3,
            'order_items_id' => $oi3,
            'qty_received' => 280,
            'qty' => 280,
            'receipt_is_pack' => 0,
            'stock_unit_factor' => 1,
            'total' => 3872568,
            'created_at' => '2026-11-17 10:00:00',
        ]);

        $ordersSheet = (new ParetoExport($this->pharmacyId, '2026-11-01', '2026-11-30'))->sheets()[1];
        $rows = $ordersSheet->array();

        // Ranked by total_jumlah desc: #1 SARUNG TANGAN (280 PCS), #2 ADALAT (300 TAB), #3 NOCID (300 TAB)
        $this->assertSame('028400008', $rows[7][1]);
        $this->assertEquals(280.0, $rows[7][3]);
        $this->assertSame('PCS', $rows[7][8]);

        $this->assertSame('005800043', $rows[8][1]);
        $this->assertEquals(300.0, $rows[8][3]);
        $this->assertSame('TAB', $rows[8][8]);

        $this->assertSame('001700039', $rows[9][1]);
        $this->assertEquals(300.0, $rows[9][3]);
        $this->assertSame('TAB', $rows[9][8]);

        // Grand total Qty = 280 + 300 + 300 = 880
        $this->assertEquals(880.0, end($rows)[3]);
    }

    public function test_retur_data_export_includes_sales_and_purchase_returns_with_filters(): void
    {
        $med = Medicines::create([
            'code' => 'M01',
            'name' => 'AMOXICILLIN',
            'unit' => 'CAP',
        ]);

        DB::table('medicine_transactions')->insert([
            'pharmacy_id' => $this->pharmacyId,
            'patient_id' => $this->patientId,
            'transaction_code' => '26120001',
        ]);

        DB::table('purchase_returns')->insert([
            'return_no' => 'RB-2612-001',
            'pharmacy_id' => $this->pharmacyId,
        ]);

        DB::table('items_log')->insert([
            [
                'transaction_code' => '26120001',
                'medicine_id' => $med->id,
                'user_id' => $this->userId,
                'qty' => 2,
                'total' => 30000,
                'status' => 3,
                'created_at' => '2026-12-04 09:00:00',
            ],
            [
                'transaction_code' => 'RB-2612-001',
                'medicine_id' => $med->id,
                'user_id' => $this->userId,
                'qty' => 10,
                'total' => 120000,
                'status' => 4,
                'created_at' => '2026-12-04 10:00:00',
            ],
        ]);

        // 1. All returns -> 2 data rows + 3 summary rows (Subtotal Penjualan, Subtotal Pembelian, Grand Total)
        $allRows = (new ReturDataExport($this->pharmacyId, '2026-12-01', '2026-12-04'))->array();
        $this->assertSame('RETUR PEMBELIAN', $allRows[7][6]);
        $this->assertSame('RETUR PENJUALAN', $allRows[8][6]);
        $this->assertSame('SUBTOTAL RETUR PENJUALAN', $allRows[9][1]);
        $this->assertEquals(-30000.0, $allRows[9][10]);
        $this->assertSame('SUBTOTAL RETUR PEMBELIAN', $allRows[10][1]);
        $this->assertEquals(-120000.0, $allRows[10][10]);
        $this->assertSame('GRAND TOTAL RETUR', $allRows[11][1]);
        $this->assertEquals(12.0, $allRows[11][8]);
        $this->assertEquals(-150000.0, $allRows[11][10]);

        // 2. Filtered to sales returns only
        $salesOnly = (new ReturDataExport($this->pharmacyId, '2026-12-01', '2026-12-04', null, 'penjualan'))->array();
        $this->assertSame('RETUR PENJUALAN', $salesOnly[7][6]);
        $this->assertSame('TOTAL RETUR', $salesOnly[8][1]);
        $this->assertEquals(-30000.0, $salesOnly[8][10]);
    }
}

<?php

namespace Tests\Feature;

use App\Exports\Report\CategoryExport;
use App\Exports\Report\DoctorExport;
use App\Exports\Report\FactoryExport;
use App\Exports\Report\LiphExport;
use App\Exports\Report\MedicineExport;
use App\Exports\Report\RecipeExport;
use App\Exports\Report\ReturExport;
use App\Models\Doctors;
use App\Models\Factory;
use App\Models\MedicineCart;
use App\Models\MedicineCategory;
use App\Models\Medicines;
use App\Models\MedicineTransactions;
use App\Models\Patients;
use App\Models\Pharmacies;
use App\Models\Retur;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesReportReturnParityTest extends TestCase
{
    private int $pharmacyId;
    private int $userId;
    private int $patientId;
    private int $doctorBudiId;
    private int $doctorCitraId;
    private int $medUpdsId;
    private int $medResepId;
    private int $medNarkotikId;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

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

        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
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

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('shift_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->timestamp('clock_in')->nullable();
            $table->timestamp('clock_out')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->nullable();
            $table->string('type')->nullable();
            $table->unsignedBigInteger('medicine_category_id')->nullable();
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->boolean('psychotropic')->default(false);
            $table->boolean('precursor')->default(false);
            $table->decimal('stock', 12, 2)->default(100);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('medicine_id');
            $table->decimal('stock', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('batches_id');
            $table->decimal('qty', 12, 2)->default(0);
            $table->tinyInteger('status')->default(1);
            $table->string('source_type')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('debtor_id')->nullable();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->string('transaction_type');
            $table->string('service_invoice_type')->nullable();
            $table->string('transaction_code')->nullable();
            $table->decimal('subtotal', 15, 2)->nullable();
            $table->decimal('discount', 15, 2)->nullable();
            $table->string('payment_method')->nullable();
            $table->string('transfer_bank_name')->nullable();
            $table->boolean('has_doctor_shipping_fee')->default(false);
            $table->decimal('doctor_shipping_fee', 15, 2)->nullable();
            $table->string('doctor_shipping_payment_method')->nullable();
            $table->string('doctor_shipping_bank_name')->nullable();
            $table->unsignedBigInteger('shift_logs_id')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_cart', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('transaction_id');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('item_price', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('embalase', 15, 2)->default(0);
            $table->decimal('service_fee', 15, 2)->default(0);
            $table->decimal('raw_total', 15, 2)->default(0);
            $table->decimal('total_price', 15, 2)->default(0);
            $table->decimal('final_price', 15, 2)->default(0);
            $table->string('cart_type')->nullable();
            $table->string('recipe_number')->nullable();
            $table->string('medicine_type')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('retur', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('medicine_id');
            $table->decimal('qty_retur', 12, 2)->default(0);
            $table->decimal('total_retur', 15, 2)->default(0);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        $pharmacy = Pharmacies::create(['name' => 'APOTEK TEST']);
        $user = User::create(['pharmacy_id' => $pharmacy->id, 'name' => 'Kasir', 'username' => 'kasir', 'password' => bcrypt('secret')]);
        $patient = Patients::create(['name' => 'Pasien A']);
        $budi = Doctors::create(['name' => 'dr. Budi']);
        $citra = Doctors::create(['name' => 'dr. Citra']);

        $catAnalgesik = MedicineCategory::create(['name' => 'ANALGESIK']);
        $catNarkotika = MedicineCategory::create(['name' => 'NARKOTIKA']);
        $facKimia = Factory::create(['code' => 'KF', 'name' => 'KIMIA FARMA']);

        $medUpds = Medicines::create([
            'code' => 'M01',
            'name' => 'PARACETAMOL',
            'unit' => 'TAB',
            'type' => 'REGULER',
            'medicine_category_id' => $catAnalgesik->id,
            'factory_id' => $facKimia->id,
        ]);
        $medResep = Medicines::create([
            'code' => 'M02',
            'name' => 'AMOXICILLIN',
            'unit' => 'CAP',
            'type' => 'REGULER',
            'medicine_category_id' => $catAnalgesik->id,
            'factory_id' => $facKimia->id,
        ]);
        $medNarkotik = Medicines::create([
            'code' => 'M03',
            'name' => 'CODEINE',
            'unit' => 'TAB',
            'type' => 'NARKOTIKA',
            'medicine_category_id' => $catNarkotika->id,
            'factory_id' => $facKimia->id,
        ]);

        $this->pharmacyId = $pharmacy->id;
        $this->userId = $user->id;
        $this->patientId = $patient->id;
        $this->doctorBudiId = $budi->id;
        $this->doctorCitraId = $citra->id;
        $this->medUpdsId = $medUpds->id;
        $this->medResepId = $medResep->id;
        $this->medNarkotikId = $medNarkotik->id;
    }

    public function test_cross_day_returns_and_single_doctor_discount_reconcile_with_liph(): void
    {
        $day1 = '2026-12-01';
        $day2 = '2026-12-04';
        $saleTs = '2026-12-01 10:00:00';
        $returTs = '2026-12-04 14:00:00';

        // Day 1: UPDS 50.000 (2 x 25.000)
        $txUpds = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'transaction_type' => 'UPDS',
            'transaction_code' => '26120001',
            'subtotal' => 50000,
            'discount' => 0,
            'payment_method' => 'CASH',
            'status' => 1,
        ]);
        $txUpds->forceFill(['created_at' => $saleTs, 'updated_at' => $saleTs])->save();
        MedicineCart::create([
            'user_id' => $this->userId,
            'medicine_id' => $this->medUpdsId,
            'transaction_id' => $txUpds->id,
            'quantity' => 2,
            'item_price' => 25000,
            'total_price' => 50000,
            'final_price' => 50000,
            'cart_type' => 'UP',
            'status' => 1,
        ]);

        // Day 1: RESEP TUNAI dr. Budi 100.000 (4 x 25.000), nota discount 10.000 -> netto 90.000
        $txResep = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorBudiId,
            'transaction_type' => 'RESEP TUNAI',
            'transaction_code' => '26120002',
            'subtotal' => 100000,
            'discount' => 10000,
            'payment_method' => 'CASH',
            'status' => 1,
        ]);
        $txResep->forceFill(['created_at' => $saleTs, 'updated_at' => $saleTs])->save();
        MedicineCart::create([
            'user_id' => $this->userId,
            'medicine_id' => $this->medResepId,
            'transaction_id' => $txResep->id,
            'quantity' => 4,
            'item_price' => 25000,
            'total_price' => 100000,
            'final_price' => 100000,
            'cart_type' => 'UM',
            'status' => 1,
        ]);

        // Day 2: Return 1 qty (25.000) of Day 1 UPDS + Return 1 qty (25.000) of Day 1 RESEP TUNAI
        $rUpds = Retur::create([
            'code' => 'RT01',
            'transaction_id' => $txUpds->id,
            'medicine_id' => $this->medUpdsId,
            'qty_retur' => 1,
            'total_retur' => 25000,
            'status' => 1,
        ]);
        $rUpds->forceFill(['created_at' => $returTs, 'updated_at' => $returTs])->save();
        $rtHeaderUpds = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'transaction_type' => 'RETUR JUAL',
            'transaction_code' => 'RT',
            'subtotal' => 25000,
            'status' => 1,
        ]);
        $rtHeaderUpds->forceFill(['created_at' => $returTs, 'updated_at' => $returTs])->save();

        $returResepTs = '2026-12-04 14:05:00';
        $rResep = Retur::create([
            'code' => 'RT02',
            'transaction_id' => $txResep->id,
            'medicine_id' => $this->medResepId,
            'qty_retur' => 1,
            'total_retur' => 25000,
            'status' => 1,
        ]);
        $rResep->forceFill(['created_at' => $returResepTs, 'updated_at' => $returResepTs])->save();
        $rtHeaderResep = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorBudiId,
            'transaction_type' => 'RETUR JUAL',
            'transaction_code' => 'RT',
            'subtotal' => 25000,
            'status' => 1,
        ]);
        $rtHeaderResep->forceFill(['created_at' => $returResepTs, 'updated_at' => $returResepTs])->save();

        // Day 1 verification: must NOT be retroactively reduced by Day 2 returns (LIPH Day 1 = 140.000)
        $liphDay1 = (new LiphExport($this->pharmacyId, $day1, $day1))->array();
        $this->assertEquals(140000, end($liphDay1)[9]);
        $this->assertSame(140000, end((new MedicineExport($this->pharmacyId, $day1, $day1, null, 'semua', 'rekap'))->array())[8]);
        $this->assertSame(140000, end((new CategoryExport($this->pharmacyId, $day1, $day1, null, 'semua', 'detail'))->array())[8]);
        $this->assertSame(140000, end((new FactoryExport($this->pharmacyId, $day1, $day1, null, 'semua', 'detail'))->array())[8]);

        // Single-doctor filter on Day 1 must STILL subtract the 10.000 nota discount (netto = 90.000)
        $docDay1SingleRecap = (new DoctorExport($this->pharmacyId, $day1, $day1, null, 'semua', 'rekap', $this->doctorBudiId))->array();
        $docDay1SingleDetail = (new DoctorExport($this->pharmacyId, $day1, $day1, null, 'semua', 'detail', $this->doctorBudiId))->array();
        $this->assertSame(90000, end($docDay1SingleRecap)[2]);
        $this->assertSame(90000, end($docDay1SingleDetail)[4]);

        // Daftar Resep on Day 1 must stay at 90.000 (not 65.000)
        $recipeDay1 = (new RecipeExport($this->pharmacyId, $day1, $day1))->sheets()[0]->array();
        $this->assertSame(90000, end($recipeDay1)[6]);

        // Day 2 verification: LIPH Day 2 = -50.000; prescription-only reports = -25.000
        $liphDay2 = (new LiphExport($this->pharmacyId, $day2, $day2))->array();
        $this->assertEquals(-50000, end($liphDay2)[9]);
        $this->assertSame(-50000, end((new MedicineExport($this->pharmacyId, $day2, $day2, null, 'semua', 'detail'))->array())[7]);
        $this->assertSame(-50000, end((new CategoryExport($this->pharmacyId, $day2, $day2, null, 'semua', 'detail'))->array())[8]);
        $this->assertSame(-50000, end((new FactoryExport($this->pharmacyId, $day2, $day2, null, 'semua', 'detail'))->array())[8]);
        $this->assertSame(-50000, end((new ReturExport($this->pharmacyId, $day2, $day2))->array())[6]);

        // DoctorExport on Day 2 shows the returned doctor & medicine row AND deducts -25.000
        $docDay2All = (new DoctorExport($this->pharmacyId, $day2, $day2, null, 'semua', 'rekap'))->array();
        $docDay2Single = (new DoctorExport($this->pharmacyId, $day2, $day2, null, 'semua', 'detail', $this->doctorBudiId))->array();
        $docDay2Other = (new DoctorExport($this->pharmacyId, $day2, $day2, null, 'semua', 'rekap', $this->doctorCitraId))->array();
        $this->assertSame('dr. Budi (RETUR)', $docDay2All[7][1]);
        $this->assertSame(-25000, $docDay2All[7][2]);
        $this->assertSame('dr. Budi (RETUR)', $docDay2Single[7][1]);
        $this->assertSame('AMOXICILLIN', $docDay2Single[7][2]);
        $this->assertEquals(-1, $docDay2Single[7][3]);
        $this->assertSame(-25000, $docDay2Single[7][4]);
        $this->assertSame(-25000, end($docDay2All)[2]);
        $this->assertSame(-25000, end($docDay2Single)[4]);
        $this->assertSame(0, end($docDay2Other)[2]);

        // RecipeExport Sheet 1 on Day 2 displays the cross-day return RT/26120002 = -25.000
        $recipeDay2 = (new RecipeExport($this->pharmacyId, $day2, $day2))->sheets()[0]->array();
        $this->assertSame('RT/26120002', $recipeDay2[7][2]);
        $this->assertSame('RT-UM', $recipeDay2[7][3]);
        $this->assertSame(-25000, end($recipeDay2)[6]);
    }

    public function test_category_and_factory_detail_merge_same_day_sale_and_return_into_single_row(): void
    {
        $tsSale = '2026-12-02 10:00:00';
        $tsRetur = '2026-12-02 11:00:00';
        $date = '2026-12-02';

        $tx = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'transaction_type' => 'UPDS',
            'transaction_code' => '26120099',
            'subtotal' => 75000,
            'status' => 1,
        ]);
        $tx->forceFill(['created_at' => $tsSale, 'updated_at' => $tsSale])->save();
        MedicineCart::create([
            'user_id' => $this->userId,
            'medicine_id' => $this->medUpdsId,
            'transaction_id' => $tx->id,
            'quantity' => 3,
            'item_price' => 25000,
            'total_price' => 75000,
            'final_price' => 75000,
            'cart_type' => 'UP',
            'status' => 1,
        ]);

        $r = Retur::create([
            'code' => 'RT99',
            'transaction_id' => $tx->id,
            'medicine_id' => $this->medUpdsId,
            'qty_retur' => 1,
            'total_retur' => 25000,
            'status' => 1,
        ]);
        $r->forceFill(['created_at' => $tsRetur, 'updated_at' => $tsRetur])->save();
        $rt = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'transaction_type' => 'RETUR JUAL',
            'transaction_code' => 'RT',
            'subtotal' => 25000,
            'status' => 1,
        ]);
        $rt->forceFill(['created_at' => $tsRetur, 'updated_at' => $tsRetur])->save();

        $catDetail = (new CategoryExport($this->pharmacyId, $date, $date, null, 'semua', 'detail'))->array();
        $facDetail = (new FactoryExport($this->pharmacyId, $date, $date, null, 'semua', 'detail'))->array();

        // 6 header rows + 1 column header + 1 merged data row + 1 TOTAL row = 9 rows total
        $this->assertCount(9, $catDetail);
        $this->assertSame('PARACETAMOL', $catDetail[7][2]);
        $this->assertEquals(3, $catDetail[7][3]);
        $this->assertEquals(-1, $catDetail[7][5]);
        $this->assertEquals(2, $catDetail[7][7]);
        $this->assertSame(50000, $catDetail[7][8]);

        $this->assertCount(9, $facDetail);
        $this->assertSame('PARACETAMOL', $facDetail[7][2]);
        $this->assertEquals(3, $facDetail[7][3]);
        $this->assertEquals(-1, $facDetail[7][5]);
        $this->assertEquals(2, $facDetail[7][7]);
        $this->assertSame(50000, $facDetail[7][8]);
    }

    public function test_recipe_monthly_summary_attributes_cross_month_full_return_to_return_month(): void
    {
        $saleTs = '2026-11-30 10:00:00';
        $returTs = '2026-12-02 10:00:00';

        $tx = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorBudiId,
            'transaction_type' => 'RESEP TUNAI',
            'transaction_code' => '26119999',
            'subtotal' => 50000,
            'status' => 1,
        ]);
        $tx->forceFill(['created_at' => $saleTs, 'updated_at' => $saleTs])->save();
        MedicineCart::create([
            'user_id' => $this->userId,
            'medicine_id' => $this->medNarkotikId,
            'transaction_id' => $tx->id,
            'quantity' => 2,
            'item_price' => 25000,
            'total_price' => 50000,
            'final_price' => 50000,
            'cart_type' => 'UM',
            'status' => 1,
        ]);

        $r = Retur::create([
            'code' => 'RT-DEC',
            'transaction_id' => $tx->id,
            'medicine_id' => $this->medNarkotikId,
            'qty_retur' => 2,
            'total_retur' => 50000,
            'status' => 1,
        ]);
        $r->forceFill(['created_at' => $returTs, 'updated_at' => $returTs])->save();
        $rt = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'doctor_id' => $this->doctorBudiId,
            'transaction_type' => 'RETUR JUAL',
            'transaction_code' => 'RT',
            'subtotal' => 50000,
            'status' => 1,
        ]);
        $rt->forceFill(['created_at' => $returTs, 'updated_at' => $returTs])->save();

        $summary = (new RecipeExport($this->pharmacyId, '2026-12-01', '2026-12-31'))->sheets()[1]->array();

        // Row 7 is NARKOTIK: col 12 = Nov (+1), col 13 = Dec (-1), col 14 = Total (0)
        $this->assertSame('NARKOTIK', $summary[7][1]);
        $this->assertSame(1, $summary[7][12]);
        $this->assertSame(-1, $summary[7][13]);
        $this->assertSame(0, $summary[7][14]);
    }
}

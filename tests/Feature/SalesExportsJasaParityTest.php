<?php

namespace Tests\Feature;

use App\Exports\Report\BankSalesExport;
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
use App\Models\TransactionService;
use App\Models\User;
use App\Services\Finance\MonitoringPenjualanService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesExportsJasaParityTest extends TestCase
{
    private int $pharmacyId;
    private int $userId;
    private int $patientId;
    private int $doctorId;
    private int $medAId;
    private int $medBId;
    private int $medCId;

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
            $table->index(['model_id', 'model_type']);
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
            $table->string('paid')->nullable();
            $table->string('changes')->nullable();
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

        Schema::create('transaction_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_transaction_id');
            $table->unsignedBigInteger('doctor_service_id')->nullable();
            $table->string('service_name');
            $table->decimal('price', 15, 2)->default(0);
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

        $pharmacy = Pharmacies::create(['name' => 'APOTEK TEST', 'address' => 'Jl. Test']);
        $user = User::create(['pharmacy_id' => $pharmacy->id, 'name' => 'Kasir Pagi', 'username' => 'kasir1', 'password' => bcrypt('secret')]);
        $patient = Patients::create(['name' => 'Pasien A']);
        $doctor = Doctors::create(['name' => 'dr. Budi']);

        $catAnalgesik = MedicineCategory::create(['name' => 'ANALGESIK']);
        $catAntibiotik = MedicineCategory::create(['name' => 'ANTIBIOTIK']);
        $facKimia = Factory::create(['code' => 'KF', 'name' => 'KIMIA FARMA']);
        $facKalbe = Factory::create(['code' => 'KLB', 'name' => 'KALBE']);

        $medA = Medicines::create([
            'code' => 'MED01',
            'name' => 'OBAT UPDS',
            'unit' => 'TAB',
            'type' => 'REGULER',
            'medicine_category_id' => $catAnalgesik->id,
            'factory_id' => $facKimia->id,
        ]);
        $medB = Medicines::create([
            'code' => 'MED02',
            'name' => 'OBAT RESEP',
            'unit' => 'CAP',
            'type' => 'REGULER',
            'medicine_category_id' => $catAntibiotik->id,
            'factory_id' => $facKalbe->id,
        ]);
        $medC = Medicines::create([
            'code' => 'MED03',
            'name' => 'OBAT HV',
            'unit' => 'BTL',
            'type' => 'REGULER',
            'medicine_category_id' => $catAnalgesik->id,
            'factory_id' => $facKalbe->id,
        ]);

        $this->pharmacyId = $pharmacy->id;
        $this->userId = $user->id;
        $this->patientId = $patient->id;
        $this->doctorId = $doctor->id;
        $this->medAId = $medA->id;
        $this->medBId = $medB->id;
        $this->medCId = $medC->id;
    }

    private function seedJasaDataset(): void
    {
        $ts = '2026-11-26 10:00:00';

        // 1. JASA + UPDS: obat 50.000 (cart_type null seperti data historis), diskon nota 5.000, jasa 30.000 -> obat netto = 45.000
        $txUpds = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'transaction_type' => 'JASA',
            'service_invoice_type' => 'UPDS',
            'transaction_code' => '261150001',
            'subtotal' => 80000,
            'discount' => 5000,
            'payment_method' => 'CASH',
            'status' => 1,
        ]);
        $txUpds->forceFill(['created_at' => $ts, 'updated_at' => $ts])->save();
        TransactionService::create(['medicine_transaction_id' => $txUpds->id, 'service_name' => 'Jasa UP', 'price' => 30000]);
        MedicineCart::create([
            'user_id' => $this->userId,
            'medicine_id' => $this->medAId,
            'transaction_id' => $txUpds->id,
            'quantity' => 2,
            'item_price' => 25000,
            'total_price' => 50000,
            'final_price' => 50000,
            'cart_type' => null,
            'status' => 1,
        ]);

        // 2. JASA + RESEP TUNAI + dr. Budi: obat 100.000 (cart_type null), diskon nota 10.000, jasa 50.000 -> obat netto = 90.000
        $txResep = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'transaction_type' => 'JASA',
            'service_invoice_type' => 'RESEP TUNAI',
            'transaction_code' => '261150002',
            'subtotal' => 150000,
            'discount' => 10000,
            'payment_method' => 'QRIS',
            'transfer_bank_name' => 'BCA',
            'status' => 1,
        ]);
        $txResep->forceFill(['created_at' => $ts, 'updated_at' => $ts])->save();
        TransactionService::create(['medicine_transaction_id' => $txResep->id, 'service_name' => 'Konsultasi Dokter', 'price' => 50000]);
        MedicineCart::create([
            'user_id' => $this->userId,
            'medicine_id' => $this->medBId,
            'transaction_id' => $txResep->id,
            'quantity' => 4,
            'item_price' => 25000,
            'total_price' => 100000,
            'final_price' => 100000,
            'cart_type' => null,
            'status' => 1,
        ]);

        // 3. JASA + HV/OTC: obat 40.000, diskon 0, jasa 20.000 -> obat netto = 40.000
        $txHv = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'transaction_type' => 'JASA',
            'service_invoice_type' => 'HV/OTC',
            'transaction_code' => '261150003',
            'subtotal' => 60000,
            'discount' => 0,
            'payment_method' => 'CASH',
            'status' => 1,
        ]);
        $txHv->forceFill(['created_at' => $ts, 'updated_at' => $ts])->save();
        TransactionService::create(['medicine_transaction_id' => $txHv->id, 'service_name' => 'Jasa HV', 'price' => 20000]);
        MedicineCart::create([
            'user_id' => $this->userId,
            'medicine_id' => $this->medCId,
            'transaction_id' => $txHv->id,
            'quantity' => 1,
            'item_price' => 40000,
            'total_price' => 40000,
            'final_price' => 40000,
            'cart_type' => 'HV',
            'status' => 1,
        ]);

        // 4. JASA murni tanpa obat (RESEP TUNAI, dr. Budi, jasa 35.000, diskon 5.000) -> 0 di semua laporan obat/LIPH/Dokter/Resep!
        $txServiceOnly = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'doctor_id' => $this->doctorId,
            'transaction_type' => 'JASA',
            'service_invoice_type' => 'RESEP TUNAI',
            'transaction_code' => '261150004',
            'subtotal' => 35000,
            'discount' => 5000,
            'payment_method' => 'CASH',
            'status' => 1,
        ]);
        $txServiceOnly->forceFill(['created_at' => $ts, 'updated_at' => $ts])->save();
        TransactionService::create(['medicine_transaction_id' => $txServiceOnly->id, 'service_name' => 'Tindakan Klinik', 'price' => 35000]);

        // 5. Retur 1 qty (25.000) dari transaksi JASA + UPDS
        $rtTime = '2026-11-26 11:00:00';
        $retur = Retur::create([
            'code' => '2611R0001',
            'transaction_id' => $txUpds->id,
            'medicine_id' => $this->medAId,
            'qty_retur' => 1,
            'total_retur' => 25000,
            'status' => 1,
        ]);
        $retur->forceFill(['created_at' => $rtTime, 'updated_at' => $rtTime])->save();

        $txRetur = MedicineTransactions::create([
            'pharmacy_id' => $this->pharmacyId,
            'user_id' => $this->userId,
            'patient_id' => $this->patientId,
            'transaction_type' => 'RETUR JUAL',
            'transaction_code' => 'RT',
            'subtotal' => 25000,
            'status' => 1,
        ]);
        $txRetur->forceFill(['created_at' => $rtTime, 'updated_at' => $rtTime])->save();
    }

    public function test_all_nine_sales_exports_handle_jasa_by_service_invoice_type_with_exact_parity(): void
    {
        $this->seedJasaDataset();
        $date = '2026-11-26';

        // Ekspektasi total obat netto akhir = 45.000 (UP) + 90.000 (UM) + 40.000 (HV) - 25.000 (RT) = 150.000
        $expectedTotalMedicineNetto = 150000;

        // 1. LIPH
        $liphRows = (new LiphExport($this->pharmacyId, $date, $date))->array();
        $findLiphRow = function (string $label) use ($liphRows): ?array {
            foreach ($liphRows as $row) {
                if (is_array($row) && ($row[1] ?? null) === $label) {
                    return $row;
                }
            }
            return null;
        };
        $this->assertSame(40000, $findLiphRow('Obat Bebas')[9]);
        $this->assertSame(-25000, $findLiphRow('Retur Tunai')[9]);
        $this->assertSame(90000, $findLiphRow('Resep Tunai')[9]);
        $this->assertSame(45000, $findLiphRow('UPDS')[9]);
        $this->assertEquals(1, $findLiphRow('Resep Tunai')[2], 'JASA murni tanpa obat tidak boleh menambah lembar LIPH');
        $this->assertEquals($expectedTotalMedicineNetto, $findLiphRow('Grand Total')[9]);

        // 2. Obat (Rekap & Detail)
        $medRecap = (new MedicineExport($this->pharmacyId, $date, $date, null, 'semua', 'rekap'))->array();
        $medDetail = (new MedicineExport($this->pharmacyId, $date, $date, null, 'semua', 'detail'))->array();
        $this->assertNotContains('[TRANSAKSI TANPA RINCIAN ITEM]', array_column($medRecap, 1));
        $this->assertSame($expectedTotalMedicineNetto, end($medRecap)[8]);
        $this->assertSame($expectedTotalMedicineNetto, end($medDetail)[7]);

        $jnsByCode = [];
        foreach ($medDetail as $r) {
            if (is_array($r) && in_array($r[1] ?? '', ['261150001', '261150002', '261150003'], true)) {
                $jnsByCode[$r[1]] = $r[2];
            }
        }
        $this->assertSame('UP', $jnsByCode['261150001']);
        $this->assertSame('UM', $jnsByCode['261150002']);
        $this->assertSame('HV', $jnsByCode['261150003']);

        // 3. Golongan (Rekap & Detail)
        $catRecap = (new CategoryExport($this->pharmacyId, $date, $date, null, 'semua', 'rekap'))->array();
        $catDetail = (new CategoryExport($this->pharmacyId, $date, $date, null, 'semua', 'detail'))->array();
        $this->assertNotContains('LAINNYA', array_column($catRecap, 1));
        $this->assertSame($expectedTotalMedicineNetto, end($catRecap)[7]);
        $this->assertSame($expectedTotalMedicineNetto, end($catDetail)[8]);

        // 4. Pabrik (Rekap & Detail)
        $facRecap = (new FactoryExport($this->pharmacyId, $date, $date, null, 'semua', 'rekap'))->array();
        $facDetail = (new FactoryExport($this->pharmacyId, $date, $date, null, 'semua', 'detail'))->array();
        $this->assertNotContains('LAINNYA', array_column($facRecap, 1));
        $this->assertSame($expectedTotalMedicineNetto, end($facRecap)[7]);
        $this->assertSame($expectedTotalMedicineNetto, end($facDetail)[8]);

        // 5. Dokter (Rekap & Detail) -> JASA+RESEP TUNAI dengan obat masuk (1 lembar, 100rb bruto / 90rb netto), JASA tanpa obat & UP/HV tidak masuk
        $docRecap = (new DoctorExport($this->pharmacyId, $date, $date, null, 'semua', 'rekap'))->array();
        $docDetail = (new DoctorExport($this->pharmacyId, $date, $date, null, 'semua', 'detail'))->array();
        $this->assertSame('dr. Budi', $docRecap[7][1]);
        $this->assertSame(100000, $docRecap[7][2]);
        $this->assertSame(1, $docRecap[7][3]);
        $this->assertSame(90000, end($docRecap)[2]);
        $this->assertSame(90000, end($docDetail)[4]);

        // 6. Daftar Resep -> hanya JASA+RESEP TUNAI yang ada obatnya
        $recipeExport = new RecipeExport($this->pharmacyId, $date, $date, null, 'semua');
        $recipeDetail = $recipeExport->sheets()[0]->array();
        $recipeSummary = $recipeExport->sheets()[1]->array();
        $this->assertSame('261150002', $recipeDetail[7][2]);
        $this->assertSame('UM', $recipeDetail[7][3]);
        $this->assertSame(90000, end($recipeDetail)[6]);
        $this->assertSame(1, $recipeSummary[12][12], 'Sheet 2 Rekap Lembar Resep November harus 1 lembar');

        // 7. Retur Jual -> mencatat retur dari transaksi JASA
        $returRows = (new ReturExport($this->pharmacyId, $date, $date))->array();
        $this->assertSame('RT/261150001', $returRows[7][2]);
        $this->assertSame(-25000, end($returRows)[6]);

        // 8. Pembayaran (Opsi A) -> akumulasi omzet hanya obat netto (paritas penuh dengan LIPH = 150.000),
        //    jasa dicatat sebagai catatan non-akumulasi & tampil per tipe JASA (UP/UM/HV)
        $bankSheets = (new BankSalesExport($this->pharmacyId, $date, $date, 'APOTEK TEST', '', null, 'semua'))->sheets();
        $recapRows = $bankSheets[0]->array();
        $totalKeseluruhan = $recapRows[count($recapRows) - 2];
        $jasaNoteRow = end($recapRows);
        // Cash: (50k-5k) + 40k - 25k = 60k; QRIS BCA: 100k-10k = 90k; Total = 150k (= LIPH)
        $this->assertSame($expectedTotalMedicineNetto, $totalKeseluruhan[6]);
        $this->assertSame('Jasa: 135.000', $jasaNoteRow[5]);

        $cashSheetRows = collect($bankSheets)->first(fn ($s) => $s->title() === 'CASH')->array();
        $cashTypes = array_column($cashSheetRows, 3);
        $this->assertContains('JASA (UP)', $cashTypes);
        $this->assertContains('JASA (HV)', $cashTypes);
        $this->assertContains('JASA (UM)', $cashTypes);

        // 9. Monitoring Penjualan -> paritas penuh dengan LIPH (150.000, 3 lembar penjualan + 1 retur)
        $monitoring = app(MonitoringPenjualanService::class)->build([$this->pharmacyId], $date, $date);
        $morning = $monitoring[0]['morning'];
        $this->assertSame(90000.0, (float) $morning['sales']['cashPrescription']);
        $this->assertSame(45000.0, (float) $morning['sales']['upds']);
        $this->assertSame(40000.0, (float) $morning['sales']['hv']);
        $this->assertSame(-25000.0, (float) $morning['sales']['returns']);
        $this->assertSame((float) $expectedTotalMedicineNetto, (float) $morning['sales']['total']);
        $this->assertSame(1.0, (float) $morning['receipts']['cashPrescription']);
        $this->assertSame(1.0, (float) $morning['receipts']['upds']);
        $this->assertSame(1.0, (float) $morning['receipts']['hv']);
    }
}

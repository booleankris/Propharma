<?php

namespace Tests\Unit;

use App\Exports\Master\MasterMedicinesExport;
use App\Exports\Stocks\StockDataBatchSheetExport;
use App\Exports\Stocks\StockDataSheetExport;
use App\Http\Controllers\Master\MasterDataExportController;
use App\Http\Controllers\Master\MedicineController;
use App\Models\Medicines;
use App\Models\User;
use App\Services\MedicineImportService;
use App\Support\PlainTextNormalizer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class MasterMedicinesHtmlEntityTest extends TestCase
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
            $table->string('username')->nullable();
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

        Schema::create('medicine_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('compositions', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('etalases', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('barcode')->nullable();
            $table->string('generic')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->unsignedBigInteger('medicine_category_id')->nullable();
            $table->unsignedBigInteger('composition_id')->nullable();
            $table->string('component')->nullable();
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->unsignedBigInteger('creditors_id')->nullable();
            $table->string('name');
            $table->string('packaging')->nullable();
            $table->string('unit')->nullable();
            $table->string('content')->nullable();
            $table->string('strip')->nullable();
            $table->string('dosage')->nullable();
            $table->string('preparations')->nullable();
            $table->decimal('raw_price', 15, 2)->default(0);
            $table->decimal('pharmacy_net_price', 15, 2)->default(0);
            $table->decimal('net_price', 15, 2)->default(0);
            $table->decimal('het_price', 15, 2)->default(0);
            $table->decimal('minimal_stock', 15, 2)->default(0);
            $table->decimal('stock', 15, 2)->default(0);
            $table->integer('psychotropic')->default(0);
            $table->integer('whole')->default(0);
            $table->integer('precursor')->default(0);
            $table->integer('receipt')->default(0);
            $table->unsignedBigInteger('etalase')->nullable();
            $table->unsignedBigInteger('location')->nullable();
            $table->string('type')->default('0');
            $table->text('notes')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_creditors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medicine_id');
            $table->string('creditor_code');
            $table->decimal('discount', 8, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_price_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('medicine_id');
            $table->decimal('old_price', 15, 2)->nullable();
            $table->decimal('old_het_price', 15, 2)->nullable();
            $table->decimal('new_price', 15, 2)->nullable();
            $table->decimal('new_het_price', 15, 2)->nullable();
            $table->timestamps();
        });

        DB::table('pharmacies')->insert(['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1]);
        DB::table('users')->insert(['id' => 1, 'name' => 'Tester', 'username' => 'tester', 'pharmacy_id' => 1]);
        $hoRoleId = DB::table('roles')->insertGetId(['name' => 'HO', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('model_has_roles')->insert(['role_id' => $hoRoleId, 'model_type' => User::class, 'model_id' => 1]);
        DB::table('medicine_categories')->insert(['id' => 1, 'code' => 'CAT1', 'name' => 'ALAT KESEHATAN &amp; PERAWATAN', 'status' => 1]);
        DB::table('compositions')->insert(['id' => 1, 'code' => 'CMP1', 'name' => 'KAPAS &amp; PERBAN', 'status' => 1]);
        DB::table('factories')->insert(['id' => 1, 'code' => 'FAC1', 'name' => 'PT UNI CHARM &amp; CO', 'status' => 1]);
        DB::table('creditors')->insert(['id' => 1, 'code' => 'PBF1', 'name' => 'PT BINA SAN &amp; PRIMA', 'status' => 1]);

        $this->actingAs(User::find(1));
    }

    public function test_plain_text_normalizer_decodes_entities_without_corrupting_plain_ampersands(): void
    {
        $this->assertSame('-LIFREE POPOK CELANA TIPIS & NYAMAN L4', PlainTextNormalizer::decodeHtmlEntities('-LIFREE POPOK CELANA TIPIS &amp; NYAMAN L4'));
        $this->assertSame("OBAT 'A' & \"B\" < C > D", PlainTextNormalizer::decodeHtmlEntities('OBAT &#039;A&#039; &amp;amp; &quot;B&quot; &lt; C &gt; D'));
        $this->assertSame('VITAMIN A&D &reg &para CAPS', PlainTextNormalizer::decodeHtmlEntities('VITAMIN A&D &reg &para CAPS'));
    }

    public function test_master_medicines_xlsx_and_csv_and_stock_exports_decode_html_entities(): void
    {
        DB::table('medicines')->insert([
            'id' => 10,
            'code' => '000900123',
            'barcode' => '0899123456789',
            'generic' => 'A &amp; B',
            'pharmacy_id' => 1,
            'medicine_category_id' => 1,
            'composition_id' => 1,
            'component' => 'KOMP &amp; Z',
            'factory_id' => 1,
            'creditors_id' => 1,
            'name' => '-LIFREE POPOK CELANA TIPIS &amp; NYAMAN L4',
            'dosage' => '1 &amp; 2',
            'preparations' => 'POPOK &amp; CELANA',
            'raw_price' => 50000,
            'net_price' => 55500,
            'het_price' => 65000,
            'status' => 1,
        ]);

        // 1. XLSX MasterMedicinesExport
        $rows = (new MasterMedicinesExport('1', 1))->array();
        $dataRow = $rows[5];
        $this->assertSame('000900123', $dataRow[1]);
        $this->assertSame('0899123456789', $dataRow[2]);
        $this->assertSame('-LIFREE POPOK CELANA TIPIS & NYAMAN L4', $dataRow[3]);
        $this->assertSame('A & B', $dataRow[4]);
        $this->assertSame('ALAT KESEHATAN & PERAWATAN', $dataRow[5]);
        $this->assertSame('KAPAS & PERBAN', $dataRow[6]);
        $this->assertSame('KOMP & Z', $dataRow[7]);
        $this->assertSame('PT UNI CHARM & CO', $dataRow[8]);
        $this->assertSame('PT BINA SAN & PRIMA', $dataRow[9]);

        // 2. CSV MasterDataExportController
        $csvRequest = Request::create('/master-data/medicines/export', 'GET', ['format' => 'csv']);
        $csvResponse = app(MasterDataExportController::class)('medicines', $csvRequest);
        ob_start();
        $csvResponse->sendContent();
        $csv = ob_get_clean();
        $this->assertStringContainsString('-LIFREE POPOK CELANA TIPIS & NYAMAN L4', $csv);
        $this->assertStringNotContainsString('&amp;', $csv);

        // 3. Stock exports
        $fakeM = (object) [
            'id' => 10,
            'code' => '000900123',
            'name' => '-LIFREE POPOK CELANA TIPIS &amp; NYAMAN L4',
            'unit' => 'PCS',
            'content' => 1,
            'raw_price' => 50000,
            'factory_name' => 'PT UNI CHARM &amp; CO',
        ];
        $stockRows = (new StockDataSheetExport(null, 1, collect([$fakeM]), []))->array();
        $this->assertSame('-LIFREE POPOK CELANA TIPIS & NYAMAN L4', $stockRows[5][2]);
        $this->assertSame('PT UNI CHARM & CO', $stockRows[5][3]);

        $batchRows = (new StockDataBatchSheetExport(null, 1, 'batch_all', collect([$fakeM]), [], []))->array();
        $this->assertSame('-LIFREE POPOK CELANA TIPIS & NYAMAN L4', $batchRows[5][2]);
        $this->assertSame('PT UNI CHARM & CO', $batchRows[5][3]);
    }

    public function test_medicine_controller_datatables_edit_save_import_and_cleanup_command_prevent_entity_corruption(): void
    {
        $medicine = Medicines::create([
            'code' => 'MED-001',
            'pharmacy_id' => 1,
            'medicine_category_id' => 1,
            'composition_id' => 1,
            'factory_id' => 1,
            'name' => 'D&P POWDER & NYAMAN',
            'component' => 'A & B',
            'notes' => 'Catatan & info <aman>',
            'status' => 1,
            'type' => '0',
        ]);

        // DataTables AJAX tidak meng-escape '&' menjadi '&amp;'
        $dtRequest = Request::create('/medicines', 'GET', ['status_filter' => '1']);
        $dtRequest->headers->set('X-Requested-With', 'XMLHttpRequest');
        $dtResponse = app(MedicineController::class)->index($dtRequest)->getData(true);
        $this->assertSame('D&P POWDER & NYAMAN', $dtResponse['data'][0]['name']);
        $this->assertSame('ALAT KESEHATAN &amp; PERAWATAN', $dtResponse['data'][0]['category_name']);

        // Store & Update mendekode jika payload masih membawa '&amp;'
        $updateRequest = Request::create("/medicines/{$medicine->id}", 'PUT', [
            'pharmacy_id' => 1,
            'medicine_category_id' => 1,
            'composition_id' => 1,
            'factory_id' => 1,
            'name' => '-LIFREE POPOK CELANA TIPIS &amp; NYAMAN L4',
            'component' => 'KOMP &amp; Z',
            'notes' => 'A &amp; B',
            'type' => '0',
        ]);
        app(MedicineController::class)->update($updateRequest, $medicine->id);

        $medicine->refresh();
        $this->assertSame('-LIFREE POPOK CELANA TIPIS & NYAMAN L4', $medicine->name);
        $this->assertSame('KOMP & Z', $medicine->component);
        $this->assertSame('A & B', $medicine->notes);

        // Import Excel yang mengandung '&amp;' juga otomatis didekode
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Kode Barang', 'Nama Obat', 'HNA', 'HET', 'Golongan'],
            ['MED-IMP-1', 'MINYAK TELON &amp; CAJU PUT', 15000, 20000, 'ALAT KESEHATAN &amp; PERAWATAN'],
        ], null, 'B1');
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'med_imp_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpXlsx);

        $importRes = (new MedicineImportService())->import($tmpXlsx);
        @unlink($tmpXlsx);
        $this->assertTrue($importRes['success']);
        $imported = Medicines::where('code', 'MED-IMP-1')->first();
        $this->assertNotNull($imported);
        $this->assertSame('MINYAK TELON & CAJU PUT', $imported->name);

        // Cleanup command dry-run vs --apply
        DB::table('medicines')->where('id', $medicine->id)->update(['name' => '-LIFREE POPOK CELANA TIPIS &amp; NYAMAN L4']);
        $this->artisan('medicines:clean-html-entities')->assertExitCode(0);
        $this->assertSame('-LIFREE POPOK CELANA TIPIS &amp; NYAMAN L4', DB::table('medicines')->where('id', $medicine->id)->value('name'));

        $this->artisan('medicines:clean-html-entities', ['--apply' => true])->assertExitCode(0);
        $this->assertSame('-LIFREE POPOK CELANA TIPIS & NYAMAN L4', DB::table('medicines')->where('id', $medicine->id)->value('name'));
        $this->assertSame('ALAT KESEHATAN & PERAWATAN', DB::table('medicine_categories')->where('id', 1)->value('name'));
    }
}

<?php

namespace Tests\Feature;

use App\Exports\Report\ReportedMedicinesExport;
use App\Models\MedicineCategory;
use App\Models\Medicines;
use App\Models\Pharmacies;
use App\Models\ReportedMedicine;
use App\Models\User;
use App\Support\PermissionCatalog;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ReportedMedicineSplitGroupTest extends TestCase
{
    private User $gmUser;
    private Medicines $morfina;
    private Medicines $narkoCatOnly;
    private Medicines $valdimex;
    private Medicines $sedacum;
    private Medicines $ootDrug;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        $this->createSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'name' => 'SAHABAT MIM', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $gmRole = Role::create(['name' => 'General Manager', 'guard_name' => 'web']);
        PermissionCatalog::ensureSynced();
        $this->gmUser = User::create([
            'name' => 'GM Pelaporan',
            'username' => 'gm_pelaporan',
            'pharmacy_id' => 1,
        ]);
        $this->gmUser->assignRole($gmRole);
        $this->actingAs($this->gmUser);
        $this->withoutExceptionHandling();
        session(['active_shift_log_id' => 1]);

        $catNarko = MedicineCategory::create(['name' => 'OBAT GOLONGAN NARKOTIKA (N)']);
        $catPsiko = MedicineCategory::create(['name' => 'OBAT GOLONGAN PSIKOTROPIKA (P)']);
        $catKeras = MedicineCategory::create(['name' => 'OBAT KERAS (G)']);
        $catOot = MedicineCategory::create(['name' => 'OBAT-OBAT TERTENTU (OOT)']);

        $this->morfina = Medicines::create([
            'code' => '000600196',
            'barcode' => '1712710001768',
            'name' => 'MORFINA INJ 10MG/ML',
            'unit' => 'AMP',
            'medicine_category_id' => $catNarko->id,
            'type' => 'NARKOTIKA',
            'status' => 1,
            'stock' => 9,
        ]);

        // Narkotika yang terdeteksi dari kategori meski type REGULER
        $this->narkoCatOnly = Medicines::create([
            'code' => '000600268',
            'barcode' => '1712710001766',
            'name' => 'MORFIKAF SIR 10MG/5ML',
            'unit' => 'BTL',
            'medicine_category_id' => $catNarko->id,
            'type' => 'REGULER',
            'status' => 1,
            'stock' => 5,
        ]);

        $this->valdimex = Medicines::create([
            'code' => '001500200',
            'barcode' => '1712710002001',
            'name' => 'VALDIMEX TAB 5 MG @100',
            'unit' => 'TAB',
            'medicine_category_id' => $catPsiko->id,
            'type' => 'PSIKOTROPIKA',
            'status' => 1,
            'stock' => 50,
        ]);

        // Psikotropika dengan kategori Obat Keras (G) tetapi type PSIKOTROPIKA
        $this->sedacum = Medicines::create([
            'code' => '001500123',
            'barcode' => '1712710002002',
            'name' => 'SEDACUM INJ 15MG/3ML',
            'unit' => 'AMP',
            'medicine_category_id' => $catKeras->id,
            'type' => 'PSIKOTROPIKA',
            'status' => 1,
            'stock' => 12,
        ]);

        $this->ootDrug = Medicines::create([
            'code' => '001900111',
            'barcode' => '1712710003001',
            'name' => 'TRAMADOL KAPS 50 MG',
            'unit' => 'KAPS',
            'medicine_category_id' => $catOot->id,
            'type' => 'OBAT-OBAT TERTENTU (OOT)',
            'status' => 1,
            'stock' => 20,
        ]);

        ReportedMedicine::create([
            'pharmacy_id' => 1,
            'medicine_id' => $this->morfina->id,
            'user_id' => $this->gmUser->id,
            'notes' => 'WAJIB LAPOR',
        ]);
        ReportedMedicine::create([
            'pharmacy_id' => 1,
            'medicine_id' => $this->narkoCatOnly->id,
            'user_id' => $this->gmUser->id,
            'notes' => 'WAJIB LAPOR',
        ]);
        ReportedMedicine::create([
            'pharmacy_id' => 1,
            'medicine_id' => $this->valdimex->id,
            'user_id' => $this->gmUser->id,
            'notes' => 'WAJIB LAPOR',
        ]);
        ReportedMedicine::create([
            'pharmacy_id' => 1,
            'medicine_id' => $this->sedacum->id,
            'user_id' => $this->gmUser->id,
            'notes' => 'WAJIB LAPOR',
        ]);

        // Cabang 3 hanya punya 1 psikotropika (0 narkotika) untuk uji isolasi per cabang
        ReportedMedicine::create([
            'pharmacy_id' => 3,
            'medicine_id' => $this->valdimex->id,
            'user_id' => $this->gmUser->id,
            'notes' => 'WAJIB LAPOR MIM',
        ]);
    }

    public function test_reported_medicine_group_classification_and_datatable_filtering_separate_narko_and_psiko(): void
    {
        $countsBranch1 = ReportedMedicine::summaryForPharmacy(1);
        $this->assertSame(['all' => 4, 'narkotika' => 2, 'psikotropika' => 2, 'other' => 0], $countsBranch1);

        $narkoRes = $this->get('/reported-medicines?pharmacy_id=1&group=narkotika', [
            'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk()->json();

        $this->assertCount(2, $narkoRes['data']);
        $narkoNames = array_column($narkoRes['data'], 'name');
        $this->assertContains('MORFINA INJ 10MG/ML', $narkoNames);
        $this->assertContains('MORFIKAF SIR 10MG/5ML', $narkoNames);
        $this->assertSame($countsBranch1, $narkoRes['group_counts']);

        $psikoRes = $this->get('/reported-medicines?pharmacy_id=1&group=psikotropika', [
            'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk()->json();

        $this->assertCount(2, $psikoRes['data']);
        $psikoNames = array_column($psikoRes['data'], 'name');
        $this->assertContains('VALDIMEX TAB 5 MG @100', $psikoNames);
        $this->assertContains('SEDACUM INJ 15MG/3ML', $psikoNames);

        $allRes = $this->get('/reported-medicines?pharmacy_id=1&group=all', [
            'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk()->json();
        $this->assertCount(4, $allRes['data']);

        // Render halaman utama juga sukses dan menampilkan kedua tab pemisah golongan
        $htmlRes = $this->get('/reported-medicines?pharmacy_id=1')->assertOk();
        $htmlRes->assertSee('Narkotika');
        $htmlRes->assertSee('Psikotropika');

        // Search & store menandai golongan dan mendukung item "Lainnya" (OOT) bila ditambahkan
        $searchOot = $this->getJson('/reported-medicines/search?pharmacy_id=1&q=TRAMADOL')
            ->assertOk()
            ->json('results');
        $this->assertCount(1, $searchOot);
        $this->assertSame('other', $searchOot[0]['group']);

        $searchMimNarko = $this->getJson('/reported-medicines/search?pharmacy_id=3&q=MORFINA')
            ->assertOk()
            ->json('results');
        $this->assertCount(1, $searchMimNarko);
        $this->assertSame('narkotika', $searchMimNarko[0]['group']);
        $this->assertStringStartsWith('[Narkotika] ', $searchMimNarko[0]['text']);

        $this->postJson('/reported-medicines', [
            'pharmacy_id' => 3,
            'medicine_id' => $this->morfina->id,
            'notes' => 'Narko cabang MIM',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('group', 'narkotika');

        $this->postJson('/reported-medicines', [
            'pharmacy_id' => 1,
            'medicine_id' => $this->ootDrug->id,
            'notes' => 'OOT wajib lapor',
        ])
            ->assertOk()
            ->assertJsonPath('group', 'other');

        $otherRes = $this->get('/reported-medicines?pharmacy_id=1&group=other', [
            'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk()->json();
        $this->assertCount(1, $otherRes['data']);
        $this->assertSame('TRAMADOL KAPS 50 MG', $otherRes['data'][0]['name']);
    }

    public function test_excel_export_separates_narkotika_and_psikotropika_files_and_sheets(): void
    {
        $start = Carbon::createFromDate(2026, 12, 1)->startOfMonth();
        $end = Carbon::createFromDate(2026, 12, 1)->endOfMonth();

        $narkoSheets = (new ReportedMedicinesExport($start, $end, 1, 'narkotika'))->sheets();
        $narkoTitles = array_map(fn ($s) => $s->title(), $narkoSheets);
        $this->assertCount(2, $narkoTitles);
        $this->assertContains('MORFINA INJ 10MGML', $narkoTitles);
        $this->assertContains('MORFIKAF SIR 10MG5ML', $narkoTitles);

        $psikoSheets = (new ReportedMedicinesExport($start, $end, 1, 'psikotropika'))->sheets();
        $psikoTitles = array_map(fn ($s) => $s->title(), $psikoSheets);
        $this->assertCount(2, $psikoTitles);
        $this->assertContains('SEDACUM INJ 15MG3ML', $psikoTitles);
        $this->assertContains('VALDIMEX TAB 5 MG @100', $psikoTitles);

        // Cabang 3 sebelum ditambah narkotika tidak memiliki sheet narkotika -> fallback informatif
        $emptyNarkoSheets = (new ReportedMedicinesExport($start, $end, 3, 'narkotika'))->sheets();
        $this->assertCount(1, $emptyNarkoSheets);
        $this->assertSame('BELUM ADA NARKOTIKA', $emptyNarkoSheets[0]->title());

        // Endpoint download memisahkan nama file Narkotika dan Psikotropika
        $dlNarko = $this->get('/reported-medicines/export?pharmacy_id=1&month=12&year=2026&group=narkotika')
            ->assertOk();
        $this->assertStringContainsString(
            'Pelaporan_Obat_Narkotika_Desember_2026_SAHABAT_PMI.xlsx',
            (string) $dlNarko->headers->get('content-disposition')
        );

        $dlPsiko = $this->get('/reported-medicines/export?pharmacy_id=1&month=12&year=2026&group=psikotropika')
            ->assertOk();
        $this->assertStringContainsString(
            'Pelaporan_Obat_Psikotropika_Desember_2026_SAHABAT_PMI.xlsx',
            (string) $dlPsiko->headers->get('content-disposition')
        );
    }

    public function test_reported_medicines_blade_compiles_with_split_tabs_and_export_buttons(): void
    {
        $src = file_get_contents(resource_path('views/master/reported-medicines/index.blade.php'));
        $this->assertStringContainsString('selectGroupTab', $src);
        $this->assertStringContainsString('exportByGroup', $src);
        $this->assertStringContainsString('data-group="narkotika"', $src);
        $this->assertStringContainsString('data-group="psikotropika"', $src);

        $compiled = Blade::compileString($src);
        $tmpFile = sys_get_temp_dir() . '/reported_med_blade_' . uniqid('', true) . '.php';
        file_put_contents($tmpFile, $compiled);
        exec('php -l ' . escapeshellarg($tmpFile), $output, $exitCode);
        @unlink($tmpFile);
        $this->assertSame(0, $exitCode, 'Compiled Blade syntax error: ' . implode("\n", $output));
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
            $table->string('username')->nullable();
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

        Schema::create('shift_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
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
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('barcode')->nullable();
            $table->string('name');
            $table->string('unit')->nullable();
            $table->unsignedBigInteger('medicine_category_id')->nullable();
            $table->unsignedBigInteger('factory_id')->nullable();
            $table->string('type')->nullable();
            $table->integer('stock')->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('reported_medicines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('medicine_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('medicine_id');
            $table->integer('stock')->default(0);
            $table->timestamps();
        });

        Schema::create('medicine_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('batches_id');
            $table->integer('qty')->default(0);
            $table->integer('status')->default(1);
            $table->string('source_type')->nullable();
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('address')->nullable();
            $table->string('practice')->nullable();
            $table->string('city')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->string('transaction_type')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('medicine_cart', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->unsignedBigInteger('medicine_id');
            $table->decimal('quantity', 12, 2)->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });
    }
}

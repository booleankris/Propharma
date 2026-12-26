<?php

namespace Tests\Feature;

use App\Models\MedicineTransactions;
use App\Models\Patients;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PatientMergeUiAndSearchTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        $this->createSchema();

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->user = User::create([
            'name'        => 'LINA HO',
            'username'    => 'lina_ho',
            'pharmacy_id' => 1,
        ]);

        $this->withoutMiddleware();
        $this->actingAs($this->user);
        session(['ho_pharmacy_id' => 1]);
    }

    public function test_get_duplicates_detects_exact_phone_and_ol_prefix_clusters_efficiently(): void
    {
        // Grup EXACT (nama & nomor HP valid identik)
        $exactMain = Patients::create([
            'code'    => 'PT0001',
            'name'    => 'NY. SITI AMINAH',
            'phone'   => '081234567890',
            'address' => 'Jl. Mawar 1',
            'status'  => 1,
        ]);
        Patients::create([
            'code'    => 'PT0002',
            'name'    => 'Ny Siti Aminah',
            'phone'   => '+6281234567890',
            'address' => 'Jl. Mawar 1',
            'status'  => 0,
        ]);

        // Grup MIRIP (awalan OL. + nomor HP dummy 0)
        $nellyMain = Patients::create([
            'code'    => 'PT3265',
            'name'    => 'NY. NELLY MSA',
            'phone'   => '081346687867',
            'address' => 'JL. SMD',
            'status'  => 0,
        ]);
        $nellyDup = Patients::create([
            'code'    => '0',
            'name'    => 'OL. NY. NELLY MSA',
            'phone'   => '081346687867',
            'address' => 'JL. SMD',
            'status'  => 0,
        ]);

        // Pasien bernama mirip tetapi dua nomor telepon valid berbeda -> jangan digabung paksa
        Patients::create([
            'code'   => 'PT4001',
            'name'   => 'NY. RAHMAWATI',
            'phone'  => '081111111111',
            'status' => 1,
        ]);
        Patients::create([
            'code'   => 'PT4002',
            'name'   => 'OL. NY. RAHMAWATI',
            'phone'  => '082222222222',
            'status' => 1,
        ]);

        DB::table('medicine_transactions')->insert([
            'pharmacy_id' => 1,
            'patient_id'  => $nellyMain->id,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        // Scan seluruh duplikat
        $allRes = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson('/patients/duplicates')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(2, $allRes->json('total_groups'));
        $this->assertSame(1, $allRes->json('exact_count'));
        $this->assertSame(1, $allRes->json('fuzzy_count'));

        // Filter ?q=NELLY hanya menampilkan grup NELLY
        $nellyRes = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson('/patients/duplicates?q=NELLY')
            ->assertOk()
            ->assertJsonPath('total_groups', 1)
            ->assertJsonPath('groups.0.type', 'FUZZY')
            ->assertJsonPath('groups.0.canonical.id', $nellyMain->id);

        $memberIds = collect($nellyRes->json('groups.0.members'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$nellyMain->id, $nellyDup->id], $memberIds);
        $this->assertSame($exactMain->id, $allRes->json('groups.0.canonical.id'));
    }

    public function test_merge_duplicates_moves_active_and_archive_transactions_enriches_profile_and_activates_target(): void
    {
        $canonical = Patients::create([
            'code'    => '0',
            'name'    => 'DR. NELLY',
            'phone'   => '0',
            'city'    => '-',
            'address' => '-',
            'birth'   => null,
            'status'  => 0,
        ]);

        $dup1 = Patients::create([
            'code'    => 'PT6249',
            'name'    => 'OL. DR. NELLY',
            'phone'   => '081345086004',
            'city'    => 'SMD',
            'address' => 'JL. AJI SAMAD',
            'birth'   => '1988-07-26',
            'status'  => 0,
        ]);

        $dup2 = Patients::create([
            'code'    => '0',
            'name'    => 'DR. NELLY DUPLIKAT',
            'phone'   => '-',
            'city'    => 'SMD',
            'address' => '-',
            'status'  => 0,
        ]);

        DB::table('medicine_transactions')->insert([
            ['pharmacy_id' => 1, 'patient_id' => $dup1->id, 'transaction_code' => 'TRX-1', 'created_at' => now(), 'updated_at' => now()],
            ['pharmacy_id' => 1, 'patient_id' => $dup2->id, 'transaction_code' => 'TRX-2', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('medicine_transactions_archive')->insert([
            ['pharmacy_id' => 1, 'patient_id' => $dup1->id, 'transaction_code' => 'ARCH-1', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Validasi menolak jika tidak ada ID duplikat selain canonical
        $this->postJson('/patients/merge-duplicates', [
            'canonical_id'  => $canonical->id,
            'duplicate_ids' => [$canonical->id],
        ])->assertStatus(422);

        // Gabungkan dup1 & dup2 ke canonical
        $res = $this->postJson('/patients/merge-duplicates', [
            'canonical_id'       => $canonical->id,
            'duplicate_ids'      => [$dup1->id, $dup2->id],
            'activate_canonical' => true,
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('deleted_count', 2)
            ->assertJsonPath('moved_tx_count', 3)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.with_tx', 1);

        // Seluruh transaksi aktif & arsip kini merujuk canonical; duplikat terhapus
        $this->assertSame(2, DB::table('medicine_transactions')->where('patient_id', $canonical->id)->count());
        $this->assertSame(1, DB::table('medicine_transactions_archive')->where('patient_id', $canonical->id)->count());
        $this->assertDatabaseMissing('patients', ['id' => $dup1->id]);
        $this->assertDatabaseMissing('patients', ['id' => $dup2->id]);

        // Profil kosong & status=1 pada canonical terisi/aktif
        $fresh = $canonical->fresh();
        $this->assertSame('PT6249', $fresh->code);
        $this->assertSame('081345086004', $fresh->phone);
        $this->assertSame('SMD', $fresh->city);
        $this->assertSame('JL. AJI SAMAD', $fresh->address);
        $this->assertSame('1988-07-26', $fresh->birth);
        $this->assertSame(1, (int) $fresh->status);
    }

    public function test_merge_search_and_bulk_status_work_cleanly(): void
    {
        $p1 = Patients::create(['code' => 'PT0101', 'name' => 'NELLY SATU', 'phone' => '08120001', 'status' => 0]);
        $p2 = Patients::create(['code' => 'PT0102', 'name' => 'NELLY DUA', 'phone' => '08120002', 'status' => 1]);
        $p3 = Patients::create(['code' => 'PT0103', 'name' => 'BUDI TIGA', 'phone' => '08120003', 'status' => 0]);

        $searchRes = $this->getJson('/patients/merge-search?q=NELLY&exclude_ids[]=' . $p1->id)
            ->assertOk()
            ->assertJsonPath('success', true);
        $ids = collect($searchRes->json('data'))->pluck('id')->all();
        $this->assertSame([$p2->id], $ids);

        $this->postJson('/patients/bulk-status', [
            'patient_ids' => [$p1->id, $p3->id],
            'status'      => 1,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('updated_count', 2)
            ->assertJsonPath('summary.active', 3)
            ->assertJsonPath('summary.inactive', 0);
    }

    public function test_cashier_search_hides_inactive_patients_and_new_patient_matching_rules(): void
    {
        $legacy = Patients::create([
            'code' => 'PT0010',
            'name' => 'NY. NELLY LAMA',
            'phone' => '0812111222',
            'address' => '-',
            'city' => '-',
            'status' => 0,
        ]);
        $active = Patients::create([
            'code' => 'PT0020',
            'name' => 'NY. NELLY AKTIF',
            'phone' => '0812222333',
            'status' => 1,
        ]);
        $inactiveSimilar = Patients::create([
            'code' => 'PT0030',
            'name' => 'BUDI HARTONO',
            'phone' => '0813444555',
            'status' => 0,
        ]);

        // 1. Search kasir TIDAK menampilkan pasien Non-Aktif (status = 0)
        $search = $this->getJson('/patients/search?q=NELLY')
            ->assertOk()
            ->json();

        $this->assertCount(1, $search);
        $this->assertSame($active->id, $search[0]['id']);

        $initialCount = Patients::count();

        // 2. Nama sama DAN nomor telepon sama (termasuk +62/0 normalisasi & force=1) -> JANGAN DITERIMA (422)
        $this->postJson('/addpatient', [
            'name' => 'nelly lama',
            'phone' => '+62812111222',
            'force' => '1',
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('blocked', true)
            ->assertJsonPath('duplicate_reason', 'same_name_and_phone')
            ->assertJsonPath('existing_patient.id', $legacy->id);

        $this->assertSame($initialCount, Patients::count());

        // Master Data Pasien store juga menolak nama sama + telepon sama (422)
        $this->postJson('/patients', [
            'name' => 'NY. NELLY AKTIF',
            'phone' => '0812222333',
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('blocked', true);

        $this->assertSame($initialCount, Patients::count());

        // 3. Nama sama TAPI nomor telepon berbeda -> DITERIMA (buat baru) + beri peringatan non-blocking
        $sameNameDiffPhone = $this->postJson('/addpatient', [
            'name' => 'nelly aktif',
            'phone' => '0899887766',
            'address' => 'Jl. Anggrek',
            'city' => 'Samarinda',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('warning', true)
            ->assertJsonPath('warning_type', 'same_name_different_phone');

        $this->assertNotEmpty($sameNameDiffPhone->json('warning_message'));
        $newDiffPhoneId = (int) $sameNameDiffPhone->json('patient.id');
        $this->assertNotSame($active->id, $newDiffPhoneId);
        $this->assertSame(1, (int) Patients::findOrFail($newDiffPhoneId)->status);
        $this->assertSame($initialCount + 1, Patients::count());

        // 4. Nama sama tanpa nomor telepon valid (dianggap berbeda dengan nomor telepon existing) -> tetap diterima + warning
        $this->postJson('/addpatient', [
            'name' => 'NELLY AKTIF',
            'phone' => '-',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('warning', true)
            ->assertJsonPath('warning_type', 'same_name_different_phone');

        $this->assertSame($initialCount + 2, Patients::count());

        // 5. Nama berbeda TAPI nomor telepon sama (misal keluarga 1 HP) -> diterima + catatan non-blocking
        $diffNameSamePhone = $this->postJson('/addpatient', [
            'name' => 'TN. NAMA BERBEDA',
            'phone' => '0812222333',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('warning', true)
            ->assertJsonPath('warning_type', 'same_phone_different_name');

        $this->assertNotSame($active->id, (int) $diffNameSamePhone->json('patient.id'));

        // 6. Nama mirip (typo tanpa no HP berbeda valid) memunculkan konfirmasi, dan memilih saran non-aktif mengaktifkannya
        $similarRes = $this->postJson('/addpatient', [
            'name' => 'BUDI HARTONI',
            'phone' => '-',
        ])
            ->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('needs_confirmation', true)
            ->assertJsonPath('is_exact', false);

        $this->assertNotEmpty($similarRes->json('suggestions'));

        $this->postJson('/patients/activate-existing', [
            'patient_id' => $inactiveSimilar->id,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('patient.id', $inactiveSimilar->id);

        $this->assertSame(1, (int) $inactiveSimilar->fresh()->status);

        // 7. Tambah pasien baru lewat Master Data Pasien dengan nama sama & no HP berbeda -> diterima + warning
        $masterWarnRes = $this->postJson('/patients', [
            'name' => 'TN. PASIEN BARU MASTER',
            'phone' => '081999111222',
        ])->assertOk()->assertJsonPath('success', true);
        $this->assertNull($masterWarnRes->json('warning'));

        $this->postJson('/patients', [
            'name' => 'TN. PASIEN BARU MASTER',
            'phone' => '081777666555',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('warning', true)
            ->assertJsonPath('warning_type', 'same_name_different_phone');
    }

    public function test_activate_all_patients_command_and_migration_activate_legacy_and_null_statuses(): void
    {
        $zero = Patients::create(['code' => 'PT0101', 'name' => 'AKTIVASI ZERO', 'phone' => '081111111', 'status' => 0]);
        $active = Patients::create(['code' => 'PT0102', 'name' => 'AKTIVASI SUDAH', 'phone' => '082222222', 'status' => 1]);
        $nullId = DB::table('patients')->insertGetId([
            'code' => 'PT0103',
            'name' => 'AKTIVASI NULL',
            'address' => '-',
            'phone' => '083333333',
            'city' => '-',
            'birth' => '-',
            'status' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Dry-run tidak mengubah status di database
        $this->artisan('patients:activate-all')->assertExitCode(0);
        $this->assertSame(0, (int) DB::table('patients')->where('id', $zero->id)->value('status'));
        $this->assertNull(DB::table('patients')->where('id', $nullId)->value('status'));

        // --apply mengaktifkan semua yang status 0 / NULL
        $this->artisan('patients:activate-all', ['--apply' => true])->assertExitCode(0);
        $this->assertSame(1, (int) DB::table('patients')->where('id', $zero->id)->value('status'));
        $this->assertSame(1, (int) DB::table('patients')->where('id', $nullId)->value('status'));
        $this->assertSame(1, (int) DB::table('patients')->where('id', $active->id)->value('status'));

        // Pencarian kasir kini menampilkan pasien yang baru diaktifkan
        $search = $this->getJson('/patients/search?q=AKTIVASI')->assertOk()->json();
        $this->assertCount(3, $search);

        // Migration up() juga mengaktifkan seluruh pasien non-aktif eksisting
        DB::table('patients')->whereIn('id', [$zero->id, $nullId])->update(['status' => 0]);
        $migration = require database_path('migrations/2026_12_26_120000_activate_all_existing_patients.php');
        $migration->up();

        $this->assertSame(1, (int) DB::table('patients')->where('id', $zero->id)->value('status'));
        $this->assertSame(1, (int) DB::table('patients')->where('id', $nullId)->value('status'));
    }

    public function test_patients_blade_and_kasir_blade_compile_without_syntax_errors(): void
    {
        $patientsBlade = file_get_contents(resource_path('views/master/patients/index.blade.php'));
        $this->assertStringContainsString('Gabung Pasien', $patientsBlade);
        $this->assertStringContainsString('Gabung Duplikat', $patientsBlade);
        $this->assertStringContainsString('manualMergeModal', $patientsBlade);

        $kasirBlade = file_get_contents(resource_path('views/kasir/transaction.blade.php'));
        $this->assertStringContainsString('Non-Aktif', $kasirBlade);

        foreach ([$patientsBlade, $kasirBlade] as $idx => $src) {
            $compiled = Blade::compileString($src);
            $tmpFile = sys_get_temp_dir() . '/blade_chk_' . $idx . '_' . uniqid('', true) . '.php';
            file_put_contents($tmpFile, $compiled);
            exec('php -l ' . escapeshellarg($tmpFile), $output, $exitCode);
            @unlink($tmpFile);
            $this->assertSame(0, $exitCode, 'Compiled Blade syntax error: ' . implode("\n", $output));
        }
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
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('city')->nullable();
            $table->string('birth')->nullable();
            $table->integer('status')->default(0)->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->string('transaction_code')->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions_archive', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->string('transaction_code')->nullable();
            $table->timestamps();
        });
    }
}

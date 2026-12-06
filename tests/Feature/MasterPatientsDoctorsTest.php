<?php

namespace Tests\Feature;

use App\Models\Doctors;
use App\Models\Patients;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MasterPatientsDoctorsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('pharmacies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('city')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('city')->nullable();
            $table->string('birth')->nullable();
            $table->string('total_price')->nullable();
            $table->integer('status')->default(1)->nullable();
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id');
            $table->string('code');
            $table->string('name');
            $table->string('specialist')->default('-');
            $table->string('practice')->nullable();
            $table->string('address')->default('-');
            $table->string('city')->default('-');
            $table->string('phone')->default('-');
            $table->integer('status')->default(1)->nullable();
            $table->timestamps();
        });

        Schema::create('medicine_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->string('transaction_code')->nullable();
            $table->timestamps();
        });

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'Apotek Utama', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'name' => 'Apotek Cabang', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->withoutMiddleware();
    }

    private function ajax(): self
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    public function test_patient_store_update_and_toggle_status_persist_status_correctly(): void
    {
        Patients::create(['code' => 'PT0009', 'name' => 'Pasien Lama', 'status' => 1]);

        $res = $this->ajax()->postJson('/patients', [
            'name'    => '  Ny. Siti   Aminah ',
            'phone'   => '08123456789',
            'city'    => 'Samarinda',
            'address' => '-',
            'birth'   => '1990-05-12',
            'status'  => '0',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.code', 'PT0010')
            ->assertJsonPath('data.name', 'Ny. Siti Aminah');

        $patient = Patients::where('code', 'PT0010')->firstOrFail();
        $this->assertSame(0, (int) $patient->status);
        $this->assertNull($patient->address);

        $this->ajax()->putJson('/patients/' . $patient->id, [
            'name'   => 'Ny. Siti Aminah',
            'status' => '1',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(1, (int) $patient->fresh()->status);

        $this->ajax()->patchJson('/patients/' . $patient->id . '/toggle-status')
            ->assertOk()
            ->assertJsonPath('status', 0);

        $this->assertSame(0, (int) $patient->fresh()->status);
    }

    public function test_patient_destroy_blocks_when_patient_has_transactions(): void
    {
        $usedPatient = Patients::create(['code' => 'PT0001', 'name' => 'Budi', 'status' => 1]);
        $unusedPatient = Patients::create(['code' => 'PT0002', 'name' => 'Rina', 'status' => 1]);

        DB::table('medicine_transactions')->insert([
            'pharmacy_id' => 1,
            'patient_id'  => $usedPatient->id,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $this->ajax()->deleteJson('/patients/' . $usedPatient->id)
            ->assertStatus(422)
            ->assertJsonPath('status', false);

        $this->assertDatabaseHas('patients', ['id' => $usedPatient->id]);

        $this->ajax()->deleteJson('/patients/' . $unusedPatient->id)
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->assertDatabaseMissing('patients', ['id' => $unusedPatient->id]);
    }

    public function test_patient_datatable_filters_status_and_returns_tx_count_and_summary(): void
    {
        $p1 = Patients::create(['code' => 'PT0001', 'name' => 'Aktif Satu', 'status' => 1]);
        Patients::create(['code' => 'PT0002', 'name' => 'NonAktif Dua', 'status' => 0]);

        DB::table('medicine_transactions')->insert([
            'pharmacy_id' => 1,
            'patient_id'  => $p1->id,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $this->ajax()->getJson('/patients?status_filter=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'NonAktif Dua')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.inactive', 1)
            ->assertJsonPath('summary.with_tx', 1);

        $this->ajax()->getJson('/patients?status_filter=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tx_count', 1);
    }

    public function test_doctor_defaults_to_active_status_persists_practice_and_toggles(): void
    {
        $res = $this->ajax()->postJson('/doctors', [
            'pharmacy_id' => 1,
            'name'        => 'dr. Rizky Pratama, Sp.PD',
            'specialist'  => 'Sp.PD',
            'practice'    => 'RSUD AWS',
            'phone'       => '081200011122',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.code', 'DR0001');

        $doctor = Doctors::firstOrFail();
        $this->assertSame(1, (int) $doctor->status);
        $this->assertSame('RSUD AWS', $doctor->practice);

        // Duplicate name rejected
        $this->ajax()->postJson('/doctors', [
            'pharmacy_id' => 1,
            'name'        => 'DR. RIZKY PRATAMA SPPD',
        ])->assertStatus(422)->assertJsonValidationErrors('name');

        // Update without explicit status preserves active status
        $this->ajax()->putJson('/doctors/' . $doctor->id, [
            'pharmacy_id' => 2,
            'name'        => 'dr. Rizky Pratama, Sp.PD',
            'specialist'  => 'Penyakit Dalam',
        ])->assertOk();

        $this->assertSame(1, (int) $doctor->fresh()->status);
        $this->assertSame(2, (int) $doctor->fresh()->pharmacy_id);

        $this->ajax()->patchJson('/doctors/' . $doctor->id . '/toggle-status')
            ->assertOk()
            ->assertJsonPath('status', 0);

        $this->assertSame(0, (int) $doctor->fresh()->status);
    }

    public function test_doctor_destroy_guard_and_duplicate_merge_remap_transactions(): void
    {
        $canonical = Doctors::create([
            'pharmacy_id' => 1,
            'code'        => 'DR0001',
            'name'        => 'dr. Hendra Wijaya',
            'specialist'  => '-',
            'address'     => '-',
            'city'        => 'Samarinda',
            'phone'       => '-',
            'status'      => 1,
        ]);

        $dup = Doctors::create([
            'pharmacy_id' => 1,
            'code'        => 'DR0002',
            'name'        => 'DR HENDRA WIJAYA',
            'specialist'  => 'Sp.A',
            'practice'    => 'Klinik Sehat',
            'address'     => 'Jl. Pahlawan',
            'city'        => 'Samarinda',
            'phone'       => '0811223344',
            'status'      => 1,
        ]);

        $unused = Doctors::create([
            'pharmacy_id' => 2,
            'code'        => 'DR0003',
            'name'        => 'dr. Sari Dewi',
            'specialist'  => 'Umum',
            'address'     => '-',
            'city'        => '-',
            'phone'       => '-',
            'status'      => 0,
        ]);

        DB::table('medicine_transactions')->insert([
            'pharmacy_id' => 1,
            'doctor_id'   => $dup->id,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        // Duplicate used in transaction cannot be deleted directly
        $this->ajax()->deleteJson('/doctors/' . $dup->id)->assertStatus(422);
        $this->ajax()->deleteJson('/doctors/' . $unused->id)->assertOk()->assertJsonPath('status', true);

        // Scan duplicates
        $this->ajax()->getJson('/doctors/duplicates')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'groups')
            ->assertJsonPath('groups.0.type', 'EXACT');

        // Merge duplicate into canonical; canonical '-' fields should be enriched
        $this->ajax()->postJson('/doctors/merge-duplicates', [
            'canonical_id'  => $canonical->id,
            'duplicate_ids' => [$dup->id],
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseMissing('doctors', ['id' => $dup->id]);
        $this->assertSame(1, DB::table('medicine_transactions')->where('doctor_id', $canonical->id)->count());

        $freshCanonical = $canonical->fresh();
        $this->assertSame('Sp.A', $freshCanonical->specialist);
        $this->assertSame('Klinik Sehat', $freshCanonical->practice);
        $this->assertSame('Jl. Pahlawan', $freshCanonical->address);
        $this->assertSame('0811223344', $freshCanonical->phone);
    }

    public function test_transaction_doctor_search_only_returns_active_doctors_and_add_doctor_defaults_active(): void
    {
        $activeDoctor = Doctors::create([
            'pharmacy_id' => 1,
            'code'        => 'DR0227',
            'name'        => 'DR. DIAH PURWANDINI ASMORO',
            'specialist'  => 'Umum',
            'address'     => 'SMD',
            'city'        => 'Samarinda',
            'phone'       => '0',
            'status'      => 1,
        ]);

        Doctors::create([
            'pharmacy_id' => 1,
            'code'        => 'DR1354',
            'name'        => 'Dr. Diah Budiarti',
            'specialist'  => 'Umum',
            'address'     => 'SMD',
            'city'        => 'Samarinda',
            'phone'       => '0',
            'status'      => 0,
        ]);

        Doctors::create([
            'pharmacy_id' => 1,
            'code'        => 'DR1355',
            'name'        => 'Dr. Diah Legacy',
            'specialist'  => 'Umum',
            'address'     => 'SMD',
            'city'        => 'Samarinda',
            'phone'       => '0',
            'status'      => null,
        ]);

        $this->ajax()->getJson('/doctors/search?q=DIAH')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $activeDoctor->id)
            ->assertJsonPath('0.code', 'DR0227');

        // Adding a doctor matching an inactive name shouldn't force-suggest the inactive record,
        // and the newly created doctor must default to status = 1 so it shows up in search.
        $addRes = $this->ajax()->postJson('/adddoctor', [
            'name'       => 'Dr. Diah Budiarti',
            'specialist' => 'Umum',
            'address'    => 'SMD',
            'city'       => 'Samarinda',
            'phone'      => '0',
        ]);

        $addRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('doctor.status', 1);

        $this->ajax()->getJson('/doctors/search?q=Budiarti')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Dr. Diah Budiarti')
            ->assertJsonPath('0.status', 1);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class GeneralManagerUserManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('city')->nullable();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('pharmacist')->nullable();
            $table->string('npwp')->nullable();
            $table->string('permit')->nullable();
            $table->string('pharmacist_permit')->nullable();
            $table->string('footnote1')->nullable();
            $table->string('footnote2')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('fullname')->nullable();
            $table->string('username')->unique();
            $table->string('password')->nullable();
            $table->string('secret_pin')->nullable();
            $table->string('nik')->nullable();
            $table->string('position')->nullable();
            $table->string('department')->nullable();
            $table->string('division')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->boolean('is_fixed')->default(false);
            $table->timestamps();
        });

        Schema::create('shift_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->timestamp('clock_out')->nullable();
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
        });

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('status')->default(1);
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        (require database_path('migrations/2024_01_30_060118_create_permission_tables.php'))->up();

        if (!Schema::hasColumn('roles', 'fixed')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->boolean('fixed')->default(false);
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('pharmacies')->insert([
            'id' => 1,
            'name' => 'SAHABAT PMI',
            'status' => 1,
        ]);

        foreach (['General Manager', 'administrator', 'Kasir', 'HO'] as $roleName) {
            Role::create(['name' => $roleName, 'guard_name' => 'web']);
        }
    }

    public function test_general_manager_user_management_displays_actual_secret_pin_and_hides_admin(): void
    {
        $gm = User::create([
            'name' => 'GM Satu',
            'username' => 'gm_satu',
            'secret_pin' => '9988',
            'pharmacy_id' => 1,
        ]);
        $gm->assignRole('General Manager');

        $kasirWithPin = User::create([
            'name' => 'Kasir Dengan PIN',
            'username' => 'kasir_pin',
            'secret_pin' => '7953',
            'pharmacy_id' => 1,
        ]);
        $kasirWithPin->assignRole('Kasir');

        $kasirNoPin = User::create([
            'name' => 'Kasir Tanpa PIN',
            'username' => 'kasir_nopin',
            'secret_pin' => null,
            'pharmacy_id' => 1,
        ]);
        $kasirNoPin->assignRole('Kasir');

        $admin = User::create([
            'name' => 'Super Admin',
            'username' => 'super_admin',
            'secret_pin' => '4455',
            'pharmacy_id' => 1,
        ]);
        $admin->assignRole('administrator');

        $this->withoutExceptionHandling();
        $res = $this->actingAs($gm)->get(route('general-manager.users.roles.index', ['tab' => 'users']));
        $res->assertOk();

        $html = $res->getContent();
        $this->assertStringContainsString('7953', $html);
        $this->assertStringContainsString('9988', $html);
        $this->assertStringContainsString('Belum Diset', $html);
        $this->assertStringNotContainsString('PIN Terpasang', $html);
        $this->assertStringContainsString('id="edit_current_secret_pin"', $html);
        $this->assertStringNotContainsString('super_admin', $html);
        $this->assertStringNotContainsString('4455', $html);
    }
}

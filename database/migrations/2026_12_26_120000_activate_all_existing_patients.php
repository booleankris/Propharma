<?php

use App\Models\Patients;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aktifkan seluruh data pasien eksisting (status = 1) dan set default kolom status ke 1.
     */
    public function up(): void
    {
        if (!Schema::hasTable('patients') || !Schema::hasColumn('patients', 'status')) {
            return;
        }

        Patients::activateAllInactive(true);

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE patients ALTER COLUMN status SET DEFAULT 1');
        }
    }

    /**
     * Data activation bersifat non-destruktif; rollback disengaja no-op agar pasien aktif tidak dinonaktifkan massal.
     */
    public function down(): void
    {
        // Intentional no-op.
    }
};

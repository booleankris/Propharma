<?php

namespace App\Console\Commands;

use App\Models\Patients;
use Illuminate\Console\Command;

class ActivateAllPatients extends Command
{
    protected $signature = 'patients:activate-all
        {--apply : Simpan perubahan ke database (tanpa flag ini hanya mode simulasi/dry-run)}';

    protected $description = 'Mengaktifkan seluruh data pasien yang berstatus Non-Aktif (status != 1 / NULL)';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        $this->info('=== AKTIVASI SEMUA DATA PASIEN ===');
        $this->line($apply
            ? '<fg=green>MODE APPLY: Perubahan akan disimpan ke database.</>'
            : '<fg=yellow>MODE DRY-RUN: Simulasi saja, tidak ada perubahan yang disimpan.</>');

        $stats = Patients::activateAllInactive($apply);

        if (!$stats['supported']) {
            $this->error('Tabel patients atau kolom status tidak ditemukan.');
            return self::FAILURE;
        }

        $this->line(sprintf(
            'Total pasien: %d | Sudah aktif: %d | Non-aktif/NULL: %d',
            $stats['total'],
            $stats['active'],
            $stats['inactive']
        ));

        if ($apply) {
            $this->info(sprintf('Berhasil mengaktifkan %d pasien.', $stats['updated']));
        } else {
            $this->comment('Jalankan dengan --apply untuk menerapkan: php artisan patients:activate-all --apply');
        }

        return self::SUCCESS;
    }
}

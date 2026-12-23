<?php

namespace App\Console\Commands;

use App\Support\PlainTextNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CleanMedicineHtmlEntities extends Command
{
    protected $signature = 'medicines:clean-html-entities
        {--apply : Simpan perubahan ke database (tanpa flag ini hanya mode simulasi/dry-run)}
        {--limit-preview=25 : Maksimal baris contoh perubahan yang ditampilkan di terminal}';

    protected $description = 'Membersihkan HTML entities (&amp;, &#039;, &quot;, dll.) yang tersimpan di master obat dan tabel referensinya';

    /** @var array<string, string[]> */
    private const TARGET_TABLES = [
        'medicines' => ['name', 'generic', 'component', 'dosage', 'strip', 'preparations', 'packaging', 'unit', 'notes'],
        'medicine_categories' => ['name'],
        'compositions' => ['name'],
        'factories' => ['name'],
        'creditors' => ['name'],
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $previewLimit = max(0, (int) $this->option('limit-preview'));

        $this->info('=== PEMBERSIHAN HTML ENTITIES MASTER OBAT ===');
        $this->line($apply
            ? '<fg=green>MODE APPLY: Perubahan akan disimpan ke database.</>'
            : '<fg=yellow>MODE DRY-RUN: Simulasi saja, tidak ada perubahan yang disimpan.</>');

        $totalRowsChanged = 0;
        $totalFieldsChanged = 0;
        $shownSamples = 0;

        $run = function () use ($apply, $previewLimit, &$totalRowsChanged, &$totalFieldsChanged, &$shownSamples): void {
            foreach (self::TARGET_TABLES as $table => $columns) {
                if (!Schema::hasTable($table)) {
                    continue;
                }

                $existingCols = array_values(array_filter(
                    $columns,
                    static fn (string $col): bool => Schema::hasColumn($table, $col)
                ));
                if (empty($existingCols)) {
                    continue;
                }

                $tableRowsChanged = 0;
                $query = DB::table($table)
                    ->select(array_merge(['id'], $existingCols))
                    ->where(function ($q) use ($existingCols): void {
                        foreach ($existingCols as $col) {
                            $q->orWhere($col, 'like', '%&%');
                        }
                    });

                $query->orderBy('id')->chunkById(500, function ($rows) use (
                    $table,
                    $existingCols,
                    $apply,
                    $previewLimit,
                    &$tableRowsChanged,
                    &$totalRowsChanged,
                    &$totalFieldsChanged,
                    &$shownSamples
                ): void {
                    foreach ($rows as $row) {
                        $updates = [];
                        foreach ($existingCols as $col) {
                            $raw = $row->{$col};
                            if (!is_string($raw) || !str_contains($raw, '&')) {
                                continue;
                            }
                            $decoded = PlainTextNormalizer::decodeHtmlEntities($raw);
                            if ($decoded !== $raw) {
                                $updates[$col] = $decoded;
                            }
                        }

                        if (empty($updates)) {
                            continue;
                        }

                        $tableRowsChanged++;
                        $totalRowsChanged++;
                        $totalFieldsChanged += count($updates);

                        if ($shownSamples < $previewLimit) {
                            foreach ($updates as $col => $decoded) {
                                if ($shownSamples >= $previewLimit) {
                                    break;
                                }
                                $this->line("  [{$table}#{$row->id}.{$col}] \"{$row->{$col}}\" -> \"{$decoded}\"");
                                $shownSamples++;
                            }
                        }

                        if ($apply) {
                            DB::table($table)->where('id', $row->id)->update($updates);
                        }
                    }
                });

                $this->line("- {$table}: {$tableRowsChanged} baris perlu diperbarui");
            }
        };

        if ($apply) {
            DB::transaction($run);
        } else {
            $run();
        }

        $this->newLine();
        $this->info($apply
            ? "Selesai: {$totalRowsChanged} baris ({$totalFieldsChanged} kolom) telah dibersihkan."
            : "Preview selesai: {$totalRowsChanged} baris ({$totalFieldsChanged} kolom) akan dibersihkan jika dijalankan dengan --apply.");

        return self::SUCCESS;
    }
}

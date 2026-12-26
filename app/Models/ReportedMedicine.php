<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportedMedicine extends Model
{
    use HasFactory;

    public const GROUP_ALL = 'all';
    public const GROUP_NARKOTIKA = 'narkotika';
    public const GROUP_PSIKOTROPIKA = 'psikotropika';
    public const GROUP_OTHER = 'other';

    private const NARKOTIKA_KEYWORDS = ['NARKO', 'NARCOTIC'];
    private const PSIKOTROPIKA_KEYWORDS = ['PSIKO', 'PSYCHOTROP'];

    protected $table = 'reported_medicines';

    protected $fillable = [
        'pharmacy_id',
        'medicine_id',
        'user_id',
        'notes',
    ];

    public static function normalizeGroup(?string $group): string
    {
        $val = strtolower(trim((string) $group));

        return match ($val) {
            'narko', 'narkotika', 'narcotic' => self::GROUP_NARKOTIKA,
            'psiko', 'psikotropika', 'psychotropic' => self::GROUP_PSIKOTROPIKA,
            'other', 'lainnya' => self::GROUP_OTHER,
            default => self::GROUP_ALL,
        };
    }

    public static function resolveGroup(?Medicines $medicine): string
    {
        if (!$medicine) {
            return self::GROUP_OTHER;
        }

        $haystack = strtoupper(
            trim((string) ($medicine->type ?? '')) . ' ' . trim((string) ($medicine->category?->name ?? ''))
        );

        foreach (self::NARKOTIKA_KEYWORDS as $kw) {
            if (str_contains($haystack, $kw)) {
                return self::GROUP_NARKOTIKA;
            }
        }

        foreach (self::PSIKOTROPIKA_KEYWORDS as $kw) {
            if (str_contains($haystack, $kw)) {
                return self::GROUP_PSIKOTROPIKA;
            }
        }

        return self::GROUP_OTHER;
    }

    /**
     * @return array{all: int, narkotika: int, psikotropika: int, other: int}
     */
    public static function summaryForPharmacy(?int $pharmacyId): array
    {
        if (!Schema::hasTable('reported_medicines') || !Schema::hasTable('medicines')) {
            return ['all' => 0, 'narkotika' => 0, 'psikotropika' => 0, 'other' => 0];
        }

        $narkoCond = self::buildGroupConditionSql('m', 'mc', self::NARKOTIKA_KEYWORDS);
        $psikoCond = self::buildGroupConditionSql('m', 'mc', self::PSIKOTROPIKA_KEYWORDS);

        $query = DB::table('reported_medicines as rm')
            ->leftJoin('medicines as m', 'rm.medicine_id', '=', 'm.id')
            ->leftJoin('medicine_categories as mc', 'm.medicine_category_id', '=', 'mc.id');

        if ($pharmacyId) {
            $query->where('rm.pharmacy_id', $pharmacyId);
        }

        $row = $query->selectRaw("
            COUNT(*) as total_all,
            SUM(CASE WHEN {$narkoCond} THEN 1 ELSE 0 END) as total_narko,
            SUM(CASE WHEN NOT ({$narkoCond}) AND ({$psikoCond}) THEN 1 ELSE 0 END) as total_psiko
        ")->first();

        $all = (int) ($row->total_all ?? 0);
        $narko = (int) ($row->total_narko ?? 0);
        $psiko = (int) ($row->total_psiko ?? 0);
        $other = max(0, $all - $narko - $psiko);

        return [
            'all' => $all,
            'narkotika' => $narko,
            'psikotropika' => $psiko,
            'other' => $other,
        ];
    }

    public function scopeFilterGroup(Builder $query, ?string $group): Builder
    {
        $normalized = self::normalizeGroup($group);
        if ($normalized === self::GROUP_ALL) {
            return $query;
        }

        if ($normalized === self::GROUP_NARKOTIKA) {
            return $query->whereHas('medicine', function (Builder $m): void {
                self::applyKeywordCondition($m, self::NARKOTIKA_KEYWORDS, false);
            });
        }

        if ($normalized === self::GROUP_PSIKOTROPIKA) {
            return $query->whereHas('medicine', function (Builder $m): void {
                self::applyKeywordCondition($m, self::PSIKOTROPIKA_KEYWORDS, false);
                $m->where(function (Builder $neg): void {
                    self::applyKeywordCondition($neg, self::NARKOTIKA_KEYWORDS, true);
                });
            });
        }

        return $query->where(function (Builder $outer): void {
            $outer->whereDoesntHave('medicine')
                ->orWhereHas('medicine', function (Builder $m): void {
                    self::applyKeywordCondition(
                        $m,
                        array_merge(self::NARKOTIKA_KEYWORDS, self::PSIKOTROPIKA_KEYWORDS),
                        true
                    );
                });
        });
    }

    private static function buildGroupConditionSql(string $medAlias, string $catAlias, array $keywords): string
    {
        $parts = [];
        foreach ($keywords as $kw) {
            $safe = str_replace("'", "''", $kw);
            $parts[] = "UPPER(COALESCE({$medAlias}.type, '')) LIKE '%{$safe}%'";
            $parts[] = "UPPER(COALESCE({$catAlias}.name, '')) LIKE '%{$safe}%'";
        }

        return '(' . implode(' OR ', $parts) . ')';
    }

    private static function applyKeywordCondition(Builder $medQuery, array $keywords, bool $negate): void
    {
        if (!$negate) {
            $medQuery->where(function (Builder $sub) use ($keywords): void {
                foreach ($keywords as $kw) {
                    $sub->orWhereRaw("UPPER(COALESCE(type, '')) LIKE ?", ["%{$kw}%"]);
                }
                $sub->orWhereHas('category', function (Builder $catQ) use ($keywords): void {
                    $catQ->where(function (Builder $inner) use ($keywords): void {
                        foreach ($keywords as $kw) {
                            $inner->orWhereRaw("UPPER(COALESCE(name, '')) LIKE ?", ["%{$kw}%"]);
                        }
                    });
                });
            });

            return;
        }

        foreach ($keywords as $kw) {
            $medQuery->whereRaw("UPPER(COALESCE(type, '')) NOT LIKE ?", ["%{$kw}%"]);
        }
        $medQuery->where(function (Builder $catWrap) use ($keywords): void {
            $catWrap->whereDoesntHave('category')
                ->orWhereHas('category', function (Builder $catQ) use ($keywords): void {
                    foreach ($keywords as $kw) {
                        $catQ->whereRaw("UPPER(COALESCE(name, '')) NOT LIKE ?", ["%{$kw}%"]);
                    }
                });
        });
    }

    public function pharmacy()
    {
        return $this->belongsTo(Pharmacies::class, 'pharmacy_id');
    }

    public function medicine()
    {
        return $this->belongsTo(Medicines::class, 'medicine_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

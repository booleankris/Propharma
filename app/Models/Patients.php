<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Patients extends Model
{
    use HasFactory;
    protected $table = 'patients';

    protected $fillable = [
        'code',
        'name',
        'address',
        'phone',
        'city',
        'birth',
        'status',
    ];

    protected $casts = [
        'status' => 'integer',
    ];

    /**
     * Hitung dan (jika $apply = true) aktifkan semua pasien dengan status NULL atau != 1.
     *
     * @return array{supported: bool, total: int, active: int, inactive: int, updated: int}
     */
    public static function activateAllInactive(bool $apply = true): array
    {
        if (!Schema::hasTable('patients') || !Schema::hasColumn('patients', 'status')) {
            return [
                'supported' => false,
                'total' => 0,
                'active' => 0,
                'inactive' => 0,
                'updated' => 0,
            ];
        }

        $total = DB::table('patients')->count();
        $inactiveQuery = DB::table('patients')->where(function ($q): void {
            $q->whereNull('status')->orWhere('status', '!=', 1);
        });
        $inactive = (clone $inactiveQuery)->count();
        $active = $total - $inactive;

        $updated = ($apply && $inactive > 0)
            ? $inactiveQuery->update(['status' => 1])
            : 0;

        return [
            'supported' => true,
            'total' => $total,
            'active' => $active,
            'inactive' => $inactive,
            'updated' => $updated,
        ];
    }

    public function transactions()
    {
        return $this->hasMany(MedicineTransactions::class, 'patient_id');
    }
}

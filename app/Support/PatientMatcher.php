<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Normalisasi & pencocokan data pasien (nama dan nomor telepon).
 */
class PatientMatcher
{
    /** Gelar / panggilan umum pasien di Indonesia */
    private const TITLES = [
        'TN' => 'TN', 'TUAN' => 'TN',
        'NY' => 'NY', 'NYONYA' => 'NY',
        'NN' => 'NN', 'NONA' => 'NN',
        'AN' => 'AN', 'ANAK' => 'AN',
        'BY' => 'BY', 'BAYI' => 'BY',
        'SDR' => 'SDR', 'SAUDARA' => 'SDR',
        'SDRI' => 'SDRI', 'SAUDARI' => 'SDRI',
        'OL' => 'OL', 'ONLINE' => 'OL', 'OP' => 'OL',
        'MR' => 'TN', 'MRS' => 'NY', 'MS' => 'NN',
    ];

    /** Nama yang terlalu umum / placeholder */
    private const PLACEHOLDERS = ['', '-', '0', 'UMUM', 'PASIEN', 'NONE', 'TIDAKADA', 'XXX', 'PELANGGAN'];

    /**
     * Normalisasi nama untuk pencocokan ketat (strict).
     * Huruf besar, hanya alphanumeric tanpa spasi & tanda baca.
     */
    public static function strictNameKey(?string $name): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $name));
    }

    /**
     * Normalisasi nomor telepon: hanya digit, konversi +62 / 62 menjadi 0.
     */
    public static function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '62')) {
            $digits = '0' . substr($digits, 2);
        }
        return $digits;
    }

    /**
     * Cek apakah nomor telepon merupakan nomor valid (bukan dummy/placeholder).
     */
    public static function isValidPhone(?string $phone): bool
    {
        $clean = self::normalizePhone($phone);
        if (strlen($clean) < 6) {
            return false;
        }
        // Tolak jika semua angka sama (misal 000000, 111111) atau hanya angka 0 berulang
        if (preg_match('/^(\d)\1+$/', $clean)) {
            return false;
        }
        return true;
    }

    public static function isPlaceholderName(?string $name): bool
    {
        $key = self::strictNameKey($name);
        return in_array($key, self::PLACEHOLDERS, true) || strlen($key) < 2;
    }

    /**
     * Pecah nama menjadi honorific (title), core (nama inti tanpa honorific), dan coreSorted.
     */
    public static function parseName(?string $name): array
    {
        $s = mb_strtoupper((string) $name);
        $s = preg_replace('/[^A-Z0-9]+/u', ' ', $s);
        $tokens = array_values(array_filter(explode(' ', $s), fn ($t) => $t !== ''));

        $title = '';
        $core = [];

        foreach ($tokens as $idx => $t) {
            if ($idx === 0 && isset(self::TITLES[$t])) {
                $title = self::TITLES[$t];
                continue;
            }
            $core[] = $t;
        }

        // Jika semua token terambil sebagai title (misal nama cuma "TN"), kembalikan ke core
        if (empty($core) && $title !== '') {
            $core = [$title];
            $title = '';
        }

        $sorted = $core;
        sort($sorted);

        return [
            'title'      => $title,
            'core'       => implode('', $core),
            'coreWords'  => $core,
            'coreSorted' => implode('', $sorted),
        ];
    }

    /**
     * Evaluasi kemiripan nama secara fuzzy.
     */
    public static function isFuzzyNameMatch(array $a, array $b): bool
    {
        if ($a['core'] === '' || $b['core'] === '') {
            return false;
        }

        // Nama inti sama persis atau urutan kata sama
        if ($a['core'] === $b['core'] || $a['coreSorted'] === $b['coreSorted']) {
            return true;
        }

        $lenA = strlen($a['core']);
        $lenB = strlen($b['core']);
        $minLen = min($lenA, $lenB);

        // Jangan fuzzy nama yang terlalu pendek
        if ($minLen < 4) {
            return false;
        }

        $allowedDist = ($minLen >= 12) ? 2 : (($minLen >= 6) ? 1 : 0);
        if ($allowedDist > 0 && levenshtein($a['core'], $b['core']) <= $allowedDist) {
            return true;
        }

        // Mirip teks > 85% untuk nama panjang
        if ($minLen >= 7) {
            similar_text($a['core'], $b['core'], $percent);
            if ($percent >= 85.0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cari pasien yang sudah ada berdasarkan nama dan/atau telepon.
     *
     * Aturan pencocokan:
     * - exact: nama sama DAN nomor telepon valid sama -> harus ditolak saat membuat pasien baru.
     * - same_name: nama sama namun nomor telepon berbeda (atau salah satu kosong/tidak valid).
     * - same_phone: nomor telepon valid sama namun nama berbeda.
     * - similar: nama mirip secara fuzzy.
     *
     * @param  string  $name
     * @param  string|null  $phone
     * @param  iterable  $patients  koleksi objek {id, code, name, phone, address, city, ...}
     * @param  int  $limit
     * @return array{exact: mixed|null, same_name: array, same_phone: array, similar: array, match_reason: string|null, is_phone_match: bool}
     */
    public static function findMatches(string $name, ?string $phone, iterable $patients, int $limit = 5): array
    {
        if (self::isPlaceholderName($name)) {
            return [
                'exact'          => null,
                'same_name'      => [],
                'same_phone'     => [],
                'similar'        => [],
                'match_reason'   => null,
                'is_phone_match' => false,
            ];
        }

        $strictKey = self::strictNameKey($name);
        $normPhone = self::normalizePhone($phone);
        $phoneValid = self::isValidPhone($normPhone);
        $parsed = self::parseName($name);

        $exact = null;
        $matchReason = null;
        $isPhoneMatch = false;
        $sameNameMatches = [];
        $samePhoneMatches = [];
        $similar = [];
        $seenIds = [];

        foreach ($patients as $pat) {
            if (self::isPlaceholderName($pat->name)) {
                continue;
            }

            $patStrictKey = self::strictNameKey($pat->name);
            $patNormPhone = self::normalizePhone($pat->phone ?? '');
            $patPhoneValid = self::isValidPhone($patNormPhone);
            $patParsed = self::parseName($pat->name);

            $sameNameStrict = ($strictKey !== '' && $strictKey === $patStrictKey);
            $sameCoreName = ($parsed['core'] !== '' && $parsed['core'] === $patParsed['core']);
            $titlesConflict = $parsed['title'] !== ''
                && $patParsed['title'] !== ''
                && $parsed['title'] !== 'OL'
                && $patParsed['title'] !== 'OL'
                && $parsed['title'] !== $patParsed['title'];

            $sameName = $sameNameStrict || ($sameCoreName && !$titlesConflict);
            $samePhone = ($phoneValid && $patPhoneValid && $normPhone === $patNormPhone);

            // 1. NAMA SAMA DAN NOMOR TELEPON SAMA (TOLAK)
            if ($sameName && $samePhone) {
                if (!$exact) {
                    $exact = $pat;
                    $matchReason = 'Nama dan Nomor Telepon Sama Persis';
                    $isPhoneMatch = true;
                }
                $seenIds[$pat->id] = true;
                continue;
            }

            // 2. NAMA SAMA, NOMOR TELEPON BERBEDA (BOLEH + PERINGATAN)
            if ($sameName) {
                if (count($sameNameMatches) < $limit) {
                    $sameNameMatches[] = $pat;
                }
                $seenIds[$pat->id] = true;
                continue;
            }

            // 3. NOMOR TELEPON SAMA, NAMA BERBEDA (BOLEH + CATATAN)
            if ($samePhone) {
                if (count($samePhoneMatches) < $limit) {
                    $samePhoneMatches[] = $pat;
                }
                $seenIds[$pat->id] = true;
                continue;
            }

            // 4. NAMA MIRIP SECARA FUZZY (TYPO)
            if (!isset($seenIds[$pat->id]) && self::isFuzzyNameMatch($parsed, $patParsed) && count($similar) < $limit) {
                $similar[] = $pat;
                $seenIds[$pat->id] = true;
            }
        }

        return [
            'exact'          => $exact,
            'same_name'      => $sameNameMatches,
            'same_phone'     => $samePhoneMatches,
            'similar'        => $similar,
            'match_reason'   => $matchReason,
            'is_phone_match' => $isPhoneMatch,
        ];
    }

    /**
     * Evaluasi pembuatan pasien baru secara konsisten untuk Kasir & Master Pasien.
     *
     * @return array{
     *   decision: 'ok'|'reject'|'allow_with_warning'|'confirm_similar',
     *   warning_type: string|null,
     *   message: string|null,
     *   matches: array
     * }
     */
    public static function evaluateNewPatient(string $name, ?string $phone): array
    {
        if (!Schema::hasTable('patients')) {
            return [
                'decision'     => 'ok',
                'warning_type' => null,
                'message'      => null,
                'matches'      => self::findMatches($name, $phone, []),
            ];
        }

        $hasStatus = Schema::hasColumn('patients', 'status');
        $cols = ['id', 'code', 'name', 'address', 'city', 'phone', 'birth'];
        if ($hasStatus) {
            $cols[] = 'status';
        }

        $query = DB::table('patients')->select($cols);
        if ($hasStatus) {
            $query->orderByRaw('CASE WHEN COALESCE(status, 0) = 1 THEN 0 ELSE 1 END ASC');
        }
        $candidates = $query->orderBy('id', 'asc')->get();

        $matches = self::findMatches($name, $phone, $candidates);

        if ($matches['exact']) {
            $ex = $matches['exact'];
            $codeLabel = self::formatCodeLabel($ex);
            $phoneLabel = trim((string) ($ex->phone ?? '')) ?: trim((string) $phone);

            return [
                'decision'     => 'reject',
                'warning_type' => 'same_name_and_phone',
                'message'      => "Pasien \"{$ex->name}\" dengan nomor telepon {$phoneLabel} sudah terdaftar ({$codeLabel}). Data dengan nama dan nomor telepon yang sama tidak diterima.",
                'matches'      => $matches,
            ];
        }

        if (!empty($matches['same_name'])) {
            $sample = self::formatMatchSummary($matches['same_name']);

            return [
                'decision'     => 'allow_with_warning',
                'warning_type' => 'same_name_different_phone',
                'message'      => "Perhatian: Pasien bernama sama sudah ada ({$sample}), tetap disimpan karena nomor telepon berbeda.",
                'matches'      => $matches,
            ];
        }

        if (!empty($matches['same_phone'])) {
            $sample = self::formatMatchSummary($matches['same_phone']);

            return [
                'decision'     => 'allow_with_warning',
                'warning_type' => 'same_phone_different_name',
                'message'      => "Catatan: Nomor telepon ini juga digunakan pasien lain ({$sample}). Data pasien baru tetap disimpan.",
                'matches'      => $matches,
            ];
        }

        if (!empty($matches['similar'])) {
            $sample = self::formatMatchSummary($matches['similar']);
            $incomingValid = self::isValidPhone($phone);
            $allDistinctPhones = $incomingValid;
            if ($incomingValid) {
                $normIncoming = self::normalizePhone($phone);
                foreach ($matches['similar'] as $sim) {
                    $simNorm = self::normalizePhone($sim->phone ?? '');
                    if (!self::isValidPhone($simNorm) || $simNorm === $normIncoming) {
                        $allDistinctPhones = false;
                        break;
                    }
                }
            }

            if ($allDistinctPhones) {
                return [
                    'decision'     => 'allow_with_warning',
                    'warning_type' => 'similar_name_different_phone',
                    'message'      => "Perhatian: Ada pasien bernama mirip ({$sample}), tetap disimpan karena nomor telepon berbeda.",
                    'matches'      => $matches,
                ];
            }

            return [
                'decision'     => 'confirm_similar',
                'warning_type' => 'similar',
                'message'      => "Pasien dengan nama mirip ditemukan di sistem ({$sample}).",
                'matches'      => $matches,
            ];
        }

        return [
            'decision'     => 'ok',
            'warning_type' => null,
            'message'      => null,
            'matches'      => $matches,
        ];
    }

    private static function formatCodeLabel(object $patient): string
    {
        $code = trim((string) ($patient->code ?? ''));
        return ($code !== '' && $code !== '0') ? 'Kode: ' . $code : 'ID: ' . ($patient->id ?? '-');
    }

    private static function formatMatchSummary(array $patients, int $max = 2): string
    {
        $parts = [];
        foreach (array_slice($patients, 0, $max) as $pat) {
            $codeLabel = self::formatCodeLabel($pat);
            $phoneRaw = trim((string) ($pat->phone ?? ''));
            $phoneText = self::isValidPhone($phoneRaw) ? "HP: {$phoneRaw}" : 'Belum ada No. HP';
            $parts[] = "{$pat->name} • {$codeLabel} • {$phoneText}";
        }

        $suffix = count($patients) > $max ? ' (+' . (count($patients) - $max) . ' lainnya)' : '';

        return implode('; ', $parts) . $suffix;
    }
}

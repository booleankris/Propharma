<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class PharmacySelectorController extends Controller
{
    public function switch(Request $request)
    {
        if (!hasFeatureAccess(['branch.switch_and_filter', 'ho.analytics'], ['HO', 'administrator', 'General Manager', 'Koordinator', 'koordinator'])) {
            abort(403, 'Unauthorized role.');
        }

        $validated = $request->validate([
            'pharmacy_id' => 'required|integer|exists:pharmacies,id',
        ]);

        $pharmacyId = (int) $validated['pharmacy_id'];
        session(['ho_pharmacy_id' => $pharmacyId]);

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'pharmacy_id' => $pharmacyId,
                'message' => 'Cabang berhasil diubah',
            ]);
        }

        // Jika URL sebelumnya membawa query ?pharmacy_id=<angka> (mis. tab Finance/Dashboard lama),
        // hapus parameter tersebut agar session cabang yang baru dipilih tidak tertimpa saat redirect balik.
        $previousUrl = url()->previous();
        if ($previousUrl && str_contains($previousUrl, 'pharmacy_id=')) {
            $parts = parse_url($previousUrl);
            if (!empty($parts['query'])) {
                parse_str($parts['query'], $queryParams);
                if (isset($queryParams['pharmacy_id']) && ctype_digit((string) $queryParams['pharmacy_id'])) {
                    unset($queryParams['pharmacy_id']);
                    $scheme = isset($parts['scheme']) ? $parts['scheme'] . '://' : '';
                    $host = $parts['host'] ?? '';
                    $port = isset($parts['port']) ? ':' . $parts['port'] : '';
                    $path = $parts['path'] ?? '/';
                    $newQuery = http_build_query($queryParams);
                    $cleanUrl = $scheme . $host . $port . $path . ($newQuery !== '' ? '?' . $newQuery : '');

                    return redirect()->to($cleanUrl)->with('success', 'Cabang berhasil diubah');
                }
            }
        }

        return back()->with('success', 'Cabang berhasil diubah');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Pharmacies;
use App\Services\NegativeStockService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use RuntimeException;

class NegativeStockController extends Controller
{
    public function index(Request $request, NegativeStockService $service)
    {
        $canSwitchBranch = $this->canSwitchBranch();
        $activePharmacyId = (int) getActivePharmacyId();
        $scope = (string) $request->query('scope', 'all');
        $status = (string) $request->query('status', 'all');
        $search = (string) $request->query('search', '');

        $selectedPharmacy = $request->query('pharmacy_id');
        $targetPharmacyIds = $this->resolveTargetPharmacyIds($selectedPharmacy, $activePharmacyId, $canSwitchBranch);

        $data = $service->getSummaryAndGroups($targetPharmacyIds, $scope, $status, $search);

        $perPageInput = (int) $request->query('per_page', 25);
        $perPage = in_array($perPageInput, [10, 25, 50, 100], true) ? $perPageInput : 25;
        $allGroups = collect($data['groups']);
        $total = $allGroups->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) LengthAwarePaginator::resolveCurrentPage()), $lastPage);

        $groups = new LengthAwarePaginator(
            $allGroups->forPage($page, $perPage)->values(),
            $total,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $pharmacies = $canSwitchBranch
            ? Pharmacies::orderBy('name')->get(['id', 'name'])
            : Pharmacies::whereIn('id', $targetPharmacyIds ?? [])->get(['id', 'name']);

        return view('supplies.negative_stock', [
            'summary' => $data['summary'],
            'groups' => $groups,
            'perPage' => $perPage,
            'pharmacies' => $pharmacies,
            'canSwitchBranch' => $canSwitchBranch,
            'selectedPharmacy' => $selectedPharmacy !== null && $selectedPharmacy !== '' ? (string) $selectedPharmacy : (string) $activePharmacyId,
            'scope' => in_array($scope, ['all', 'batches', 'etalase'], true) ? $scope : 'all',
            'status' => in_array($status, ['all', 'safe', 'other_safe', 'deficit', 'return_wrong_batch', 'return_any'], true) ? $status : 'all',
            'search' => $search,
            'canRebalance' => $this->canRebalance(),
            'canReviseStock' => hasFeatureAccess('supplies.revision', 'General Manager|Koordinator|koordinator|administrator'),
            'canManagePurchaseReturns' => hasFeatureAccess('finance.return_policy', 'administrator|General Manager|Gudang PMI|Koordinator|koordinator'),
        ]);
    }

    public function rebalance(Request $request, NegativeStockService $service)
    {
        if (!$this->canRebalance()) {
            return response()->json(['message' => 'Anda tidak memiliki izin untuk melakukan rebalance stok.'], 403);
        }

        $validated = $request->validate([
            'scope' => 'required|in:batches,etalase',
            'pharmacy_id' => 'required|integer',
            'medicine_id' => 'required|integer',
        ]);

        if (!$this->canAccessPharmacy((int) $validated['pharmacy_id'])) {
            return response()->json(['message' => 'Anda tidak memiliki akses ke cabang ini.'], 403);
        }

        try {
            $result = $service->rebalanceGroup(
                $validated['scope'],
                (int) $validated['pharmacy_id'],
                (int) $validated['medicine_id']
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Rebalance berhasil ({$result['updated_rows']} baris disesuaikan, total stok tetap {$result['total_stock']}).",
            'result' => $result,
        ]);
    }

    public function rebalanceAll(Request $request, NegativeStockService $service)
    {
        if (!$this->canRebalance()) {
            return response()->json(['message' => 'Anda tidak memiliki izin untuk melakukan rebalance stok.'], 403);
        }

        $scope = (string) $request->input('scope', 'all');
        $scope = in_array($scope, ['all', 'batches', 'etalase'], true) ? $scope : 'all';
        $activePharmacyId = (int) getActivePharmacyId();
        $targetPharmacyIds = $this->resolveTargetPharmacyIds(
            $request->input('pharmacy_id'),
            $activePharmacyId,
            $this->canSwitchBranch()
        );

        $result = $service->rebalanceAllSafe($targetPharmacyIds, $scope);

        return response()->json([
            'success' => true,
            'message' => "Rebalance selesai: {$result['processed_groups']} grup diproses ({$result['updated_rows']} baris diubah), {$result['skipped_groups']} dilewati.",
            'result' => $result,
        ]);
    }

    private function canSwitchBranch(): bool
    {
        return (bool) hasFeatureAccess(
            'branch.switch_and_filter',
            ['HO', 'administrator', 'General Manager', 'Koordinator', 'koordinator'],
            auth()->user()
        );
    }

    private function canRebalance(): bool
    {
        return (bool) hasFeatureAccess(
            'supplies.revision',
            ['General Manager', 'Koordinator', 'koordinator', 'administrator', 'HO', 'Gudang PMI'],
            auth()->user()
        );
    }

    private function canAccessPharmacy(int $pharmacyId): bool
    {
        if ($this->canSwitchBranch()) {
            return true;
        }

        $activePharmacyId = (int) getActivePharmacyId();
        $allowed = [$activePharmacyId];
        if (canAccessWarehouseStock($activePharmacyId)) {
            $allowed[] = (int) getWarehousePharmacyId();
            $allowed[] = 1;
        }

        return in_array($pharmacyId, array_unique($allowed), true);
    }

    /**
     * @return array<int>|null
     */
    private function resolveTargetPharmacyIds($selectedPharmacy, int $activePharmacyId, bool $canSwitchBranch): ?array
    {
        if ($canSwitchBranch) {
            if ($selectedPharmacy === 'all') {
                return null;
            }
            if ($selectedPharmacy !== null && $selectedPharmacy !== '' && is_numeric($selectedPharmacy)) {
                $id = (int) $selectedPharmacy;
                if ($id === 1 || $id === (int) getWarehousePharmacyId()) {
                    return [1, (int) getWarehousePharmacyId()];
                }
                return [$id];
            }
        }

        if (canAccessWarehouseStock($activePharmacyId)) {
            return [1, (int) getWarehousePharmacyId()];
        }

        return [$activePharmacyId];
    }
}

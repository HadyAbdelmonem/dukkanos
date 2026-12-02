<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Inventory\Actions\RebuildStockBalancesAction;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The stock reconciliation tool
 * (F6.10): the drift report, and the
 * rebuild that fixes the balance
 * table from the ledger.
 */
final class StockReconciliationController
{
    use ResolvesBusiness;

    public function index(Request $request, int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $warehouseId = $request->query('warehouse_id') !== null
            ? (int) $request->query('warehouse_id')
            : null;

        $report = app(StockReconciliationService::class)->reconcile($businessModel, $warehouseId);

        return Inertia::render('Business/Inventory/Reconciliation', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'warehouseId' => $warehouseId,
            'report' => $report,
        ]);
    }

    public function rebuild(Request $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $result = app(RebuildStockBalancesAction::class)($businessModel, $request->user());

        return redirect()->route('businesses.inventory.reconciliation.index', [
            'business' => $businessModel->getKey(),
        ])->with('rebuilt', $result);
    }
}

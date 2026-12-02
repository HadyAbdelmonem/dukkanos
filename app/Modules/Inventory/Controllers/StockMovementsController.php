<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Actions\ReverseStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The stock ledger (F6.2): one warehouse's
 * movements, paginated, with a reversal.
 * The list is filtered per-warehouse — a
 * user sees only the warehouses their scope
 * allows.
 */
final class StockMovementsController
{
    use ResolvesBusiness;

    public function index(Request $request, int $business, int $warehouse): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $warehouseModel = $this->warehouseFor($businessModel, $warehouse);

        Gate::authorize('viewStock', $warehouseModel);

        $movements = StockMovement::query()
            ->where('business_id', $businessModel->getKey())
            ->where('warehouse_id', $warehouseModel->getKey())
            ->when($request->input('product_id'), fn ($query, $productId) => $query->where('product_id', $productId))
            ->when($request->input('movement_type'), fn ($query, $type) => $query->where('movement_type', $type))
            ->orderByDesc('id')
            ->paginate(25);

        return Inertia::render('Business/Inventory/Movements', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouse' => ['id' => $warehouseModel->getKey(), 'name' => $warehouseModel->name],
            'movements' => $movements,
            'canManage' => Gate::allows('manageStock', [Warehouse::class, $businessModel]),
        ]);
    }

    public function reverse(Request $request, int $business, int $movement): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $movementModel = StockMovement::query()->where('business_id', $businessModel->getKey())->findOrFail($movement);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(ReverseStockMovementAction::class)($businessModel, $movementModel, $request->user());

        return redirect()->route('businesses.warehouses.movements.index', [
            'business' => $businessModel->getKey(),
            'warehouse' => $movementModel->warehouse_id,
        ]);
    }

    private function warehouseFor(Business $business, int $warehouse): Warehouse
    {
        return Warehouse::query()->where('business_id', $business->getKey())->findOrFail($warehouse);
    }
}

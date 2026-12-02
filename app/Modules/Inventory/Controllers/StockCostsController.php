<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Actions\SetStockCostAction;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\SetStockCostRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The explicit cost adjustment (F6.7,
 * E6.6): an authorized user sets a new
 * average cost for one key.
 */
final class StockCostsController
{
    use ResolvesBusiness;

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        return Inertia::render('Business/Inventory/CostAdjust', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'products' => Product::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('id')
                ->get(['id', 'name_ar'])
                ->all(),
        ]);
    }

    public function store(SetStockCostRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $data = $request->validated();
        $warehouseId = (int) $data['warehouse_id'];

        app(SetStockCostAction::class)($businessModel, $data, $request->user());

        return redirect()->route('businesses.warehouses.balances.index', [
            'business' => $businessModel->getKey(),
            'warehouse' => $warehouseId,
        ]);
    }
}

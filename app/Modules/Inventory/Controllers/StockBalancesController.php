<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock balances (F6.2): one warehouse's
 * on-hand balances, paginated. The list
 * is filtered per-warehouse — a user sees
 * only the warehouses their scope allows.
 */
final class StockBalancesController
{
    use ResolvesBusiness;

    public function index(int $business, int $warehouse): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $warehouseModel = $this->warehouseFor($businessModel, $warehouse);

        Gate::authorize('viewStock', $warehouseModel);

        $balances = StockBalance::query()
            ->where('business_id', $businessModel->getKey())
            ->where('warehouse_id', $warehouseModel->getKey())
            ->orderBy('product_id')
            ->paginate(25);

        return Inertia::render('Business/Inventory/Balances', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouse' => ['id' => $warehouseModel->getKey(), 'name' => $warehouseModel->name],
            'balances' => $balances,
        ]);
    }

    private function warehouseFor(Business $business, int $warehouse): Warehouse
    {
        return Warehouse::query()->where('business_id', $business->getKey())->findOrFail($warehouse);
    }
}

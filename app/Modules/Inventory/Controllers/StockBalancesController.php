<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock balances (F6.2): one warehouse's
 * on-hand balances, paginated, with the
 * product name/SKU, available quantity
 * and stock value. The list is filtered
 * per-warehouse — a user sees only the
 * warehouses their scope allows.
 */
final class StockBalancesController
{
    use ResolvesBusiness;

    public function index(Request $request, int $business, int $warehouse): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $warehouseModel = $this->warehouseFor($businessModel, $warehouse);

        Gate::authorize('viewStock', $warehouseModel);

        $balances = StockBalance::query()
            ->where('business_id', $businessModel->getKey())
            ->where('warehouse_id', $warehouseModel->getKey())
            ->when($request->query('search'), fn ($query, $search) => $query->whereHas(
                'product',
                fn ($product) => $product
                    ->where('name_ar', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%')
                    ->orWhere('barcode', 'like', '%'.$search.'%'),
            ))
            ->when(
                $request->query('availability') === 'available',
                fn ($query) => $query->whereRaw('on_hand > reserved'),
            )
            ->when(
                $request->query('availability') === 'out',
                fn ($query) => $query->whereRaw('on_hand <= reserved'),
            )
            ->with(['product:id,name_ar,sku', 'variant:id,name,sku'])
            ->orderBy('product_id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (StockBalance $balance): array => [
                'id' => $balance->getKey(),
                'product_id' => $balance->product_id,
                'product' => $balance->product !== null ? [
                    'id' => $balance->product->getKey(),
                    'name_ar' => $balance->product->name_ar,
                    'sku' => $balance->product->sku,
                ] : null,
                'variant' => $balance->variant !== null ? [
                    'id' => $balance->variant->getKey(),
                    'name' => $balance->variant->name,
                    'sku' => $balance->variant->sku,
                ] : null,
                'on_hand' => (string) $balance->on_hand,
                'reserved' => (string) $balance->reserved,
                'available' => (string) BigDecimal::of($balance->on_hand)
                    ->minus(BigDecimal::of($balance->reserved))
                    ->toScale(3, RoundingMode::HalfUp),
                'average_cost' => (string) $balance->average_cost,
                'value' => (string) BigDecimal::of($balance->on_hand)
                    ->multipliedBy(BigDecimal::of($balance->average_cost))
                    ->toScale(4, RoundingMode::HalfUp),
            ]);

        return Inertia::render('Business/Inventory/Balances', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouse' => ['id' => $warehouseModel->getKey(), 'name' => $warehouseModel->name],
            'balances' => $balances,
            'filters' => [
                'search' => $request->query('search'),
                'availability' => $request->query('availability'),
            ],
        ]);
    }

    private function warehouseFor(Business $business, int $warehouse): Warehouse
    {
        return Warehouse::query()->where('business_id', $business->getKey())->findOrFail($warehouse);
    }
}

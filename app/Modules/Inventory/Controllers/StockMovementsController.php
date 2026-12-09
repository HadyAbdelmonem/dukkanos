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
            ->when($request->query('product_id'), fn ($query, $productId) => $query->where('product_id', $productId))
            ->when($request->query('movement_type'), fn ($query, $type) => $query->where('movement_type', $type))
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('source_number', 'like', '%'.$search.'%')
                ->orWhereHas('product', fn ($product) => $product
                    ->where('name_ar', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%'))))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->with(['product:id,name_ar,sku', 'variant:id,name,sku'])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (StockMovement $movement): array => [
                'id' => $movement->getKey(),
                'product_id' => $movement->product_id,
                'product' => $movement->product !== null ? [
                    'id' => $movement->product->getKey(),
                    'name_ar' => $movement->product->name_ar,
                    'sku' => $movement->product->sku,
                ] : null,
                'variant' => $movement->variant !== null ? [
                    'id' => $movement->variant->getKey(),
                    'name' => $movement->variant->name,
                    'sku' => $movement->variant->sku,
                ] : null,
                'movement_type' => $movement->movement_type,
                'source_type' => $movement->source_type,
                'source_number' => $movement->source_number,
                'base_quantity' => (string) $movement->base_quantity,
                'unit_cost' => (string) $movement->unit_cost,
                'created_at' => $movement->created_at !== null ? (string) $movement->created_at : null,
            ]);

        return Inertia::render('Business/Inventory/Movements', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouse' => ['id' => $warehouseModel->getKey(), 'name' => $warehouseModel->name],
            'movements' => $movements,
            'movementTypes' => StockMovement::TYPES,
            'filters' => [
                'search' => $request->query('search'),
                'movement_type' => $request->query('movement_type'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
            ],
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

<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Actions\ApproveStockAdjustmentAction;
use App\Modules\Inventory\Actions\CreateStockAdjustmentAction;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\StoreStockAdjustmentRequest;
use App\Modules\Inventory\Support\StockAdjustmentReason;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock adjustments (F6.4): the list, the
 * create form, and the approval.
 */
final class StockAdjustmentsController
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $adjustments = StockAdjustment::query()
            ->where('business_id', $businessModel->getKey())
            ->orderByDesc('id')
            ->paginate(15);

        return Inertia::render('Business/Inventory/Adjustments', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'adjustments' => $adjustments,
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        return Inertia::render('Business/Inventory/AdjustmentCreate', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            // Active products for the picker: the form used
            // to take a raw product id typed by hand, which
            // no one can know by heart.
            'products' => Product::query()
                ->where('business_id', $businessModel->getKey())
                ->where('status', Product::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->all(),
            'reasons' => StockAdjustmentReason::REASONS,
        ]);
    }

    public function store(StoreStockAdjustmentRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(CreateStockAdjustmentAction::class)($businessModel, $request->validated(), $request->user());

        return redirect()->route('businesses.inventory.adjustments.index', [
            'business' => $businessModel->getKey(),
        ]);
    }

    public function approve(Request $request, int $business, int $adjustment): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $adjustmentModel = StockAdjustment::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($adjustment);

        app(ApproveStockAdjustmentAction::class)($adjustmentModel, $request->user());

        return redirect()->route('businesses.inventory.adjustments.index', [
            'business' => $businessModel->getKey(),
        ]);
    }
}

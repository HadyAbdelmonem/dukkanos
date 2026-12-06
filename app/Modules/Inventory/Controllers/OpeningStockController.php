<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\StoreOpeningStockRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Opening stock (F6.3): the wizard that
 * posts per-product opening quantities
 * and costs, and the opening journal.
 */
final class OpeningStockController
{
    use ResolvesBusiness;

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        return Inertia::render('Business/Inventory/OpeningStockCreate', [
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
        ]);
    }

    public function store(StoreOpeningStockRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $entry = app(PostOpeningStockAction::class)($businessModel, $request->validated()['lines'], $request->user());

        return redirect()->route('businesses.accounting.journals.show', [
            'business' => $businessModel->getKey(),
            'entry' => $entry->getKey(),
        ]);
    }
}

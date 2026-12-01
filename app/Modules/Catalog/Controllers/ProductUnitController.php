<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\RemoveProductUnitAction;
use App\Modules\Catalog\Actions\SetBaseUnitAction;
use App\Modules\Catalog\Actions\SetProductUnitAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Requests\SetProductUnitRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Product-unit assignment actions (F3.2). Assignments are edited
 * with their product, so they share the product's update
 * permission.
 */
final class ProductUnitController extends Controller
{
    use ResolvesBusiness;

    public function store(
        int $business,
        int $product,
        SetProductUnitRequest $request,
        SetProductUnitAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('update', $product);

        $action($product, $request->validated(), $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('units.product_unit_saved'));
    }

    public function destroy(
        int $business,
        int $product,
        int $productUnit,
        RemoveProductUnitAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);
        $row = $this->rowOf($product, $productUnit);

        Gate::authorize('update', $product);

        $action($row, $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('units.product_unit_removed'));
    }

    public function setBase(
        int $business,
        int $product,
        int $productUnit,
        SetBaseUnitAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);
        $row = $this->rowOf($product, $productUnit);

        Gate::authorize('update', $product);

        $action($product, $row->unit_id, $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('units.base_unit_changed'));
    }

    private function productOf(Business $business, int $id): Product
    {
        return Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }

    private function rowOf(Product $product, int $id): ProductUnit
    {
        return $product->productUnits()->findOrFail($id);
    }
}

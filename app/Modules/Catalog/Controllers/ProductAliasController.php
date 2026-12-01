<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\AddProductAliasAction;
use App\Modules\Catalog\Actions\RemoveProductAliasAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAlias;
use App\Modules\Catalog\Requests\AddProductAliasRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Alias actions (F3.1). Aliases are edited with their product, so
 * they share the product's update permission.
 */
final class ProductAliasController extends Controller
{
    use ResolvesBusiness;

    public function store(
        int $business,
        int $product,
        AddProductAliasRequest $request,
        AddProductAliasAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('update', $product);

        $action($product, $request->validated('alias'), $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.alias_added'));
    }

    public function destroy(
        int $business,
        int $product,
        int $alias,
        RemoveProductAliasAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);
        $alias = $this->aliasOf($product, $alias);

        Gate::authorize('update', $product);

        $action($alias, $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.alias_removed'));
    }

    private function productOf(Business $business, int $id): Product
    {
        return Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }

    private function aliasOf(Product $product, int $id): ProductAlias
    {
        return $product->aliases()->findOrFail($id);
    }
}

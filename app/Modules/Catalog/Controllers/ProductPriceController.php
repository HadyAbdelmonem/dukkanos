<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\RemoveProductPriceAction;
use App\Modules\Catalog\Actions\SetProductPriceAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Requests\SetProductPriceRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Product-price actions (F3.3). Prices are set from the product
 * detail page and share the product's `price.manage` permission.
 */
final class ProductPriceController extends Controller
{
    use ResolvesBusiness;

    public function store(
        int $business,
        int $product,
        SetProductPriceRequest $request,
        SetProductPriceAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('create', [ProductPrice::class, $business]);

        $action($product, $request->validated(), $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('pricing.price_saved'));
    }

    public function destroy(
        int $business,
        int $product,
        int $productPrice,
        RemoveProductPriceAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);
        $row = $this->rowOf($product, $productPrice);

        Gate::authorize('delete', $row);

        $action($row, $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('pricing.price_removed'));
    }

    private function productOf(Business $business, int $id): Product
    {
        return Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }

    private function rowOf(Product $product, int $id): ProductPrice
    {
        return ProductPrice::query()
            ->where('product_id', $product->getKey())
            ->findOrFail($id);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\RemoveProductAttributeAction;
use App\Modules\Catalog\Actions\SetProductAttributeAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAttribute;
use App\Modules\Catalog\Requests\SetProductAttributeRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Attribute actions (F3.1). Attributes are edited with their
 * product, so they share the product's update permission.
 */
final class ProductAttributeController extends Controller
{
    use ResolvesBusiness;

    public function store(
        int $business,
        int $product,
        SetProductAttributeRequest $request,
        SetProductAttributeAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('update', $product);

        $action($product, $request->validated(), $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.attribute_saved'));
    }

    public function destroy(
        int $business,
        int $product,
        int $attribute,
        RemoveProductAttributeAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);
        $attribute = $this->attributeOf($product, $attribute);

        Gate::authorize('update', $product);

        $action($attribute, $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.attribute_removed'));
    }

    private function productOf(Business $business, int $id): Product
    {
        return Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }

    private function attributeOf(Product $product, int $id): ProductAttribute
    {
        return $product->attributes()->findOrFail($id);
    }
}

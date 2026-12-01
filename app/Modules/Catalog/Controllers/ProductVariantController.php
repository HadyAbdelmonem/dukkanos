<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\CreateVariantAction;
use App\Modules\Catalog\Actions\UpdateVariantAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Requests\CreateVariantRequest;
use App\Modules\Catalog\Requests\UpdateVariantRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Variant actions (F3.1). Variants are edited with their product,
 * so they share the product's create/update permissions.
 */
final class ProductVariantController extends Controller
{
    use ResolvesBusiness;

    public function store(
        int $business,
        int $product,
        CreateVariantRequest $request,
        CreateVariantAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('update', $product);

        $action($product, $request->validated(), $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.variant_created'));
    }

    public function update(
        int $business,
        int $product,
        int $variant,
        UpdateVariantRequest $request,
        UpdateVariantAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);
        $variant = $this->variantOf($product, $variant);

        Gate::authorize('update', $product);

        $action($variant, $request->validated(), $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.variant_updated'));
    }

    private function productOf(Business $business, int $id): Product
    {
        return Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }

    private function variantOf(Product $product, int $id): ProductVariant
    {
        return $product->variants()->findOrFail($id);
    }
}

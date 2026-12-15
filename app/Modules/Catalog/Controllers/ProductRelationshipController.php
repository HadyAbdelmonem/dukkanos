<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Actions\AddProductRelationshipAction;
use App\Modules\Catalog\Actions\RemoveProductRelationshipAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductRelationship;
use App\Modules\Catalog\Requests\AddProductRelationshipRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Product relationships (F3.11): add/remove a typed
 * relation between two products of the same business.
 * Gated on `product.update` (editing the product).
 */
final class ProductRelationshipController extends Controller
{
    use ResolvesBusiness;

    public function store(int $business, int $product, AddProductRelationshipRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $product = Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($product);
        Gate::authorize('update', $product);

        $related = Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail((int) $request->validated()['related_product_id']);

        app(AddProductRelationshipAction::class)(
            $product,
            $related,
            $request->validated()['type'],
            $request->user(),
        );

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.relationship_added'));
    }

    public function destroy(int $business, int $product, int $relationship): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $product = Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($product);
        Gate::authorize('update', $product);

        $relationship = ProductRelationship::query()
            ->where('business_id', $business->getKey())
            ->where(function ($query) use ($product): void {
                $query->where('product_id', $product->getKey())
                    ->orWhere('related_product_id', $product->getKey());
            })
            ->findOrFail($relationship);

        app(RemoveProductRelationshipAction::class)(
            $product,
            $relationship,
            request()->user(),
        );

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.relationship_removed'));
    }
}

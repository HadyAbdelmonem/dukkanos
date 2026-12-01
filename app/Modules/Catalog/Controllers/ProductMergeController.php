<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\MergeProductAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Requests\MergeProductRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Duplicate merge (F3.6). Merging archives a product, so it
 * gates on `product.archive` (Owner/Manager). Both products
 * resolve inside the business — a foreign duplicate 404s.
 */
final class ProductMergeController extends Controller
{
    use ResolvesBusiness;

    public function store(
        int $business,
        int $product,
        int $duplicate,
        MergeProductRequest $request,
        MergeProductAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $survivor = $this->productOf($business, $product);
        $duplicateProduct = $this->productOf($business, $duplicate);

        Gate::authorize('archive', $survivor);

        try {
            $action($survivor, $duplicateProduct, $this->user());
        } catch (ValidationException $e) {
            return redirect()->route('businesses.products.show', [$business, $survivor])
                ->withErrors($e->errors());
        }

        return redirect()->route('businesses.products.show', [$business, $survivor])
            ->with('success', trans('catalog.product_merged'));
    }

    private function productOf(Business $business, int $id): Product
    {
        return Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }
}

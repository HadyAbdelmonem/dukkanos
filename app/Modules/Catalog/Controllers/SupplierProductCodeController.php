<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\RemoveSupplierProductCodeAction;
use App\Modules\Catalog\Actions\SetSupplierProductCodeAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Modules\Catalog\Requests\SetSupplierProductCodeRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Supplier product codes (F3.4 code, F3.5 name). Codes are
 * edited with the product (`product.update`, Owner/Manager).
 */
final class SupplierProductCodeController extends Controller
{
    use ResolvesBusiness;

    public function store(
        int $business,
        int $product,
        SetSupplierProductCodeRequest $request,
        SetSupplierProductCodeAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('update', $product);

        $action($product, $request->validated(), $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.supplier_code_saved'));
    }

    public function destroy(
        int $business,
        int $product,
        int $supplierCode,
        RemoveSupplierProductCodeAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);
        $row = $this->rowOf($product, $supplierCode);

        Gate::authorize('update', $product);

        $action($row, $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.supplier_code_removed'));
    }

    private function productOf(Business $business, int $id): Product
    {
        return Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }

    private function rowOf(Product $product, int $id): SupplierProductCode
    {
        return SupplierProductCode::query()
            ->where('product_id', $product->getKey())
            ->findOrFail($id);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierPrice;
use App\Modules\Purchasing\Requests\StoreSupplierPriceRequest;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Supplier quotes (F7.6): a supplier's
 * OFFERED price for a product, managed
 * from the product page's "Supplier
 * prices" tab. A quote is never an
 * invoice price — it is labelled
 * `verified` only when staff confirm it.
 */
final class SupplierPricesController
{
    use ResolvesBusiness;

    public function store(StoreSupplierPriceRequest $request, int $business, int $product): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $productModel = Product::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($product);

        Gate::authorize('create', [PurchaseInvoice::class, $businessModel]);

        $quote = SupplierPrice::create(array_merge(
            $request->validated(),
            [
                'business_id' => $businessModel->getKey(),
                'product_id' => $productModel->getKey(),
                'source' => 'manual',
                'created_by' => $request->user()->getKey(),
            ],
        ));

        AuditLogger::record('purchasing.supplier_price_created', $quote, [
            'supplier_id' => $quote->supplier_id,
        ], $request->user(), $businessModel->getKey());

        return redirect()
            ->route('businesses.products.show', [
                'business' => $businessModel->getKey(),
                'product' => $productModel->getKey(),
            ])
            ->with('success', __('purchasing.supplier_price_created'));
    }

    public function update(StoreSupplierPriceRequest $request, int $business, int $product, int $supplierPrice): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $productModel = Product::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($product);

        $quote = SupplierPrice::query()
            ->where('business_id', $businessModel->getKey())
            ->where('product_id', $productModel->getKey())
            ->findOrFail($supplierPrice);

        Gate::authorize('create', [PurchaseInvoice::class, $businessModel]);

        $quote->update($request->validated());

        AuditLogger::record('purchasing.supplier_price_updated', $quote, [
            'supplier_id' => $quote->supplier_id,
        ], $request->user(), $businessModel->getKey());

        return redirect()
            ->route('businesses.products.show', [
                'business' => $businessModel->getKey(),
                'product' => $productModel->getKey(),
            ])
            ->with('success', __('purchasing.supplier_price_updated'));
    }

    public function destroy(int $business, int $product, int $supplierPrice): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $productModel = Product::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($product);

        $quote = SupplierPrice::query()
            ->where('business_id', $businessModel->getKey())
            ->where('product_id', $productModel->getKey())
            ->findOrFail($supplierPrice);

        Gate::authorize('create', [PurchaseInvoice::class, $businessModel]);

        $quote->delete();

        AuditLogger::record('purchasing.supplier_price_deleted', $quote, [
            'supplier_id' => $quote->supplier_id,
        ], $this->user(), $businessModel->getKey());

        return redirect()
            ->route('businesses.products.show', [
                'business' => $businessModel->getKey(),
                'product' => $productModel->getKey(),
            ])
            ->with('success', __('purchasing.supplier_price_deleted'));
    }
}

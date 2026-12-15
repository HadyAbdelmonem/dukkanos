<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\UnitConversionService;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\LastSalePriceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Last sale price per customer (F8.4, E8.9):
 * the customer's last price for one item
 * (date, qty), the average and the last 3
 * prices. Read-only, writes nothing. Gated
 * on `sales.view` (the F8.1 read permission).
 *
 * A foreign customer, product, or variant
 * returns 404 — it never leaks existence
 * (F2.3 pattern). A unit not assigned to
 * the product returns 422 with the
 * resolver's message. A customer with no
 * history gets an empty history, not an
 * error.
 */
final class SalesLastPriceController
{
    use ResolvesBusiness;

    public function __construct(
        private readonly LastSalePriceService $lastSalePrice,
        private readonly UnitConversionService $units,
    ) {}

    public function show(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesInvoice::class, $businessModel]);

        $businessId = (int) $businessModel->getKey();

        $customer = Customer::query()
            ->where('business_id', $businessId)
            ->find((int) $request->query('customer_id', 0));

        if ($customer === null) {
            abort(404);
        }

        $product = Product::query()
            ->where('business_id', $businessId)
            ->find((int) $request->query('product_id', 0));

        if ($product === null) {
            abort(404);
        }

        $variantId = $request->query('variant_id') !== null
            ? (int) $request->query('variant_id')
            : null;

        if ($variantId !== null && ! $product->variants()->whereKey($variantId)->exists()) {
            abort(404);
        }

        $unitId = (int) $request->query('unit_id', 0);

        try {
            $this->units->snapshot($product, $unitId, '1');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['unit_id' => $e->getMessage()]);
        }

        return response()->json(
            $this->lastSalePrice->history($businessModel, $customer, $product->getKey(), $variantId, $unitId),
        );
    }
}

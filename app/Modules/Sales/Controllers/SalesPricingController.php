<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Requests\PreviewSalesPricingRequest;
use App\Modules\Sales\Services\SalesPricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Sales pricing preview (F8.1): the one
 * read endpoint the POS (F8.2) and the
 * invoice form (F8.3) call per cart. It
 * computes the breakdown server-side and
 * writes nothing — the client preview is
 * display only, the server recomputes at
 * posting time. Gated on `sales.view`.
 */
final class SalesPricingController
{
    use ResolvesBusiness;

    public function __construct(
        private readonly SalesPricingService $pricing,
    ) {}

    public function preview(PreviewSalesPricingRequest $request, int $business): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('preview', [SalesPricingService::class, $businessModel]);

        $validated = $request->validated();

        $customer = null;

        if (! empty($validated['customer_id'])) {
            $customer = Customer::query()
                ->where('business_id', $businessModel->getKey())
                ->find((int) $validated['customer_id']);

            // A customer from another business
            // is refused, never silently
            // downgraded to the default list.
            if ($customer === null) {
                throw ValidationException::withMessages([
                    'customer_id' => trans('sales.customer_not_found'),
                ]);
            }
        }

        $warehouseId = null;

        if (! empty($validated['warehouse_id'])) {
            $warehouseId = (int) $validated['warehouse_id'];

            // A warehouse from another business
            // is refused, like a foreign customer.
            if (! $businessModel->warehouses()->whereKey($warehouseId)->exists()) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('sales.warehouse_foreign'),
                ]);
            }
        }

        $result = $this->pricing->compute(
            $businessModel,
            $customer,
            $validated['lines'],
            isset($validated['invoice_discount_percent']) ? (string) $validated['invoice_discount_percent'] : null,
            isset($validated['invoice_discount_amount']) ? (string) $validated['invoice_discount_amount'] : null,
            $validated['is_tax_inclusive'] ?? null,
            null,
            $request->user(),
            $warehouseId,
        );

        // F8.11: a below-cost entry carries the
        // average cost — a number only
        // permitted viewers may see. A cashier
        // must not learn a product's cost by
        // pricing it at 0.01. The entry type,
        // product and effective price stay:
        // the maker needs to know WHY the line
        // is flagged. Both arrays are stripped
        // (warn → warnings, approval →
        // violations).
        if (! Gate::allows('viewProfit', [SalesInvoice::class, $businessModel])) {
            foreach (['warnings', 'violations'] as $key) {
                $result[$key] = array_map(
                    fn (array $entry): array => Arr::except($entry, 'average_cost'),
                    $result[$key],
                );
            }
        }

        return response()->json($result);
    }
}

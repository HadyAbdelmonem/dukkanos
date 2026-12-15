<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Requests\PreviewSalesPricingRequest;
use App\Modules\Sales\Services\SalesCurrencyConverter;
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

        // F14.6: the preview is display only, but it shows the
        // amounts in the SELECTED currency — the incoming discount
        // is in that currency, so it is converted to base before
        // the engine runs, and the computed result is converted
        // back after. The server recomputes at posting time.
        $converter = app(SalesCurrencyConverter::class);
        ['currency' => $currency, 'exchange_rate' => $exchangeRate] = $converter->resolveRate(
            $businessModel,
            $validated['currency'] ?? null,
            isset($validated['exchange_rate']) ? (string) $validated['exchange_rate'] : null,
        );

        [$invoiceDiscountPercent, $invoiceDiscountAmount] = SalesPricingService::invoiceDiscountParts(
            isset($validated['invoice_discount_type']) ? (string) $validated['invoice_discount_type'] : null,
            isset($validated['invoice_discount_value']) ? (string) $validated['invoice_discount_value'] : null,
            isset($validated['invoice_discount_percent']) ? (string) $validated['invoice_discount_percent'] : null,
            isset($validated['invoice_discount_amount']) ? (string) $validated['invoice_discount_amount'] : null,
        );

        if ($invoiceDiscountAmount !== null && $exchangeRate !== '1.00000000') {
            $invoiceDiscountAmount = $converter->toBase($invoiceDiscountAmount, $exchangeRate);
        }

        // The credit position is computed on
        // the UNPAID part: a cash sale pays
        // the full total now, a partial one
        // pays `paid_amount`, a credit sale
        // pays nothing. The paid amount is in
        // the selected currency, so it is
        // converted to base like the discount
        // before the engine runs.
        $paymentType = isset($validated['payment_type']) ? (string) $validated['payment_type'] : null;
        $paidAmount = isset($validated['paid_amount']) ? (string) $validated['paid_amount'] : null;

        if ($paidAmount !== null && $exchangeRate !== '1.00000000') {
            $paidAmount = $converter->toBase($paidAmount, $exchangeRate);
        }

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
            $invoiceDiscountPercent,
            $invoiceDiscountAmount,
            $validated['is_tax_inclusive'] ?? null,
            null,
            $request->user(),
            $warehouseId,
            $paymentType,
            $paidAmount,
            isset($validated['invoice_adjustment_direction']) ? (string) $validated['invoice_adjustment_direction'] : null,
        );

        if ($exchangeRate !== '1.00000000') {
            $result = $converter->convertComputed($result, $exchangeRate);
        }

        $result['currency'] = $currency;
        $result['exchange_rate'] = $exchangeRate;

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

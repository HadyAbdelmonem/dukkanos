<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\ApprovalService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\PriceApprovalService;
use App\Modules\Sales\Services\SalesInvoiceLineResolver;
use App\Modules\Sales\Services\SalesPricingService;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Updates a DRAFT sales order (F8.8). A
 * confirmed order is a commitment — its
 * lines, customer and warehouse are frozen
 * (fulfillment and cancellation are the
 * only ways forward). The amounts are
 * recomputed by the F8.1 engine and the
 * lines are replaced wholesale, the same
 * shape as creation; the price violations
 * are re-checked and need a fresh approval
 * when they appear.
 *
 * @param  array{customer_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, warehouse_id?: int|null, delivery_date?: string|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null}>}  $data
 */
final class UpdateSalesOrderAction extends Action
{
    public function __construct(
        private readonly SalesInvoiceLineResolver $resolver,
        private readonly SalesPricingService $pricing,
        private readonly PriceApprovalService $priceApprovals,
        private readonly ApprovalService $approvals,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesOrder $order */
        /** @var array{customer_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, warehouse_id?: int|null, delivery_date?: string|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null}>} $data */
        /** @var User $actor */
        [$business, $order, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $order->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'order' => trans('sales.order_foreign'),
            ]);
        }

        if (! $order->isDraft()) {
            throw ValidationException::withMessages([
                'order' => trans('sales.order_not_editable'),
            ]);
        }

        $customer = $order->customer;

        if (($data['customer_id'] ?? null) !== null) {
            /** @var Customer|null $found */
            $found = Customer::query()
                ->where('business_id', $businessId)
                ->find((int) $data['customer_id']);

            if ($found === null) {
                throw ValidationException::withMessages([
                    'customer_id' => trans('sales.customer_foreign'),
                ]);
            }

            $customer = $found;
        }

        if ($customer->is_walk_in) {
            throw ValidationException::withMessages([
                'customer_id' => trans('sales.walkin_order_refused'),
            ]);
        }

        $branchId = $order->branch_id;

        if (($data['branch_id'] ?? null) !== null) {
            $branchId = (int) $data['branch_id'];

            if (! $business->branches()->whereKey($branchId)->exists()) {
                throw ValidationException::withMessages([
                    'branch_id' => trans('sales.branch_foreign'),
                ]);
            }
        }

        $salespersonId = $order->salesperson_id;

        if (($data['salesperson_id'] ?? null) !== null) {
            $salespersonId = (int) $data['salesperson_id'];

            if (! BusinessMember::query()
                ->where('business_id', $businessId)
                ->where('user_id', $salespersonId)
                ->where('status', BusinessMember::STATUS_ACTIVE)
                ->exists()) {
                throw ValidationException::withMessages([
                    'salesperson_id' => trans('sales.salesperson_foreign'),
                ]);
            }
        }

        $warehouseId = $order->warehouse_id;

        if (array_key_exists('warehouse_id', $data)) {
            $warehouseId = $data['warehouse_id'] !== null ? (int) $data['warehouse_id'] : null;

            if ($warehouseId !== null && ! Warehouse::query()->where('business_id', $businessId)->whereKey($warehouseId)->exists()) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('sales.warehouse_foreign'),
                ]);
            }
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('sales.lines_empty'),
            ]);
        }

        $resolved = $this->resolver->resolve($business, $data['lines']);

        $pricingLines = array_map(fn (array $line): array => [
            'product_id' => (int) $line['product']->getKey(),
            'variant_id' => $line['variant_id'],
            'unit_id' => (int) $line['unit_id'],
            'unit_quantity' => $line['unit_quantity'],
            'discount_percent' => $line['discount_percent'],
            'discount_type' => $line['discount_type'],
            'discount_amount' => $line['discount_amount'],
            'adjustment_direction' => $line['adjustment_direction'],
            'unit_price_override' => $line['unit_price_override'],
            'is_tax_inclusive' => $line['is_tax_inclusive'],
            'use_last_price' => $line['use_last_price'],
            'cable_roll_id' => $line['cable_roll_id'],
        ], $resolved);

        [$orderDiscountPercent, $orderDiscountAmount] = SalesPricingService::invoiceDiscountParts(
            isset($data['invoice_discount_type']) ? (string) $data['invoice_discount_type'] : null,
            isset($data['invoice_discount_value']) ? (string) $data['invoice_discount_value'] : null,
            isset($data['invoice_discount_percent']) ? (string) $data['invoice_discount_percent'] : null,
            isset($data['invoice_discount_amount']) ? (string) $data['invoice_discount_amount'] : null,
        );

        if ($orderDiscountPercent === null && $orderDiscountAmount === null) {
            // Nothing sent: keep the stored entered discount
            // (pre-column orders keep their computed amount).
            $orderDiscountType = $order->invoice_discount_type;
            $orderDiscountValue = $order->invoice_discount_value !== null ? (string) $order->invoice_discount_value : null;

            if ($orderDiscountType === null && (float) $order->discount_amount !== 0.0) {
                // Signed stored amount (negative = addition): the
                // entered value is its magnitude, direction separate.
                $orderDiscountType = 'amount';
                $orderDiscountValue = ltrim((string) $order->discount_amount, '-');
            }

            $orderDiscountPercent = $orderDiscountType === 'percent' ? $orderDiscountValue : null;
            $orderDiscountAmount = $orderDiscountType === 'amount' ? $orderDiscountValue : null;
        } else {
            $orderDiscountType = $orderDiscountPercent !== null ? 'percent' : 'amount';
            $orderDiscountValue = $orderDiscountPercent ?? $orderDiscountAmount;
        }

        $invoiceAdjustmentDirection = ($data['invoice_adjustment_direction'] ?? null) === 'addition'
            ? 'addition'
            : (($data['invoice_adjustment_direction'] ?? null) === 'discount'
                ? 'discount'
                : (string) ($order->invoice_adjustment_direction ?? 'discount'));

        // Percent caps mirror the line ones: a discount percent
        // caps at 100, an addition percent at 1000.
        if ($orderDiscountPercent !== null
            && ((float) $orderDiscountPercent < 0 || (float) $orderDiscountPercent > ($invoiceAdjustmentDirection === 'addition' ? 1000 : 100))) {
            throw ValidationException::withMessages([
                'invoice_discount_value' => trans('sales.discount_percent_range'),
            ]);
        }

        $computed = $this->pricing->compute(
            $business,
            $customer,
            $pricingLines,
            $orderDiscountPercent,
            $orderDiscountAmount,
            $data['is_tax_inclusive'] ?? null,
            CarbonImmutable::today(),
            $actor,
            null,
            null,
            null,
            $invoiceAdjustmentDirection,
        );

        $approvalResult = $this->priceApprovals->verifyIfNeeded($business, $actor, $computed['violations'], $data['approval'] ?? null);

        return DB::transaction(function () use ($data, $actor, $business, $businessId, $order, $customer, $branchId, $salespersonId, $warehouseId, $computed, $resolved, $orderDiscountType, $orderDiscountValue, $approvalResult, $invoiceAdjustmentDirection): SalesOrder {
            $order->update([
                'branch_id' => $branchId,
                'customer_id' => $customer->getKey(),
                'salesperson_id' => $salespersonId,
                'warehouse_id' => $warehouseId,
                'discount_amount' => $computed['invoice_discount_total'],
                'delivery_date' => array_key_exists('delivery_date', $data)
                    ? (($data['delivery_date'] ?? null) !== null && $data['delivery_date'] !== '' ? (string) $data['delivery_date'] : null)
                    : $order->delivery_date?->toDateString(),
                'invoice_discount_type' => $orderDiscountType,
                'invoice_discount_value' => $orderDiscountValue,
                'invoice_adjustment_direction' => $invoiceAdjustmentDirection,
                'is_tax_inclusive' => (bool) ($data['is_tax_inclusive'] ?? $order->is_tax_inclusive),
                'subtotal_amount' => $computed['net_total'],
                'tax_amount' => $computed['tax_total'],
                'total_amount' => $computed['total'],
                'notes' => $data['notes'] ?? $order->notes,
            ]);

            $order->lines()->delete();

            foreach ($computed['lines'] as $index => $line) {
                $order->lines()->create([
                    'product_id' => $line['product_id'],
                    'variant_id' => $line['variant_id'],
                    'unit_id' => $line['unit_id'],
                    'unit_quantity' => $line['unit_quantity'],
                    'conversion_factor_snapshot' => $resolved[$index]['conversion_factor'],
                    'base_quantity' => $resolved[$index]['base_quantity'],
                    'unit_price' => $line['unit_price'],
                    'unit_price_override' => $line['unit_price_override'],
                    'discount_percent' => $line['discount_percent'],
                    'discount_type' => $line['discount_type'],
                    'adjustment_direction' => $line['adjustment_direction'],
                    'discount_amount' => $line['line_discount'],
                    'allocated_discount_amount' => $line['allocated_invoice_discount'],
                    'tax_amount' => $line['tax'],
                    'line_total' => $line['line_total'],
                    'is_tax_inclusive' => $line['is_tax_inclusive'],
                ]);
            }

            AuditLogger::record('sales.order_updated', $order, [
                'document_number' => $order->document_number,
                'total_amount' => $computed['total'],
            ], $actor, $businessId);

            if ($approvalResult !== null) {
                $this->approvals->recordOverride(
                    $business,
                    $actor,
                    $approvalResult[0],
                    $order,
                    PriceApprovalService::ACTION_PRICE_OVERRIDE,
                    (string) $order->total_amount,
                    $approvalResult[1],
                    'sales.approve_price',
                );
            }

            return $order->refresh();
        });
    }
}

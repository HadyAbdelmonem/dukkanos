<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Identity\Models\User;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\PurchaseOrderStatusService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Converts a purchase order into a DRAFT
 * purchase invoice (F7.2). One invoice
 * line per order line with a remaining
 * quantity (ordered − received), in the
 * order's unit, at the order's unit cost.
 * The remaining is a base quantity, so it
 * is divided by the line's factor
 * snapshot; when the division leaves a
 * dust above the remaining, the quantity
 * is floored to 3dp — an invoice never
 * receives more than the remaining. A
 * remainder smaller than one unit step
 * is skipped. The invoice is created
 * through the F7.1 create action (no
 * duplicated money logic); freight /
 * discount / tax stay at the invoice
 * defaults.
 */
final class ConvertPurchaseOrderAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseOrder $order */
        /** @var User $actor */
        [$business, $order, $actor] = $args;

        if (! $order->isConvertible()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.order_not_convertible'),
            ]);
        }

        if ($order->warehouse_id === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('purchasing.order_no_warehouse'),
            ]);
        }

        $statusService = app(PurchaseOrderStatusService::class);
        $remaining = $statusService->remainingByKey($order);

        $order->loadMissing('lines.unit', 'lines.product.productUnits.unit');

        $lines = [];

        foreach ($order->lines as $line) {
            $key = $line->product_id.':'.($line->variant_id ?? 0);
            $left = $remaining[$key] ?? BigDecimal::zero();

            if (! $left->isPositive()) {
                continue;
            }

            // The quantity is formatted to the
            // unit's precision, floored — an
            // invoice never receives more than
            // the remaining, and the resolver
            // refuses quantities with more
            // decimals than the unit allows.
            $factor = BigDecimal::of($line->conversion_factor_snapshot);
            $precision = $line->unit !== null ? (int) $line->unit->precision : 3;
            $unitQuantity = $left->dividedBy($factor, $precision, RoundingMode::Down);
            $unitId = $line->unit_id;
            $unitCost = BigDecimal::of($line->unit_cost);
            $quantityPrecision = $precision;

            // The remainder is smaller than one
            // step of the order's unit: fall
            // back to the product's base unit so
            // the goods can still be invoiced —
            // at the cost per BASE unit.
            if (! $unitQuantity->isPositive()) {
                $baseUnit = $line->product->productUnits
                    ->firstWhere('unit_role', ProductUnit::ROLE_BASE);

                if ($baseUnit === null) {
                    continue;
                }

                $quantityPrecision = $baseUnit->unit !== null ? (int) $baseUnit->unit->precision : 3;
                $unitQuantity = $left->toScale($quantityPrecision, RoundingMode::Down);
                $unitId = $baseUnit->unit_id;
                $unitCost = BigDecimal::of($line->unit_cost)->dividedBy($factor, 4, RoundingMode::HalfUp);

                if (! $unitQuantity->isPositive()) {
                    continue;
                }
            }

            $lines[] = [
                'product_id' => (int) $line->product_id,
                'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                'unit_id' => $unitId !== null ? (int) $unitId : null,
                'unit_quantity' => $unitQuantity->toScale($quantityPrecision)->__toString(),
                'unit_cost' => $unitCost->toScale(4)->__toString(),
                'discount_amount' => '0',
            ];
        }

        if ($lines === []) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.order_fully_invoiced'),
            ]);
        }

        /** @var PurchaseInvoice $invoice */
        $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
            'supplier_id' => (int) $order->supplier_id,
            'warehouse_id' => (int) $order->warehouse_id,
            'branch_id' => $order->branch_id !== null ? (int) $order->branch_id : null,
            'purchase_order_id' => (int) $order->getKey(),
            'currency' => $order->currency,
            'notes' => $order->notes,
            'lines' => $lines,
        ], $actor);

        return $invoice;
    }
}

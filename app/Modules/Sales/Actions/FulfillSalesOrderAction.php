<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ConsumeStockReservationAction;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Payments\Actions\AllocateUnappliedCreditAction;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderDeposit;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Fulfills part (or all) of a sales order
 * (F8.8). One transaction, four steps:
 * 1. create a DRAFT invoice from the
 *    fulfilled lines (re-priced from the
 *    current price list — the F8.1 rule —
 *    carrying the order's invoice-discount
 *    share for those lines, plan decision
 *    13);
 * 2. post it, with `payingNow` = the deposit
 *    amount to apply, so the F8.6 credit
 *    check judges the NET credit;
 * 3. allocate the deposits (oldest first)
 *    to the posted invoice — the settlement
 *    journal (Dr advances / Cr receivables)
 *    posts inside that action;
 * 4. consume the reservations for the
 *    fulfilled quantities and bump
 *    `fulfilled_quantity` per line.
 * The order becomes partially_fulfilled,
 * then fulfilled when every line is done.
 * Idempotent by key: a POSTED invoice
 * already carrying this key is returned
 * as-is; a DRAFT left by a failed attempt
 * is deleted and recreated (it never
 * moved money or stock).
 *
 * @param  array{warehouse_id?: int|null, idempotency_key?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{sales_order_line_id: int, unit_quantity: string, cable_roll_id?: int|null}>}  $data
 */
final class FulfillSalesOrderAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesOrder $order */
        /** @var array{warehouse_id?: int|null, idempotency_key?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{sales_order_line_id: int, unit_quantity: string, cable_roll_id?: int|null}>} $data */
        /** @var User $actor */
        [$business, $order, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $order->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'order' => trans('sales.order_foreign'),
            ]);
        }

        if (! $order->isFulfillable()) {
            throw ValidationException::withMessages([
                'order' => trans('sales.order_not_fulfillable'),
            ]);
        }

        $idempotencyKey = ($data['idempotency_key'] ?? null) !== null && $data['idempotency_key'] !== ''
            ? (string) $data['idempotency_key']
            : (string) Str::uuid();

        // Idempotent replay: a posted invoice
        // already carrying this key is the
        // fulfillment — return it untouched.
        $existing = SalesInvoice::query()
            ->where('business_id', $businessId)
            ->where('sales_order_id', $order->getKey())
            ->where('idempotency_key', $idempotencyKey)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $warehouseId = ($data['warehouse_id'] ?? null) !== null ? (int) $data['warehouse_id'] : $order->warehouse_id;

        if ($warehouseId === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('sales.fulfill_warehouse_required'),
            ]);
        }

        if (! Warehouse::query()->where('business_id', $businessId)->whereKey($warehouseId)->exists()) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('sales.warehouse_foreign'),
            ]);
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('sales.lines_empty'),
            ]);
        }

        $order->loadMissing('lines');

        $byId = $order->lines->keyBy('id');
        $seen = [];

        foreach ($data['lines'] as $requested) {
            $lineId = (int) $requested['sales_order_line_id'];

            if (isset($seen[$lineId])) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.fulfill_line_duplicate'),
                ]);
            }

            $seen[$lineId] = true;

            /** @var SalesOrderLine|null $line */
            $line = $byId->get($lineId);

            if ($line === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.fulfill_line_foreign'),
                ]);
            }

            $quantity = BigDecimal::of((string) $requested['unit_quantity']);

            if (! $quantity->isPositive()) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.fulfill_quantity_positive'),
                ]);
            }

            if ($quantity->compareTo(BigDecimal::of($line->remainingQuantity())) > 0) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.fulfill_quantity_above_remaining'),
                ]);
            }
        }

        return DB::transaction(function () use ($business, $businessId, $order, $data, $actor, $warehouseId, $idempotencyKey, $byId): SalesInvoice {
            // A draft left by a failed attempt
            // never moved money or stock — it
            // is deleted and recreated.
            SalesInvoice::query()
                ->where('business_id', $businessId)
                ->where('sales_order_id', $order->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->where('status', SalesInvoice::STATUS_DRAFT)
                ->delete();

            $discountShare = $this->discountShare($order, $data['lines'], $byId);

            $invoiceLines = [];

            foreach ($data['lines'] as $requested) {
                /** @var SalesOrderLine $line */
                $line = $byId->get((int) $requested['sales_order_line_id']);

                $invoiceLines[] = [
                    'product_id' => (int) $line->product_id,
                    'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                    'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                    'unit_quantity' => (string) BigDecimal::of((string) $requested['unit_quantity'])->toScale(3, RoundingMode::HalfUp),
                    'discount_percent' => (string) $line->discount_percent,
                    'adjustment_direction' => (string) ($line->adjustment_direction ?? 'discount'),
                    // The negotiated price survives fulfillment;
                    // the discount stays a percent here so a
                    // partial fulfillment discounts proportionally.
                    'unit_price_override' => $line->unit_price_override !== null ? (string) $line->unit_price_override : null,
                    'is_tax_inclusive' => (bool) $line->is_tax_inclusive,
                    'cable_roll_id' => ($requested['cable_roll_id'] ?? null) !== null ? (int) $requested['cable_roll_id'] : null,
                ];
            }

            /** @var SalesInvoice $invoice */
            $invoice = app(CreateSalesInvoiceAction::class)($business, [
                'customer_id' => (int) $order->customer_id,
                'warehouse_id' => $warehouseId,
                'branch_id' => $order->branch_id,
                'salesperson_id' => $order->salesperson_id,
                'sales_order_id' => (int) $order->getKey(),
                'idempotency_key' => $idempotencyKey,
                // The share is signed (negative = addition): carry
                // the direction and the unsigned magnitude.
                'invoice_discount_amount' => (string) $discountShare->abs()->toScale(4, RoundingMode::HalfUp),
                'invoice_adjustment_direction' => (string) ($order->invoice_adjustment_direction ?? 'discount'),
                'is_tax_inclusive' => (bool) $order->is_tax_inclusive,
                'notes' => __('sales.fulfillment_of_order', ['number' => $order->document_number]),
                'approval' => $data['approval'] ?? null,
                'lines' => $invoiceLines,
            ], $actor);

            $applyAmount = $this->depositAmountToApply($order, $invoice);

            /** @var SalesInvoice $posted */
            $posted = app(PostSalesInvoiceAction::class)(
                $business,
                $invoice,
                $idempotencyKey,
                $actor,
                null,
                (string) $applyAmount->toScale(4, RoundingMode::HalfUp),
            );

            $applied = $this->applyDeposits($business, $order, $posted, $applyAmount, $actor);

            $this->consumeReservations($business, $order, $data['lines'], $byId, $actor);

            $allFulfilled = true;

            foreach ($data['lines'] as $requested) {
                /** @var SalesOrderLine $line */
                $line = $byId->get((int) $requested['sales_order_line_id']);
                $fulfilled = BigDecimal::of($line->fulfilled_quantity)
                    ->plus(BigDecimal::of((string) $requested['unit_quantity']));

                $line->update([
                    'fulfilled_quantity' => (string) $fulfilled->toScale(3, RoundingMode::HalfUp),
                    'awaiting_arrival' => $fulfilled->compareTo(BigDecimal::of($line->unit_quantity)) < 0
                        ? (bool) $line->awaiting_arrival
                        : false,
                ]);
            }

            foreach ($order->lines()->get() as $line) {
                if (BigDecimal::of($line->fulfilled_quantity)->compareTo(BigDecimal::of($line->unit_quantity)) < 0) {
                    $allFulfilled = false;
                    break;
                }
            }

            $order->update([
                'status' => $allFulfilled ? SalesOrder::STATUS_FULFILLED : SalesOrder::STATUS_PARTIALLY_FULFILLED,
            ]);

            AuditLogger::record('sales.order_fulfilled', $order, [
                'document_number' => $order->document_number,
                'invoice_number' => $posted->document_number,
                'invoice_total' => (string) $posted->total_amount,
                'deposit_applied' => (string) $applied->toScale(4, RoundingMode::HalfUp),
            ], $actor, $businessId);

            return $posted->refresh();
        });
    }

    /**
     * The share of the order's invoice
     * discount this fulfillment carries
     * (plan decision 13): each fulfilled
     * line contributes its stored allocated
     * discount × (fulfilled / ordered);
     * the FINAL fulfillment takes the full
     * remainder (absorbing rounding).
     *
     * @param  list<array{sales_order_line_id: int, unit_quantity: string, cable_roll_id?: int|null}>  $requestedLines
     * @param  Collection<int, SalesOrderLine>  $byId
     */
    private function discountShare(SalesOrder $order, array $requestedLines, Collection $byId): BigDecimal
    {
        // Signed throughout: a discount is positive, an addition
        // negative, and the already-applied sum carries the same
        // sign, so the remainder keeps the order's direction.
        $remainingDiscount = BigDecimal::of($order->discount_amount)
            ->minus(BigDecimal::of($this->discountAlreadyApplied($order)));

        $final = true;

        foreach ($order->lines as $line) {
            $fulfilledAfter = BigDecimal::of($line->fulfilled_quantity);

            foreach ($requestedLines as $requested) {
                if ((int) $requested['sales_order_line_id'] === (int) $line->getKey()) {
                    $fulfilledAfter = $fulfilledAfter->plus(BigDecimal::of((string) $requested['unit_quantity']));
                }
            }

            if ($fulfilledAfter->compareTo(BigDecimal::of($line->unit_quantity)) < 0) {
                $final = false;
                break;
            }
        }

        if ($final) {
            return $remainingDiscount->toScale(4, RoundingMode::HalfUp);
        }

        $share = BigDecimal::zero();

        foreach ($requestedLines as $requested) {
            /** @var SalesOrderLine $line */
            $line = $byId->get((int) $requested['sales_order_line_id']);
            $fraction = BigDecimal::of((string) $requested['unit_quantity'])
                ->dividedBy(BigDecimal::of($line->unit_quantity), 8, RoundingMode::HalfUp);

            $share = $share->plus(BigDecimal::of($line->allocated_discount_amount)->multipliedBy($fraction));
        }

        $share = $share->toScale(4, RoundingMode::HalfUp);

        // Cap the share's magnitude at the remainder, whichever
        // direction the adjustment runs.
        return $share->abs()->compareTo($remainingDiscount->abs()) > 0 ? $remainingDiscount : $share;
    }

    /** The discount already carried by earlier fulfillment invoices. */
    private function discountAlreadyApplied(SalesOrder $order): string
    {
        return (string) SalesInvoice::query()
            ->where('business_id', (int) $order->business_id)
            ->where('sales_order_id', $order->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->sum('discount_amount');
    }

    /** min(total unapplied deposits, invoice total). */
    private function depositAmountToApply(SalesOrder $order, SalesInvoice $invoice): BigDecimal
    {
        $unapplied = BigDecimal::zero();

        foreach ($order->deposits()->with('payment')->get() as $deposit) {
            if ($deposit->status === SalesOrderDeposit::STATUS_ACTIVE) {
                $unapplied = $unapplied->plus(BigDecimal::of($deposit->payment->unappliedAmount()));
            }
        }

        $total = BigDecimal::of($invoice->total_amount);

        return $unapplied->compareTo($total) > 0 ? $total : $unapplied;
    }

    /**
     * Allocates the deposit(s) to the posted
     * invoice, oldest first, and tracks the
     * applied amounts on the link rows.
     */
    private function applyDeposits(Business $business, SalesOrder $order, SalesInvoice $invoice, BigDecimal $applyAmount, User $actor): BigDecimal
    {
        $remaining = $applyAmount;
        $applied = BigDecimal::zero();

        if (! $remaining->isPositive()) {
            return $applied;
        }

        foreach ($order->deposits()->with('payment')->orderBy('id')->get() as $deposit) {
            if (! $remaining->isPositive()) {
                break;
            }

            if ($deposit->status !== 'active') {
                continue;
            }

            $unapplied = BigDecimal::of($deposit->payment->unappliedAmount());

            if (! $unapplied->isPositive()) {
                continue;
            }

            $amount = $unapplied->compareTo($remaining) > 0 ? $remaining : $unapplied;

            app(AllocateUnappliedCreditAction::class)($business, $deposit->payment, [
                [
                    'allocatable_type' => 'sales_invoice',
                    'allocatable_id' => (int) $invoice->getKey(),
                    'allocated_amount' => (string) $amount->toScale(4, RoundingMode::HalfUp),
                ],
            ], $actor);

            $deposit->update([
                'applied_amount' => (string) BigDecimal::of($deposit->applied_amount)->plus($amount)->toScale(4, RoundingMode::HalfUp),
            ]);

            $deposit->update(['status' => $deposit->refresh()->deriveStatus()]);

            $remaining = $remaining->minus($amount);
            $applied = $applied->plus($amount);
        }

        return $applied;
    }

    /**
     * Consumes the order's reservations for
     * the fulfilled base quantities, oldest
     * first. A line fulfilled beyond what was
     * reserved (stock arrived after
     * confirmation) simply consumes what is
     * there — the rest was never reserved.
     *
     * @param  list<array{sales_order_line_id: int, unit_quantity: string, cable_roll_id?: int|null}>  $requestedLines
     * @param  Collection<int, SalesOrderLine>  $byId
     */
    private function consumeReservations(Business $business, SalesOrder $order, array $requestedLines, Collection $byId, User $actor): void
    {
        foreach ($requestedLines as $requested) {
            /** @var SalesOrderLine $line */
            $line = $byId->get((int) $requested['sales_order_line_id']);

            $baseFulfilled = BigDecimal::of((string) $requested['unit_quantity'])
                ->multipliedBy(BigDecimal::of($line->conversion_factor_snapshot))
                ->toScale(3, RoundingMode::HalfUp);

            if (! $baseFulfilled->isPositive()) {
                continue;
            }

            $reservations = StockReservation::query()
                ->where('business_id', (int) $business->getKey())
                ->where('source_type', 'sales_order')
                ->where('source_id', (int) $order->getKey())
                ->where('product_id', (int) $line->product_id)
                ->where('variant_id', $line->variant_id)
                ->where('status', StockReservation::STATUS_ACTIVE)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $remaining = $baseFulfilled;

            foreach ($reservations as $reservation) {
                if (! $remaining->isPositive()) {
                    break;
                }

                $left = BigDecimal::of($reservation->outstandingQuantity());

                if (! $left->isPositive()) {
                    continue;
                }

                $take = $left->compareTo($remaining) > 0 ? $remaining : $left;

                app(ConsumeStockReservationAction::class)($reservation, [
                    'quantity' => (string) $take->toScale(3, RoundingMode::HalfUp),
                ], $actor);

                $remaining = $remaining->minus($take);
            }
        }
    }
}

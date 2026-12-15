<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Derives an order's received status and
 * remainders (F7.2 + F7.3). An order line
 * has TWO independent tracks per key
 * (product + variant):
 *
 * - received = Σ base quantities of the
 *   POSTED receipt lines of the order
 *   (standalone receipts AND the
 *   auto-receipts created by invoice
 *   postings — every posted invoice has
 *   one, with lines);
 * - invoiced = Σ base quantities of the
 *   POSTED invoice lines of the order.
 *
 * The status follows the received track;
 * the invoice conversion follows the
 * invoiced track; receipt creation follows
 * the received track. Draft receipts and
 * draft invoices do not count.
 */
final class PurchaseOrderStatusService
{
    public function refresh(PurchaseOrder $order): PurchaseOrder
    {
        if (in_array($order->status, [
            PurchaseOrder::STATUS_DRAFT,
            PurchaseOrder::STATUS_PENDING_APPROVAL,
            PurchaseOrder::STATUS_CLOSED,
            PurchaseOrder::STATUS_CANCELLED,
        ], true)) {
            return $order->fresh();
        }

        $order->loadMissing('lines');

        $received = $this->receivedByKey($order);

        $anyReceived = false;
        $allReceived = true;

        foreach ($order->lines as $line) {
            $key = $line->product_id.':'.($line->variant_id ?? 0);
            $got = $received[$key] ?? BigDecimal::zero();
            $ordered = BigDecimal::of($line->base_quantity);

            if ($got->isPositive()) {
                $anyReceived = true;
            }

            if ($got->compareTo($ordered) < 0) {
                $allReceived = false;
            }
        }

        $status = $allReceived && $order->lines->isNotEmpty()
            ? PurchaseOrder::STATUS_RECEIVED
            : ($anyReceived ? PurchaseOrder::STATUS_PARTIALLY_RECEIVED : PurchaseOrder::STATUS_APPROVED);

        if ($status !== $order->status) {
            $order->update(['status' => $status]);
        }

        return $order->fresh();
    }

    /**
     * The remaining base quantity per order
     * line key to INVOICE (ordered − invoiced).
     * Used by the conversion action.
     *
     * @return array<string, BigDecimal>
     */
    public function remainingByKey(PurchaseOrder $order): array
    {
        $order->loadMissing('lines');

        $invoiced = $this->invoicedByKey($order);

        $remaining = [];

        foreach ($order->lines as $line) {
            $key = $line->product_id.':'.($line->variant_id ?? 0);
            $got = $invoiced[$key] ?? BigDecimal::zero();
            $left = BigDecimal::of($line->base_quantity)->minus($got);
            $remaining[$key] = $left->isNegative() ? BigDecimal::zero() : $left;
        }

        return $remaining;
    }

    /**
     * The remaining base quantity per order
     * line key to RECEIVE (ordered − received).
     * Used by the receipt creation action.
     *
     * @return array<string, BigDecimal>
     */
    public function remainingToReceiveByKey(PurchaseOrder $order): array
    {
        $order->loadMissing('lines');

        $received = $this->receivedByKey($order);

        $remaining = [];

        foreach ($order->lines as $line) {
            $key = $line->product_id.':'.($line->variant_id ?? 0);
            $got = $received[$key] ?? BigDecimal::zero();
            $left = BigDecimal::of($line->base_quantity)->minus($got);
            $remaining[$key] = $left->isNegative() ? BigDecimal::zero() : $left;
        }

        return $remaining;
    }

    /**
     * Received base quantity per key from the
     * POSTED receipt lines of the order.
     *
     * @return array<string, BigDecimal>
     */
    public function receivedByKey(PurchaseOrder $order): array
    {
        $received = [];

        // A receipt counts for the order
        // either directly (a standalone
        // receipt from the order) or through
        // its invoice (the auto-receipt
        // created by an invoice posting).
        $rows = DB::table('purchase_receipt_lines')
            ->join('purchase_receipts', 'purchase_receipts.id', '=', 'purchase_receipt_lines.purchase_receipt_id')
            ->leftJoin('purchase_invoices', 'purchase_invoices.id', '=', 'purchase_receipts.purchase_invoice_id')
            ->where('purchase_receipts.status', PurchaseReceipt::STATUS_POSTED)
            ->where(function ($query) use ($order): void {
                $query->where('purchase_receipts.purchase_order_id', $order->getKey())
                    ->orWhere('purchase_invoices.purchase_order_id', $order->getKey());
            })
            ->selectRaw('purchase_receipt_lines.product_id, purchase_receipt_lines.variant_id, SUM(purchase_receipt_lines.base_quantity) as received_qty')
            ->groupBy('purchase_receipt_lines.product_id', 'purchase_receipt_lines.variant_id')
            ->get();

        foreach ($rows as $row) {
            $received[$row->product_id.':'.($row->variant_id ?? 0)] = BigDecimal::of((string) $row->received_qty);
        }

        return $received;
    }

    /**
     * Received-but-not-yet-invoiced base
     * quantity per key: the goods a standalone
     * receipt already put in stock that no
     * posted invoice covers yet. This is what
     * an invoice posting subtracts from its
     * lines — an auto-receipt's quantities are
     * already invoiced by their own invoice,
     * so they must NOT be subtracted again
     * (that double-counted and left the order
     * partially_received in the F7.2 flow).
     *
     * @return array<string, BigDecimal>
     */
    public function unInvoicedReceivedByKey(PurchaseOrder $order): array
    {
        $received = $this->receivedByKey($order);
        $invoiced = $this->invoicedByKey($order);

        $unInvoiced = [];

        foreach ($received as $key => $quantity) {
            $left = $quantity->minus($invoiced[$key] ?? BigDecimal::zero());

            if ($left->isPositive()) {
                $unInvoiced[$key] = $left;
            }
        }

        return $unInvoiced;
    }

    /**
     * Invoiced base quantity per key from the
     * POSTED invoice lines of the order.
     *
     * @return array<string, BigDecimal>
     */
    public function invoicedByKey(PurchaseOrder $order): array
    {
        $invoiced = [];

        $rows = DB::table('purchase_invoice_lines')
            ->join('purchase_invoices', 'purchase_invoices.id', '=', 'purchase_invoice_lines.purchase_invoice_id')
            ->where('purchase_invoices.purchase_order_id', $order->getKey())
            ->where('purchase_invoices.status', PurchaseInvoice::STATUS_POSTED)
            ->selectRaw('purchase_invoice_lines.product_id, purchase_invoice_lines.variant_id, SUM(purchase_invoice_lines.base_quantity) as invoiced_qty')
            ->groupBy('purchase_invoice_lines.product_id', 'purchase_invoice_lines.variant_id')
            ->get();

        foreach ($rows as $row) {
            $invoiced[$row->product_id.':'.($row->variant_id ?? 0)] = BigDecimal::of((string) $row->invoiced_qty);
        }

        return $invoiced;
    }
}

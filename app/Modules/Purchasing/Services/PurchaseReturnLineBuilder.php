<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Builds the computed lines of a purchase
 * return (F7.5), shared by the create and
 * update actions. The client sends the
 * quantities only — the cost, the tax and
 * the returnable cap all come from the
 * server.
 *
 * Linked: each line names an invoice line.
 * The cost is that line's `cost_snapshot`
 * (the goods leave at the cost they
 * entered at); the tax is that line's
 * `tax_amount` pro-rata by quantity.
 * The returnable quantity per key is the
 * received quantity (the F7.3 derivation)
 * minus what earlier POSTED returns
 * already returned for the key.
 *
 * No-invoice: the cost is the current
 * average cost in the warehouse, the tax
 * is zero, and the cap is the on-hand
 * balance (the movement writer's
 * negative-stock rule is the backstop).
 *
 * @param  list<array{purchase_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>  $lines
 * @return array{lines: list<array{product_id: int, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor_snapshot: string, base_quantity: string, cost_snapshot: string, tax_amount: string, tax_class: string|null, line_total: string, purchase_invoice_line_id: int|null}>, total: string}
 */
final class PurchaseReturnLineBuilder
{
    public function __construct(
        private readonly PurchaseInvoiceLineResolver $resolver,
    ) {}

    /**
     * @param  list<array{purchase_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>  $lines
     * @return array{lines: list<array{product_id: int, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor_snapshot: string, base_quantity: string, cost_snapshot: string, tax_amount: string, tax_class: string|null, line_total: string, purchase_invoice_line_id: int|null}>, total: string}
     */
    public function build(Business $business, ?PurchaseInvoice $invoice, int $warehouseId, array $lines): array
    {
        $resolved = $this->resolver->resolve($business, array_map(
            fn (array $line): array => $line + ['unit_cost' => '0'],
            $lines,
        ));

        $returnable = $invoice !== null
            ? $this->returnableByKey($invoice)
            : [];

        $consumed = [];
        $built = [];
        $total = BigDecimal::zero();

        foreach ($resolved as $index => $line) {
            $input = $lines[$index];
            $key = $line['product']->getKey().':'.($line['variant_id'] ?? 0);
            $baseQuantity = BigDecimal::of($line['base_quantity']);

            if ($invoice !== null) {
                $invoiceLineId = $input['purchase_invoice_line_id'] ?? null;

                if ($invoiceLineId === null) {
                    throw ValidationException::withMessages([
                        'lines' => trans('purchasing.return_line_unlinked'),
                    ]);
                }

                $invoiceLine = PurchaseInvoiceLine::query()
                    ->where('purchase_invoice_id', $invoice->getKey())
                    ->find($invoiceLineId);

                if ($invoiceLine === null
                    || (int) $invoiceLine->product_id !== (int) $line['product']->getKey()
                    || ($invoiceLine->variant_id ?? 0) !== ($line['variant_id'] ?? 0)
                ) {
                    throw ValidationException::withMessages([
                        'lines' => trans('purchasing.return_line_foreign'),
                    ]);
                }

                // The cap is the smaller of the
                // key's returnable pool and the
                // invoice line's own remainder (an
                // order can have several invoices
                // for the same key).
                $returnedForLine = BigDecimal::of((string) DB::table('purchase_return_lines')
                    ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_lines.purchase_return_id')
                    ->where('purchase_returns.status', 'posted')
                    ->where('purchase_return_lines.purchase_invoice_line_id', $invoiceLine->getKey())
                    ->sum('purchase_return_lines.base_quantity'));

                $lineLeft = BigDecimal::of($invoiceLine->base_quantity)->minus($returnedForLine);
                $left = ($returnable[$key] ?? BigDecimal::zero())
                    ->minus($consumed[$key] ?? BigDecimal::zero());

                if ($lineLeft->compareTo($left) < 0) {
                    $left = $lineLeft;
                }

                if ($baseQuantity->compareTo($left) > 0) {
                    throw ValidationException::withMessages([
                        'lines' => trans('purchasing.return_exceeds_received'),
                    ]);
                }

                $cost = BigDecimal::of($invoiceLine->cost_snapshot);
                $tax = BigDecimal::of($invoiceLine->tax_amount)
                    ->multipliedBy($baseQuantity)
                    ->dividedBy(BigDecimal::of($invoiceLine->base_quantity), 2, RoundingMode::HalfUp);
            } else {
                $balance = StockBalance::balanceFor(
                    (int) $business->getKey(), $warehouseId,
                    (int) $line['product']->getKey(), $line['variant_id'],
                );

                $left = BigDecimal::of($balance->on_hand)
                    ->minus($consumed[$key] ?? BigDecimal::zero());

                if ($baseQuantity->compareTo($left) > 0) {
                    throw ValidationException::withMessages([
                        'lines' => trans('purchasing.return_exceeds_stock'),
                    ]);
                }

                $invoiceLine = null;
                $invoiceLineId = null;
                $cost = BigDecimal::of($balance->average_cost);
                $tax = BigDecimal::zero();
            }

            $consumed[$key] = ($consumed[$key] ?? BigDecimal::zero())->plus($baseQuantity);

            $inventoryValue = $cost->multipliedBy($baseQuantity)->toScale(4, RoundingMode::HalfUp);
            $lineTotal = $inventoryValue->plus($tax)->toScale(4, RoundingMode::HalfUp);
            $total = $total->plus($lineTotal);

            $built[] = [
                'product_id' => $line['product']->getKey(),
                'variant_id' => $line['variant_id'],
                'unit_id' => $line['unit_id'],
                'unit_quantity' => $line['unit_quantity'],
                'conversion_factor_snapshot' => $line['conversion_factor'],
                'base_quantity' => $line['base_quantity'],
                'cost_snapshot' => $cost->toScale(4)->__toString(),
                'tax_amount' => $tax->toScale(2)->__toString(),
                'tax_class' => $invoiceLine === null || $invoiceLine->tax_class === null ? $line['product']->tax_class : $invoiceLine->tax_class,
                'line_total' => $lineTotal->__toString(),
                'purchase_invoice_line_id' => $invoiceLineId,
            ];
        }

        return ['lines' => $built, 'total' => $total->toScale(4)->__toString()];
    }

    /**
     * The returnable base quantity per key
     * for one invoice: the received quantity
     * minus what earlier POSTED returns
     * already returned for the key.
     *
     * @return array<string, BigDecimal>
     */
    public function returnableByKey(PurchaseInvoice $invoice): array
    {
        $received = [];

        // The invoice's own lines are the
        // received quantities when there is
        // no order; with an order, the posted
        // receipt lines are the truth.
        if ($invoice->purchase_order_id !== null) {
            $rows = DB::table('purchase_receipt_lines')
                ->join('purchase_receipts', 'purchase_receipts.id', '=', 'purchase_receipt_lines.purchase_receipt_id')
                ->leftJoin('purchase_invoices', 'purchase_invoices.id', '=', 'purchase_receipts.purchase_invoice_id')
                ->where('purchase_receipts.status', 'posted')
                ->where(function ($query) use ($invoice): void {
                    $query->where('purchase_receipts.purchase_order_id', $invoice->purchase_order_id)
                        ->orWhere('purchase_invoices.purchase_order_id', $invoice->purchase_order_id);
                })
                ->selectRaw('purchase_receipt_lines.product_id, purchase_receipt_lines.variant_id, SUM(purchase_receipt_lines.base_quantity) as received_qty')
                ->groupBy('purchase_receipt_lines.product_id', 'purchase_receipt_lines.variant_id')
                ->get();

            foreach ($rows as $row) {
                $received[$row->product_id.':'.($row->variant_id ?? 0)] = BigDecimal::of((string) $row->received_qty);
            }
        } else {
            foreach ($invoice->lines as $line) {
                $key = $line->product_id.':'.($line->variant_id ?? 0);
                $received[$key] = ($received[$key] ?? BigDecimal::zero())->plus(BigDecimal::of($line->base_quantity));
            }
        }

        $returned = [];

        $returnRows = DB::table('purchase_return_lines')
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_lines.purchase_return_id')
            ->where('purchase_returns.purchase_invoice_id', $invoice->getKey())
            ->where('purchase_returns.status', 'posted')
            ->selectRaw('purchase_return_lines.product_id, purchase_return_lines.variant_id, SUM(purchase_return_lines.base_quantity) as returned_qty')
            ->groupBy('purchase_return_lines.product_id', 'purchase_return_lines.variant_id')
            ->get();

        foreach ($returnRows as $row) {
            $returned[$row->product_id.':'.($row->variant_id ?? 0)] = BigDecimal::of((string) $row->returned_qty);
        }

        $returnable = [];

        foreach ($received as $key => $quantity) {
            $left = $quantity->minus($returned[$key] ?? BigDecimal::zero());
            $returnable[$key] = $left->isNegative() ? BigDecimal::zero() : $left;
        }

        return $returnable;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Builds the computed lines of a sales
 * return (F8.9), shared by the create and
 * update actions. The client sends the
 * quantities only — the value, the cost,
 * the tax and the returnable cap all come
 * from the server.
 *
 * Linked: each line names an invoice line.
 * The value is that line's `line_total`
 * pro-rata by base quantity (so the
 * allocated invoice discount reverses
 * with it); the tax is that line's
 * `tax_amount` pro-rata; the cost is that
 * line's `cost_snapshot` (the goods come
 * back at the cost they left at). The
 * returnable quantity per key is the sold
 * quantity minus what earlier POSTED
 * returns already returned for the key.
 * A line cut from a cable roll can only be
 * returned as damaged — cut cable cannot
 * come back.
 *
 * No-invoice: the value is the current
 * average cost in the return warehouse,
 * the tax is zero, and the cost is that
 * same average cost (E8.14: value at
 * current average cost).
 *
 * @param  list<array{sales_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>  $lines
 * @return array{lines: list<array{product_id: int, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor_snapshot: string, base_quantity: string, cost_snapshot: string, tax_amount: string, tax_class: string|null, line_total: string, value_amount: string, cost_amount: string, sales_invoice_line_id: int|null}>, total: string, subtotal: string, tax: string}
 */
final class SalesReturnLineBuilder
{
    public function __construct(
        private readonly SalesInvoiceLineResolver $resolver,
    ) {}

    /**
     * @param  list<array{sales_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>  $lines
     * @return array{lines: list<array{product_id: int, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor_snapshot: string, base_quantity: string, cost_snapshot: string, tax_amount: string, tax_class: string|null, line_total: string, value_amount: string, cost_amount: string, sales_invoice_line_id: int|null}>, total: string, subtotal: string, tax: string}
     */
    public function build(Business $business, ?SalesInvoice $invoice, int $warehouseId, string $disposition, array $lines): array
    {
        $resolved = $this->resolver->resolve($business, $lines, $warehouseId);

        $returnable = $invoice !== null
            ? $this->returnableByKey($invoice)
            : [];

        $consumed = [];
        $built = [];
        $total = BigDecimal::zero();
        $subtotal = BigDecimal::zero();
        $taxTotal = BigDecimal::zero();

        foreach ($resolved as $index => $line) {
            $input = $lines[$index];
            $key = $line['product']->getKey().':'.($line['variant_id'] ?? 0);
            $baseQuantity = BigDecimal::of($line['base_quantity']);

            if ($invoice !== null) {
                $invoiceLineId = $input['sales_invoice_line_id'] ?? null;

                if ($invoiceLineId === null) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.return_line_unlinked'),
                    ]);
                }

                $invoiceLine = SalesInvoiceLine::query()
                    ->where('sales_invoice_id', $invoice->getKey())
                    ->find($invoiceLineId);

                if ($invoiceLine === null
                    || (int) $invoiceLine->product_id !== (int) $line['product']->getKey()
                    || ($invoiceLine->variant_id ?? 0) !== ($line['variant_id'] ?? 0)
                ) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.return_line_foreign'),
                    ]);
                }

                if ($invoiceLine->cable_roll_id !== null
                    && $disposition !== SalesReturn::DISPOSITION_DAMAGED
                ) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.return_cable_damaged_only'),
                    ]);
                }

                // The cap is the smaller of the
                // key's returnable pool and the
                // invoice line's own remainder.
                $returnedForLine = BigDecimal::of((string) DB::table('sales_return_lines')
                    ->join('sales_returns', 'sales_returns.id', '=', 'sales_return_lines.sales_return_id')
                    ->where('sales_returns.status', 'posted')
                    ->where('sales_return_lines.sales_invoice_line_id', $invoiceLine->getKey())
                    ->sum('sales_return_lines.base_quantity'));

                $lineLeft = BigDecimal::of($invoiceLine->base_quantity)->minus($returnedForLine);
                $left = ($returnable[$key] ?? BigDecimal::zero())
                    ->minus($consumed[$key] ?? BigDecimal::zero());

                if ($lineLeft->compareTo($left) < 0) {
                    $left = $lineLeft;
                }

                if ($baseQuantity->compareTo($left) > 0) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.return_exceeds_sold'),
                    ]);
                }

                $cost = BigDecimal::of($invoiceLine->cost_snapshot);
                $lineValue = BigDecimal::of($invoiceLine->line_total)
                    ->multipliedBy($baseQuantity)
                    ->dividedBy(BigDecimal::of($invoiceLine->base_quantity), 2, RoundingMode::HalfUp);
                $tax = BigDecimal::of($invoiceLine->tax_amount)
                    ->multipliedBy($baseQuantity)
                    ->dividedBy(BigDecimal::of($invoiceLine->base_quantity), 2, RoundingMode::HalfUp);
            } else {
                $balance = StockBalance::balanceFor(
                    (int) $business->getKey(), $warehouseId,
                    (int) $line['product']->getKey(), $line['variant_id'],
                );

                $invoiceLine = null;
                $invoiceLineId = null;
                $cost = BigDecimal::of($balance->average_cost);
                $lineValue = $cost->multipliedBy($baseQuantity)->toScale(4, RoundingMode::HalfUp);
                $tax = BigDecimal::zero();
            }

            $consumed[$key] = ($consumed[$key] ?? BigDecimal::zero())->plus($baseQuantity);

            $lineTotal = $lineValue->toScale(2, RoundingMode::HalfUp);
            $taxScaled = $tax->toScale(2, RoundingMode::HalfUp);
            $total = $total->plus($lineTotal);
            $subtotal = $subtotal->plus($lineTotal->minus($taxScaled));
            $taxTotal = $taxTotal->plus($taxScaled);

            $built[] = [
                'product_id' => $line['product']->getKey(),
                'variant_id' => $line['variant_id'],
                'unit_id' => $line['unit_id'],
                'unit_quantity' => $line['unit_quantity'],
                'conversion_factor_snapshot' => $line['conversion_factor'],
                'base_quantity' => $line['base_quantity'],
                'cost_snapshot' => $cost->toScale(4)->__toString(),
                'tax_amount' => $taxScaled->__toString(),
                'tax_class' => $invoiceLine === null || $invoiceLine->tax_class === null ? $line['product']->tax_class : $invoiceLine->tax_class,
                'line_total' => $lineTotal->__toString(),
                // The net value is the line total
                // less the reversed tax; the cost
                // is the per-base-unit snapshot
                // times the base quantity.
                'value_amount' => $lineTotal->minus($taxScaled)->toScale(4)->__toString(),
                'cost_amount' => $cost->multipliedBy($baseQuantity)->toScale(4, RoundingMode::HalfUp)->__toString(),
                'sales_invoice_line_id' => $invoiceLineId,
            ];
        }

        return [
            'lines' => $built,
            'total' => $total->toScale(2, RoundingMode::HalfUp)->__toString(),
            'subtotal' => $subtotal->toScale(2, RoundingMode::HalfUp)->__toString(),
            'tax' => $taxTotal->toScale(2, RoundingMode::HalfUp)->__toString(),
        ];
    }

    /**
     * The returnable base quantity per key
     * for one invoice: the sold quantity
     * minus what earlier POSTED returns
     * already returned for the key.
     *
     * @return array<string, BigDecimal>
     */
    public function returnableByKey(SalesInvoice $invoice): array
    {
        $sold = [];

        foreach ($invoice->lines as $line) {
            $key = $line->product_id.':'.($line->variant_id ?? 0);
            $sold[$key] = ($sold[$key] ?? BigDecimal::zero())->plus(BigDecimal::of($line->base_quantity));
        }

        $returned = [];

        $returnRows = DB::table('sales_return_lines')
            ->join('sales_returns', 'sales_returns.id', '=', 'sales_return_lines.sales_return_id')
            ->where('sales_returns.sales_invoice_id', $invoice->getKey())
            ->where('sales_returns.status', 'posted')
            ->selectRaw('sales_return_lines.product_id, sales_return_lines.variant_id, SUM(sales_return_lines.base_quantity) as returned_qty')
            ->groupBy('sales_return_lines.product_id', 'sales_return_lines.variant_id')
            ->get();

        foreach ($returnRows as $row) {
            $returned[$row->product_id.':'.($row->variant_id ?? 0)] = BigDecimal::of((string) $row->returned_qty);
        }

        $returnable = [];

        foreach ($sold as $key => $quantity) {
            $left = $quantity->minus($returned[$key] ?? BigDecimal::zero());
            $returnable[$key] = $left->isNegative() ? BigDecimal::zero() : $left;
        }

        return $returnable;
    }
}

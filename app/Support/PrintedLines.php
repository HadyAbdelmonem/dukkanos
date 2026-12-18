<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Printed-document arithmetic (18 Dec 2026).
 *
 * The totals block stacks down the page and always reads the same way:
 *
 *   إجمالي الأصناف   the items themselves (sum of the printed line totals)
 *   خصم ...          only when the document carries a discount
 *   زيادة ...        only when the document carries an increase
 *   ض.ق.م ...        only when the document carries VAT
 *   الإجمالي المستحق the total
 *
 * The line rows print the price the shop entered times the quantity, less
 * any discount written on the line itself, so quantity x unit price = line
 * total and the line totals reach the items total. The document-level
 * discount or increase is then applied on the page, which is why it is
 * read off the header and not baked into the line prices.
 *
 * When the document's prices include VAT, the tax is already inside the
 * line prices, so the VAT row is the part included («منها») and does not
 * change the total.
 */
final class PrintedLines
{
    /**
     * @param  iterable<object>  $lines  lines with unit_quantity, unit_price/unit_cost, tax_amount, discount_amount
     * @param  object|null  $document  header: is_tax_inclusive, discount_amount, invoice_discount_type, invoice_discount_value, invoice_adjustment_direction
     * @return array{rows: array<int, array{unit: float, total: float}>, items_total: float, discount: array{amount: float, rate: float|null}, addition: array{amount: float, rate: float|null}, tax: float, tax_rate: float|null, tax_included: bool, grand: float}
     */
    public static function build(iterable $lines, ?object $document = null): array
    {
        $inclusive = (bool) ($document->is_tax_inclusive ?? false);

        $rows = [];
        $items = 0.0;
        $tax = 0.0;

        foreach ($lines as $line) {
            $qty = round((float) ($line->unit_quantity ?? 0), 4);
            // Sales and purchase lines carry the entered price; a sales
            // return line carries only its value, so the price comes from
            // the value over the quantity.
            $price = $line->unit_price ?? $line->unit_cost ?? null;
            if ($price === null) {
                $value = (float) ($line->value_amount ?? 0);
                $price = $qty > 0 ? $value / $qty : $value;
            }
            $unit = round((float) $price, 2);
            $lineDiscount = round(abs((float) ($line->discount_amount ?? 0)), 2);
            $lineTax = round((float) ($line->tax_amount ?? 0), 2);

            $total = round($qty * $unit - $lineDiscount, 2);

            $rows[] = ['unit' => $unit, 'total' => $total];
            $items = round($items + $total, 2);
            $tax = round($tax + $lineTax, 2);
        }

        $amount = round(abs((float) ($document->discount_amount ?? 0)), 2);
        $type = (string) ($document->invoice_discount_type ?? $document->discount_type ?? '');
        $value = $document->invoice_discount_value ?? $document->discount_value ?? null;
        $rate = ($type === 'percent' && $value !== null && (float) $value > 0)
            ? round((float) $value, 4)
            : null;
        $isAddition = (string) ($document->invoice_adjustment_direction ?? 'discount') === 'addition';

        $discount = $isAddition ? 0.0 : $amount;
        $addition = $isAddition ? $amount : 0.0;

        $grand = round($items - $discount + $addition + ($inclusive ? 0.0 : $tax), 2);
        $netBase = round($grand - $tax, 2);

        return [
            'rows' => $rows,
            'items_total' => $items,
            'discount' => ['amount' => $discount, 'rate' => $discount > 0 ? $rate : null],
            'addition' => ['amount' => $addition, 'rate' => $addition > 0 ? $rate : null],
            'tax' => $tax,
            'tax_rate' => ($tax > 0 && $netBase > 0) ? round($tax / $netBase * 100, 1) : null,
            'tax_included' => $inclusive,
            'grand' => $grand,
        ];
    }
}

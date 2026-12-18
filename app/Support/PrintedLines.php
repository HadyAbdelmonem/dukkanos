<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Printed-document arithmetic (18 Dec 2026).
 *
 * The page has to add up for the reader: quantity x unit price must equal
 * the printed line total, the line totals must reach the grand total once
 * the discount, the increase and the VAT row are applied, and the grand
 * total must be the amount the document actually records.
 *
 * Which figures the rows show follows the document's own tax flag:
 *
 *  - prices exclude VAT (the usual case): the line rows show the net
 *    price, and the VAT row is added on top of them.
 *  - prices include VAT: the line rows show the price the customer pays,
 *    and the VAT row is the part already inside it («منها»).
 *
 * A row appears only when the document carries that component: no row of
 * zeros. The discount and the increase are read from the document header
 * (invoice_discount_type tells a percentage from a fixed amount, and
 * invoice_adjustment_direction tells a discount from an increase).
 */
final class PrintedLines
{
    /**
     * @param  iterable<object>  $lines  lines with unit_quantity, line_total, tax_amount
     * @param  object|null  $document  header: is_tax_inclusive, discount_amount, invoice_discount_type, invoice_discount_value, invoice_adjustment_direction
     * @return array{rows: array<int, array{unit: float, total: float}>, lines_total: float, discount: array{amount: float, rate: float|null}, addition: array{amount: float, rate: float|null}, tax: float, tax_rate: float|null, tax_included: bool, grand: float}
     */
    public static function build(iterable $lines, ?object $document = null): array
    {
        $inclusive = (bool) ($document->is_tax_inclusive ?? false);

        $rows = [];
        $sum = 0.0;
        $tax = 0.0;

        foreach ($lines as $line) {
            $qty = round((float) ($line->unit_quantity ?? 0), 4);
            $withTax = round((float) ($line->line_total ?? 0), 2);
            $lineTax = round((float) ($line->tax_amount ?? 0), 2);

            // The stored line total includes the tax. When the prices on
            // the document include VAT, that is the figure the reader
            // pays; otherwise the net figure is the one on the page.
            $total = $inclusive ? $withTax : round($withTax - $lineTax, 2);
            $unit = $qty > 0 ? round($total / $qty, 2) : $total;

            $rows[] = ['unit' => $unit, 'total' => $total];
            $sum = round($sum + $total, 2);
            $tax = round($tax + $lineTax, 2);
        }

        $amount = round(abs((float) ($document->discount_amount ?? 0)), 2);
        $type = (string) ($document->invoice_discount_type ?? $document->discount_type ?? '');
        $value = $document->invoice_discount_value ?? $document->discount_value ?? null;
        $rate = ($type === 'percent' && $value !== null && (float) $value > 0)
            ? round((float) $value, 4)
            : null;
        $isAddition = (string) ($document->invoice_adjustment_direction ?? 'discount') === 'addition';

        $netBase = $inclusive ? round($sum - $tax, 2) : $sum;

        return [
            'rows' => $rows,
            'lines_total' => $sum,
            'discount' => $isAddition ? ['amount' => 0.0, 'rate' => null] : ['amount' => $amount, 'rate' => $rate],
            'addition' => $isAddition ? ['amount' => $amount, 'rate' => $rate] : ['amount' => 0.0, 'rate' => null],
            'tax' => $tax,
            'tax_rate' => ($tax > 0 && $netBase > 0) ? round($tax / $netBase * 100, 1) : null,
            'tax_included' => $inclusive,
            'grand' => $inclusive ? $sum : round($sum + $tax, 2),
        ];
    }
}

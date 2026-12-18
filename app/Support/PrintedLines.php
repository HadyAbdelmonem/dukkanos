<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Printed-document arithmetic (18 Dec 2026).
 *
 * Every printed document has to add up for the reader: quantity x unit
 * price must equal the line total on the page, the line totals must sum
 * to the sub-total, the sub-total minus the discount plus the VAT row
 * must reach the grand total, and the grand total must be the amount the
 * invoice actually records.
 *
 * The page always shows net prices and always shows the VAT row (0.00 on
 * a document that carries no VAT), so:
 *
 *   grand = sum(line totals) + VAT
 *
 * The stored rows carry a tax-inclusive line total and a tax amount, so
 * the net figure the page prints is line_total - tax_amount.
 */
final class PrintedLines
{
    /**
     * @param  iterable<object>  $lines
     * @return array{rows: array<int, array{unit: float, total: float}>, gross: float, discount: float, tax: float, grand: float}
     */
    public static function build(iterable $lines, float $discount = 0.0): array
    {
        $rows = [];
        $sum = 0.0;
        $tax = 0.0;

        foreach ($lines as $line) {
            $qty = round((float) ($line->unit_quantity ?? 0), 4);
            $inclusive = round((float) ($line->line_total ?? 0), 2);
            $lineTax = round((float) ($line->tax_amount ?? 0), 2);

            $shown = round($inclusive - $lineTax, 2);
            $unit = $qty > 0 ? round($shown / $qty, 2) : $shown;

            // Quantity x unit price has to land on the printed line total,
            // so the line total follows the rounded unit price whenever the
            // division leaves a fraction of a piastre.
            $total = $qty > 0 ? round($unit * $qty, 2) : $shown;

            $rows[] = ['unit' => $unit, 'total' => $total];
            $sum = round($sum + $total, 2);
            $tax = round($tax + $lineTax, 2);
        }

        $discount = round($discount, 2);

        return [
            'rows' => $rows,
            'gross' => round($sum + $discount, 2),
            'discount' => $discount,
            'tax' => $tax,
            'grand' => round($sum + $tax, 2),
        ];
    }
}

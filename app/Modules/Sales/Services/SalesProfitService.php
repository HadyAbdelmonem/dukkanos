<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\SalesReturnLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Profit visibility (F8.11). Per-line and
 * per-invoice profit from the line's cost
 * snapshot — the cost the sale was posted
 * at, never the current average cost, so
 * the number never moves after posting.
 *
 * - Per line: net revenue = line_total −
 *   tax_amount (the line total includes tax
 *   and the allocated invoice discount);
 *   cost = cost_snapshot × base_quantity;
 *   profit = net − cost.
 * - Per invoice: Σ line profits, NET of the
 *   posted returns linked to the invoice
 *   (a return already reversed part of the
 *   revenue AND the cost: subtract
 *   value_amount − cost_amount per return
 *   line). Returns applied TO this invoice
 *   from another invoice do not touch its
 *   profit.
 * - Posted only: drafts carry a zero cost
 *   snapshot (snapshotted at posting) and
 *   cancelled invoices' sale is reversed,
 *   so both return null — no profit, rather
 *   than a wrong one.
 */
final class SalesProfitService
{
    /**
     * @return array{lines: array<int, array{net_revenue: string, cost: string, profit: string}>, net_revenue: string, cost: string, profit: string, margin_percent: string|null}|null
     */
    public function forInvoice(Business $business, SalesInvoice $invoice): ?array
    {
        if (! $invoice->isPosted()) {
            return null;
        }

        $lines = $invoice->lines()->get(['id', 'line_total', 'tax_amount', 'cost_snapshot', 'base_quantity']);

        $returnLines = $this->postedReturnLinesFor($business, [(int) $invoice->getKey()]);

        return $this->compute((int) $invoice->getKey(), $lines, $returnLines);
    }

    /**
     * The batched list path: lines and linked
     * posted returns in two whereIn queries,
     * never N+1. Drafts and cancelled
     * invoices map to null.
     *
     * @param  Collection<int, SalesInvoice>  $invoices
     * @return array<int, array{net_revenue: string, cost: string, profit: string, margin_percent: string|null}|null>
     */
    public function forInvoices(Business $business, Collection $invoices): array
    {
        $posted = $invoices->filter(fn (SalesInvoice $invoice): bool => $invoice->isPosted());

        if ($posted->isEmpty()) {
            return $invoices->mapWithKeys(fn (SalesInvoice $invoice): array => [(int) $invoice->getKey() => null])->all();
        }

        $ids = $posted->map(fn (SalesInvoice $invoice): int => (int) $invoice->getKey())->all();

        $linesByInvoice = SalesInvoiceLine::query()
            ->whereIn('sales_invoice_id', $ids)
            ->get(['id', 'sales_invoice_id', 'line_total', 'tax_amount', 'cost_snapshot', 'base_quantity'])
            ->groupBy('sales_invoice_id');

        $returnLines = $this->postedReturnLinesFor($business, $ids);

        $result = [];

        foreach ($invoices as $invoice) {
            $id = (int) $invoice->getKey();

            if (! $invoice->isPosted()) {
                $result[$id] = null;

                continue;
            }

            $computed = $this->compute($id, $linesByInvoice->get($id, collect()), $returnLines);
            unset($computed['lines']);
            $result[$id] = $computed;
        }

        return $result;
    }

    /**
     * @param  Collection<int, mixed>  $lines
     * @param  Collection<int|string, Collection<int, SalesReturnLine>>  $returnLines
     * @return array{lines: array<int, array{net_revenue: string, cost: string, profit: string}>, net_revenue: string, cost: string, profit: string, margin_percent: string|null}
     */
    private function compute(int $invoiceId, Collection $lines, Collection $returnLines): array
    {
        $lineProfits = [];
        $netRevenue = BigDecimal::zero();
        $cost = BigDecimal::zero();

        foreach ($lines as $line) {
            $net = BigDecimal::of((string) $line->line_total)->minus(BigDecimal::of((string) $line->tax_amount));
            $lineCost = BigDecimal::of((string) $line->cost_snapshot)->multipliedBy(BigDecimal::of((string) $line->base_quantity));

            $lineProfits[(int) $line->id] = [
                'net_revenue' => (string) $net->toScale(4, RoundingMode::HalfUp),
                'cost' => (string) $lineCost->toScale(4, RoundingMode::HalfUp),
                'profit' => (string) $net->minus($lineCost)->toScale(4, RoundingMode::HalfUp),
            ];

            $netRevenue = $netRevenue->plus($net);
            $cost = $cost->plus($lineCost);
        }

        foreach ($returnLines->get($invoiceId, collect()) as $returnLine) {
            $netRevenue = $netRevenue->minus(BigDecimal::of((string) $returnLine->value_amount));
            $cost = $cost->minus(BigDecimal::of((string) $returnLine->cost_amount));
        }

        $profit = $netRevenue->minus($cost);

        return [
            'lines' => $lineProfits,
            'net_revenue' => (string) $netRevenue->toScale(4, RoundingMode::HalfUp),
            'cost' => (string) $cost->toScale(4, RoundingMode::HalfUp),
            'profit' => (string) $profit->toScale(4, RoundingMode::HalfUp),
            'margin_percent' => $netRevenue->isZero()
                ? null
                : (string) $profit->dividedBy($netRevenue, 2, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp),
        ];
    }

    /**
     * Posted return lines grouped by the
     * invoice they are linked to. Two
     * queries, no N+1: the returns carry
     * their invoice id, the lines are
     * grouped through that map (several
     * returns may link to one invoice).
     *
     * @param  list<int>  $invoiceIds
     * @return Collection<int|string, Collection<int, SalesReturnLine>>
     */
    private function postedReturnLinesFor(Business $business, array $invoiceIds): Collection
    {
        $returnIdToInvoice = SalesReturn::query()
            ->where('business_id', (int) $business->getKey())
            ->where('status', SalesReturn::STATUS_POSTED)
            ->whereIn('sales_invoice_id', $invoiceIds)
            ->pluck('sales_invoice_id', 'id');

        if ($returnIdToInvoice->isEmpty()) {
            return collect();
        }

        return SalesReturnLine::query()
            ->whereIn('sales_return_id', $returnIdToInvoice->keys()->all())
            ->get(['sales_return_id', 'value_amount', 'cost_amount'])
            ->groupBy(fn ($line): int => (int) $returnIdToInvoice[(int) $line->sales_return_id])
            ->toBase()
            ->map(fn (Collection $lines): Collection => $lines->toBase());
    }
}

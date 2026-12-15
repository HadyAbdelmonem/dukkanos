<?php

declare(strict_types=1);

namespace App\Modules\Projects\Services;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectBoqLine;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Progressive BOQ fulfillment (F15.2 D4): per BOQ line, the
 * ordered quantity (in base units) against what the POSTED
 * sales invoices of the project delivered, minus what the
 * POSTED sales returns took back. Remaining = ordered −
 * delivered; it may go negative on over-delivery (shown as
 * such, not clamped). Only posted invoices count — orders
 * reserve nothing and move no stock. A line with no product
 * can never be fulfilled by an invoice and is excluded from
 * the fulfillment totals.
 *
 * @phpstan-type LineProgress array{line: ProjectBoqLine, ordered: string, delivered: string, remaining: string, status: string}
 */
final class ProjectFulfillmentService
{
    /**
     * @return list<LineProgress>
     */
    public function lineProgress(Project $project): array
    {
        $deliveredByProduct = $this->deliveredByProduct($project);

        $rows = [];

        foreach ($project->boqLines as $line) {
            $ordered = $this->baseQuantity($line);
            $delivered = $line->product_id !== null
                ? ($deliveredByProduct[(int) $line->product_id] ?? BigDecimal::zero())
                : null;

            if ($delivered === null) {
                $rows[] = [
                    'line' => $line,
                    'ordered' => (string) $ordered->toScale(3, RoundingMode::HalfUp),
                    'delivered' => '0.000',
                    'remaining' => (string) $ordered->toScale(3, RoundingMode::HalfUp),
                    'status' => 'pending',
                ];

                continue;
            }

            $remaining = $ordered->minus($delivered);

            $rows[] = [
                'line' => $line,
                'ordered' => (string) $ordered->toScale(3, RoundingMode::HalfUp),
                'delivered' => (string) $delivered->toScale(3, RoundingMode::HalfUp),
                'remaining' => (string) $remaining->toScale(3, RoundingMode::HalfUp),
                'status' => $delivered->isZero()
                    ? 'pending'
                    : ($delivered->isLessThan($ordered) ? 'partial' : 'fulfilled'),
            ];
        }

        return $rows;
    }

    /**
     * @return array{ordered: string, delivered: string, remaining: string, fulfilled_lines: int, total_lines: int}
     */
    public function totals(Project $project): array
    {
        $ordered = BigDecimal::zero();
        $delivered = BigDecimal::zero();
        $fulfilled = 0;
        $counted = 0;

        foreach ($this->lineProgress($project) as $row) {
            if ($row['line']->product_id === null) {
                continue;
            }

            $counted++;
            $ordered = $ordered->plus($row['ordered']);
            $delivered = $delivered->plus($row['delivered']);

            if ($row['status'] === 'fulfilled') {
                $fulfilled++;
            }
        }

        return [
            'ordered' => (string) $ordered->toScale(3, RoundingMode::HalfUp),
            'delivered' => (string) $delivered->toScale(3, RoundingMode::HalfUp),
            'remaining' => (string) $ordered->minus($delivered)->toScale(3, RoundingMode::HalfUp),
            'fulfilled_lines' => $fulfilled,
            'total_lines' => $counted,
        ];
    }

    /**
     * The BOQ quantity in base units: quantity × the product's
     * conversion factor for the line's unit. No unit (or no
     * assigned factor) means the quantity is already in base
     * units — factor 1, never an invented conversion.
     */
    private function baseQuantity(ProjectBoqLine $line): BigDecimal
    {
        $quantity = BigDecimal::of((string) $line->quantity);

        if ($line->product_id === null || $line->unit_id === null) {
            return $quantity;
        }

        $factor = ProductUnit::query()
            ->where('product_id', (int) $line->product_id)
            ->where('unit_id', (int) $line->unit_id)
            ->value('conversion_factor');

        if ($factor === null) {
            return $quantity;
        }

        return $quantity->multipliedBy(BigDecimal::of((string) $factor));
    }

    /**
     * @return array<int, BigDecimal> product_id => delivered base quantity
     */
    private function deliveredByProduct(Project $project): array
    {
        $projectId = (int) $project->getKey();

        $invoiceIds = SalesInvoice::query()
            ->where('project_id', $projectId)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->pluck('id')
            ->all();

        $delivered = [];

        if ($invoiceIds !== []) {
            $rows = \DB::table('sales_invoice_lines')
                ->selectRaw('product_id, SUM(base_quantity) as qty')
                ->whereIn('sales_invoice_id', $invoiceIds)
                ->whereNotNull('product_id')
                ->groupBy('product_id')
                ->get();

            foreach ($rows as $row) {
                $delivered[(int) $row->product_id] = BigDecimal::of((string) $row->qty);
            }
        }

        $returnIds = SalesReturn::query()
            ->where('project_id', $projectId)
            ->where('status', SalesReturn::STATUS_POSTED)
            ->pluck('id')
            ->all();

        if ($returnIds !== []) {
            $rows = \DB::table('sales_return_lines')
                ->selectRaw('product_id, SUM(base_quantity) as qty')
                ->whereIn('sales_return_id', $returnIds)
                ->whereNotNull('product_id')
                ->groupBy('product_id')
                ->get();

            foreach ($rows as $row) {
                $productId = (int) $row->product_id;
                $returned = BigDecimal::of((string) $row->qty);
                $delivered[$productId] = ($delivered[$productId] ?? BigDecimal::zero())->minus($returned);
            }
        }

        return $delivered;
    }
}

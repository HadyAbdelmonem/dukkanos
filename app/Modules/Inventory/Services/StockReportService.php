<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The stock reports (F6.11): on hand
 * by warehouse/product, low/out of
 * stock, valuation, and count
 * variances. (Transfer status is the
 * existing F6.5 transfers index —
 * the reports page links to it
 * rather than duplicating it.)
 */
final class StockReportService
{
    /**
     * $warehouseIds, when given, is the caller's viewable-warehouse
     * scope (empty matches nothing); null keeps the legacy
     * unrestricted behaviour for internal callers.
     *
     * @param  list<int>|null  $warehouseIds
     * @return list<array{warehouse_id: int, warehouse: string, product_id: int, product: string, on_hand: string, reserved: string, available: string, average_cost: string, value: string}>
     */
    public function onHand(Business $business, ?int $warehouseId = null, ?array $warehouseIds = null): array
    {
        $scopeIds = $warehouseIds ?? ($warehouseId !== null ? [$warehouseId] : null);

        return StockBalance::query()
            ->where('business_id', $business->getKey())
            ->when($scopeIds !== null, fn ($query) => $query->whereIn('warehouse_id', $scopeIds))
            ->with(['warehouse', 'product'])
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->get()
            ->map(function (StockBalance $row): array {
                $onHand = BigDecimal::of($row->on_hand);
                $reserved = BigDecimal::of($row->reserved ?? '0.000');
                $average = BigDecimal::of($row->average_cost);

                return [
                    'warehouse_id' => (int) $row->warehouse_id,
                    'warehouse' => $row->warehouse !== null ? $row->warehouse->name : '',
                    'product_id' => (int) $row->product_id,
                    'product' => $row->product !== null ? $row->product->name_ar : '',
                    'on_hand' => (string) $onHand->toScale(3, RoundingMode::HalfUp),
                    'reserved' => (string) $reserved->toScale(3, RoundingMode::HalfUp),
                    'available' => (string) $onHand->minus($reserved)->toScale(3, RoundingMode::HalfUp),
                    'average_cost' => (string) $average->toScale(4, RoundingMode::HalfUp),
                    'value' => (string) $onHand->multipliedBy($average)->toScale(4, RoundingMode::HalfUp),
                ];
            })
            ->all();
    }

    /**
     * Low = available <= the product's
     * minimum_stock (when set); out =
     * available <= 0.
     *
     * @param  list<int>|null  $warehouseIds  viewable-warehouse scope, see onHand()
     * @return list<array{warehouse_id: int, warehouse: string, product_id: int, product: string, on_hand: string, reserved: string, available: string, minimum_stock: string|null, status: string}>
     */
    public function lowStock(Business $business, ?int $warehouseId = null, ?array $warehouseIds = null): array
    {
        $rows = $this->onHand($business, $warehouseId, $warehouseIds);

        // One query for every product's
        // minimum stock — Business has
        // no products() relation.
        $minimums = Product::query()
            ->where('business_id', $business->getKey())
            ->whereIn('id', collect($rows)->pluck('product_id')->all())
            ->pluck('minimum_stock', 'id');

        return collect($rows)
            ->map(function (array $row) use ($minimums): array {
                $minimum = $minimums->get($row['product_id']);

                return array_merge($row, [
                    'minimum_stock' => $minimum !== null
                        ? (string) BigDecimal::of($minimum)->toScale(3, RoundingMode::HalfUp)
                        : null,
                ]);
            })
            ->filter(function (array $row): bool {
                $available = BigDecimal::of($row['available']);

                if ($available->isLessThanOrEqualTo(BigDecimal::zero())) {
                    return true;
                }

                return $row['minimum_stock'] !== null
                    && $available->isLessThanOrEqualTo(BigDecimal::of($row['minimum_stock']));
            })
            ->map(function (array $row): array {
                $row['status'] = BigDecimal::of($row['available'])->isLessThanOrEqualTo(BigDecimal::zero())
                    ? 'out'
                    : 'low';

                return $row;
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<int>|null  $warehouseIds  viewable-warehouse scope, see onHand()
     * @return list<array{count_number: string, warehouse: string, status: string, variance_lines: int, gain: string, loss: string}>
     */
    public function countVariances(Business $business, ?int $warehouseId = null, ?array $warehouseIds = null): array
    {
        $scopeIds = $warehouseIds ?? ($warehouseId !== null ? [$warehouseId] : null);

        return StockCount::query()
            ->where('business_id', $business->getKey())
            ->when($scopeIds !== null, fn ($query) => $query->whereIn('warehouse_id', $scopeIds))
            ->where('status', StockCount::STATUS_APPLIED)
            ->with(['warehouse', 'lines'])
            ->orderBy('id')
            ->get()
            ->map(function (StockCount $count): array {
                $gain = BigDecimal::zero();
                $loss = BigDecimal::zero();
                $varianceLines = 0;

                foreach ($count->lines as $line) {
                    $variance = BigDecimal::of($line->variance);

                    if ($variance->isZero()) {
                        continue;
                    }

                    $varianceLines++;

                    if ($variance->isPositive()) {
                        $gain = $gain->plus($variance);
                    } else {
                        $loss = $loss->plus($variance->abs());
                    }
                }

                return [
                    'count_number' => $count->count_number,
                    'warehouse' => $count->warehouse !== null ? $count->warehouse->name : '',
                    'status' => $count->status,
                    'variance_lines' => $varianceLines,
                    'gain' => (string) $gain->toScale(3, RoundingMode::HalfUp),
                    'loss' => (string) $loss->toScale(3, RoundingMode::HalfUp),
                ];
            })
            ->filter(fn (array $row): bool => $row['variance_lines'] > 0)
            ->values()
            ->all();
    }
}

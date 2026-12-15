<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Models\StockBalance;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Inventory valuation (F6.7): the value
 * of the stock on hand, per key, at the
 * moving weighted average cost. This is
 * the seam F6.10 (reconciliation:
 * valuation == inventory GL) and F6.11
 * (reports) call. Money sums use
 * BigDecimal, never the collection
 * float sum.
 */
final class InventoryValuationService
{
    /**
     * $warehouseIds, when given, is the caller's viewable-warehouse
     * scope: rows AND the total are restricted to it (empty matches
     * nothing); null keeps the legacy unrestricted behaviour for
     * internal callers (e.g. GL reconciliation).
     *
     * @param  list<int>|null  $warehouseIds
     * @return array{rows: list<array{warehouse_id: int, product_id: int, variant_id: int|null, on_hand: string, average_cost: string, value: string}>, total: string}
     */
    public function valuation(Business $business, ?int $warehouseId = null, ?array $warehouseIds = null): array
    {
        $scopeIds = $warehouseIds ?? ($warehouseId !== null ? [$warehouseId] : null);

        $balances = StockBalance::query()
            ->where('business_id', $business->getKey())
            ->when($scopeIds !== null, fn ($query) => $query->whereIn('warehouse_id', $scopeIds))
            ->where('on_hand', '!=', '0.000')
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->get();

        $rows = [];
        $total = BigDecimal::zero();

        foreach ($balances as $balance) {
            $value = BigDecimal::of($balance->on_hand)
                ->multipliedBy(BigDecimal::of($balance->average_cost))
                ->toScale(4, RoundingMode::HalfUp);

            $total = $total->plus($value);

            $rows[] = [
                'warehouse_id' => (int) $balance->warehouse_id,
                'product_id' => (int) $balance->product_id,
                'variant_id' => $balance->variant_id !== null ? (int) $balance->variant_id : null,
                'on_hand' => (string) BigDecimal::of($balance->on_hand)->toScale(3, RoundingMode::HalfUp),
                'average_cost' => (string) BigDecimal::of($balance->average_cost)->toScale(4, RoundingMode::HalfUp),
                'value' => (string) $value,
            ];
        }

        return [
            'rows' => $rows,
            'total' => (string) $total->toScale(4, RoundingMode::HalfUp),
        ];
    }
}

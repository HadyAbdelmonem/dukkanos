<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockCount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Records the counted quantities of a
 * stock count (F6.6). A line counted twice
 * keeps the last value — one apply. A
 * counted quantity below zero is refused.
 * Counting is allowed only while the count
 * is in status `counting`.
 *
 * @param  array<int, string>  $counts
 */
final class CountStockCountAction extends Action
{
    protected function handle(mixed ...$args): StockCount
    {
        /** @var StockCount $count */
        /** @var array<int, string> $counts */
        /** @var User $actor */
        [$count, $counts, $actor] = $args;

        if ($count->status !== StockCount::STATUS_COUNTING) {
            throw ValidationException::withMessages([
                'status' => trans('stock.count_not_counting'),
            ]);
        }

        foreach ($counts as $lineId => $counted) {
            $line = $count->lines()->find($lineId);

            if ($line === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.count_line_foreign'),
                ]);
            }

            $quantity = BigDecimal::of($counted)->toScale(3, RoundingMode::HalfUp);

            if ($quantity->isNegative()) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.count_quantity_negative'),
                ]);
            }

            $line->update(['counted_quantity' => (string) $quantity]);
        }

        return $count->fresh();
    }
}

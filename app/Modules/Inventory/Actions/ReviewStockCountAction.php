<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockCount;
use Illuminate\Validation\ValidationException;

/**
 * Moves a stock count to variance review
 * (F6.6): every line must have a counted
 * quantity first. Status → reviewed.
 */
final class ReviewStockCountAction extends Action
{
    protected function handle(mixed ...$args): StockCount
    {
        /** @var StockCount $count */
        /** @var User $actor */
        [$count, $actor] = $args;

        if ($count->status !== StockCount::STATUS_COUNTING) {
            throw ValidationException::withMessages([
                'status' => trans('stock.count_not_counting'),
            ]);
        }

        if ($count->lines()->whereNull('counted_quantity')->exists()) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.count_lines_uncounted'),
            ]);
        }

        $count->update([
            'status' => StockCount::STATUS_REVIEWED,
            'reviewed_by' => $actor->getKey(),
        ]);

        return $count->fresh();
    }
}

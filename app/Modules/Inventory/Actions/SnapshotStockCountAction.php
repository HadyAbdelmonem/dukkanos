<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use Illuminate\Validation\ValidationException;

/**
 * Snapshots a stock count (F6.6): one line
 * per balance row of the warehouse with
 * on_hand ≠ 0, plus any product the user
 * adds by hand (a zero snapshot — found on
 * the shelf with no balance row). The
 * snapshot is immutable — later movements
 * do not change it. Status → counting.
 *
 * @param  list<array{product_id: int, variant_id?: int|null}>  $extraLines
 */
final class SnapshotStockCountAction extends Action
{
    protected function handle(mixed ...$args): StockCount
    {
        /** @var StockCount $count */
        /** @var list<array{product_id: int, variant_id?: int|null}> $extraLines */
        /** @var User $actor */
        [$count, $extraLines, $actor] = $args;

        if ($count->status !== StockCount::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => trans('stock.count_not_draft'),
            ]);
        }

        $balances = StockBalance::query()
            ->where('business_id', $count->business_id)
            ->where('warehouse_id', $count->warehouse_id)
            ->where('on_hand', '!=', '0.000')
            ->when($count->category_id !== null, fn ($query) => $query->whereHas('product', fn ($product) => $product->where('category_id', $count->category_id)))
            ->get();

        foreach ($balances as $balance) {
            $count->lines()->create([
                'product_id' => $balance->product_id,
                'variant_id' => $balance->variant_id,
                'snapshot_quantity' => $balance->on_hand,
            ]);
        }

        foreach ($extraLines as $extra) {
            $exists = $count->lines()
                ->where('product_id', $extra['product_id'])
                ->where('variant_id', $extra['variant_id'] ?? null)
                ->exists();

            if (! $exists) {
                $count->lines()->create([
                    'product_id' => $extra['product_id'],
                    'variant_id' => $extra['variant_id'] ?? null,
                    'snapshot_quantity' => '0.000',
                ]);
            }
        }

        $count->update(['status' => StockCount::STATUS_COUNTING]);

        return $count->fresh();
    }
}

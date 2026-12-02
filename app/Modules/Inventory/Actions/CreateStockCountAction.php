<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Sequences\DocumentNumberService;
use Illuminate\Validation\ValidationException;

/**
 * Creates a stock count (F6.6) in status
 * `draft`. The lines are created by
 * SnapshotStockCountAction, never here —
 * the snapshot is a separate, explicit
 * step.
 *
 * @param  array{warehouse_id: int, category_id?: int|null, notes?: string|null}  $data
 */
final class CreateStockCountAction extends Action
{
    protected function handle(mixed ...$args): StockCount
    {
        /** @var Business $business */
        /** @var array{warehouse_id: int, category_id?: int|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $warehouse = Warehouse::query()->where('business_id', $business->getKey())->find($data['warehouse_id']);

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('stock.warehouse_foreign'),
            ]);
        }

        [$number] = app(DocumentNumberService::class)->nextRaw(
            (int) $business->getKey(), null, 'stock_count', 'CNT-', 4,
        );

        return StockCount::query()->create([
            'business_id' => $business->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'category_id' => $data['category_id'] ?? null,
            'count_number' => 'CNT-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
            'status' => StockCount::STATUS_DRAFT,
            'created_by' => $actor->getKey(),
            'notes' => $data['notes'] ?? null,
        ]);
    }
}

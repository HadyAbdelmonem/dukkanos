<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\CableRollEvent;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a cable roll to another
 * warehouse (F6.12): the roll keeps
 * its identity (same id, same
 * roll_code, same remaining length).
 *
 * The product's balance moves with
 * the roll through a SIMPLE F6.5
 * stock transfer (in_transit = false)
 * for the roll's remaining length, so
 * the F6.10 reconciliation stays
 * clean. The roll row is locked first
 * and everything runs in one
 * transaction: either the stock moves
 * AND the roll moves, or neither.
 *
 * Residual (plan §0.8): when the
 * business has an enabled approval
 * rule for `stock_transfer`, the
 * transfer stays pending and the
 * dispatch refuses — the whole action
 * rolls back and the roll stays put.
 */
final class TransferCableRollAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var CableRoll $roll */
        /** @var int $toWarehouseId */
        /** @var User $actor */
        [$roll, $toWarehouseId, $actor] = $args;

        return DeadlockRetry::run(fn (): CableRoll => DB::transaction(function () use ($roll, $toWarehouseId, $actor): CableRoll {
            $locked = CableRoll::query()
                ->where('business_id', $roll->business_id)
                ->where('id', $roll->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $remaining = BigDecimal::of($locked->remaining_length_m);

            if ($remaining->isLessThanOrEqualTo(BigDecimal::zero())) {
                throw ValidationException::withMessages([
                    'to_warehouse_id' => trans('catalog.roll_transfer_depleted'),
                ]);
            }

            if ((int) $locked->warehouse_id === (int) $toWarehouseId) {
                throw ValidationException::withMessages([
                    'to_warehouse_id' => trans('catalog.roll_transfer_same_warehouse'),
                ]);
            }

            $destination = Warehouse::query()
                ->where('business_id', $locked->business_id)
                ->find($toWarehouseId);

            if ($destination === null) {
                throw ValidationException::withMessages([
                    'to_warehouse_id' => trans('stock.warehouse_foreign'),
                ]);
            }

            $business = Business::query()->findOrFail($locked->business_id);

            $transfer = app(CreateStockTransferAction::class)($business, [
                'from_warehouse_id' => (int) $locked->warehouse_id,
                'to_warehouse_id' => (int) $toWarehouseId,
                'in_transit' => false,
                'lines' => [[
                    'product_id' => (int) $locked->product_id,
                    'quantity' => (string) $remaining->toScale(3, RoundingMode::HalfUp),
                ]],
            ], $actor);

            app(DispatchStockTransferAction::class)($transfer, $actor);

            $locked->update(['warehouse_id' => (int) $toWarehouseId]);

            CableRollEvent::create([
                'business_id' => $locked->business_id,
                'cable_roll_id' => $locked->getKey(),
                'type' => CableRollEvent::TYPE_TRANSFER,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'length_m' => (string) $remaining->toScale(3, RoundingMode::HalfUp),
                'actor_id' => $actor->getKey(),
                'note' => $transfer->transfer_number,
            ]);

            return $locked->fresh();
        }));
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Shared\Concurrency\DeadlockRetry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dispatches a stock transfer (F6.5):
 * the `transfer_out` movement leaves the
 * source warehouse. For a SIMPLE transfer
 * (in_transit = false) the paired
 * `transfer_in` lands on the destination
 * in the SAME transaction, and the transfer
 * completes — there is no receive step.
 * For an IN-TRANSIT transfer only the out
 * movement posts; the destination's balance
 * does not rise until ReceiveStockTransferAction
 * runs. Never a transfer-in without a
 * transfer-out.
 *
 * The `transfer_in` movement carries the
 * source balance's average cost as its
 * unit_cost. When the destination balance
 * is fresh (no prior stock), its
 * `average_cost` is set to that cost (the
 * F6.3 rule); otherwise it is left
 * unchanged — the weighted mix is F6.7's.
 */
final class DispatchStockTransferAction extends Action
{
    protected function handle(mixed ...$args): StockTransfer
    {
        /** @var StockTransfer $transfer */
        /** @var User $actor */
        [$transfer, $actor] = $args;

        if ($transfer->status !== StockTransfer::STATUS_APPROVED) {
            throw ValidationException::withMessages([
                'status' => trans('stock.transfer_not_approved'),
            ]);
        }

        $business = $transfer->business;

        return DeadlockRetry::run(fn () => DB::transaction(function () use ($business, $transfer, $actor): StockTransfer {
            // F6.9: source + destination keys
            // in ONE ascending pass, before
            // any movement is written.
            $keys = [];

            foreach ($transfer->lines as $line) {
                $keys[] = [(int) $transfer->from_warehouse_id, (int) $line->product_id, $line->variant_id];

                if (! $transfer->in_transit) {
                    $keys[] = [(int) $transfer->to_warehouse_id, (int) $line->product_id, $line->variant_id];
                }
            }

            StockBalanceLocker::lockKeys($business, $keys);

            foreach ($transfer->lines as $line) {
                app(RecordStockMovementAction::class)($business, [
                    'warehouse_id' => (int) $transfer->from_warehouse_id,
                    'product_id' => (int) $line->product_id,
                    'variant_id' => $line->variant_id,
                    'movement_type' => StockMovement::TYPE_TRANSFER_OUT,
                    'source_type' => 'stock_transfer',
                    'source_id' => (int) $transfer->getKey(),
                    'source_number' => $transfer->transfer_number,
                    'unit_quantity' => '-'.$line->quantity,
                    'unit_cost' => $line->unit_cost,
                ], $actor);

                if (! $transfer->in_transit) {
                    $this->postTransferIn($business, $transfer, (int) $line->product_id, $line->variant_id, $line->quantity, $line->unit_cost, (int) $transfer->to_warehouse_id, $actor);
                }
            }

            $transfer->update([
                'status' => $transfer->in_transit ? StockTransfer::STATUS_IN_TRANSIT : StockTransfer::STATUS_COMPLETED,
                'dispatched_by' => $actor->getKey(),
            ]);

            return $transfer->fresh();
        }));
    }

    /**
     * Posts the `transfer_in` leg and, when
     * the destination balance is fresh, sets
     * its average cost to the transferred
     * cost (the F6.3 rule).
     */
    public function postTransferIn(Business $business, StockTransfer $transfer, int $productId, ?int $variantId, string $quantity, string $unitCost, int $warehouseId, User $actor): void
    {
        $businessId = (int) $business->getKey();
        $hadBalance = StockBalance::query()
            ->where('business_id', $businessId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('variant_key', $variantId ?? 0)
            ->exists();

        app(RecordStockMovementAction::class)($business, [
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'movement_type' => StockMovement::TYPE_TRANSFER_IN,
            'source_type' => 'stock_transfer',
            'source_id' => (int) $transfer->getKey(),
            'source_number' => $transfer->transfer_number,
            'unit_quantity' => $quantity,
            'unit_cost' => $unitCost,
        ], $actor);

        if (! $hadBalance) {
            StockBalance::query()
                ->where('business_id', $businessId)
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $productId)
                ->where('variant_key', $variantId ?? 0)
                ->update(['average_cost' => $unitCost]);
        }
    }
}

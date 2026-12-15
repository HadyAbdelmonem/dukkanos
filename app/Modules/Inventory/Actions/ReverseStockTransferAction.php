<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Shared\Concurrency\DeadlockRetry;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reverses a completed stock transfer
 * (F6.5): it creates a reversal transfer
 * (from/to swapped) and posts the opposite
 * movements for the RECEIVED quantities
 * only — the good quantity back from the
 * destination warehouse, the damaged and
 * quarantined quantities back from
 * wherever they landed. The short quantity
 * is NOT reversed — it never arrived. The
 * original transfer and its movements are
 * never edited; a second reversal is
 * refused.
 */
final class ReverseStockTransferAction extends Action
{
    protected function handle(mixed ...$args): StockTransfer
    {
        /** @var StockTransfer $transfer */
        /** @var User $actor */
        [$transfer, $actor] = $args;

        if ($transfer->status !== StockTransfer::STATUS_COMPLETED) {
            throw ValidationException::withMessages([
                'status' => trans('stock.transfer_not_completed'),
            ]);
        }

        if ($transfer->reversed_by_id !== null) {
            throw ValidationException::withMessages([
                'status' => trans('stock.transfer_already_reversed'),
            ]);
        }

        $business = $transfer->business;
        $businessId = (int) $business->getKey();
        $quarantineId = $transfer->quarantine_warehouse_id !== null
            ? (int) $transfer->quarantine_warehouse_id
            : (int) $transfer->to_warehouse_id;

        return DeadlockRetry::run(fn () => DB::transaction(function () use ($business, $businessId, $transfer, $actor, $quarantineId): StockTransfer {
            [$number] = app(DocumentNumberService::class)->nextRaw(
                $businessId, null, 'stock_transfer', 'TRF-', 4,
            );

            $reversal = StockTransfer::query()->create([
                'business_id' => $businessId,
                'from_warehouse_id' => $transfer->to_warehouse_id,
                'to_warehouse_id' => $transfer->from_warehouse_id,
                'quarantine_warehouse_id' => $transfer->quarantine_warehouse_id,
                'transfer_number' => 'TRF-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
                'in_transit' => false,
                'status' => StockTransfer::STATUS_COMPLETED,
                'created_by' => $actor->getKey(),
                'notes' => trans('stock.transfer_reversal_of', ['number' => $transfer->transfer_number]),
            ]);

            // F6.9: holding + source keys in
            // ONE ascending pass, before any
            // movement is written.
            $keys = [];

            foreach ($transfer->lines as $line) {
                $keys[] = [(int) $transfer->to_warehouse_id, (int) $line->product_id, $line->variant_id];
                $keys[] = [$quarantineId, (int) $line->product_id, $line->variant_id];
                $keys[] = [(int) $transfer->from_warehouse_id, (int) $line->product_id, $line->variant_id];
            }

            StockBalanceLocker::lockKeys($business, $keys);

            foreach ($transfer->lines as $line) {
                // A simple transfer never runs the receive step,
                // so its received quantities are zero — the
                // reversal uses the requested quantity for it.
                $good = $transfer->in_transit ? $line->received_quantity : $line->quantity;
                $damaged = $transfer->in_transit ? $line->damaged_quantity : '0.000';
                $quarantined = $transfer->in_transit ? $line->quarantined_quantity : '0.000';
                $conditioned = (string) BigDecimal::of($damaged)->plus(BigDecimal::of($quarantined))->toScale(3, RoundingMode::HalfUp);

                $reversal->lines()->create([
                    'product_id' => $line->product_id,
                    'variant_id' => $line->variant_id,
                    'quantity' => (string) BigDecimal::of($good)->plus(BigDecimal::of($conditioned))->toScale(3, RoundingMode::HalfUp),
                    'received_quantity' => $good,
                    'damaged_quantity' => $damaged,
                    'quarantined_quantity' => $quarantined,
                    'unit_cost' => $line->unit_cost,
                ]);

                if (BigDecimal::of($good)->isPositive()) {
                    $this->postReversalLeg($business, $reversal, (int) $line->product_id, $line->variant_id, $good, $line->unit_cost, (int) $transfer->to_warehouse_id, $actor);
                }

                if (BigDecimal::of($conditioned)->isPositive()) {
                    $this->postReversalLeg($business, $reversal, (int) $line->product_id, $line->variant_id, $conditioned, $line->unit_cost, $quarantineId, $actor);
                }
            }

            $transfer->update([
                'status' => StockTransfer::STATUS_REVERSED,
                'reversed_by_id' => $reversal->getKey(),
            ]);

            return $reversal->fresh();
        }));
    }

    /**
     * One reversal leg: `transfer_out` from
     * the warehouse that holds the quantity,
     * `transfer_in` back to the source.
     */
    private function postReversalLeg(Business $business, StockTransfer $reversal, int $productId, ?int $variantId, string $quantity, string $unitCost, int $fromWarehouseId, User $actor): void
    {
        app(RecordStockMovementAction::class)($business, [
            'warehouse_id' => $fromWarehouseId,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'movement_type' => StockMovement::TYPE_TRANSFER_OUT,
            'source_type' => 'stock_transfer',
            'source_id' => (int) $reversal->getKey(),
            'source_number' => $reversal->transfer_number,
            'unit_quantity' => '-'.$quantity,
            'unit_cost' => $unitCost,
        ], $actor);

        app(DispatchStockTransferAction::class)->postTransferIn(
            $business, $reversal, $productId, $variantId, $quantity, $unitCost,
            (int) $reversal->to_warehouse_id, $actor,
        );
    }
}

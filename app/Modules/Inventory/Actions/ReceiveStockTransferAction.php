<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Receives an in-transit stock transfer
 * (F6.5): the `transfer_in` legs land.
 * The good quantity goes to the destination
 * warehouse; damaged and quarantined
 * quantities go to the quarantine warehouse
 * when one is set, else to the destination
 * warehouse. The line records the split
 * (received / damaged / quarantined) for
 * the audit trail.
 *
 * A partial receipt is allowed (received <
 * requested); the short quantity
 * (requested − received − damaged −
 * quarantined) is recorded on the line and
 * stays unreceived — it is genuinely lost
 * in transit, and the reconciliation
 * (F6.10) surfaces the gap.
 *
 * @param  array<int, array{received_quantity: string, damaged_quantity: string, quarantined_quantity: string}>  $receipts
 */
final class ReceiveStockTransferAction extends Action
{
    protected function handle(mixed ...$args): StockTransfer
    {
        /** @var StockTransfer $transfer */
        /** @var array<int, array{received_quantity: string, damaged_quantity: string, quarantined_quantity: string}> $receipts */
        /** @var User $actor */
        [$transfer, $receipts, $actor] = $args;

        if ($transfer->status !== StockTransfer::STATUS_IN_TRANSIT) {
            throw ValidationException::withMessages([
                'status' => trans('stock.transfer_not_in_transit'),
            ]);
        }

        $business = $transfer->business;
        $quarantineId = $transfer->quarantine_warehouse_id !== null
            ? (int) $transfer->quarantine_warehouse_id
            : (int) $transfer->to_warehouse_id;

        return DeadlockRetry::run(fn () => DB::transaction(function () use ($business, $transfer, $receipts, $actor, $quarantineId): StockTransfer {
            // F6.9: destination + quarantine
            // keys in ONE ascending pass,
            // before any movement is written.
            $keys = [];

            foreach ($transfer->lines as $line) {
                $keys[] = [(int) $transfer->to_warehouse_id, (int) $line->product_id, $line->variant_id];
                $keys[] = [$quarantineId, (int) $line->product_id, $line->variant_id];
            }

            StockBalanceLocker::lockKeys($business, $keys);

            foreach ($transfer->lines as $line) {
                $receipt = $receipts[(int) $line->getKey()] ?? null;

                if ($receipt === null) {
                    throw ValidationException::withMessages([
                        'lines' => trans('stock.transfer_receipt_missing'),
                    ]);
                }

                $received = BigDecimal::of($receipt['received_quantity'])->toScale(3, RoundingMode::HalfUp);
                $damaged = BigDecimal::of($receipt['damaged_quantity'])->toScale(3, RoundingMode::HalfUp);
                $quarantined = BigDecimal::of($receipt['quarantined_quantity'])->toScale(3, RoundingMode::HalfUp);
                $requested = BigDecimal::of($line->quantity)->toScale(3, RoundingMode::HalfUp);

                if ($received->isNegative() || $damaged->isNegative() || $quarantined->isNegative()) {
                    throw ValidationException::withMessages([
                        'lines' => trans('stock.transfer_receipt_negative'),
                    ]);
                }

                if ($received->plus($damaged)->plus($quarantined)->isGreaterThan($requested)) {
                    throw ValidationException::withMessages([
                        'lines' => trans('stock.transfer_receipt_exceeds'),
                    ]);
                }

                $line->update([
                    'received_quantity' => (string) $received,
                    'damaged_quantity' => (string) $damaged,
                    'quarantined_quantity' => (string) $quarantined,
                ]);

                if ($received->isPositive()) {
                    app(DispatchStockTransferAction::class)->postTransferIn(
                        $business, $transfer, (int) $line->product_id, $line->variant_id,
                        (string) $received, $line->unit_cost, (int) $transfer->to_warehouse_id, $actor,
                    );
                }

                $conditioned = $damaged->plus($quarantined);

                if ($conditioned->isPositive()) {
                    app(DispatchStockTransferAction::class)->postTransferIn(
                        $business, $transfer, (int) $line->product_id, $line->variant_id,
                        (string) $conditioned, $line->unit_cost, $quarantineId, $actor,
                    );
                }
            }

            $transfer->update([
                'status' => StockTransfer::STATUS_COMPLETED,
                'received_by' => $actor->getKey(),
            ]);

            return $transfer->fresh();
        }));
    }
}

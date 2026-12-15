<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Support\ReservedStock;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marks a reservation's hold fulfilled
 * (F6.8): the sale already issued the
 * goods through RecordStockMovementAction
 * (which reduced on_hand); consuming
 * frees the hold. Only from active;
 * over-consuming the remainder refuses.
 *
 * @param  array{quantity: string}  $data
 */
final class ConsumeStockReservationAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var StockReservation $reservation */
        /** @var array{quantity: string} $data */
        /** @var User $actor */
        [$reservation, $data, $actor] = $args;

        $quantity = BigDecimal::of($data['quantity']);

        if ($quantity->isNegative() || $quantity->isZero()) {
            throw ValidationException::withMessages([
                'quantity' => trans('stock.reservation_quantity_positive'),
            ]);
        }

        return DB::transaction(function () use ($reservation, $quantity, $actor): StockReservation {
            $locked = StockReservation::query()
                ->whereKey($reservation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isTerminal()) {
                throw ValidationException::withMessages([
                    'status' => trans('stock.reservation_not_active'),
                ]);
            }

            $outstanding = BigDecimal::of($locked->outstandingQuantity());

            if ($quantity->compareTo($outstanding) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => trans('stock.reservation_over_consume'),
                ]);
            }

            $business = $locked->business;
            $balance = ReservedStock::lockBalance(
                $business,
                (int) $locked->warehouse_id,
                (int) $locked->product_id,
                $locked->variant_id !== null ? (int) $locked->variant_id : null,
            );

            ReservedStock::adjustReserved($balance, (string) $quantity->negated()->toScale(3, RoundingMode::HalfUp));

            $consumed = BigDecimal::of($locked->consumed_quantity)->plus($quantity);
            $remaining = $outstanding->minus($quantity);

            $locked->update([
                'consumed_quantity' => (string) $consumed->toScale(3, RoundingMode::HalfUp),
                'status' => $remaining->isZero() ? StockReservation::STATUS_CONSUMED : StockReservation::STATUS_ACTIVE,
            ]);

            AuditLogger::record('stock.reservation_consumed', $locked, [
                'quantity' => (string) $quantity->toScale(3, RoundingMode::HalfUp),
            ], $actor, (int) $business->getKey());

            return $locked;
        });
    }
}

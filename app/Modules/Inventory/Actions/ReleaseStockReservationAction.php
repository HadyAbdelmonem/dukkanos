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
 * Frees a reservation's hold without
 * fulfilling it (F6.8). `$quantity`
 * null = all remaining. Only from
 * active; a terminal reservation is a
 * no-op that returns the record —
 * releasing twice frees nothing twice.
 *
 * `releaseRemainder` is the shared
 * settle step the expire and cancel
 * actions call (the F6.5
 * postTransferIn precedent): it
 * frees the whole outstanding hold
 * and moves the reservation to the
 * given terminal status.
 *
 * @param  array{quantity?: string|null}  $data
 */
final class ReleaseStockReservationAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var StockReservation $reservation */
        /** @var array{quantity?: string|null} $data */
        /** @var User $actor */
        [$reservation, $data, $actor] = $args;

        $quantity = $data['quantity'] ?? null;

        if ($quantity !== null && BigDecimal::of($quantity)->isNegative()) {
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
                return $locked;
            }

            $outstanding = BigDecimal::of($locked->outstandingQuantity());
            $release = $quantity === null
                ? $outstanding
                : BigDecimal::of($quantity);

            if ($release->compareTo($outstanding) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => trans('stock.reservation_over_consume'),
                ]);
            }

            if ($release->isZero()) {
                return $locked;
            }

            $business = $locked->business;
            $balance = ReservedStock::lockBalance(
                $business,
                (int) $locked->warehouse_id,
                (int) $locked->product_id,
                $locked->variant_id !== null ? (int) $locked->variant_id : null,
            );

            ReservedStock::adjustReserved($balance, (string) $release->negated()->toScale(3, RoundingMode::HalfUp));

            $released = BigDecimal::of($locked->released_quantity)->plus($release);
            $remaining = $outstanding->minus($release);

            $locked->update([
                'released_quantity' => (string) $released->toScale(3, RoundingMode::HalfUp),
                'status' => $remaining->isZero() ? StockReservation::STATUS_RELEASED : StockReservation::STATUS_ACTIVE,
            ]);

            AuditLogger::record('stock.reservation_released', $locked, [
                'quantity' => (string) $release->toScale(3, RoundingMode::HalfUp),
            ], $actor, (int) $business->getKey());

            return $locked;
        });
    }

    public function releaseRemainder(StockReservation $reservation, string $status, ?User $actor): StockReservation
    {
        return DB::transaction(function () use ($reservation, $status, $actor): StockReservation {
            $locked = StockReservation::query()
                ->whereKey($reservation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isTerminal()) {
                return $locked;
            }

            $outstanding = BigDecimal::of($locked->outstandingQuantity());

            $business = $locked->business;

            if (! $outstanding->isZero()) {
                $balance = ReservedStock::lockBalance(
                    $business,
                    (int) $locked->warehouse_id,
                    (int) $locked->product_id,
                    $locked->variant_id !== null ? (int) $locked->variant_id : null,
                );

                ReservedStock::adjustReserved($balance, (string) $outstanding->negated()->toScale(3, RoundingMode::HalfUp));
            }

            $released = BigDecimal::of($locked->released_quantity)->plus($outstanding);

            $locked->update([
                'released_quantity' => (string) $released->toScale(3, RoundingMode::HalfUp),
                'status' => $status,
            ]);

            $auditAction = match ($status) {
                StockReservation::STATUS_EXPIRED => 'stock.reservation_expired',
                StockReservation::STATUS_CANCELLED => 'stock.reservation_cancelled',
                default => 'stock.reservation_released',
            };

            AuditLogger::record($auditAction, $locked, [
                'quantity' => (string) $outstanding->toScale(3, RoundingMode::HalfUp),
                'status' => $status,
            ], $actor, (int) $business->getKey());

            return $locked;
        });
    }
}

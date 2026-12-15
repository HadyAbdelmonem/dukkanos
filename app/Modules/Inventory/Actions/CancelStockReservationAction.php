<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockReservation;

/**
 * Cancels a reservation (F6.8): the
 * manual equivalent of expiry. The
 * remainder is freed exactly once and
 * the reservation becomes cancelled.
 * A terminal reservation is a no-op.
 */
final class CancelStockReservationAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var StockReservation $reservation */
        /** @var User $actor */
        [$reservation, $actor] = $args;

        return app(ReleaseStockReservationAction::class)->releaseRemainder(
            $reservation,
            StockReservation::STATUS_CANCELLED,
            $actor,
        );
    }
}

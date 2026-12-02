<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockReservation;

/**
 * Expires the due reservations
 * (F6.8): every active reservation
 * whose `expires_at` is in the past
 * frees its remainder exactly once
 * and becomes expired. The release
 * step refuses an already-terminal
 * reservation, so expiring twice
 * frees nothing the second time.
 *
 * `handle` sweeps one business (the
 * `stock:expire-reservations`
 * command calls it per business);
 * `expireKey` is the lazy path the
 * create action calls for one key
 * before its available check.
 */
final class ExpireStockReservationsAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var User|null $actor */
        [$business, $actor] = $args;

        $due = StockReservation::query()
            ->where('business_id', $business->getKey())
            ->where('status', StockReservation::STATUS_ACTIVE)
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($due as $reservation) {
            app(ReleaseStockReservationAction::class)->releaseRemainder(
                $reservation,
                StockReservation::STATUS_EXPIRED,
                $actor,
            );
        }

        return $due->count();
    }

    public function expireKey(Business $business, int $warehouseId, int $productId, ?int $variantId, ?User $actor): int
    {
        $due = StockReservation::query()
            ->where('business_id', $business->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('variant_id', $variantId)
            ->where('status', StockReservation::STATUS_ACTIVE)
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($due as $reservation) {
            app(ReleaseStockReservationAction::class)->releaseRemainder(
                $reservation,
                StockReservation::STATUS_EXPIRED,
                $actor,
            );
        }

        return $due->count();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Models\StockBalance;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The availability seam (F6.8): what
 * F8.1/F8.2 call at checkout before
 * issuing a sale. Available = on-hand
 * − reserved. Read-only — it does not
 * expire due reservations; the create
 * action lazily expires them before
 * its available check.
 */
final class StockAvailabilityService
{
    public function onHandFor(Business $business, int $warehouseId, int $productId, ?int $variantId): string
    {
        return (string) BigDecimal::of($this->balance($business, $warehouseId, $productId, $variantId)->on_hand)
            ->toScale(3, RoundingMode::HalfUp);
    }

    public function reservedFor(Business $business, int $warehouseId, int $productId, ?int $variantId): string
    {
        return (string) BigDecimal::of($this->balance($business, $warehouseId, $productId, $variantId)->reserved ?? '0.000')
            ->toScale(3, RoundingMode::HalfUp);
    }

    public function availableFor(Business $business, int $warehouseId, int $productId, ?int $variantId): string
    {
        $balance = $this->balance($business, $warehouseId, $productId, $variantId);

        return (string) BigDecimal::of($balance->on_hand)
            ->minus(BigDecimal::of($balance->reserved ?? '0.000'))
            ->toScale(3, RoundingMode::HalfUp);
    }

    private function balance(Business $business, int $warehouseId, int $productId, ?int $variantId): StockBalance
    {
        return StockBalance::balanceFor(
            (int) $business->getKey(),
            $warehouseId,
            $productId,
            $variantId,
        );
    }
}

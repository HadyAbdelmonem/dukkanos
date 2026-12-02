<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Models\StockBalance;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\QueryException;

/**
 * The shared balance mechanics for
 * stock reservations (F6.8): locking
 * the balance row for a key and
 * moving the `reserved` column. Every
 * reservation action goes through
 * here, so the balance and the
 * reservation rows can never disagree
 * inside a transaction.
 */
final class ReservedStock
{
    /**
     * The balance row for one key,
     * locked for update (created when
     * it does not exist yet).
     */
    public static function lockBalance(Business $business, int $warehouseId, int $productId, ?int $variantId): StockBalance
    {
        $balance = StockBalance::query()
            ->where('business_id', $business->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('variant_key', $variantId ?? 0)
            ->lockForUpdate()
            ->first();

        if ($balance !== null) {
            return $balance;
        }

        try {
            return StockBalance::create([
                'business_id' => $business->getKey(),
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'variant_id' => $variantId,
                'variant_key' => $variantId ?? 0,
                'on_hand' => '0.000',
                'reserved' => '0.000',
                'average_cost' => '0.0000',
                'provisional_quantity' => '0.000',
                'provisional_cost' => '0.0000',
            ]);
        } catch (QueryException $e) {
            // Another writer created the row
            // first (the unique key on the
            // balance key) — lock the row
            // that now exists instead of
            // failing the whole posting.
            if ((int) $e->getCode() !== 23000) {
                throw $e;
            }

            return StockBalance::query()
                ->where('business_id', $business->getKey())
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $productId)
                ->where('variant_key', $variantId ?? 0)
                ->lockForUpdate()
                ->firstOrFail();
        }
    }

    /**
     * Moves the `reserved` column by a
     * signed delta (positive reserves,
     * negative frees). The caller holds
     * the row lock.
     */
    public static function adjustReserved(StockBalance $balance, string $delta): void
    {
        $reserved = BigDecimal::of($balance->reserved ?? '0.000')
            ->plus(BigDecimal::of($delta))
            ->toScale(3, RoundingMode::HalfUp);

        $balance->update(['reserved' => (string) $reserved]);
    }
}

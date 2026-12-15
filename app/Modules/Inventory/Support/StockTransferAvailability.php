<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

use App\Modules\Business\Models\Business;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

final class StockTransferAvailability
{
    /** @param iterable<array{product_id:int,variant_id:int|null,quantity:string}> $lines */
    public static function assertSufficient(Business $business, int $warehouseId, iterable $lines): void
    {
        if ($business->settings?->negative_stock_allowed) {
            return;
        }

        $totals = [];
        $keys = [];
        foreach ($lines as $line) {
            $key = $line['product_id'].':'.($line['variant_id'] ?? 0);
            $keys[$key] = [$warehouseId, $line['product_id'], $line['variant_id']];
            $totals[$key] = ($totals[$key] ?? BigDecimal::zero())->plus($line['quantity']);
        }

        StockBalanceLocker::lockKeys($business, array_values($keys));
        foreach ($keys as $key => [$warehouse, $product, $variant]) {
            $balance = ReservedStock::lockBalance($business, $warehouse, $product, $variant);
            // ع9: available = on_hand − reserved; reserved stock
            // belongs to orders and must not be transferred away.
            $available = BigDecimal::of((string) $balance->on_hand)
                ->minus(BigDecimal::of((string) ($balance->reserved ?? '0.000')));
            if ($totals[$key]->isGreaterThan($available)) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.transfer_insufficient_on_hand'),
                ]);
            }
        }
    }
}

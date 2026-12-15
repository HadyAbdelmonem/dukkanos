<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

use App\Modules\Business\Models\Business;
use App\Shared\Concurrency\LockOrder;

/**
 * Locks stock balance rows in ONE
 * ascending pass (ADR-006 §3, F6.9):
 * the multi-key actions call this
 * FIRST inside their transaction,
 * before any movement or journal
 * work, so every lock is held before
 * any work begins. The per-line
 * writer calls that follow re-lock
 * rows already held (a no-op in
 * InnoDB for the same transaction).
 */
final class StockBalanceLocker
{
    /**
     * @param  array<int, array{0: int, 1: int, 2: int|null}>  $keys  Each key is
     *                                                                [warehouse_id, product_id, variant_id].
     */
    public static function lockKeys(Business $business, array $keys): void
    {
        foreach (LockOrder::stockBalanceKeys($keys) as $key) {
            ReservedStock::lockBalance($business, $key[0], $key[1], $key[2]);
        }
    }
}

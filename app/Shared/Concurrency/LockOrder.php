<?php

declare(strict_types=1);

namespace App\Shared\Concurrency;

/**
 * The central lock-order registry
 * (ADR-006 §3, F6.9). Every posting
 * action uses this module — no family
 * invents its own order inline.
 *
 * Per-family acquisition orders
 * (ADR-006, quoted):
 *
 * - Sales (F8): (1) document sequence
 *   row → (2) `stock_balances` rows,
 *   ascending (business, warehouse,
 *   product, variant) → (3) customer
 *   row → (4) `cash_accounts` rows,
 *   ascending account id → (5) journal
 *   insert (insert-only, no lock).
 * - Purchase (F7): (1) sequence →
 *   (2) supplier row → (3)
 *   `stock_balances` ascending → (4)
 *   `cash_accounts` ascending (if paid)
 *   → (5) journal insert.
 * - Returns (F7.5, F8.9): (1) sequence
 *   → (2) original document lines,
 *   ascending line id → (3)
 *   `stock_balances` ascending → (4)
 *   customer/supplier row → (5)
 *   `cash_accounts` ascending → (6)
 *   journal insert.
 * - Stock transfer (F6.5): (1) sequence
 *   → (2) `stock_balances` rows for
 *   source and destination in ONE
 *   ascending pass over the union of
 *   composite keys → (3) journal insert.
 * - Cash / payment, incl. internal
 *   transfer (F5.6, F5.8): (1) sequence
 *   → (2) `cash_accounts` rows,
 *   ascending account id → (3)
 *   invoice/allocation rows, ascending
 *   invoice id → (4) journal insert.
 * - Stock count / adjustment (F6.4,
 *   F6.6): (1) sequence → (2)
 *   `stock_balances` rows, ascending
 *   composite key → (3) journal insert.
 *
 * Rows of the same table are always
 * locked in one ascending pass over a
 * stable composite key — never in two
 * passes with different orders inside
 * one transaction.
 */
final class LockOrder
{
    /**
     * The deadlock-retry bound
     * (ADR-006 §4): 3 attempts total,
     * decided at the Phase 0 gate.
     */
    public const MAX_ATTEMPTS = 3;

    /**
     * The canonical ascending sort for
     * stock balance keys. Each key is
     * `[warehouse_id, product_id,
     * variant_id]` (variant_id null =
     * the no-variant key, sorted as 0).
     *
     * @param  array<int, array{0: int, 1: int, 2: int|null}>  $keys
     * @return array<int, array{0: int, 1: int, 2: int|null}>
     */
    public static function stockBalanceKeys(array $keys): array
    {
        $seen = [];
        $unique = [];

        foreach ($keys as $key) {
            $normalized = [(int) $key[0], (int) $key[1], $key[2] !== null ? (int) $key[2] : null];
            $hash = $normalized[0].':'.$normalized[1].':'.($normalized[2] ?? 0);

            if (isset($seen[$hash])) {
                continue;
            }

            $seen[$hash] = true;
            $unique[] = $normalized;
        }

        usort($unique, fn (array $a, array $b): int => [$a[0], $a[1], $a[2] ?? 0] <=> [$b[0], $b[1], $b[2] ?? 0]);

        return $unique;
    }
}

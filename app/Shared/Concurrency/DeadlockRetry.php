<?php

declare(strict_types=1);

namespace App\Shared\Concurrency;

use Illuminate\Database\QueryException;
use Throwable;

/**
 * Whole-transaction deadlock retry
 * (ADR-006 §4, F6.9): re-runs the
 * callback when it dies as a deadlock
 * victim, up to MAX_ATTEMPTS total,
 * then rethrows. Any other exception
 * is never retried.
 *
 * The callback must be pure DB work:
 * no non-idempotent external side
 * effect inside it (ADR-006 §5).
 * When an external idempotency key
 * exists, the SAME key is preserved
 * across retries — this helper never
 * invents one.
 */
final class DeadlockRetry
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(callable $callback, int $maxAttempts = LockOrder::MAX_ATTEMPTS): mixed
    {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return $callback();
            } catch (Throwable $e) {
                if (! self::isDeadlock($e) || $attempt >= $maxAttempts) {
                    throw $e;
                }
            }
        }
    }

    public static function isDeadlock(Throwable $e): bool
    {
        $previous = $e instanceof QueryException ? $e->getPrevious() : $e;
        $code = (int) $previous->getCode();
        $message = $previous->getMessage();

        if ($code === 1213 || $code === 1205) {
            return true;
        }

        return str_contains($message, 'Deadlock found')
            || str_contains($message, 'Lock wait timeout')
            || str_contains($message, 'database is locked')
            || str_contains($message, '40001');
    }
}

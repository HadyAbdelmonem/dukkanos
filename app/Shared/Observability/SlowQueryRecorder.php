<?php

declare(strict_types=1);

namespace App\Shared\Observability;

/**
 * The slow-query counter (F12.13, E12.24). The listener in
 * `AppServiceProvider` records every query over the configured
 * threshold; the benchmark commands read the count to report how
 * many slow queries their run observed. Bound as a singleton.
 */
final class SlowQueryRecorder
{
    private int $count = 0;

    public function record(float $durationMs): void
    {
        $this->count++;
    }

    public function count(): int
    {
        return $this->count;
    }

    public function reset(): void
    {
        $this->count = 0;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Fx\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Fx\Models\ExchangeRate;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Deactivates an exchange rate (F14.1). The record is
 * never deleted — history must survive — but a deactivated
 * rate is invisible to the resolver, so conversions refuse
 * rather than silently use a rate the business withdrew.
 */
final class DeactivateExchangeRateAction extends Action
{
    protected function handle(mixed ...$args): ExchangeRate
    {
        /** @var Business $business */
        /** @var ExchangeRate $rate */
        /** @var User $actor */
        [$business, $rate, $actor] = $args;

        $rate->update(['is_active' => false]);

        AuditLogger::record('fx.exchange_rate_deactivated', $rate, [
            'currency' => $rate->currency,
            'rate' => (string) $rate->rate,
            'effective_from' => $rate->effective_from->format('Y-m-d'),
        ], $actor, $business->getKey());

        return $rate;
    }
}

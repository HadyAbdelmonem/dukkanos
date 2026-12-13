<?php

declare(strict_types=1);

namespace App\Modules\Fx\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Fx\Models\ExchangeRate;
use App\Modules\Fx\Support\Currencies;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use App\Shared\Dates\DisplayDate;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Records a manual exchange rate (F14.1): units of the
 * business base currency per 1 unit of a foreign
 * currency, effective from a date. The rate and the
 * effective_from are immutable once created — a change is
 * a NEW record. Recording one keeps the history disjoint:
 * previous open-ended rates of the same currency that
 * start before it are closed the day before it takes
 * effect, and the new record is capped the day before
 * the next later rate (when one exists). A rate for the
 * base currency itself, an unsupported code, a non-positive
 * rate, or a duplicate effective_from is refused.
 */
final class RecordExchangeRateAction extends Action
{
    protected function handle(mixed ...$args): ExchangeRate
    {
        /** @var Business $business */
        /** @var string $currency */
        /** @var string $rate */
        /** @var CarbonImmutable $from */
        /** @var User $actor */
        [$business, $currency, $rate, $from, $actor] = $args;

        $currency = strtoupper($currency);
        $base = strtoupper($business->settings !== null && $business->settings->currency !== '' ? $business->settings->currency : 'EGP');

        if (! Currencies::isSupported($currency)) {
            throw ValidationException::withMessages([
                'currency' => trans('fx.unsupported_currency', ['currency' => $currency]),
            ]);
        }

        if ($currency === $base) {
            throw ValidationException::withMessages([
                'currency' => trans('fx.base_currency_has_no_rate', ['currency' => $currency]),
            ]);
        }

        if (BigDecimal::of($rate)->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'rate' => trans('fx.rate_must_be_positive'),
            ]);
        }

        $fromDate = $from->toDateString();

        // Equality on a date-cast column must use
        // whereDate: sqlite serializes the cast as
        // 'Y-m-d H:i:s', so a plain `=` against 'Y-m-d'
        // never matches (the MySQL-only trap from CI #15,
        // in reverse).
        $duplicate = ExchangeRate::query()
            ->where('business_id', $business->getKey())
            ->where('currency', $currency)
            ->whereDate('effective_from', $fromDate)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'effective_from' => trans('fx.duplicate_effective_from', [
                    'currency' => $currency,
                    'date' => DisplayDate::date($fromDate) ?? $fromDate,
                ]),
            ]);
        }

        // Close the previous open-ended rates of this
        // currency that start before the new one.
        ExchangeRate::query()
            ->where('business_id', $business->getKey())
            ->where('currency', $currency)
            ->where('is_active', true)
            ->whereNull('effective_to')
            ->where('effective_from', '<', $fromDate)
            ->update(['effective_to' => $from->subDay()->toDateString()]);

        // Cap the new record the day before the next later
        // rate of this currency, so ranges stay disjoint.
        $next = ExchangeRate::query()
            ->where('business_id', $business->getKey())
            ->where('currency', $currency)
            ->where('is_active', true)
            ->where('effective_from', '>', $fromDate)
            ->orderBy('effective_from')
            ->orderBy('id')
            ->first();

        $record = ExchangeRate::create([
            'business_id' => $business->getKey(),
            'currency' => $currency,
            'rate' => BigDecimal::of($rate)->toScale(8)->__toString(),
            'effective_from' => $fromDate,
            'effective_to' => $next !== null
                ? CarbonImmutable::parse((string) $next->effective_from)->subDay()->toDateString()
                : null,
        ]);

        AuditLogger::record('fx.exchange_rate_recorded', $record, [
            'currency' => $currency,
            'rate' => (string) $record->rate,
            'effective_from' => $fromDate,
        ], $actor, $business->getKey());

        return $record;
    }
}

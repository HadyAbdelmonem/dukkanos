<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;

use App\Modules\Business\Models\Business;
use Illuminate\Support\Carbon;

/**
 * Where a shop stands on the free trial (18 Dec 2026).
 *
 * Five states, and the whole app reads them from here so the banner,
 * the console and the read-only gate can never disagree:
 *
 *  - `paid`    a plan was activated by the platform owner;
 *  - `none`    no trial at all (shops that predate self-service);
 *  - `trial`   on the trial, more than 3 days left;
 *  - `ending`  3 days or less left;
 *  - `expired` the trial ended and no plan was activated.
 */
final class TrialState
{
    public const PAID = 'paid';

    public const NONE = 'none';

    public const TRIAL = 'trial';

    public const ENDING = 'ending';

    public const EXPIRED = 'expired';

    /** Days of free trial a self-service sign-up gets. */
    public const TRIAL_DAYS = 14;

    /** Days left when the "ending" state starts and the first mail goes. */
    public const WARNING_DAYS = 3;

    public function __construct(
        public readonly string $state,
        public readonly ?string $endsAt,
        public readonly ?int $daysLeft,
        public readonly bool $readOnly,
    ) {}

    public static function for(?Business $business): self
    {
        if ($business === null) {
            return new self(self::NONE, null, null, false);
        }

        if ($business->plan_activated_at !== null) {
            // A paid shop whose subscription period has run out is
            // read-only exactly like an expired trial (18 Dec 2026):
            // it keeps reading, printing and exporting, and every
            // write is refused until the console renews the period.
            $ends = $business->subscription_ends_at;

            if ($ends !== null && Carbon::parse($ends)->isPast()) {
                return new self(self::EXPIRED, self::date($ends), 0, true);
            }

            return new self(self::PAID, self::date($ends ?? $business->trial_ends_at), null, false);
        }

        if ($business->trial_ends_at === null) {
            return new self(self::NONE, null, null, false);
        }

        $end = Carbon::parse($business->trial_ends_at);
        $daysLeft = (int) ceil(now()->diffInDays($end, false));

        if ($end->isPast()) {
            return new self(self::EXPIRED, self::date($business->trial_ends_at), 0, true);
        }

        return new self(
            $daysLeft <= self::WARNING_DAYS ? self::ENDING : self::TRIAL,
            self::date($business->trial_ends_at),
            max($daysLeft, 0),
            false,
        );
    }

    /** @return array{state: string, ends_at: string|null, days_left: int|null, read_only: bool, warning_days: int} */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'ends_at' => $this->endsAt,
            'days_left' => $this->daysLeft,
            'read_only' => $this->readOnly,
            'warning_days' => self::WARNING_DAYS,
        ];
    }

    public function isOnTrial(): bool
    {
        return in_array($this->state, [self::TRIAL, self::ENDING], true);
    }

    private static function date(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toDateString();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;

use App\Modules\Business\Models\Business;
use Illuminate\Support\Carbon;

/**
 * Where a shop stands on its paid subscription (18 Dec 2026).
 *
 * A subscription is a period: `subscription_starts_at` to
 * `subscription_ends_at`, chosen in the console as one month or twelve.
 * Renewing extends the end date, so an annual renewal made two months
 * early stacks on top of the current period instead of overlapping it.
 *
 * Three states, and only the last one is read-only:
 *
 *  - `active`   the period is running with more than three days left;
 *  - `ending`   three days or less left;
 *  - `expired`  the end date has passed — the shop keeps reading,
 *               printing and exporting, and every write is refused.
 *
 * `none` is a shop with no period at all: on a trial, or activated
 * before periods existed. Those keep their old behaviour exactly.
 */
final class SubscriptionState
{
    public const ACTIVE = 'active';

    public const ENDING = 'ending';

    public const EXPIRED = 'expired';

    public const NONE = 'none';

    /** Days left when "ending" starts, and when the first reminder goes. */
    public const WARNING_DAYS = 3;

    public function __construct(
        public readonly string $status,
        public readonly ?string $startsAt,
        public readonly ?string $endsAt,
        public readonly ?int $daysLeft,
    ) {}

    public static function for(?Business $business): self
    {
        if ($business === null || $business->plan_activated_at === null) {
            return new self(self::NONE, null, null, null);
        }

        $starts = self::date($business->subscription_starts_at);
        $ends = $business->subscription_ends_at;

        if ($ends === null) {
            // Activated before periods existed: paid, no end date.
            return new self(self::ACTIVE, $starts, null, null);
        }

        $end = Carbon::parse($ends);
        $daysLeft = (int) ceil(now()->diffInDays($end, false));

        if ($end->isPast()) {
            return new self(self::EXPIRED, $starts, self::date($end), 0);
        }

        return new self(
            $daysLeft <= self::WARNING_DAYS ? self::ENDING : self::ACTIVE,
            $starts,
            self::date($end),
            max($daysLeft, 0),
        );
    }

    public function isReadOnly(): bool
    {
        return $this->status === self::EXPIRED;
    }

    public function needsAttention(): bool
    {
        return in_array($this->status, [self::ENDING, self::EXPIRED], true);
    }

    /** @return array{status: string, starts_at: string|null, ends_at: string|null, days_left: int|null, warning_days: int} */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'days_left' => $this->daysLeft,
            'warning_days' => self::WARNING_DAYS,
        ];
    }

    private static function date(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toDateString();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\SubscriptionState;
use App\Modules\Business\Support\TrialState;

/**
 * One list for the console alerts page (18 Dec 2026): every shop with
 * the date its access runs out — a paid subscription's end, or a
 * trial's end for shops that never activated — plus the days left and
 * the two reminder stamps.
 *
 * The status is deliberately the same three words everywhere: نشط،
 * ينتهي قريبًا، منتهي. `needs_attention` is what the nav badge counts,
 * so the badge and the page can never disagree.
 */
final class PlanAlerts
{
    /** @return array<int, array<string, mixed>> */
    public static function rows(): array
    {
        return Business::query()
            ->with(['owner:id,name,email', 'plan:id,name'])
            ->get()
            ->map(fn (Business $shop): array => self::row($shop))
            ->sortBy(fn (array $row): string => $row['sort_key'])
            ->values()
            ->all();
    }

    public static function count(): int
    {
        return count(array_filter(self::rows(), fn (array $row): bool => $row['needs_attention']));
    }

    /** @return array<string, mixed> */
    private static function row(Business $shop): array
    {
        $subscription = SubscriptionState::for($shop);
        $trial = TrialState::for($shop);

        $kind = 'none';
        $status = 'none';
        $startsAt = null;
        $endsAt = null;
        $daysLeft = null;

        if ($subscription->status !== SubscriptionState::NONE) {
            $kind = 'subscription';
            $status = $subscription->status;
            $startsAt = $subscription->startsAt;
            $endsAt = $subscription->endsAt;
            $daysLeft = $subscription->daysLeft;
        } elseif ($trial->state !== TrialState::NONE) {
            $kind = 'trial';
            $status = match ($trial->state) {
                TrialState::TRIAL => 'active',
                TrialState::ENDING => 'ending',
                TrialState::EXPIRED => 'expired',
                default => 'none',
            };
            $endsAt = $trial->endsAt;
            $daysLeft = $trial->daysLeft;
        }

        $owner = ShopOwner::for($shop);

        return [
            'id' => (int) $shop->getKey(),
            'name' => $shop->name,
            'address' => ShopAddress::pathFor($shop),
            'owner_name' => $owner?->name,
            'owner_email' => $owner?->email,
            'plan_name' => $shop->plan?->name,
            'kind' => $kind,
            'status' => $status,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'days_left' => $daysLeft,
            'warned_three_days_at' => $shop->subscription_warned_three_days_at?->toIso8601String(),
            'warned_last_day_at' => $shop->subscription_warned_last_day_at?->toIso8601String(),
            'suspended' => $shop->isSuspended(),
            'needs_attention' => in_array($status, ['ending', 'expired'], true),
            'sort_key' => $endsAt ?? '9999-12-31',
        ];
    }
}

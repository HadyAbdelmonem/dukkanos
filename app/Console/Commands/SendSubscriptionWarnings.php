<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Mail\SubscriptionEndingMail;
use App\Modules\Business\Mail\SubscriptionEndedMail;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\SubscriptionState;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Mail\SubscriptionPlatformNoticeMail;
use App\Modules\Platform\Support\ShopOwner;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Subscription reminders (18 Dec 2026): three days before the period
 * ends, and on the end date itself. Each fire emails the shop's owner
 * and the platform owner, and stamps the business so it never repeats.
 *
 * Idempotent like trials:warn: a missed or doubled run is harmless.
 */
final class SendSubscriptionWarnings extends Command
{
    protected $signature = 'subscriptions:warn
                            {--dry-run : Report what would be sent, without sending or stamping}';

    protected $description = 'Send the subscription-ending reminders (3 days before and on the end date)';

    public function handle(): int
    {
        $now = now();
        $sent = 0;
        $failed = 0;
        $dryRun = (bool) $this->option('dry-run');
        $platformOwnerEmail = $this->platformOwnerEmail();

        Business::query()
            ->whereNotNull('plan_activated_at')
            ->whereNotNull('subscription_ends_at')
            ->with(['owner', 'plan'])
            ->chunkById(100, function ($shops) use ($now, $platformOwnerEmail, $dryRun, &$sent, &$failed): void {
                foreach ($shops as $shop) {
                    $end = Carbon::parse($shop->subscription_ends_at);
                    $daysLeft = (int) ceil($now->diffInDays($end, false));

                    if ($end->isPast()) {
                        $stamp = 'subscription_warned_last_day_at';
                        $ended = true;
                    } elseif ($daysLeft <= SubscriptionState::WARNING_DAYS && $shop->subscription_warned_three_days_at === null) {
                        $stamp = 'subscription_warned_three_days_at';
                        $ended = false;
                    } else {
                        continue;
                    }

                    if ($shop->{$stamp} !== null) {
                        continue;
                    }

                    $owner = ShopOwner::for($shop);
                    $endsOn = $end->toDateString();
                    $planName = (string) ($shop->plan?->name ?? '');

                    if ($owner === null || trim((string) $owner->email) === '') {
                        continue;
                    }

                    if ($dryRun) {
                        $this->line(sprintf(
                            'would notify %s (%s) and the platform owner: %s ends %s (%d days)',
                            $shop->name,
                            (string) $owner->email,
                            $ended ? 'ended' : 'ending',
                            $endsOn,
                            max($daysLeft, 0),
                        ));
                        $sent++;

                        continue;
                    }

                    try {
                        $mail = $ended
                            ? new SubscriptionEndedMail((string) $owner->name, (string) $shop->name, $endsOn, $planName)
                            : new SubscriptionEndingMail((string) $owner->name, (string) $shop->name, $endsOn, max($daysLeft, 0), $planName);

                        Mail::to($owner->email)->send($mail);

                        if ($platformOwnerEmail !== null) {
                            Mail::to($platformOwnerEmail)->send(new SubscriptionPlatformNoticeMail(
                                (string) $shop->name,
                                (string) $owner->email,
                                $endsOn,
                                max($daysLeft, 0),
                                $planName,
                                $ended,
                            ));
                        }

                        $shop->forceFill([$stamp => $now])->save();
                        $sent++;
                    } catch (\Throwable $e) {
                        $failed++;

                        Log::warning('Subscription reminder mail failed.', [
                            'business_id' => $shop->getKey(),
                            'error' => mb_substr($e->getMessage(), 0, 500),
                        ]);
                    }
                }
            });

        $this->info("Subscription reminders sent: {$sent}, failed: {$failed}.");

        return self::SUCCESS;
    }

    private function platformOwnerEmail(): ?string
    {
        $configured = trim((string) config('platform.owner_email', ''));

        if ($configured !== '') {
            return $configured;
        }

        return User::query()
            ->where('is_platform_owner', true)
            ->orderBy('id')
            ->value('email');
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Mail\TrialWarningMail;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\TrialState;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Trial warning emails (18 Dec 2026).
 *
 * Runs every 15 minutes and sends each warning at most once per shop:
 * the "3 days left" mail when the trial has 3 days or fewer, and the
 * "last day" mail when it has 1 day or fewer. The stamps on the
 * business row are what make it idempotent, so a doubled or missed
 * run never sends a second copy.
 */
final class SendTrialWarnings extends Command
{
    protected $signature = 'trials:warn';

    protected $description = 'Send the trial-ending warning emails (3 days before and on the last day)';

    public function handle(): int
    {
        $now = now();
        $sent = 0;
        $failed = 0;

        Business::query()
            ->whereNotNull('trial_ends_at')
            ->whereNull('plan_activated_at')
            ->with('owner')
            ->chunkById(100, function ($businesses) use ($now, &$sent, &$failed): void {
                foreach ($businesses as $business) {
                    $end = Carbon::parse($business->trial_ends_at);

                    if ($end->isPast()) {
                        continue;
                    }

                    $daysLeft = (int) ceil($now->diffInDays($end, false));
                    $stamp = null;

                    if ($daysLeft <= TrialState::WARNING_DAYS && $business->trial_warned_three_days_at === null) {
                        $stamp = 'trial_warned_three_days_at';
                    } elseif ($daysLeft <= 1 && $business->trial_warned_last_day_at === null) {
                        $stamp = 'trial_warned_last_day_at';
                    }

                    if ($stamp === null) {
                        continue;
                    }

                    $owner = $business->owner;

                    if ($owner === null || trim((string) $owner->email) === '') {
                        continue;
                    }

                    try {
                        Mail::to($owner->email)->send(new TrialWarningMail(
                            (string) $owner->name,
                            (string) $business->name,
                            $end->toDateString(),
                            max($daysLeft, 0),
                        ));

                        $business->forceFill([$stamp => $now])->save();
                        $sent++;
                    } catch (\Throwable $e) {
                        $failed++;

                        Log::warning('Trial warning mail failed.', [
                            'business_id' => $business->getKey(),
                            'error' => mb_substr($e->getMessage(), 0, 500),
                        ]);
                    }
                }
            });

        $this->info("Trial warnings sent: {$sent}, failed: {$failed}.");

        return self::SUCCESS;
    }
}

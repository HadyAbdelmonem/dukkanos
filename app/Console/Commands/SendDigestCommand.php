<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Actions\SendDigestAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\DigestRecipient;
use App\Modules\Business\Services\DigestBuilder;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\DuplicateDigestException;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Send the owner digests (F10.7, E10.8): `digest:send`
 * runs hourly and, for every enabled recipient whose
 * schedule is due in the business timezone, sends the
 * digest for the completed period (daily = yesterday,
 * weekly = the 7 days ending yesterday). A period is
 * never sent twice (delivery row); a recipient who lost
 * `digest.view` is skipped; one failure never blocks
 * the other recipients. Scheduled hourly in
 * routes/console.php.
 */
final class SendDigestCommand extends Command
{
    /** @var string */
    protected $signature = 'digest:send {--business= : Send for a single business id} {--user= : Send for a single user id}';

    /** @var string */
    protected $description = 'Send due owner digests by email';

    public function handle(
        DigestBuilder $builder,
        SendDigestAction $send,
        PermissionService $permissions,
    ): int {
        $businessId = $this->option('business');
        $userId = $this->option('user');

        $businesses = $businessId !== null
            ? Business::query()->where('id', (int) $businessId)->get()
            : Business::query()->orderBy('id')->get();

        $total = ['sent' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($businesses as $business) {
            $tz = $business->timezone ?: 'Africa/Cairo';
            $now = CarbonImmutable::now($tz);

            // Sandbox businesses never receive an owner digest (F12.7,
            // E12.6): their figures are training data, not the business.
            if ((bool) $business->is_sandbox) {
                $total['skipped'] += DigestRecipient::query()
                    ->where('business_id', $business->getKey())
                    ->where('enabled', true)
                    ->count();

                continue;
            }

            $recipients = DigestRecipient::query()
                ->where('business_id', $business->getKey())
                ->where('enabled', true)
                ->when($userId !== null, fn ($query) => $query->where('user_id', (int) $userId))
                ->with('user')
                ->orderBy('id')
                ->get();

            foreach ($recipients as $recipient) {
                $user = $recipient->user;

                if ($user === null || ! $permissions->userCan($user, $business, 'digest.view')) {
                    $total['skipped']++;

                    continue;
                }

                if (! $builder->isDue($recipient, $now)) {
                    $total['skipped']++;

                    continue;
                }

                $period = $builder->periodFor($recipient->frequency, $now);

                try {
                    $delivery = $send($business, $user, $period['from'], $period['to'], $recipient->frequency);
                } catch (DuplicateDigestException) {
                    $total['skipped']++;

                    continue;
                } catch (\Throwable $e) {
                    $this->error("Business {$business->getKey()} user {$user->getKey()}: {$e->getMessage()}");
                    $total['failed']++;

                    continue;
                }

                if ($delivery->status === 'failed') {
                    $this->error("Business {$business->getKey()} user {$user->getKey()}: {$delivery->error}");
                    $total['failed']++;
                } else {
                    $total['sent']++;
                }
            }
        }

        $this->info("Total: {$total['sent']} sent, {$total['skipped']} skipped, {$total['failed']} failed.");

        return self::SUCCESS;
    }
}

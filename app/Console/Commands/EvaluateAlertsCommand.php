<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\AlertEvaluationService;
use Illuminate\Console\Command;

/**
 * Evaluate the alert rules (F10.5, E10.6): `alerts:evaluate`
 * runs every available, enabled rule for one business
 * (--business=) or all businesses, idempotently. Scheduled
 * hourly in routes/console.php.
 */
final class EvaluateAlertsCommand extends Command
{
    /** @var string */
    protected $signature = 'alerts:evaluate {--business= : Evaluate a single business id}';

    /** @var string */
    protected $description = 'Evaluate alert rules and create/resolve alerts';

    public function handle(AlertEvaluationService $evaluation): int
    {
        $businessId = $this->option('business');

        $businesses = $businessId !== null
            ? Business::query()->where('id', (int) $businessId)->get()
            : Business::query()->orderBy('id')->get();

        $total = ['created' => 0, 'resolved' => 0, 'recipients' => 0];

        foreach ($businesses as $business) {
            $result = $evaluation->evaluate($business);

            $total['created'] += $result['created'];
            $total['resolved'] += $result['resolved'];
            $total['recipients'] += $result['recipients'];

            $this->info("Business {$business->getKey()}: {$result['created']} created, {$result['resolved']} resolved, {$result['recipients']} recipients.");
        }

        $this->info("Total: {$total['created']} created, {$total['resolved']} resolved, {$total['recipients']} recipients.");

        return self::SUCCESS;
    }
}

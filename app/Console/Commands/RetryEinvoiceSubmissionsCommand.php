<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Models\Business;
use App\Modules\Tax\Actions\RetryEinvoiceSubmissionsAction;
use Illuminate\Console\Command;

/**
 * Retries the submitted-but-not-cleared e-invoice
 * submissions (F13.4). Each retry resubmits the stored
 * payload — never a rebuilt one — and a retry that gets a
 * different submission UUID back is refused and logged.
 * The run is idempotent, so a missed or doubled run is
 * harmless. Scheduled hourly (routes/console.php).
 */
final class RetryEinvoiceSubmissionsCommand extends Command
{
    protected $signature = 'einvoice:retry-submissions';

    protected $description = 'Retry submitted-but-not-cleared ETA e-invoice submissions.';

    public function handle(): int
    {
        $total = 0;
        $rejected = 0;
        $refused = 0;

        Business::query()->orderBy('id')->chunk(100, function ($businesses) use (&$total, &$rejected, &$refused): void {
            foreach ($businesses as $business) {
                $result = app(RetryEinvoiceSubmissionsAction::class)($business);
                $total += $result['retried'];
                $rejected += $result['rejected'];
                $refused += $result['refused'];
            }
        });

        $this->info("Retried {$total} submissions ({$rejected} rejected, {$refused} refused).");

        return self::SUCCESS;
    }
}

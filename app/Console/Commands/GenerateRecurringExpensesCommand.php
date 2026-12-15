<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Actions\GenerateRecurringExpensesAction;
use App\Modules\Business\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Generates the due recurring expenses (F9.3, E9.6) across all
 * businesses. Scheduling is F16's — this command is the sweep
 * itself (the F6.8 ExpireStockReservationsCommand pattern). It
 * is safe to run twice: the second run finds no due occurrence.
 */
final class GenerateRecurringExpensesCommand extends Command
{
    protected $signature = 'expenses:generate-recurring';

    protected $description = 'Generate due recurring expenses (F9.3).';

    public function handle(): int
    {
        $total = 0;

        foreach (Business::query()->cursor() as $business) {
            $asOf = CarbonImmutable::now($business->timezone)->startOfDay();
            $total += (int) app(GenerateRecurringExpensesAction::class)($business, $asOf);
        }

        $this->info("Generated {$total} recurring expense(s).");

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Actions\ExpireStockReservationsAction;
use Illuminate\Console\Command;

/**
 * Expires the due stock reservations
 * (F6.8): every active reservation
 * whose `expires_at` is in the past,
 * across all businesses. Scheduling
 * is F16's — this command is the
 * sweep itself.
 */
final class ExpireStockReservationsCommand extends Command
{
    protected $signature = 'stock:expire-reservations';

    protected $description = 'Expire due stock reservations (F6.8).';

    public function handle(): int
    {
        $total = 0;

        foreach (Business::query()->cursor() as $business) {
            $total += (int) app(ExpireStockReservationsAction::class)($business, null);
        }

        $this->info("Expired {$total} reservation(s).");

        return self::SUCCESS;
    }
}

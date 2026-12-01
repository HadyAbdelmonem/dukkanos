<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Support\BulkPriceUpdateService;
use App\Modules\Identity\Models\User;

/**
 * Apply a bulk price update (F3.3, E3.5 + E3.6). Thin wrapper
 * around `BulkPriceUpdateService::apply()` — the service owns
 * the transaction, the history rows and the audit entry.
 * Returns the batch id.
 *
 * @param  array{category_id?: int|null, brand_id?: int|null, supplier_id?: int|null, product_ids?: array<int>}  $filters
 */
final class ApplyBulkPriceUpdateAction extends Action
{
    public function __construct(
        private readonly BulkPriceUpdateService $service,
    ) {}

    protected function handle(mixed ...$args): string
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $filters, $mode, $amount, $roundingStep, $actor, $reason] = $args;

        return $this->service->apply($business, $filters, $mode, $amount, $roundingStep, $actor, $reason);
    }
}

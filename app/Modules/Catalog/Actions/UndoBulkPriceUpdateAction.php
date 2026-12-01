<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Support\BulkPriceUpdateService;
use App\Modules\Identity\Models\User;

/**
 * Undo a bulk price update by reversal (F3.3, E3.6). Returns
 * the new batch id.
 */
final class UndoBulkPriceUpdateAction extends Action
{
    public function __construct(
        private readonly BulkPriceUpdateService $service,
    ) {}

    protected function handle(mixed ...$args): string
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $batchId, $actor, $reason] = $args;

        return $this->service->undo($business, $batchId, $actor, $reason);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Sales\Models\Quotation;
use Carbon\CarbonImmutable;

/**
 * The lazy expiry (F8.7 decision 5): SENT
 * quotations past their validity become
 * `expired` in one UPDATE. The index and
 * show actions call this before loading,
 * so the stored status is what the list
 * filters on. There is no scheduler yet —
 * the first read past the validity is what
 * flips the status.
 */
final class ExpireQuotationsAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        [$business] = $args;

        return Quotation::query()
            ->where('business_id', $business->getKey())
            ->where('status', Quotation::STATUS_SENT)
            ->whereDate('valid_until', '<', CarbonImmutable::today()->toDateString())
            ->update(['status' => Quotation::STATUS_EXPIRED]);
    }
}

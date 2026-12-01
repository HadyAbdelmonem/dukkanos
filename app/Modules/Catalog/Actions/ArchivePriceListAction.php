<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Archive a price list (F3.3). Prices that reference it stay
 * readable in history; the list simply stops being offered for
 * new pricing. No hard delete — a list is part of the pricing
 * record.
 */
final class ArchivePriceListAction extends Action
{
    protected function handle(mixed ...$args): PriceList
    {
        /** @var PriceList $list */
        /** @var User $actor */
        [$list, $actor] = $args;

        $list->update(['status' => PriceList::STATUS_ARCHIVED]);

        AuditLogger::record('price_lists.archived', $list, [
            'status' => ['old' => PriceList::STATUS_ACTIVE, 'new' => PriceList::STATUS_ARCHIVED],
        ], $actor, $list->business_id);

        return $list;
    }
}

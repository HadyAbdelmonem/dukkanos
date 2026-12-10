<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Archive a price list (F3.3). Prices that reference it stay
 * readable in history; the list simply stops being offered for
 * new pricing. No hard delete — a list is part of the pricing
 * record.
 *
 * Fix-v2 item 4: archiving the DEFAULT list is refused unless
 * another active list WITH prices exists. "Default" is what the
 * pricing resolver falls back to (SalesPricingService::
 * resolvePriceList): the first active list, or a list named as
 * a customer / customer-group default. Archiving it while the
 * replacement has no price rows silently broke every sale with
 * a message that never named the cause.
 */
final class ArchivePriceListAction extends Action
{
    protected function handle(mixed ...$args): PriceList
    {
        /** @var PriceList $list */
        /** @var User $actor */
        [$list, $actor] = $args;

        self::assertArchivable($list);

        $list->update(['status' => PriceList::STATUS_ARCHIVED]);

        AuditLogger::record('price_lists.archived', $list, [
            'status' => ['old' => PriceList::STATUS_ACTIVE, 'new' => PriceList::STATUS_ARCHIVED],
        ], $actor, $list->business_id);

        return $list;
    }

    /**
     * Refuse archiving the default list when no other active
     * list with prices could take over. Shared with
     * UpdatePriceListAction, whose status field could otherwise
     * archive the default list around this guard.
     */
    public static function assertArchivable(PriceList $list): void
    {
        if ($list->status !== PriceList::STATUS_ACTIVE || ! self::isDefault($list)) {
            return;
        }

        $replacementExists = PriceList::query()
            ->where('business_id', $list->business_id)
            ->whereKeyNot($list->getKey())
            ->where('status', PriceList::STATUS_ACTIVE)
            ->whereHas('prices')
            ->exists();

        if (! $replacementExists) {
            throw ValidationException::withMessages([
                'price_list' => trans('pricing.default_price_list_archive_refused', [
                    'name' => $list->name,
                ]),
            ]);
        }
    }

    private static function isDefault(PriceList $list): bool
    {
        $firstActiveId = PriceList::query()
            ->where('business_id', $list->business_id)
            ->where('status', PriceList::STATUS_ACTIVE)
            ->orderBy('id')
            ->value('id');

        if ((int) $firstActiveId === (int) $list->getKey()) {
            return true;
        }

        // A customer / group default: archiving it drops those
        // customers onto the fallback list just as silently.
        // Table queries, not Parties models — Catalog must not
        // depend on the Parties module.
        return DB::table('customers')
            ->where('business_id', $list->business_id)
            ->where('default_price_list_id', $list->getKey())
            ->exists()
            || DB::table('customer_groups')
                ->where('business_id', $list->business_id)
                ->where('default_price_list_id', $list->getKey())
                ->exists();
    }
}

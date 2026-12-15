<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Rename a price list (F3.3). Renaming never rewrites price
 * history — history rows carry the list id, not the name.
 *
 * @param  array{name?: string, status?: string}  $data
 */
final class UpdatePriceListAction extends Action
{
    protected function handle(mixed ...$args): PriceList
    {
        /** @var PriceList $list */
        /** @var User $actor */
        [$list, $data, $actor] = $args;

        // Archiving through the status field must not bypass the
        // default-list guard (fix-v2 item 4).
        if (($data['status'] ?? null) === PriceList::STATUS_ARCHIVED) {
            ArchivePriceListAction::assertArchivable($list);
        }

        $before = $list->only(['name', 'status']);

        $list->update(array_filter([
            'name' => $data['name'] ?? null,
            'status' => $data['status'] ?? null,
        ], fn ($v, $k) => array_key_exists($k, $data), ARRAY_FILTER_USE_BOTH));

        $after = $list->fresh()->only(array_keys($before));
        $changes = [];
        foreach ($after as $field => $new) {
            if ((string) $before[$field] !== (string) $new) {
                $changes[$field] = ['old' => $before[$field], 'new' => $new];
            }
        }

        AuditLogger::record('price_lists.updated', $list, $changes, $actor, $list->business_id);

        return $list;
    }
}

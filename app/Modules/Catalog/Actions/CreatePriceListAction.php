<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Create a price list under a business (F3.3).
 *
 * @param  array{name: string}  $data
 */
final class CreatePriceListAction extends Action
{
    protected function handle(mixed ...$args): PriceList
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $list = PriceList::create([
            'business_id' => $business->getKey(),
            'name' => $data['name'],
            'status' => PriceList::STATUS_ACTIVE,
        ]);

        AuditLogger::record('price_lists.created', $list, [], $actor, $business->getKey());

        return $list;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Support\PriceHistoryService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Remove one price row (F3.3). The removal writes a history
 * row with a null new value, so the price's existence stays
 * on the record.
 */
final class RemoveProductPriceAction extends Action
{
    public function __construct(
        private readonly PriceHistoryService $history,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var ProductPrice $row */
        /** @var User $actor */
        [$row, $actor] = $args;

        $oldPrice = $row->price;
        $businessId = $row->business_id;

        $row->delete();

        $this->history->record(
            $businessId,
            PriceHistory::TYPE_PRICE,
            $actor,
            [
                'product_id' => $row->product_id,
                'product_price_id' => $row->getKey(),
                'variant_id' => $row->variant_id,
                'unit_id' => $row->unit_id,
                'price_list_id' => $row->price_list_id,
                'old_value' => $oldPrice,
                'new_value' => null,
                'reason' => trans('pricing.price_removed'),
            ],
        );

        AuditLogger::record('prices.deleted', $row, [
            'price' => ['old' => $oldPrice, 'new' => null],
        ], $actor, $businessId);

        return null;
    }
}

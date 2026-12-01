<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Support\PriceHistoryService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Set (or update) one price (F3.3). The price is keyed by
 * (product/variant, unit, list, min_quantity). A price change
 * writes a price-history row; a floor change writes a
 * `price_floor` history row; a margin change is audit-logged
 * only. Setting a price below the row's floor is refused.
 *
 * @param  array{variant_id?: int|null, unit_id: int, price_list_id: int, price: string, minimum_price?: string|null, target_margin_percent?: string|null, min_quantity?: string, reason?: string|null}  $data
 */
final class SetProductPriceAction extends Action
{
    public function __construct(
        private readonly PriceHistoryService $history,
    ) {}

    protected function handle(mixed ...$args): ProductPrice
    {
        /** @var Product $product */
        /** @var User $actor */
        [$product, $data, $actor] = $args;

        $unit = $product->productUnits()->where('unit_id', $data['unit_id'])->first();
        if ($unit === null) {
            throw ValidationException::withMessages([
                'unit_id' => trans('pricing.unit_not_assigned'),
            ]);
        }

        if (($data['variant_id'] ?? null) !== null) {
            $variant = $product->variants()->where('id', $data['variant_id'])->first();
            if ($variant === null) {
                throw ValidationException::withMessages([
                    'variant_id' => trans('pricing.variant_not_found'),
                ]);
            }
        }

        $list = PriceList::query()
            ->where('business_id', $product->business_id)
            ->find($data['price_list_id']);
        if ($list === null) {
            throw ValidationException::withMessages([
                'price_list_id' => trans('pricing.price_list_not_found'),
            ]);
        }

        $minQuantity = $data['min_quantity'] ?? '1';

        $existing = ProductPrice::query()
            ->where('business_id', $product->business_id)
            ->where('product_id', $product->getKey())
            ->where('variant_id', $data['variant_id'] ?? null)
            ->where('unit_id', $data['unit_id'])
            ->where('price_list_id', $data['price_list_id'])
            ->where('min_quantity', $minQuantity)
            ->first();

        // An absent floor/margin key keeps the stored value; a
        // present-but-null key clears it.
        $floor = array_key_exists('minimum_price', $data)
            ? $data['minimum_price']
            : $existing?->minimum_price;
        $margin = array_key_exists('target_margin_percent', $data)
            ? $data['target_margin_percent']
            : $existing?->target_margin_percent;

        if ($floor !== null && bccomp($data['price'], $floor, 4) < 0) {
            throw ValidationException::withMessages([
                'price' => trans('pricing.below_floor'),
            ]);
        }

        $row = ProductPrice::updateOrCreate(
            [
                'business_id' => $product->business_id,
                'product_id' => $product->getKey(),
                'variant_id' => $data['variant_id'] ?? null,
                'unit_id' => $data['unit_id'],
                'price_list_id' => $data['price_list_id'],
                'min_quantity' => $minQuantity,
            ],
            [
                'price' => $data['price'],
                'minimum_price' => $floor,
                'target_margin_percent' => $margin,
            ],
        );

        $reason = $data['reason'] ?? null;

        if ($existing === null) {
            $this->history->recordPriceChange($row, null, $actor, $reason);
        } else {
            if (bccomp($existing->price, $row->price, 4) !== 0) {
                $this->history->recordPriceChange($row, $existing->price, $actor, $reason);
            }
            if ((string) ($existing->minimum_price ?? '') !== (string) ($row->minimum_price ?? '')) {
                $this->history->recordFloorChange($row, $existing->minimum_price, $actor, $reason);
            }
        }

        AuditLogger::record(
            $existing === null ? 'prices.created' : 'prices.updated',
            $row,
            [],
            $actor,
            $product->business_id,
        );

        return $row;
    }
}

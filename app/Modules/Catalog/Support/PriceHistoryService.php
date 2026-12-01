<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Identity\Models\User;

/**
 * Price-history writer (F3.3, E3.4). Every price/cost/floor
 * change goes through here so the history is complete and
 * uniform. History rows are never edited or deleted.
 */
final class PriceHistoryService
{
    /**
     * @param  array{product_id: int, product_price_id?: int|null, variant_id?: int|null, unit_id?: int|null, price_list_id?: int|null, old_value?: string|null, new_value?: string|null, reason?: string|null, batch_id?: string|null}  $data
     */
    public function record(
        int $businessId,
        string $changeType,
        ?User $actor,
        array $data,
    ): PriceHistory {
        return PriceHistory::create([
            'business_id' => $businessId,
            'product_id' => $data['product_id'],
            'product_price_id' => $data['product_price_id'] ?? null,
            'variant_id' => $data['variant_id'] ?? null,
            'unit_id' => $data['unit_id'] ?? null,
            'price_list_id' => $data['price_list_id'] ?? null,
            'changed_by' => $actor?->getKey(),
            'change_type' => $changeType,
            'old_value' => $data['old_value'] ?? null,
            'new_value' => $data['new_value'] ?? null,
            'reason' => $data['reason'] ?? null,
            'batch_id' => $data['batch_id'] ?? null,
        ]);
    }

    public function recordPriceChange(ProductPrice $row, ?string $oldValue, ?User $actor, ?string $reason = null, ?string $batchId = null): PriceHistory
    {
        return $this->record($row->business_id, PriceHistory::TYPE_PRICE, $actor, [
            'product_id' => $row->product_id,
            'product_price_id' => $row->getKey(),
            'variant_id' => $row->variant_id,
            'unit_id' => $row->unit_id,
            'price_list_id' => $row->price_list_id,
            'old_value' => $oldValue,
            'new_value' => $row->price,
            'reason' => $reason,
            'batch_id' => $batchId,
        ]);
    }

    public function recordFloorChange(ProductPrice $row, ?string $oldFloor, ?User $actor, ?string $reason = null): PriceHistory
    {
        return $this->record($row->business_id, PriceHistory::TYPE_PRICE_FLOOR, $actor, [
            'product_id' => $row->product_id,
            'product_price_id' => $row->getKey(),
            'variant_id' => $row->variant_id,
            'unit_id' => $row->unit_id,
            'price_list_id' => $row->price_list_id,
            'old_value' => $oldFloor,
            'new_value' => $row->minimum_price,
            'reason' => $reason,
        ]);
    }

    /**
     * Records a cost change. The cost SOURCE arrives with F6
     * (moving-average costing), which will call this method —
     * the recording itself is real and tested now (E3.4).
     */
    public function recordCostChange(
        int $businessId,
        int $productId,
        ?string $oldCost,
        ?string $newCost,
        ?User $actor,
        ?string $reason = null,
    ): PriceHistory {
        return $this->record($businessId, PriceHistory::TYPE_COST, $actor, [
            'product_id' => $productId,
            'old_value' => $oldCost,
            'new_value' => $newCost,
            'reason' => $reason,
        ]);
    }
}

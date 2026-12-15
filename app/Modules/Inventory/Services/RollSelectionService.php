<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use Brick\Math\BigDecimal;

/**
 * The POS roll-selection seam (F6.12,
 * §0.2): FIFO — the OLDEST available/
 * opened roll in the warehouse whose
 * remaining length covers the cut.
 * Null when none covers it (the POS
 * must then split the cut across
 * rolls or refuse).
 */
final class RollSelectionService
{
    public function selectForCut(Business $business, int $productId, int $warehouseId, string $length): ?CableRoll
    {
        $rolls = CableRoll::query()
            ->where('business_id', $business->getKey())
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->whereIn('status', [CableRoll::STATUS_AVAILABLE, CableRoll::STATUS_OPENED])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $wanted = BigDecimal::of($length);

        foreach ($rolls as $roll) {
            if (BigDecimal::of($roll->remaining_length_m)->isGreaterThanOrEqualTo($wanted)) {
                return $roll;
            }
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\CableRollEvent;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Creates a cable roll (F3.12): the roll code comes
 * from the concurrency-safe document sequence
 * (`ROLL-0001`…), the remaining length starts equal
 * to the original, and the cost per meter is computed
 * once (total / original, half-up 4dp) and never
 * recomputed. A `created` history event is appended.
 */
final class CreateCableRollAction extends Action
{
    protected function handle(mixed ...$args): CableRoll
    {
        /** @var Business $business */
        /** @var Product $product */
        /** @var User $actor */
        [$business, $product, $data, $actor] = $args;
        $businessId = $business->getKey();

        if ($product->status !== Product::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'product_id' => trans('catalog.roll_archived_product'),
            ]);
        }

        $original = BigDecimal::of((string) $data['original_length_m']);
        if ($original->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'original_length_m' => trans('catalog.roll_length_positive'),
            ]);
        }

        $totalCost = BigDecimal::of((string) $data['total_cost']);
        if ($totalCost->isNegative()) {
            throw ValidationException::withMessages([
                'total_cost' => trans('catalog.roll_cost_negative'),
            ]);
        }

        $costPerMeter = $totalCost
            ->dividedBy($original, 4, RoundingMode::HalfUp)
            ->toScale(4, RoundingMode::HalfUp);

        $roll = CableRoll::create([
            'business_id' => $businessId,
            'product_id' => $product->getKey(),
            'roll_code' => app(DocumentNumberService::class)->next(
                $businessId, null, 'cable_roll', 'ROLL-', 4,
            ),
            'barcode' => $data['barcode'] ?? null,
            'original_length_m' => (string) $original->toScale(3, RoundingMode::HalfUp),
            'remaining_length_m' => (string) $original->toScale(3, RoundingMode::HalfUp),
            'total_cost' => (string) $totalCost->toScale(4, RoundingMode::HalfUp),
            'cost_per_meter' => (string) $costPerMeter,
            'supplier_id' => $data['supplier_id'] ?? null,
            'receipt_reference' => $data['receipt_reference'] ?? null,
            'warehouse_id' => $this->resolveWarehouseId($business, $data['warehouse_id'] ?? null),
            'status' => CableRoll::STATUS_AVAILABLE,
            'created_by' => $actor->getKey(),
        ]);

        CableRollEvent::create([
            'business_id' => $businessId,
            'cable_roll_id' => $roll->getKey(),
            'type' => CableRollEvent::TYPE_CREATED,
            'from_status' => null,
            'to_status' => CableRoll::STATUS_AVAILABLE,
            'length_m' => $roll->original_length_m,
            'actor_id' => $actor->getKey(),
        ]);

        AuditLogger::record('cable_rolls.created', $roll, [
            'product_id' => $product->getKey(),
            'roll_code' => $roll->roll_code,
        ], $actor, $businessId);

        return $roll;
    }

    /**
     * Resolves the warehouse for a new roll (F6.1): the given
     * id when it belongs to the business, else the business's
     * first warehouse, else null (unassigned).
     */
    private function resolveWarehouseId(Business $business, mixed $warehouseId): ?int
    {
        if ($warehouseId !== null) {
            $warehouse = Warehouse::query()
                ->where('business_id', $business->getKey())
                ->find($warehouseId);

            if ($warehouse !== null) {
                return (int) $warehouse->getKey();
            }
        }

        return Warehouse::query()
            ->where('business_id', $business->getKey())
            ->orderBy('id')
            ->value('id');
    }
}

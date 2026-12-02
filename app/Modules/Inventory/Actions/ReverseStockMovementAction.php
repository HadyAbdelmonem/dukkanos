<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockMovement;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Reverses a stock movement (F6.2): the
 * reversal is a NEW movement with the
 * opposite signed quantity, the same
 * source, and `reversal_id` pointing at
 * the original — the original is never
 * edited or deleted. Reversing a reversal
 * is refused, and so is a second reversal
 * of the same movement.
 */
final class ReverseStockMovementAction extends Action
{
    protected function handle(mixed ...$args): StockMovement
    {
        /** @var Business $business */
        /** @var StockMovement $movement */
        /** @var User $actor */
        [$business, $movement, $actor] = $args;

        if ((int) $movement->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'movement' => trans('stock.movement_foreign'),
            ]);
        }

        if ($movement->reversal_id !== null) {
            throw ValidationException::withMessages([
                'movement' => trans('stock.already_reversed'),
            ]);
        }

        $alreadyReversed = StockMovement::query()
            ->where('reversal_id', $movement->getKey())
            ->exists();

        if ($alreadyReversed) {
            throw ValidationException::withMessages([
                'movement' => trans('stock.already_reversed'),
            ]);
        }

        $reversedQuantity = BigDecimal::of($movement->base_quantity)->negated()->toScale(3);

        $reversal = app(RecordStockMovementAction::class)($business, [
            'warehouse_id' => (int) $movement->warehouse_id,
            'product_id' => (int) $movement->product_id,
            'variant_id' => $movement->variant_id,
            'cable_roll_id' => $movement->cable_roll_id,
            'movement_type' => $movement->movement_type,
            'source_type' => $movement->source_type,
            'source_id' => $movement->source_id,
            'source_number' => $movement->source_number,
            'unit_id' => $movement->unit_id,
            'unit_quantity' => (string) $reversedQuantity,
            'conversion_factor' => '1',
            'unit_cost' => $movement->unit_cost,
        ], $actor);

        $reversal->update(['reversal_id' => $movement->getKey()]);

        return $reversal;
    }
}

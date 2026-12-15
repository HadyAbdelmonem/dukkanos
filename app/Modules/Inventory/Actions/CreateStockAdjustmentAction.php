<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\StockAdjustmentReason;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Creates a stock adjustment (F6.4). The
 * record is created first; whether it
 * posts immediately or waits for approval
 * depends on the F2.9 approval rule for
 * action `adjustment` (the F5.8 pattern):
 * an enabled rule with a threshold ⇒
 * adjustments whose absolute VALUE ≥ the
 * threshold need approval; a null
 * threshold ⇒ approval always required;
 * no/disabled rule ⇒ none. An adjustment
 * that needs approval is created in status
 * `pending_approval` and posts NOTHING
 * until ApproveStockAdjustmentAction
 * approves it.
 *
 * The unit cost snapshot is the balance
 * row's average cost (0 when the key has
 * no balance yet); the value is the signed
 * quantity × that cost.
 *
 * @param  array{warehouse_id: int, product_id: int, variant_id?: int|null, quantity: string, reason: string, notes?: string|null}  $data
 */
final class CreateStockAdjustmentAction extends Action
{
    protected function handle(mixed ...$args): StockAdjustment
    {
        /** @var Business $business */
        /** @var array{warehouse_id: int, product_id: int, variant_id?: int|null, quantity: string, reason: string, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $warehouse = Warehouse::query()->where('business_id', $business->getKey())->find($data['warehouse_id']);

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('stock.warehouse_foreign'),
            ]);
        }

        $product = Product::query()->where('business_id', $business->getKey())->find($data['product_id']);

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_id' => trans('stock.product_foreign'),
            ]);
        }

        if (! in_array($data['reason'], StockAdjustmentReason::REASONS, true)) {
            throw ValidationException::withMessages([
                'reason' => trans('stock.adjustment_reason_unknown'),
            ]);
        }

        $quantity = BigDecimal::of($data['quantity'])->toScale(3, RoundingMode::HalfUp);

        if ($quantity->isZero()) {
            throw ValidationException::withMessages([
                'quantity' => trans('stock.quantity_zero'),
            ]);
        }

        $balance = StockBalance::balanceFor(
            (int) $business->getKey(),
            (int) $warehouse->getKey(),
            (int) $product->getKey(),
            $data['variant_id'] ?? null,
        );
        $unitCost = BigDecimal::of($balance->average_cost)->toScale(4, RoundingMode::HalfUp);
        $value = $quantity->multipliedBy($unitCost)->toScale(4, RoundingMode::HalfUp);

        $needsApproval = $this->needsApproval($business, $value->abs());

        $adjustment = StockAdjustment::query()->create([
            'business_id' => $business->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => $data['variant_id'] ?? null,
            'quantity' => (string) $quantity,
            'unit_cost' => (string) $unitCost,
            'value' => (string) $value,
            'reason' => $data['reason'],
            // Phase 20: created in its real state — a pending
            // adjustment has no poster yet.
            'status' => $needsApproval ? StockAdjustment::STATUS_PENDING_APPROVAL : StockAdjustment::STATUS_POSTED,
            'created_by' => $actor->getKey(),
            'notes' => $data['notes'] ?? null,
        ]);

        if ($needsApproval) {
            return $adjustment->fresh();
        }

        return app(PostStockAdjustmentAction::class)($adjustment, $actor);
    }

    private function needsApproval(Business $business, BigDecimal $amount): bool
    {
        $rule = ApprovalRule::query()
            ->where('business_id', $business->getKey())
            ->where('action', ApprovalRule::ACTION_ADJUSTMENT)
            ->where('enabled', true)
            ->first();

        if ($rule === null) {
            return false;
        }

        // A null threshold means approval is
        // always required (the F2.9 rule).
        if ($rule->threshold_amount === null) {
            return true;
        }

        return $amount->compareTo(BigDecimal::of($rule->threshold_amount)) >= 0;
    }
}

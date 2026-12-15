<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\CableRollEvent;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Support\StockAdjustmentReason;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Returns a cut length to a cable
 * roll (F6.12): a customer returns
 * 5m of cut cable. The gain goes
 * through the F6.4 adjustment (Dr
 * inventory / Cr 5300) so the F6.10
 * valuation-vs-GL check stays clean.
 *
 * A roll can never hold more than it
 * started with (remaining + length <=
 * original). A depleted roll that
 * receives a return goes back to
 * `opened`. The same approval-rule
 * residual as DamageCableRollAction
 * applies (plan §0.8).
 *
 * @param  array{length_m: string, note?: string|null}  $data
 */
final class ReturnCableRollAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var CableRoll $roll */
        /** @var array{length_m: string, note?: string|null} $data */
        /** @var User $actor */
        [$roll, $data, $actor] = $args;

        return DeadlockRetry::run(fn (): CableRoll => DB::transaction(function () use ($roll, $data, $actor): CableRoll {
            $locked = CableRoll::query()
                ->where('business_id', $roll->business_id)
                ->where('id', $roll->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $length = BigDecimal::of($data['length_m'])->toScale(3, RoundingMode::HalfUp);
            $remaining = BigDecimal::of($locked->remaining_length_m);
            $original = BigDecimal::of($locked->original_length_m);

            if ($length->isLessThanOrEqualTo(BigDecimal::zero())) {
                throw ValidationException::withMessages([
                    'length_m' => trans('catalog.roll_cut_positive'),
                ]);
            }

            if (! in_array($locked->status, [CableRoll::STATUS_AVAILABLE, CableRoll::STATUS_OPENED, CableRoll::STATUS_DEPLETED], true)) {
                throw ValidationException::withMessages([
                    'length_m' => trans('catalog.roll_not_returnable'),
                ]);
            }

            if ($remaining->plus($length)->isGreaterThan($original)) {
                throw ValidationException::withMessages([
                    'length_m' => trans('catalog.roll_return_exceeds'),
                ]);
            }

            if ($locked->warehouse_id === null) {
                throw ValidationException::withMessages([
                    'length_m' => trans('catalog.roll_no_warehouse'),
                ]);
            }

            $business = Business::query()->findOrFail($locked->business_id);

            $adjustment = app(CreateStockAdjustmentAction::class)($business, [
                'warehouse_id' => (int) $locked->warehouse_id,
                'product_id' => (int) $locked->product_id,
                'quantity' => (string) $length->toScale(3, RoundingMode::HalfUp),
                'reason' => StockAdjustmentReason::RETURN,
                'notes' => $data['note'] ?? null,
            ], $actor);

            if ($adjustment->status === StockAdjustment::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages([
                    'length_m' => trans('stock.adjustment_pending_approval'),
                ]);
            }

            $newRemaining = $remaining->plus($length);
            $fromStatus = $locked->status;
            $toStatus = $fromStatus === CableRoll::STATUS_DEPLETED
                ? CableRoll::STATUS_OPENED
                : $fromStatus;

            $locked->update([
                'remaining_length_m' => (string) $newRemaining->toScale(3, RoundingMode::HalfUp),
                'status' => $toStatus,
            ]);

            CableRollEvent::create([
                'business_id' => $locked->business_id,
                'cable_roll_id' => $locked->getKey(),
                'type' => CableRollEvent::TYPE_RETURN,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'length_m' => (string) $length->toScale(3, RoundingMode::HalfUp),
                'actor_id' => $actor->getKey(),
                'note' => $data['note'] ?? null,
            ]);

            return $locked->fresh();
        }));
    }
}

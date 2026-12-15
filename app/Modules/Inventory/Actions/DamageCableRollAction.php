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
 * Marks a length of a cable roll as
 * damaged or scrapped (F6.12): the
 * loss goes through the F6.4
 * adjustment so it posts its journal
 * (Dr 5300 / Cr 1310) — a raw
 * movement would drift the F6.10
 * valuation-vs-GL check.
 *
 * The roll row is locked first and
 * everything runs in one transaction.
 * When the business has an enabled
 * approval rule for `adjustment`, the
 * adjustment stays pending and posts
 * nothing — the action refuses rather
 * than moving the roll without its
 * movement (plan §0.8).
 *
 * @param  array{length_m: string, note?: string|null}  $data
 */
final class DamageCableRollAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var CableRoll $roll */
        /** @var string $reason */
        /** @var array{length_m: string, note?: string|null} $data */
        /** @var User $actor */
        [$roll, $reason, $data, $actor] = $args;

        return DeadlockRetry::run(fn (): CableRoll => DB::transaction(function () use ($roll, $reason, $data, $actor): CableRoll {
            $locked = CableRoll::query()
                ->where('business_id', $roll->business_id)
                ->where('id', $roll->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($reason, [StockAdjustmentReason::DAMAGE, StockAdjustmentReason::SCRAP], true)) {
                throw ValidationException::withMessages([
                    'reason' => trans('stock.adjustment_reason_unknown'),
                ]);
            }

            $length = BigDecimal::of($data['length_m'])->toScale(3, RoundingMode::HalfUp);
            $remaining = BigDecimal::of($locked->remaining_length_m);

            if ($length->isLessThanOrEqualTo(BigDecimal::zero())) {
                throw ValidationException::withMessages([
                    'length_m' => trans('catalog.roll_cut_positive'),
                ]);
            }

            if (! in_array($locked->status, [CableRoll::STATUS_AVAILABLE, CableRoll::STATUS_OPENED], true)) {
                throw ValidationException::withMessages([
                    'length_m' => trans('catalog.roll_not_cuttable'),
                ]);
            }

            if ($length->isGreaterThan($remaining)) {
                throw ValidationException::withMessages([
                    'length_m' => trans('catalog.roll_cut_exceeds'),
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
                'quantity' => (string) $length->negated()->toScale(3, RoundingMode::HalfUp),
                'reason' => $reason,
                'notes' => $data['note'] ?? null,
            ], $actor);

            if ($adjustment->status === StockAdjustment::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages([
                    'length_m' => trans('stock.adjustment_pending_approval'),
                ]);
            }

            $newRemaining = $remaining->minus($length);
            $fromStatus = $locked->status;
            $toStatus = $newRemaining->isZero()
                ? CableRoll::STATUS_DEPLETED
                : $fromStatus;

            $locked->update([
                'remaining_length_m' => (string) $newRemaining->toScale(3, RoundingMode::HalfUp),
                'status' => $toStatus,
            ]);

            CableRollEvent::create([
                'business_id' => $locked->business_id,
                'cable_roll_id' => $locked->getKey(),
                'type' => $reason === StockAdjustmentReason::SCRAP ? CableRollEvent::TYPE_SCRAP : CableRollEvent::TYPE_DAMAGE,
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

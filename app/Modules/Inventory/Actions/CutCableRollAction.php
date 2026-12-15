<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\CableRollEvent;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockMovement;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cuts a length off a cable roll
 * (F6.12, E6.13): 100m → cut 15m →
 * 85m remaining.
 *
 * The roll row is locked FIRST, then
 * the length is validated, then the
 * movement is posted — all in one
 * transaction (the F6.9 pattern). Two
 * parallel cuts for the last meters
 * cannot both pass: the second one
 * locks after the first one committed
 * and sees the reduced remainder.
 *
 * @param  array{length_m: string, source_type?: string|null, source_id?: int|null, source_number?: string|null, note?: string|null}  $data
 */
final class CutCableRollAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var CableRoll $roll */
        /** @var array{length_m: string, source_type?: string|null, source_id?: int|null, source_number?: string|null, note?: string|null} $data */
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

            // CableRoll carries no business()
            // relation — resolve it explicitly.
            $business = Business::query()->findOrFail($locked->business_id);

            app(RecordStockMovementAction::class)($business, [
                'warehouse_id' => (int) $locked->warehouse_id,
                'product_id' => (int) $locked->product_id,
                'cable_roll_id' => (int) $locked->getKey(),
                'movement_type' => StockMovement::TYPE_CABLE_CUT,
                'source_type' => $data['source_type'] ?? 'cable_cut',
                'source_id' => $data['source_id'] ?? null,
                'source_number' => $data['source_number'] ?? $locked->roll_code,
                'unit_quantity' => (string) $length->negated()->toScale(3, RoundingMode::HalfUp),
                'unit_cost' => $locked->cost_per_meter,
            ], $actor);

            $newRemaining = $remaining->minus($length);
            $fromStatus = $locked->status;
            $toStatus = $newRemaining->isZero()
                ? CableRoll::STATUS_DEPLETED
                : CableRoll::STATUS_OPENED;

            $locked->update([
                'remaining_length_m' => (string) $newRemaining->toScale(3, RoundingMode::HalfUp),
                'status' => $toStatus,
            ]);

            CableRollEvent::create([
                'business_id' => $locked->business_id,
                'cable_roll_id' => $locked->getKey(),
                'type' => CableRollEvent::TYPE_CUT,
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

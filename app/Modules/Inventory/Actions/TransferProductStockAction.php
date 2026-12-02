<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Support\ReservedStock;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a duplicate product's remaining
 * stock to its merge survivor (F6,
 * completing the F3.6 plan §0.7 /
 * E3.9 stock clause): the stock moves
 * through EXPLICIT movements in the
 * same transaction as the merge —
 * never a silent rewrite.
 *
 * Per warehouse key with on_hand != 0:
 * a `transfer_out` movement off the
 * duplicate and a `transfer_in` onto
 * the survivor (source `product_merge`,
 * source_id = the duplicate's id,
 * source_number = the duplicate's SKU).
 * Both products map to the same
 * inventory GL account, so — like the
 * F6.5 warehouse transfer — no journal
 * is posted; the F6.7 costing service
 * blends the duplicate's average into
 * the survivor's. Active reservations
 * move with the stock (their
 * outstanding hold moves to the
 * survivor's balance in the same
 * warehouse), and live cable rolls
 * (remaining > 0) are re-pointed at
 * the survivor. A duplicate with
 * variant-level stock refuses: its
 * variants belong to the duplicate and
 * the merge does not move variants.
 *
 * All balance keys (duplicate +
 * survivor) are locked in ascending
 * order first (the F6.9 pattern).
 *
 * @return array{moved_quantity: string, moved_reservations: int, moved_rolls: int}
 */
final class TransferProductStockAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var Product $duplicate */
        /** @var Product $survivor */
        /** @var User $actor */
        [$business, $duplicate, $survivor, $actor] = $args;

        return DeadlockRetry::run(fn (): array => DB::transaction(function () use ($business, $duplicate, $survivor, $actor): array {
            $businessId = (int) $business->getKey();
            $duplicateId = (int) $duplicate->getKey();
            $survivorId = (int) $survivor->getKey();

            $rows = StockBalance::query()
                ->where('business_id', $businessId)
                ->where('product_id', $duplicateId)
                ->get();

            $keys = [];

            foreach ($rows as $row) {
                $variantId = $row->variant_id !== null ? (int) $row->variant_id : null;
                $keys[] = [(int) $row->warehouse_id, $duplicateId, $variantId];
                $keys[] = [(int) $row->warehouse_id, $survivorId, $variantId];
            }

            StockBalanceLocker::lockKeys($business, $keys);

            // Re-read under the lock: the values
            // are current now, and nothing can
            // change under us.
            $locked = StockBalance::query()
                ->where('business_id', $businessId)
                ->where('product_id', $duplicateId)
                ->get();

            foreach ($locked as $row) {
                $hasStock = ! BigDecimal::of($row->on_hand)->isEqualTo(BigDecimal::zero())
                    || ! BigDecimal::of($row->reserved)->isEqualTo(BigDecimal::zero());

                if ($row->variant_id !== null && $hasStock) {
                    throw ValidationException::withMessages([
                        'duplicate' => trans('catalog.merge_has_variant_stock'),
                    ]);
                }
            }

            $movedQuantity = BigDecimal::zero();

            foreach ($locked as $row) {
                $onHand = BigDecimal::of($row->on_hand);

                if ($onHand->isEqualTo(BigDecimal::zero())) {
                    continue;
                }

                $average = (string) $row->average_cost;
                $warehouseId = (int) $row->warehouse_id;

                app(RecordStockMovementAction::class)($business, [
                    'warehouse_id' => $warehouseId,
                    'product_id' => $duplicateId,
                    'movement_type' => StockMovement::TYPE_TRANSFER_OUT,
                    'source_type' => 'product_merge',
                    'source_id' => $duplicateId,
                    'source_number' => $duplicate->sku,
                    'unit_quantity' => (string) $onHand->negated()->toScale(3, RoundingMode::HalfUp),
                    'unit_cost' => $average,
                ], $actor);

                app(RecordStockMovementAction::class)($business, [
                    'warehouse_id' => $warehouseId,
                    'product_id' => $survivorId,
                    'movement_type' => StockMovement::TYPE_TRANSFER_IN,
                    'source_type' => 'product_merge',
                    'source_id' => $duplicateId,
                    'source_number' => $duplicate->sku,
                    'unit_quantity' => (string) $onHand->toScale(3, RoundingMode::HalfUp),
                    'unit_cost' => $average,
                ], $actor);

                $movedQuantity = $movedQuantity->plus($onHand);
            }

            $movedReservations = 0;

            $reservations = StockReservation::query()
                ->where('business_id', $businessId)
                ->where('product_id', $duplicateId)
                ->where('status', StockReservation::STATUS_ACTIVE)
                ->get();

            foreach ($reservations as $reservation) {
                $outstanding = $reservation->outstandingQuantity();

                if (BigDecimal::of($outstanding)->isGreaterThan(BigDecimal::zero())) {
                    $duplicateBalance = ReservedStock::lockBalance(
                        $business,
                        (int) $reservation->warehouse_id,
                        $duplicateId,
                        $reservation->variant_id !== null ? (int) $reservation->variant_id : null,
                    );
                    $survivorBalance = ReservedStock::lockBalance(
                        $business,
                        (int) $reservation->warehouse_id,
                        $survivorId,
                        $reservation->variant_id !== null ? (int) $reservation->variant_id : null,
                    );

                    ReservedStock::adjustReserved($duplicateBalance, (string) BigDecimal::of($outstanding)->negated()->toScale(3, RoundingMode::HalfUp));
                    ReservedStock::adjustReserved($survivorBalance, $outstanding);
                }

                $reservation->update(['product_id' => $survivorId]);
                $movedReservations++;
            }

            $movedRolls = CableRoll::query()
                ->where('business_id', $businessId)
                ->where('product_id', $duplicateId)
                ->where('remaining_length_m', '>', '0.000')
                ->update(['product_id' => $survivorId]);

            return [
                'moved_quantity' => (string) $movedQuantity->toScale(3, RoundingMode::HalfUp),
                'moved_reservations' => $movedReservations,
                'moved_rolls' => $movedRolls,
            ];
        }));
    }
}

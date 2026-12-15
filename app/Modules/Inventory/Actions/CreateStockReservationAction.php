<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\ReservedStock;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a stock reservation (F6.8):
 * a hold on real stock for an order
 * or a deposit (Phase 8). The available
 * check runs under the balance row
 * lock, so two parallel checkouts for
 * the last units cannot both pass
 * (E6.9; true parallelism is not
 * testable on sqlite — the lock is the
 * guard, as in F5.7/F6.2).
 *
 * A reservation is a promise of REAL
 * stock: it is refused beyond the
 * available quantity EVEN when the
 * business setting `negative_stock_allowed`
 * is true. That setting governs sales
 * issues, not reservations.
 *
 * Before the check, the due
 * reservations for the key are lazily
 * expired — an expired-but-unswept
 * reservation must not block a new one.
 *
 * @param  array{warehouse_id: int, product_id: int, variant_id?: int|null, quantity: string, source_type?: string|null, source_id?: int|null, source_number?: string|null, expires_at?: string|null, notes?: string|null}  $data
 */
final class CreateStockReservationAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var array{warehouse_id: int, product_id: int, variant_id?: int|null, quantity: string, source_type?: string|null, source_id?: int|null, source_number?: string|null, expires_at?: string|null, notes?: string|null} $data */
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

        $quantity = BigDecimal::of($data['quantity']);

        if ($quantity->isNegative() || $quantity->isZero()) {
            throw ValidationException::withMessages([
                'quantity' => trans('stock.reservation_quantity_positive'),
            ]);
        }

        $variantId = $data['variant_id'] ?? null;

        return DB::transaction(function () use ($business, $data, $actor, $warehouse, $product, $quantity, $variantId): StockReservation {
            // Lazy expiry first: a due
            // reservation must not block
            // this one.
            app(ExpireStockReservationsAction::class)->expireKey(
                $business,
                (int) $warehouse->getKey(),
                (int) $product->getKey(),
                $variantId,
                $actor,
            );

            // F6.9 (ADR-006): the document
            // sequence row comes BEFORE any
            // balance lock. A refused
            // reservation wastes a number —
            // a gap, acceptable per F6.3.
            [$number] = app(DocumentNumberService::class)->nextRaw(
                (int) $business->getKey(), null, 'stock_reservation', 'RSV-', 4,
            );
            $reservationNumber = 'RSV-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

            $balance = ReservedStock::lockBalance(
                $business,
                (int) $warehouse->getKey(),
                (int) $product->getKey(),
                $variantId,
            );

            $available = BigDecimal::of($balance->on_hand)
                ->minus(BigDecimal::of($balance->reserved ?? '0.000'));

            if ($quantity->compareTo($available) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => trans('stock.reservation_insufficient_available'),
                ]);
            }

            $reservation = StockReservation::create([
                'business_id' => $business->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'product_id' => $product->getKey(),
                'variant_id' => $variantId,
                'reservation_number' => $reservationNumber,
                'source_type' => $data['source_type'] ?? 'manual',
                'source_id' => $data['source_id'] ?? null,
                'source_number' => $data['source_number'] ?? null,
                'quantity' => (string) $quantity->toScale(3, RoundingMode::HalfUp),
                'status' => StockReservation::STATUS_ACTIVE,
                'expires_at' => $data['expires_at'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            ReservedStock::adjustReserved($balance, (string) $quantity->toScale(3, RoundingMode::HalfUp));

            AuditLogger::record('stock.reservation_created', $reservation, [
                'quantity' => (string) $quantity->toScale(3, RoundingMode::HalfUp),
            ], $actor, (int) $business->getKey());

            return $reservation;
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostingService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The ONLY writer of the stock ledger
 * (F6.2): every stock producer (F6.3–F6.6,
 * F6.12, F7, F8) calls this action. It
 * validates the warehouse/product in-business,
 * the movement type, and the non-zero signed
 * base quantity, then writes the movement
 * and updates the balance row in the same
 * transaction, under a row lock on the
 * balance row (the F5.7 cash-movement
 * pattern). The lock is taken in ascending
 * composite-key order (business/warehouse/
 * product/variant) per the F6.9 lock-order
 * ADR — a single-key write has one lock.
 *
 * An outflow that would take the balance
 * below zero is refused when the business
 * setting `negative_stock_allowed` is
 * false (the default); when it is true the
 * outflow posts and the balance goes
 * negative, and the CostingService (F6.7)
 * flags the provisional portion and
 * corrects it on the next receipt.
 *
 * @param  array{warehouse_id: int, product_id: int, variant_id?: int|null, cable_roll_id?: int|null, movement_type: string, source_type: string, source_id?: int|null, source_number?: string|null, unit_id?: int|null, unit_quantity: string, conversion_factor?: string, unit_cost?: string}  $data
 */
final class RecordStockMovementAction extends Action
{
    protected function handle(mixed ...$args): StockMovement
    {
        /** @var Business $business */
        /** @var array{warehouse_id: int, product_id: int, variant_id?: int|null, cable_roll_id?: int|null, movement_type: string, source_type: string, source_id?: int|null, source_number?: string|null, unit_id?: int|null, unit_quantity: string, conversion_factor?: string, unit_cost?: string} $data */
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

        if (! in_array($data['movement_type'], StockMovement::TYPES, true)) {
            throw ValidationException::withMessages([
                'movement_type' => trans('stock.type_unknown'),
            ]);
        }

        // F15.3 D8: consignment stock and owned stock never
        // mix. INTO a consignment warehouse only a receipt
        // from the consignor or a sales return restock may
        // move stock; OUT of it only the sale itself or an
        // unsold return. Everything else (ordinary purchase
        // receipts, transfers, adjustments) is refused here
        // — the consignment actions are the only writers.
        if ($warehouse->isConsignment()) {
            $allowedIn = ['consignment_receipt', 'sales_return'];
            $allowedOut = ['sales_invoice', 'consignment_return'];
            $quantity = BigDecimal::of($data['unit_quantity'])->multipliedBy(BigDecimal::of($data['conversion_factor'] ?? '1'));

            $allowed = $quantity->isNegative()
                ? in_array($data['source_type'], $allowedOut, true)
                : in_array($data['source_type'], $allowedIn, true);

            if (! $allowed) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('stock.consignment_boundary'),
                ]);
            }
        }

        $factor = BigDecimal::of($data['conversion_factor'] ?? '1');
        $unitQuantity = BigDecimal::of($data['unit_quantity']);
        $baseQuantity = $unitQuantity->multipliedBy($factor)->toScale(3, RoundingMode::HalfUp);

        if ($baseQuantity->isZero()) {
            throw ValidationException::withMessages([
                'unit_quantity' => trans('stock.quantity_zero'),
            ]);
        }

        $variantId = $data['variant_id'] ?? null;

        return DB::transaction(function () use ($business, $data, $actor, $warehouse, $product, $baseQuantity, $variantId, $unitQuantity, $factor): StockMovement {
            $balance = StockBalance::query()
                ->where('business_id', $business->getKey())
                ->where('warehouse_id', $warehouse->getKey())
                ->where('product_id', $product->getKey())
                ->where('variant_key', $variantId ?? 0)
                ->lockForUpdate()
                ->first();

            if ($balance === null) {
                $balance = StockBalance::create([
                    'business_id' => $business->getKey(),
                    'warehouse_id' => $warehouse->getKey(),
                    'product_id' => $product->getKey(),
                    'variant_id' => $variantId,
                    'variant_key' => $variantId ?? 0,
                    'on_hand' => '0.000',
                    'reserved' => '0.000',
                    'average_cost' => '0.0000',
                    'provisional_quantity' => '0.000',
                    'provisional_cost' => '0.0000',
                ]);
            }

            $newOnHand = BigDecimal::of($balance->on_hand)->plus($baseQuantity);

            $negativeAllowed = $business->settings !== null && $business->settings->negative_stock_allowed;

            if ($newOnHand->isNegative() && ! $negativeAllowed) {
                throw ValidationException::withMessages([
                    'unit_quantity' => trans('stock.negative_forbidden'),
                ]);
            }

            $onHandBefore = (string) $balance->on_hand;

            $movement = StockMovement::create([
                'business_id' => $business->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'product_id' => $product->getKey(),
                'variant_id' => $variantId,
                'cable_roll_id' => $data['cable_roll_id'] ?? null,
                'movement_type' => $data['movement_type'],
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'] ?? null,
                'source_number' => $data['source_number'] ?? null,
                'unit_id' => $data['unit_id'] ?? null,
                'unit_quantity' => (string) $unitQuantity->toScale(3, RoundingMode::HalfUp),
                'conversion_factor_snapshot' => (string) $factor->toScale(8, RoundingMode::HalfUp),
                'base_quantity' => (string) $baseQuantity,
                'unit_cost' => $data['unit_cost'] ?? '0.0000',
                'created_by' => $actor->getKey(),
                // The ledger's date column: the
                // model disables timestamps, so
                // the writer stamps it (the F7.8
                // velocity window reads it).
                'created_at' => CarbonImmutable::now(),
            ]);

            $balance->update(['on_hand' => (string) $newOnHand->toScale(3, RoundingMode::HalfUp)]);

            // F6.7: the moving weighted
            // average, the provisional-cost
            // flag, and the late-receipt
            // correction — in the same
            // transaction as the movement.
            app(CostingService::class)->apply($business, $movement, $balance, $onHandBefore, $actor);

            AuditLogger::record('stock.movement_recorded', $movement, [
                'movement_type' => $movement->movement_type,
                'base_quantity' => $movement->base_quantity,
            ]);

            return $movement;
        });
    }
}

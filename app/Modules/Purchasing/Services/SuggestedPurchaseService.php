<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The suggested purchase list (F7.8).
 * Computed live — never stored, so it
 * can never go stale. For each ACTIVE
 * product in the business, the on-hand
 * is the sum of the SELLABLE warehouses
 * only (quarantine / damaged / in-transit
 * goods cannot be sold). Two reasons to
 * suggest:
 *
 * - Below minimum: on-hand < minimum_stock.
 *   The quantity is `reorder_quantity`
 *   when set, else `minimum_stock − on_hand`.
 * - Fast-moving: the daily velocity is the
 *   `sale_issue` base quantity of the last
 *   30 days / 30. When the velocity is
 *   above zero, the projected run-out is
 *   on-hand / velocity in days; the item is
 *   suggested when the run-out is ≤ 7 days
 *   (a documented constant — no lead time
 *   exists on the supplier yet). The
 *   quantity is a month's cover (velocity ×
 *   30) minus on-hand.
 *
 * When both reasons apply, the larger
 * quantity wins and both reasons are
 * shown. The unit cost is the last
 * purchase cost from any supplier (the
 * F7.6 intelligence), or 0.0000 when no
 * purchase exists yet.
 *
 * @return list<array{product_id: int, product_name: string, sku: string, on_hand: string, minimum_stock: string, velocity_per_day: string, run_out_days: string|null, suggested_quantity: string, unit_cost: string, reasons: list<string>, supplier_id: int|null, supplier_name: string|null}>
 */
final class SuggestedPurchaseService
{
    /** Days of sales history the velocity is measured over. */
    public const VELOCITY_DAYS = 30;

    /** Suggest a fast-moving item when it runs out within this many days. */
    public const RUN_OUT_THRESHOLD_DAYS = 7;

    public function __construct(
        private readonly PurchasePriceIntelligenceService $intelligence,
    ) {}

    /** @return list<array{product_id: int, product_name: string, sku: string, on_hand: string, minimum_stock: string, velocity_per_day: string, run_out_days: string|null, suggested_quantity: string, unit_cost: string, reasons: list<string>, supplier_id: int|null, supplier_name: string|null}> */
    public function suggestions(Business $business): array
    {
        $businessId = (int) $business->getKey();

        $sellableWarehouseIds = Warehouse::query()
            ->where('business_id', $businessId)
            ->where('warehouse_type', Warehouse::TYPE_SELLABLE)
            ->pluck('id')
            ->all();

        if ($sellableWarehouseIds === []) {
            return [];
        }

        $onHand = DB::table('stock_balances')
            ->where('business_id', $businessId)
            ->whereIn('warehouse_id', $sellableWarehouseIds)
            ->selectRaw('product_id, SUM(on_hand) as on_hand')
            ->groupBy('product_id')
            ->pluck('on_hand', 'product_id')
            ->all();

        $since = CarbonImmutable::now()->subDays(self::VELOCITY_DAYS);

        $sold = DB::table('stock_movements')
            ->where('business_id', $businessId)
            ->where('movement_type', StockMovement::TYPE_SALE_ISSUE)
            ->where('created_at', '>=', $since->toDateTimeString())
            ->selectRaw('product_id, SUM(ABS(base_quantity)) as sold_qty')
            ->groupBy('product_id')
            ->pluck('sold_qty', 'product_id')
            ->all();

        $products = Product::query()
            ->where('business_id', $businessId)
            ->where('status', Product::STATUS_ACTIVE)
            ->with('defaultSupplier:id,name')
            ->orderBy('name_ar')
            ->get();

        // The last purchase cost, once for the whole catalogue: the
        // loop used to ask the intelligence service per product, which
        // cost two queries each (history + average cost) — 20,000 on a
        // 10,000-product shop.
        $lastCosts = $this->intelligence->lastCostsFor(
            $business,
            $products->map(fn (Product $product): int => (int) $product->getKey())->all(),
        );

        $suggestions = [];

        foreach ($products as $product) {
            $productId = (int) $product->getKey();
            $hand = BigDecimal::of((string) ($onHand[$productId] ?? '0'));
            $minimum = BigDecimal::of((string) $product->minimum_stock);
            $soldQty = BigDecimal::of((string) ($sold[$productId] ?? '0'));
            $velocity = $soldQty
                ->dividedBy(BigDecimal::of((string) self::VELOCITY_DAYS), 4, RoundingMode::HalfUp);

            $reasons = [];
            $quantity = null;

            if ($hand->compareTo($minimum) < 0) {
                $reasons[] = 'below_minimum';
                $reorder = BigDecimal::of((string) $product->reorder_quantity);

                $quantity = $reorder->compareTo(BigDecimal::zero()) > 0
                    ? $reorder
                    : $minimum->minus($hand);
            }

            $runOutDays = null;

            if ($velocity->compareTo(BigDecimal::zero()) > 0) {
                $runOutDays = $hand->dividedBy($velocity, 2, RoundingMode::HalfUp);

                if ($runOutDays->compareTo(BigDecimal::of((string) self::RUN_OUT_THRESHOLD_DAYS)) <= 0) {
                    $reasons[] = 'fast_moving';
                    // A month's cover is the raw 30-day
                    // sold quantity, not the rounded
                    // velocity × 30 (which drifts by a
                    // thousandth).
                    $cover = $soldQty->minus($hand);

                    if ($quantity === null || $cover->compareTo($quantity) > 0) {
                        $quantity = $cover;
                    }
                }
            }

            if ($reasons === [] || $quantity === null) {
                continue;
            }

            $quantity = $quantity->toScale(3, RoundingMode::Ceiling);

            if ($quantity->compareTo(BigDecimal::of('1')) < 0) {
                $quantity = BigDecimal::of('1');
            }

            $suggestions[] = [
                'product_id' => $productId,
                'product_name' => $product->name_ar,
                'sku' => $product->sku,
                'on_hand' => $hand->toScale(3)->__toString(),
                'minimum_stock' => $minimum->toScale(3)->__toString(),
                'velocity_per_day' => $velocity->toScale(4)->__toString(),
                'run_out_days' => $runOutDays !== null ? $runOutDays->__toString() : null,
                'suggested_quantity' => $quantity->__toString(),
                'unit_cost' => $lastCosts[$productId] ?? '0.0000',
                'reasons' => $reasons,
                'supplier_id' => $product->default_supplier_id !== null ? (int) $product->default_supplier_id : null,
                'supplier_name' => $product->defaultSupplier !== null ? $product->defaultSupplier->name : null,
            ];
        }

        return $suggestions;
    }
}

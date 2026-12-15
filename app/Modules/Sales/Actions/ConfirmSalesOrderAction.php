<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\CreateStockReservationAction;
use App\Modules\Inventory\Services\StockAvailabilityService;
use App\Modules\Sales\Models\SalesOrder;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Confirms a DRAFT sales order (F8.8). The
 * order becomes a commitment: its lines,
 * customer and warehouse freeze, and — when
 * the order names a warehouse — stock is
 * reserved per line (F6.8) for what is
 * available: min(available, ordered), in
 * base units, source `sales_order`, expiry
 * 7 days. A line short of stock is flagged
 * `awaiting_arrival` and appears in the
 * awaiting-arrival list (the F7.8 link).
 * An expired reservation does NOT cancel
 * the order — it only frees the stock.
 * Without a warehouse there is nothing to
 * reserve against; the fulfillment names
 * the warehouse then.
 */
final class ConfirmSalesOrderAction extends Action
{
    public function __construct(
        private readonly StockAvailabilityService $availability,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesOrder $order */
        /** @var User $actor */
        [$business, $order, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $order->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'order' => trans('sales.order_foreign'),
            ]);
        }

        if (! $order->isDraft()) {
            throw ValidationException::withMessages([
                'order' => trans('sales.order_not_confirmable'),
            ]);
        }

        return DB::transaction(function () use ($business, $businessId, $order, $actor): SalesOrder {
            $order->loadMissing('lines');

            if ($order->warehouse_id !== null) {
                $warehouseId = (int) $order->warehouse_id;

                foreach ($order->lines as $line) {
                    $wanted = BigDecimal::of($line->base_quantity);
                    $available = BigDecimal::of($this->availability->availableFor(
                        $business,
                        $warehouseId,
                        (int) $line->product_id,
                        $line->variant_id !== null ? (int) $line->variant_id : null,
                    ));

                    $toReserve = $wanted->compareTo($available) > 0 ? $available : $wanted;

                    if ($toReserve->isPositive()) {
                        app(CreateStockReservationAction::class)($business, [
                            'warehouse_id' => $warehouseId,
                            'product_id' => (int) $line->product_id,
                            'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                            'quantity' => (string) $toReserve->toScale(3, RoundingMode::HalfUp),
                            'source_type' => 'sales_order',
                            'source_id' => (int) $order->getKey(),
                            'source_number' => $order->document_number,
                            'expires_at' => CarbonImmutable::now()->addDays(7)->toDateTimeString(),
                            'notes' => $order->document_number,
                        ], $actor);
                    }

                    $line->update([
                        'awaiting_arrival' => $toReserve->compareTo($wanted) < 0,
                    ]);
                }
            }

            $order->update([
                'status' => SalesOrder::STATUS_CONFIRMED,
                'confirmed_at' => CarbonImmutable::now(),
            ]);

            AuditLogger::record('sales.order_confirmed', $order, [
                'status' => ['old' => 'draft', 'new' => 'confirmed'], 'posted_by' => $order->posted_by,
                'document_number' => $order->document_number,
                'warehouse_id' => $order->warehouse_id,
            ], $actor, $businessId);

            return $order->refresh();
        });
    }
}

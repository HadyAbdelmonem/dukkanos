<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesOrder;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a DRAFT sales order (F8.8). A
 * draft has no commitments — no reservation,
 * no fulfillment — but once it holds a
 * deposit it holds money, and deleting it
 * would orphan the advance: an order with
 * any deposit is cancelled, not deleted.
 * Confirmed and later orders are never
 * deleted (cancellation is the way out).
 */
final class DeleteSalesOrderAction extends Action
{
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
                'order' => trans('sales.order_not_deletable'),
            ]);
        }

        if ($order->deposits()->exists()) {
            throw ValidationException::withMessages([
                'order' => trans('sales.order_has_deposits'),
            ]);
        }

        return DB::transaction(function () use ($businessId, $order, $actor): bool {
            AuditLogger::record('sales.order_deleted', $order, [
                'document_number' => $order->document_number,
            ], $actor, $businessId);

            return (bool) $order->delete();
        });
    }
}

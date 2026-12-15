<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Closes a purchase order (F7.2): the
 * unreceived remainder is abandoned. From
 * `approved` / `partially_received` /
 * `received` only. A closed order cannot
 * be converted — the remainder is gone.
 */
final class ClosePurchaseOrderAction extends Action
{
    protected function handle(mixed ...$args): PurchaseOrder
    {
        /** @var PurchaseOrder $order */
        /** @var User $actor */
        [$order, $actor] = $args;

        if (! in_array($order->status, [
            PurchaseOrder::STATUS_APPROVED,
            PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
            PurchaseOrder::STATUS_RECEIVED,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.order_not_closable'),
            ]);
        }

        $order->update(['status' => PurchaseOrder::STATUS_CLOSED]);

        AuditLogger::record('purchasing.order_closed', $order, [
            'document_number' => $order->document_number,
        ], $actor, (int) $order->business_id);

        return $order->fresh();
    }
}

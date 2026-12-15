<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a purchase order (F7.2). Only
 * from `draft` / `approved` — once any
 * quantity is received the order is a
 * fact, and cancelling it would orphan
 * the posted invoices behind it.
 */
final class CancelPurchaseOrderAction extends Action
{
    protected function handle(mixed ...$args): PurchaseOrder
    {
        /** @var PurchaseOrder $order */
        /** @var User $actor */
        [$order, $actor] = $args;

        if (! $order->isDraft() && ! $order->isApproved()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.order_not_cancellable'),
            ]);
        }

        $order->update(['status' => PurchaseOrder::STATUS_CANCELLED]);

        AuditLogger::record('purchasing.order_cancelled', $order, [
            'document_number' => $order->document_number,
        ], $actor, (int) $order->business_id);

        return $order->fresh();
    }
}

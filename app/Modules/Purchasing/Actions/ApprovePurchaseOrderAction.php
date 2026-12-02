<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Identity\Models\User;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Approves a purchase order (F7.2). From
 * `pending_approval` the approver must
 * differ from the creator when the rule's
 * `maker_checker` is on (the F5.8 pattern).
 * From `draft` the rule is consulted too:
 * when approval is required (an enabled
 * rule at or above its threshold — or a
 * null threshold) and the actor is the
 * creator with maker-checker on, the order
 * moves to `pending_approval` instead of
 * `approved`, so a different user must
 * approve it.
 */
final class ApprovePurchaseOrderAction extends Action
{
    protected function handle(mixed ...$args): PurchaseOrder
    {
        /** @var PurchaseOrder $order */
        /** @var User $actor */
        [$order, $actor] = $args;

        if (! $order->isDraft() && ! $order->isPendingApproval()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.order_not_approvable'),
            ]);
        }

        $rule = ApprovalRule::query()
            ->where('business_id', $order->business_id)
            ->where('action', ApprovalRule::ACTION_PURCHASE_ORDER)
            ->where('enabled', true)
            ->first();

        $needsApproval = $rule !== null
            && ($rule->threshold_amount === null
                || $order->totalAmount()->compareTo(BigDecimal::of($rule->threshold_amount)) >= 0);

        if ($order->isPendingApproval()) {
            if ($rule !== null && $rule->maker_checker && (int) $order->created_by === (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'status' => trans('purchasing.order_self_approval'),
                ]);
            }

            $order->update([
                'status' => PurchaseOrder::STATUS_APPROVED,
                'approved_by' => $actor->getKey(),
            ]);
        } elseif ($needsApproval && $rule->maker_checker && (int) $order->created_by === (int) $actor->getKey()) {
            $order->update(['status' => PurchaseOrder::STATUS_PENDING_APPROVAL]);
        } else {
            $order->update([
                'status' => PurchaseOrder::STATUS_APPROVED,
                'approved_by' => $actor->getKey(),
            ]);
        }

        AuditLogger::record('purchasing.order_approved', $order, [
            'document_number' => $order->document_number,
            'status' => $order->status,
        ], $actor, (int) $order->business_id);

        return $order->fresh();
    }
}

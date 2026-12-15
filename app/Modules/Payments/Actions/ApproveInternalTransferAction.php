<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\InternalTransfer;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Approves a transfer that is waiting for
 * approval (F5.8, E5.16). When the F2.9
 * rule's maker-checker is on, the approver
 * must differ from the creator — a
 * self-approval is refused.
 */
final class ApproveInternalTransferAction extends Action
{
    protected function handle(mixed ...$args): InternalTransfer
    {
        /** @var Business $business */
        /** @var InternalTransfer $transfer */
        /** @var User $actor */
        [$business, $transfer, $actor] = $args;

        if ((int) $transfer->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'transfer' => trans('internal_transfers.transfer_foreign'),
            ]);
        }

        if ($transfer->status !== InternalTransfer::STATUS_PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'status' => trans('internal_transfers.not_pending_approval'),
            ]);
        }

        $rule = ApprovalRule::query()
            ->where('business_id', $business->getKey())
            ->where('action', ApprovalRule::ACTION_CASH_TRANSFER)
            ->where('enabled', true)
            ->first();

        if ($rule !== null && $rule->maker_checker && (int) $transfer->created_by === (int) $actor->getKey()) {
            throw ValidationException::withMessages([
                'approved_by' => trans('internal_transfers.self_approval_refused'),
            ]);
        }

        $transfer->update([
            'status' => InternalTransfer::STATUS_APPROVED,
            'approved_by' => $actor->getKey(),
        ]);

        AuditLogger::record('payments.transfer_approved', $transfer, [
            'status' => ['old' => InternalTransfer::STATUS_PENDING_APPROVAL, 'new' => InternalTransfer::STATUS_APPROVED],
            'approved_by' => $actor->getKey(),
            'transfer_number' => $transfer->transfer_number,
        ], $actor, (int) $business->getKey());

        // Approval is the moment the money moves: the paired movements
        // and journals post here, exactly once. Dispatch refuses any
        // status other than approved, so a second approval cannot post
        // a second time.
        return app(DispatchInternalTransferAction::class)($business, $transfer->fresh(), $actor);
    }
}

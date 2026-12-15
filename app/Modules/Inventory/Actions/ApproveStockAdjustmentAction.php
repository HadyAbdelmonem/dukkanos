<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Approves a pending stock adjustment
 * (F6.4): the maker-checker rule applies
 * (the F5.8 pattern) — when the approval
 * rule for action `adjustment` has
 * `maker_checker` on, the approver must
 * differ from the creator. Approving posts
 * the movement and the journal through
 * PostStockAdjustmentAction.
 */
final class ApproveStockAdjustmentAction extends Action
{
    protected function handle(mixed ...$args): StockAdjustment
    {
        /** @var StockAdjustment $adjustment */
        /** @var User $actor */
        [$adjustment, $actor] = $args;

        if ($adjustment->status !== StockAdjustment::STATUS_PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'status' => trans('stock.adjustment_not_pending'),
            ]);
        }

        $rule = ApprovalRule::query()
            ->where('business_id', $adjustment->business_id)
            ->where('action', ApprovalRule::ACTION_ADJUSTMENT)
            ->where('enabled', true)
            ->first();

        if ($rule !== null && $rule->maker_checker && (int) $adjustment->created_by === (int) $actor->getKey()) {
            throw ValidationException::withMessages([
                'status' => trans('stock.adjustment_self_approval'),
            ]);
        }

        $adjustment->update(['approved_by' => $actor->getKey()]);

        AuditLogger::record('inventory.adjustment_approved', $adjustment, [
            'status' => ['old' => StockAdjustment::STATUS_PENDING_APPROVAL, 'new' => StockAdjustment::STATUS_POSTED],
            'approved_by' => $actor->getKey(),
        ], $actor, (int) $adjustment->business_id);

        return app(PostStockAdjustmentAction::class)($adjustment->fresh(), $actor);
    }
}

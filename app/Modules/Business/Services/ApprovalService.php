<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\ApprovalRequest;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Maker-checker approvals (F2.9, E2.7). A plain service (not a
 * base Action — it has several methods and its own transaction
 * boundaries).
 *
 * The service never decides which permission a checker needs:
 * the feature that owns the workflow names it (F5.8 passes
 * `cash_account.approve_transfer`). The service enforces it.
 * Likewise the service never invents a rule: with no rule for
 * the action, approval is not required.
 */
final class ApprovalService
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    /**
     * Is approval required for this action at this amount? No rule
     * (or a disabled rule) means no approval. A null threshold
     * means approval is always required.
     */
    public function approvalRequired(Business $business, string $action, string $amount): bool
    {
        /** @var ApprovalRule|null $rule */
        $rule = ApprovalRule::query()
            ->where('business_id', $business->getKey())
            ->where('action', $action)
            ->first();

        if ($rule === null || ! $rule->enabled) {
            return false;
        }

        if ($rule->threshold_amount === null) {
            return true;
        }

        return bccomp($amount, (string) $rule->threshold_amount, 4) >= 0;
    }

    public function requestApproval(
        Business $business,
        User $maker,
        string $action,
        Model $approvable,
        string $amount,
    ): ApprovalRequest {
        return DB::transaction(function () use ($business, $maker, $action, $approvable, $amount) {
            /** @var ApprovalRequest $request */
            $request = ApprovalRequest::create([
                'business_id' => $business->getKey(),
                'approvable_type' => $approvable::class,
                'approvable_id' => $approvable->getKey(),
                'action' => $action,
                'amount' => $amount,
                'maker_user_id' => $maker->getKey(),
                'status' => ApprovalRequest::STATUS_PENDING,
            ]);

            AuditLogger::record('approval.requested', $request, [
                'action' => $action,
                'amount' => $amount,
            ], $maker, $business->getKey());

            return $request;
        });
    }

    /**
     * Decide a pending request. The checker must hold the
     * workflow's approval permission in this business, must not
     * be the maker when the rule's maker-checker is on, and must
     * give a reason. A decided request cannot be decided again.
     *
     * The optional scope ids let the workflow scope the check —
     * F5.8's transfer flow passes the source account (and its
     * branch) so a branch-scoped approver can approve within
     * their branch.
     */
    public function decide(
        ApprovalRequest $request,
        User $checker,
        string $decision,
        string $reason,
        string $approvalPermission,
        ?int $branchId = null,
        ?int $cashAccountId = null,
    ): ApprovalRequest {
        if ($request->status !== ApprovalRequest::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'approval' => trans('approval.already_decided'),
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => trans('approval.reason_required'),
            ]);
        }

        if (! in_array($decision, [ApprovalRequest::STATUS_APPROVED, ApprovalRequest::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages([
                'decision' => trans('approval.invalid_decision'),
            ]);
        }

        /** @var Business $business */
        $business = $request->business()->firstOrFail();

        if (! $this->permissions->userCan($checker, $business, $approvalPermission, branchId: $branchId, cashAccountId: $cashAccountId)) {
            throw ValidationException::withMessages([
                'approval' => trans('approval.not_authorized'),
            ]);
        }

        /** @var ApprovalRule|null $rule */
        $rule = ApprovalRule::query()
            ->where('business_id', $business->getKey())
            ->where('action', $request->action)
            ->first();

        if ($rule !== null && $rule->maker_checker && (int) $request->maker_user_id === (int) $checker->getKey()) {
            throw ValidationException::withMessages([
                'approval' => trans('approval.self_approval'),
            ]);
        }

        return DB::transaction(function () use ($request, $checker, $decision, $reason, $business) {
            $request->update([
                'status' => $decision,
                'checker_user_id' => $checker->getKey(),
                'reason' => $reason,
                'decided_at' => now(),
            ]);

            AuditLogger::record(
                $decision === ApprovalRequest::STATUS_APPROVED ? 'approval.approved' : 'approval.rejected',
                $request,
                ['reason' => $reason],
                $checker,
                $business->getKey(),
            );

            return $request;
        });
    }
}

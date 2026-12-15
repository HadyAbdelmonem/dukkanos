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
use Illuminate\Support\Facades\Hash;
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

    /**
     * Has an approved request for this action
     * on this record? The post action uses it
     * to honour an approval granted at the
     * draft's creation (F8.5).
     */
    public function hasApprovedRequest(Business $business, string $action, Model $approvable): bool
    {
        return ApprovalRequest::query()
            ->where('business_id', $business->getKey())
            ->where('action', $action)
            ->where('approvable_type', $approvable::class)
            ->where('approvable_id', $approvable->getKey())
            ->where('status', ApprovalRequest::STATUS_APPROVED)
            ->exists();
    }

    /**
     * Verify an inline approval payload (the F8.5/F8.6 POS pattern:
     * the manager types their own email + password + a reason at
     * the moment of the sale, and the server verifies them). A
     * missing payload returns null (the caller decides whether
     * one is needed); any failure throws 422 and nothing is
     * written. The approver must be an ACTIVE member of this
     * business, the password must match, they must hold the
     * named permission, and they must not be the maker. 2FA for
     * the approver is NOT verified here (the approver is not
     * starting a session); that is F12.9 scope.
     *
     * @param  array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null  $approval
     */
    public function verifyApprover(Business $business, User $maker, ?array $approval, string $permission): ?User
    {
        if ($approval === null) {
            return null;
        }

        $email = trim((string) ($approval['approver_email'] ?? ''));
        $password = (string) ($approval['approver_password'] ?? '');
        $reason = trim((string) ($approval['reason'] ?? ''));

        if ($email === '' || $password === '' || $reason === '') {
            throw ValidationException::withMessages([
                'approval' => trans('sales.approval_incomplete'),
            ]);
        }

        /** @var User|null $approver */
        $approver = User::query()->where('email', $email)->first();

        if ($approver === null || ! Hash::check($password, (string) $approver->password)) {
            throw ValidationException::withMessages([
                'approval' => trans('sales.approval_denied'),
            ]);
        }

        if ((int) $approver->getKey() === (int) $maker->getKey()) {
            throw ValidationException::withMessages([
                'approval' => trans('sales.approval_self'),
            ]);
        }

        if (! $this->permissions->userCan($approver, $business, $permission)) {
            throw ValidationException::withMessages([
                'approval' => trans('sales.approval_denied'),
            ]);
        }

        return $approver;
    }

    /**
     * Record an approved inline approval on a record: an F2.9
     * request created and immediately decided as approved by
     * the verified approver, with the reason. The approvable
     * must already exist.
     */
    public function recordOverride(
        Business $business,
        User $maker,
        User $approver,
        Model $approvable,
        string $action,
        string $amount,
        string $reason,
        string $permission,
    ): void {
        $request = $this->requestApproval(
            $business,
            $maker,
            $action,
            $approvable,
            $amount,
        );

        $this->decide(
            $request,
            $approver,
            'approved',
            $reason,
            $permission,
        );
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

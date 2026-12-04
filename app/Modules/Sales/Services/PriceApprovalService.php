<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Services\ApprovalService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * The F8.5 price-protection policy: the
 * discount limit for an actor, and the
 * inline manager approval (approver login).
 *
 * The approval is inline because a POS
 * cannot wait for an inbox decision: the
 * manager types their own email + password
 * + a reason at the moment of the sale.
 * The server verifies the approver is an
 * ACTIVE member of this business, the
 * password matches, they hold
 * `sales.approve_price`, and they are not
 * the maker. The approval is recorded as
 * an F2.9 `ApprovalRequest` (action
 * `price_override`, amount = the invoice
 * total, status approved) through the
 * ApprovalService, so the trail — request,
 * decision, audit events — is the same
 * trail as every other approval. 2FA for
 * the approver is NOT verified here (the
 * approver is not starting a session);
 * that is F12.9 scope.
 */
final class PriceApprovalService
{
    public const ACTION_PRICE_OVERRIDE = 'price_override';

    public function __construct(
        private readonly ApprovalService $approvals,
        private readonly PermissionService $permissions,
    ) {}

    /**
     * The actor's max total discount percent,
     * or null when they have none (the owner
     * template is unlimited). The max of the
     * limits of the roles they hold in this
     * business — a cashier+manager is a
     * manager. With no configured limit for
     * a role, that role contributes nothing.
     */
    public function discountLimitFor(Business $business, User $actor): ?BigDecimal
    {
        if ($this->permissions->isOwnerOf($actor, $business)) {
            return null;
        }

        /** @var BusinessMember|null $member */
        $member = BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->first();

        if ($member === null) {
            return BigDecimal::zero();
        }

        $templates = MemberRole::query()
            ->where('business_member_id', $member->getKey())
            ->with('role:id,template')
            ->get()
            ->map(fn (MemberRole $assignment): ?string => $assignment->role?->template)
            ->filter()
            ->all();

        $limits = $business->settings->discount_limits
            ?? BusinessSettings::DEFAULT_DISCOUNT_LIMITS;

        $best = null;

        foreach ($templates as $template) {
            $limit = $limits[$template] ?? null;

            if ($limit === null) {
                continue;
            }

            $value = BigDecimal::of((string) $limit);

            if ($best === null || $value->isGreaterThan($best)) {
                $best = $value;
            }
        }

        return $best ?? BigDecimal::zero();
    }

    /**
     * Verify an inline approval payload. A
     * missing payload returns null (the
     * caller decides whether one is needed);
     * any failure throws 422 and nothing is
     * written. Delegates to the generic
     * ApprovalService check (F8.6) with the
     * price-approval permission.
     *
     * @param  array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null  $approval
     */
    public function verifyApprover(Business $business, User $maker, ?array $approval): ?User
    {
        return $this->approvals->verifyApprover($business, $maker, $approval, 'sales.approve_price');
    }

    /**
     * When violations need an approval, verify
     * the payload and return [approver, reason];
     * with no violations, null. A missing or
     * invalid payload throws 422 and nothing
     * is written.
     *
     * @param  list<array<string, mixed>>  $violations
     * @param  array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null  $approval
     * @return array{0: User, 1: string}|null
     */
    public function verifyIfNeeded(Business $business, User $maker, array $violations, ?array $approval): ?array
    {
        if ($violations === []) {
            return null;
        }

        $approver = $this->verifyApprover($business, $maker, $approval);

        if ($approver === null) {
            throw ValidationException::withMessages([
                'approval' => trans('sales.price_approval_required'),
            ]);
        }

        return [$approver, trim((string) ($approval['reason'] ?? ''))];
    }

    /**
     * Record an approved inline approval on
     * the invoice: an F2.9 request created
     * and immediately decided as approved by
     * the verified approver, with the reason.
     * The approvable must already exist.
     * Delegates to the generic record
     * (F8.6).
     */
    public function recordApproval(
        Business $business,
        User $maker,
        User $approver,
        SalesInvoice $invoice,
        string $reason,
    ): void {
        $this->approvals->recordOverride(
            $business,
            $maker,
            $approver,
            $invoice,
            self::ACTION_PRICE_OVERRIDE,
            (string) $invoice->total_amount,
            $reason,
            'sales.approve_price',
        );
    }

    public function hasApprovedOverride(Business $business, SalesInvoice $invoice): bool
    {
        return $this->approvals->hasApprovedRequest(
            $business,
            self::ACTION_PRICE_OVERRIDE,
            $invoice,
        );
    }
}

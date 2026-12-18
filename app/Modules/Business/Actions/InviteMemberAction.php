<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Business\Support\SeatUsage;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Audit\AuditLogger;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invite someone into a business (Phase 19, F19.1/F19.2/F19.5).
 *
 * Creates ONE `business_invitations` row with a hashed token, the
 * invited email/name, role + branch/warehouse/cash-account scope
 * and an expiry — and nothing else. For an email with no account
 * there is still no `users` row and no membership: both are
 * created at acceptance when the invitee sets a password. For an
 * existing account no second user is created and the membership
 * appears only when that account confirms while signed in (the
 * pre-Phase-19 invited-member rows keep their old path).
 *
 * A second invite to the same email replaces the pending one:
 * the old row is marked replaced and its token stops working.
 * Inviting the Owner role is owner-only + explicit confirmation
 * (F19.5/Q-6), and an owner of another shop cannot be invited as
 * owner here (one owner, one shop — P-6).
 *
 * Mail is NOT sent here: the caller sends after this transaction
 * commits, so a mail failure can never roll back the invitation.
 *
 * @return array{invitation: BusinessInvitation, raw_token: string}
 */
final class InviteMemberAction extends Action
{
    /** @return array{invitation: BusinessInvitation, raw_token: string} */
    protected function handle(mixed ...$args): array
    {
        /** @var Business $business */
        /** @var User $inviter */
        /** @var string $email */
        /** @var Role $role */
        /** @var int|null $branchId */
        /** @var int|null $cashAccountId */
        /** @var int|null $warehouseId */
        /** @var string|null $name */
        /** @var bool $confirmOwner */
        [
            $business, $inviter, $email, $role, $branchId, $cashAccountId,
            $warehouseId, $name, $confirmOwner,
        ] = array_pad($args, 9, null);

        $email = Str::lower(trim($email));
        $name = is_string($name) && trim($name) !== '' ? trim($name) : null;
        $confirmOwner = (bool) $confirmOwner;

        if ($business->isSuspended()) {
            throw ValidationException::withMessages([
                'email' => trans('platform.shop_suspended_message'),
            ]);
        }

        if ($role->business_id !== $business->getKey()) {
            throw ValidationException::withMessages([
                'role_id' => trans('members.role_not_in_business'),
            ]);
        }

        if ($branchId !== null && ! $business->branches()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('members.branch_not_in_business'),
            ]);
        }

        if ($warehouseId !== null && ! Warehouse::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $business->getKey())
            ->whereKey($warehouseId)
            ->exists()) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('members.warehouse_not_in_business'),
            ]);
        }

        if ($cashAccountId !== null && ! CashAccount::query()
            ->where('business_id', $business->getKey())
            ->whereKey($cashAccountId)
            ->exists()) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('members.cash_account_not_in_business'),
            ]);
        }

        $permissions = app(PermissionService::class);
        $permissions->assertCanGrantOwnerRole($inviter, $business, $role, $confirmOwner);

        /** @var User|null $existingUser */
        $existingUser = User::query()->where('email', $email)->first();

        if ($existingUser !== null) {
            $alreadyMember = BusinessMember::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('business_id', $business->getKey())
                ->where('user_id', $existingUser->getKey())
                ->exists();

            if ($alreadyMember) {
                throw ValidationException::withMessages([
                    'email' => trans('members.already_member'),
                ]);
            }

            if ($role->template === RoleTemplates::TEMPLATE_OWNER
                && $permissions->isOwnerOfAnotherBusiness($existingUser, $business)) {
                throw ValidationException::withMessages([
                    'email' => trans('members.owner_of_another_shop'),
                ]);
            }
        }

        // The plan's employee limit (18 Dec 2026): a shop whose plan is
        // full cannot invite one more person. The owner never takes a
        // seat, and a shop with no plan is never limited.
        if ($role->template !== RoleTemplates::TEMPLATE_OWNER) {
            SeatUsage::assertCanAddEmployee($business, $email);
        }

        // Replace the pending invitation for this email, if any.
        // A pending OWNER invitation may only be replaced by an
        // owner, so a manager cannot quietly cancel/replace it.
        $pending = BusinessInvitation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $business->getKey())
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->whereNull('replaced_at')
            ->lockForUpdate()
            ->get();

        foreach ($pending as $old) {
            if ($old->role?->template === RoleTemplates::TEMPLATE_OWNER
                && ! $permissions->isOwnerOf($inviter, $business)) {
                throw ValidationException::withMessages([
                    'email' => trans('members.owner_only_by_owner'),
                ]);
            }
        }

        foreach ($pending as $old) {
            $old->update(['replaced_at' => now()]);

            AuditLogger::record('members.invitation_replaced', $old, [
                'email' => ['old' => null, 'new' => $email],
            ], $inviter, $business->getKey());
        }

        $rawToken = Str::random(64);

        $invitation = BusinessInvitation::create([
            'business_id' => $business->getKey(),
            'email' => $email,
            'name' => $name ?? $existingUser?->name,
            'role_id' => $role->getKey(),
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'cash_account_id' => $cashAccountId,
            'invited_by' => $inviter->getKey(),
            'token_hash' => BusinessInvitation::hashToken($rawToken),
            'expires_at' => now()->addDays(
                max(1, (int) config('platform.invitation_expiry_days', 7)),
            ),
        ]);

        AuditLogger::record('members.invited', $invitation, [
            'email' => ['old' => null, 'new' => $email],
            'role' => ['old' => null, 'new' => $role->name],
            'role_template' => ['old' => null, 'new' => $role->template],
            'branch_id' => ['old' => null, 'new' => $branchId],
            'warehouse_id' => ['old' => null, 'new' => $warehouseId],
            'cash_account_id' => ['old' => null, 'new' => $cashAccountId],
            'existing_account' => ['old' => null, 'new' => $existingUser !== null],
            'owner_invite_confirmed' => [
                'old' => null,
                'new' => $role->template === RoleTemplates::TEMPLATE_OWNER && $confirmOwner,
            ],
            'expires_at' => ['old' => null, 'new' => $invitation->expires_at->toIso8601String()],
        ], $inviter, $business->getKey());

        return ['invitation' => $invitation, 'raw_token' => $rawToken];
    }
}

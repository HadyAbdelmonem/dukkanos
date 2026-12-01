<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Models\Role;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Invite a user into a business (F2.4). The invited user must
 * already exist (no public registration). Creates the member row
 * (status invited) + the role assignment, and audits it.
 */
final class InviteMemberAction extends Action
{
    protected function handle(mixed ...$args): BusinessMember
    {
        /** @var Business $business */
        /** @var User $inviter */
        [$business, $inviter, $email, $role, $branchId, $cashAccountId] = $args;

        /** @var Role $role */
        /** @var int|null $branchId */
        /** @var int|null $cashAccountId */
        /** @var string $email */
        if ($role->business_id !== $business->getKey()) {
            throw ValidationException::withMessages([
                'role_id' => trans('members.role_not_in_business'),
            ]);
        }

        if ($cashAccountId !== null) {
            $accountInBusiness = CashAccount::query()
                ->where('business_id', $business->getKey())
                ->whereKey($cashAccountId)
                ->exists();

            if (! $accountInBusiness) {
                throw ValidationException::withMessages([
                    'cash_account_id' => trans('members.cash_account_not_in_business'),
                ]);
            }
        }

        /** @var User|null $invited */
        $invited = User::query()->where('email', $email)->first();

        if ($invited === null) {
            throw ValidationException::withMessages([
                'email' => trans('members.user_not_found'),
            ]);
        }

        $existing = BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $invited->getKey())
            ->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'email' => trans('members.already_member'),
            ]);
        }

        $member = BusinessMember::create([
            'business_id' => $business->getKey(),
            'user_id' => $invited->getKey(),
            'status' => BusinessMember::STATUS_INVITED,
            'invited_at' => now(),
        ]);

        MemberRole::create([
            'business_member_id' => $member->getKey(),
            'role_id' => $role->getKey(),
            'branch_id' => $branchId,
            'cash_account_id' => $cashAccountId,
        ]);

        AuditLogger::record('members.invited', $member, [
            'email' => $email,
            'role' => $role->name,
            'branch_id' => $branchId,
            'cash_account_id' => $cashAccountId,
        ], $inviter, $business->getKey());

        return $member;
    }
}

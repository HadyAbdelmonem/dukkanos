<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Accept an invitation (Phase 19, F19.2/F19.3/F19.7).
 *
 * Two entries, one transaction, row locked so a double submit or
 * a replayed link can never create a second user or membership:
 *
 * - Token link (unknown email): the account is created NOW, with
 *   the invited email, the name captured at invite time (or the
 *   one typed here when none was captured), the chosen password,
 *   and `email_verified_at` set — holding the inbox is the proof.
 * - Existing account: no second user; the invitee must be signed
 *   in as the invited email and confirms the join. The same
 *   confirmation is reachable from "my invitations" by id.
 *
 * Refusals are distinct and honest: invalid, expired, revoked,
 * replaced, already accepted, wrong email, existing account must
 * sign in, suspended shop, already a member. Nothing is created
 * on any refusal.
 *
 * @return array{user: User, member: BusinessMember, invitation: BusinessInvitation, created_account: bool}
 */
final class AcceptInvitationAction extends Action
{
    /** @return array{user: User, member: BusinessMember, invitation: BusinessInvitation, created_account: bool} */
    protected function handle(mixed ...$args): array
    {
        /** @var array<string, mixed> $data */
        $data = $args[0];

        /** @var User|null $actor */
        $actor = $data['actor'] ?? null;

        $invitation = $this->resolve($data);

        if ($invitation === null) {
            throw ValidationException::withMessages([
                'invitation' => trans('members.invitation_invalid'),
            ]);
        }

        $expectedBusinessId = $data['expected_business_id'] ?? null;

        if ($expectedBusinessId !== null
            && (int) $expectedBusinessId !== (int) $invitation->business_id) {
            // A valid token opened under another shop's address:
            // refuse as invalid, leak nothing about the real shop.
            throw ValidationException::withMessages([
                'invitation' => trans('members.invitation_invalid'),
            ]);
        }

        $state = $invitation->state();

        if ($state !== BusinessInvitation::STATE_PENDING) {
            throw ValidationException::withMessages([
                'invitation' => trans('members.invitation_'.$state),
            ]);
        }

        $business = $invitation->business;

        if ($business === null || $business->isSuspended()) {
            throw ValidationException::withMessages([
                'invitation' => trans('platform.shop_suspended_message'),
            ]);
        }

        // Wrong-email refusals: the submitted email and, when
        // signed in, the account email must both be the invited
        // email. A forwarded link cannot create an account for a
        // different address or join a different account.
        $submittedEmail = isset($data['email']) && is_string($data['email'])
            ? Str::lower(trim($data['email']))
            : null;

        if ($submittedEmail !== null && $submittedEmail !== ''
            && $submittedEmail !== $invitation->email) {
            throw ValidationException::withMessages([
                'email' => trans('members.invitation_wrong_email'),
            ]);
        }

        if ($actor !== null && Str::lower($actor->email) !== $invitation->email) {
            throw ValidationException::withMessages([
                'email' => trans('members.invitation_wrong_email'),
            ]);
        }

        /** @var User|null $existingUser */
        $existingUser = User::query()->where('email', $invitation->email)->first();
        $createdAccount = false;

        if ($existingUser !== null) {
            if ($actor === null || $actor->getKey() !== $existingUser->getKey()) {
                throw ValidationException::withMessages([
                    'email' => trans('members.invitation_existing_account'),
                ]);
            }

            $user = $existingUser;
        } else {
            $name = $invitation->name
                ?? (isset($data['name']) && is_string($data['name']) ? trim($data['name']) : '');

            if ($name === '') {
                throw ValidationException::withMessages([
                    'name' => trans('members.invitation_name_required'),
                ]);
            }

            $password = $data['password'] ?? null;

            if (! is_string($password) || $password === '') {
                throw ValidationException::withMessages([
                    'password' => trans('members.invitation_password_required'),
                ]);
            }

            try {
                $user = User::create([
                    'name' => $name,
                    'email' => $invitation->email,
                    'password' => $password,
                ]);
            } catch (QueryException $e) {
                // The same email accepted an invitation to another
                // shop in a concurrent request: the account now
                // exists, so this becomes the sign-in path.
                if (str_contains($e->getMessage(), 'email')) {
                    throw ValidationException::withMessages([
                        'email' => trans('members.invitation_existing_account'),
                    ]);
                }

                throw $e;
            }

            $user->forceFill(['email_verified_at' => now()])->save();
            $createdAccount = true;
        }

        $role = $invitation->role;

        if ($role === null || (int) $role->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'invitation' => trans('members.invitation_invalid'),
            ]);
        }

        if ($role->template === RoleTemplates::TEMPLATE_OWNER
            && app(PermissionService::class)->isOwnerOfAnotherBusiness($user, $business)) {
            throw ValidationException::withMessages([
                'email' => trans('members.owner_of_another_shop'),
            ]);
        }

        $alreadyMember = BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $business->getKey())
            ->where('user_id', $user->getKey())
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages([
                'email' => trans('members.already_member'),
            ]);
        }

        $member = BusinessMember::create([
            'business_id' => $business->getKey(),
            'user_id' => $user->getKey(),
            'status' => BusinessMember::STATUS_ACTIVE,
            'invited_at' => $invitation->created_at,
            'joined_at' => now(),
        ]);

        MemberRole::create([
            'business_member_id' => $member->getKey(),
            'role_id' => $role->getKey(),
            'branch_id' => $invitation->branch_id,
            'warehouse_id' => $invitation->warehouse_id,
            'cash_account_id' => $invitation->cash_account_id,
        ]);

        $invitation->update([
            'accepted_at' => now(),
            'accepted_user_id' => $user->getKey(),
        ]);

        if ($createdAccount) {
            AuditLogger::record('members.account_created', $user, [
                'email' => ['old' => null, 'new' => $user->email],
                'invitation_id' => ['old' => null, 'new' => $invitation->getKey()],
            ], $user, $business->getKey());
        }

        AuditLogger::record('members.invitation_accepted', $invitation, [
            'email' => ['old' => null, 'new' => $invitation->email],
            'role' => ['old' => null, 'new' => $role->name],
            'created_account' => ['old' => null, 'new' => $createdAccount],
        ], $user, $business->getKey());

        AuditLogger::record('members.accepted', $member, [
            'invitation_id' => ['old' => null, 'new' => $invitation->getKey()],
        ], $user, $business->getKey());

        return [
            'user' => $user,
            'member' => $member,
            'invitation' => $invitation,
            'created_account' => $createdAccount,
        ];
    }

    /** @param array<string, mixed> $data */
    private function resolve(array $data): ?BusinessInvitation
    {
        $query = BusinessInvitation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->with(['business', 'role'])
            ->lockForUpdate();

        if (isset($data['token']) && is_string($data['token']) && $data['token'] !== '') {
            /** @var BusinessInvitation|null $invitation */
            $invitation = $query
                ->where('token_hash', BusinessInvitation::hashToken($data['token']))
                ->first();

            return $invitation;
        }

        if (isset($data['invitation_id']) && is_int($data['invitation_id'])) {
            /** @var BusinessInvitation|null $invitation */
            $invitation = $query->whereKey($data['invitation_id'])->first();

            return $invitation;
        }

        return null;
    }
}

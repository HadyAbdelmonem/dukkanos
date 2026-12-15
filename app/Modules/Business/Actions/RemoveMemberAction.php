<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Remove a member (F2.4). Deletes the member row and its role
 * assignments. The last active Owner cannot be removed. The audit
 * row keeps the user id and business id, so the removal stays
 * traceable after the row is gone.
 */
final class RemoveMemberAction extends Action
{
    // `: mixed` (not `: void`): the base Action declares
    // `handle(): mixed`, and `: void` is not covariant with it
    // (same fix as F2.2's DisableTwoFactorAction).
    protected function handle(mixed ...$args): mixed
    {
        /** @var BusinessMember $member */
        /** @var User $actor */
        [$member, $actor] = $args;

        $permissions = app(PermissionService::class);

        /** @var Business $business */
        $business = $member->business;

        if ($permissions->isOwnerOf($member->user, $business)
            && $permissions->activeOwnerCount($business) <= 1) {
            throw ValidationException::withMessages([
                'member' => trans('members.last_owner'),
            ]);
        }

        $businessId = $member->business_id;
        $userId = $member->user_id;

        $member->memberRoles()->delete();
        $member->delete();

        AuditLogger::record('members.removed', null, [
            'user_id' => $userId,
        ], $actor, $businessId);

        return null;
    }
}

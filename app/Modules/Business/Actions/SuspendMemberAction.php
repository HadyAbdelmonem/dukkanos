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
 * Suspend a member (F2.4). A suspended member loses all access
 * immediately (the permission check requires `active`). The last
 * active Owner cannot be suspended — a business always keeps one.
 */
final class SuspendMemberAction extends Action
{
    protected function handle(mixed ...$args): BusinessMember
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

        $member->update(['status' => BusinessMember::STATUS_SUSPENDED]);

        AuditLogger::record('members.suspended', $member, [], $actor, $member->business_id);

        return $member;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Accept an invite (F2.4). Only the invited user themself can
 * accept; the member must still be in `invited` status.
 */
final class AcceptInviteAction extends Action
{
    protected function handle(mixed ...$args): BusinessMember
    {
        /** @var BusinessMember $member */
        /** @var User $actor */
        [$member, $actor] = $args;

        if ($member->user_id !== $actor->getKey()) {
            throw ValidationException::withMessages([
                'member' => trans('members.not_your_invite'),
            ]);
        }

        if ($member->status !== BusinessMember::STATUS_INVITED) {
            throw ValidationException::withMessages([
                'member' => trans('members.invite_not_pending'),
            ]);
        }

        // A suspended shop (Phase 17, F17.5) admits nobody until
        // the platform console reactivates it.
        if ($member->business()->first()?->isSuspended()) {
            throw ValidationException::withMessages([
                'member' => trans('platform.shop_suspended_message'),
            ]);
        }

        $member->update([
            'status' => BusinessMember::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        AuditLogger::record('members.accepted', $member, [], $actor, $member->business_id);

        return $member;
    }
}

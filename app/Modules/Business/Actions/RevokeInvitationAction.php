<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Revoke an invitation (Phase 19, F19.6): the link stops working
 * immediately. Only a pending invitation can be revoked; an
 * Owner invitation only by an owner. Audited with actor+target.
 */
final class RevokeInvitationAction extends Action
{
    protected function handle(mixed ...$args): BusinessInvitation
    {
        /** @var Business $business */
        /** @var User $actor */
        /** @var BusinessInvitation $invitation */
        [$business, $actor, $invitation] = $args;

        $invitation = BusinessInvitation::query()
            ->where('business_id', $business->getKey())
            ->whereKey($invitation->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if (! $invitation->isPending()) {
            throw ValidationException::withMessages([
                'invitation' => trans('members.invitation_'.$invitation->state()),
            ]);
        }

        if ($invitation->role?->template === RoleTemplates::TEMPLATE_OWNER
            && ! app(PermissionService::class)->isOwnerOf($actor, $business)) {
            throw ValidationException::withMessages([
                'invitation' => trans('members.owner_only_by_owner'),
            ]);
        }

        $invitation->update(['revoked_at' => now()]);

        AuditLogger::record('members.invitation_revoked', $invitation, [
            'email' => ['old' => null, 'new' => $invitation->email],
        ], $actor, $business->getKey());

        return $invitation;
    }
}

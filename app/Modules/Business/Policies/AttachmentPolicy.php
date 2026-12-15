<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Attachment authorisation (F2.7). Three abilities, one per
 * catalog permission: `viewAny` (list + download) →
 * `attachments.view`; `upload` → `attachments.upload`;
 * `delete` → `attachments.delete` (Owner only by template).
 * The row itself is always resolved through the business scope,
 * so a foreign attachment id 404s rather than 403ing.
 */
final class AttachmentPolicy
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'attachments.view');
    }

    public function upload(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'attachments.upload');
    }

    /**
     * Whether the user may delete attachments of this business
     * at all (F12.4: the per-record pages need the answer
     * before any row exists, to decide whether to show the
     * delete button).
     */
    public function deleteAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'attachments.delete');
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        $business = Business::query()->findOrFail($attachment->business_id);

        return $this->permissions->userCan($user, $business, 'attachments.delete');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Audit-log authorisation (F2.6). The log is read-only: only
 * `viewAny` exists, gated on the `audit.view` permission (Owner,
 * Manager, Accountant templates). The controller authorises it
 * for both the list and the detail page; the row itself is
 * resolved through the TenantScope, so a foreign audit id 404s
 * (isolation) rather than 403ing. There is deliberately no
 * create / update / delete ability — audit rows are immutable
 * (E2.8).
 */
final class AuditLogPolicy
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'audit.view');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Projects\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Models\Project;

/**
 * Projects (F15.2): every action — creating, adding BOQ
 * lines, converting the BOQ to a quotation, closing and
 * cancelling — requires `projects.manage`
 * (owner/manager/accountant).
 */
final class ProjectPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function manage(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'projects.manage');
    }

    public function viewAny(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function view(User $user, Business $business, Project $project): bool
    {
        return $this->manage($user, $business);
    }

    public function create(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function addBoqLine(User $user, Business $business, Project $project): bool
    {
        return $this->manage($user, $business);
    }

    public function fromBoq(User $user, Business $business, Project $project): bool
    {
        return $this->manage($user, $business);
    }

    public function close(User $user, Business $business, Project $project): bool
    {
        return $this->manage($user, $business);
    }

    public function cancel(User $user, Business $business, Project $project): bool
    {
        return $this->manage($user, $business);
    }

    public function update(User $user, Business $business, Project $project): bool
    {
        return $this->manage($user, $business);
    }

    public function updateBoqLine(User $user, Business $business, Project $project): bool
    {
        return $this->manage($user, $business);
    }

    public function deleteBoqLine(User $user, Business $business, Project $project): bool
    {
        return $this->manage($user, $business);
    }

    public function hold(User $user, Business $business, Project $project): bool
    {
        return $this->manage($user, $business);
    }

    public function resume(User $user, Business $business, Project $project): bool
    {
        return $this->manage($user, $business);
    }
}

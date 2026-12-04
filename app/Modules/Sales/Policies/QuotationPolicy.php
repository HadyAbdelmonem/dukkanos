<?php

declare(strict_types=1);

namespace App\Modules\Sales\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\Quotation;

/**
 * Quotation policy (F8.7). Reads are
 * gated on `sales.view`; creating,
 * updating, sending, accepting, rejecting,
 * converting and deleting are gated on
 * `sales.manage` — tenant scope, no
 * per-record scoping beyond the business.
 * The lifecycle state is the action's job
 * (a replay, a closed quotation); the
 * policy only gates the permission, plus
 * the draft requirement for delete (a
 * sent quotation is discarded by
 * rejecting it, never by deleting it).
 */
final class QuotationPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.view');
    }

    public function view(User $user, Business $business, Quotation $quotation): bool
    {
        return (int) $quotation->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function update(User $user, Business $business, Quotation $quotation): bool
    {
        return (int) $quotation->business_id === (int) $business->getKey()
            && ($quotation->isDraft() || $quotation->isSent())
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function send(User $user, Business $business, Quotation $quotation): bool
    {
        return (int) $quotation->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function accept(User $user, Business $business, Quotation $quotation): bool
    {
        return (int) $quotation->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function reject(User $user, Business $business, Quotation $quotation): bool
    {
        return (int) $quotation->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function convert(User $user, Business $business, Quotation $quotation): bool
    {
        return (int) $quotation->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function delete(User $user, Business $business, Quotation $quotation): bool
    {
        return (int) $quotation->business_id === (int) $business->getKey()
            && $quotation->isDraft()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }
}

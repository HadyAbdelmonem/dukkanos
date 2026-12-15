<?php

declare(strict_types=1);

namespace App\Modules\Payments\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\InternalTransfer;

/**
 * Per-account gates for internal transfers
 * (F5.8, F2.9). Creating, approving and
 * reversing need the permission on BOTH
 * accounts (source and destination) — a
 * transfer touches two accounts, so a
 * grant on one side alone is not enough.
 * Viewing needs view_ledger on EITHER side.
 */
final class InternalTransferPolicy
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'business.view');
    }

    public function view(User $user, InternalTransfer $transfer): bool
    {
        return $this->onEither($user, $transfer, 'cash_account.view_ledger');
    }

    public function create(User $user, Business $business, int $fromAccountId, int $toAccountId): bool
    {
        return $this->onBoth($user, $business, 'cash_account.transfer', $fromAccountId, $toAccountId);
    }

    public function approve(User $user, InternalTransfer $transfer): bool
    {
        return $this->onBoth($user, $transfer->business, 'cash_account.approve_transfer', $transfer->from_account_id, $transfer->to_account_id);
    }

    public function dispatch(User $user, InternalTransfer $transfer): bool
    {
        return $this->onBoth($user, $transfer->business, 'cash_account.transfer', $transfer->from_account_id, $transfer->to_account_id);
    }

    public function confirmReceipt(User $user, InternalTransfer $transfer): bool
    {
        return $this->onBoth($user, $transfer->business, 'cash_account.transfer', $transfer->from_account_id, $transfer->to_account_id);
    }

    public function reverse(User $user, InternalTransfer $transfer): bool
    {
        return $this->onBoth($user, $transfer->business, 'cash_account.reverse_transfer', $transfer->from_account_id, $transfer->to_account_id);
    }

    private function onBoth(User $user, Business $business, string $permission, int $fromAccountId, int $toAccountId): bool
    {
        return $this->permissions->userCan($user, $business, $permission, cashAccountId: $fromAccountId)
            && $this->permissions->userCan($user, $business, $permission, cashAccountId: $toAccountId);
    }

    private function onEither(User $user, InternalTransfer $transfer, string $permission): bool
    {
        return $this->permissions->userCan($user, $transfer->business, $permission, cashAccountId: $transfer->from_account_id)
            || $this->permissions->userCan($user, $transfer->business, $permission, cashAccountId: $transfer->to_account_id);
    }
}

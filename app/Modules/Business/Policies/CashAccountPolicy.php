<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Cash-account policy (F2.9, E2.6). Every check is per-account:
 * `cash_account.view` on drawer 1 says nothing about drawer 2.
 * Cross-tenant access never reaches here — the controller resolves
 * the account inside the business (404 for a foreign id).
 */
final class CashAccountPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        // Listing is filtered per-record (the controller drops
        // accounts the user cannot view), so the list page itself
        // needs only an active membership.
        return $this->permissions->userCan($user, $business, 'business.view');
    }

    public function view(User $user, CashAccount $account): bool
    {
        return $this->permissions->userCan($user, $account->business, 'cash_account.view', branchId: $account->branch_id, cashAccountId: $account->getKey());
    }

    public function viewBalances(User $user, CashAccount $account): bool
    {
        return $this->permissions->userCan($user, $account->business, 'cash_account.view_balances', branchId: $account->branch_id, cashAccountId: $account->getKey());
    }

    public function viewLedger(User $user, CashAccount $account): bool
    {
        return $this->permissions->userCan($user, $account->business, 'cash_account.view_ledger', branchId: $account->branch_id, cashAccountId: $account->getKey());
    }

    /**
     * Master-data management (F5.4): creating, editing and
     * freezing/archiving an account. Tenant scope — the
     * per-account view rules do not apply here.
     */
    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'cash_account.manage');
    }

    public function update(User $user, CashAccount $account): bool
    {
        return $this->permissions->userCan($user, $account->business, 'cash_account.manage');
    }

    public function setStatus(User $user, CashAccount $account): bool
    {
        return $this->permissions->userCan($user, $account->business, 'cash_account.manage');
    }

    /**
     * Reconciliation (F5.9): creating, matching and approving a
     * reconciliation on this account, under the F2.9
     * `cash_account.reconcile` key.
     */
    public function reconcile(User $user, CashAccount $account): bool
    {
        return $this->permissions->userCan($user, $account->business, 'cash_account.reconcile', branchId: $account->branch_id, cashAccountId: $account->getKey());
    }
}

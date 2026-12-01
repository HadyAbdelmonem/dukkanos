<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\PermissionService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cash accounts (F2.9, E2.5/E2.6). View-only: the list and the
 * detail page are the permission-relevant surface. Account
 * create/update/archive arrive with F5.4.
 *
 * Leakage rules (E2.6): the list contains only accounts the user
 * may view (per-record `cash_account.view`); a balance is sent
 * only when the user may view that account's balance; the detail
 * page 403s for a same-business account the user cannot view and
 * 404s cross-tenant (the account is resolved inside the
 * business). Hiding a menu alone would not pass.
 */
final class CashAccountController
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [CashAccount::class, $business]);

        $user = $this->user();

        // Per-record filtering BEFORE pagination, so the page count
        // is honest: only the accounts this user may view are
        // paginated (a business has a handful of accounts, so the
        // id list stays small).
        $visibleIds = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->get(['id', 'branch_id'])
            ->filter(fn (CashAccount $account) => $this->permissions->userCan(
                $user, $business, 'cash_account.view', branchId: $account->branch_id, cashAccountId: $account->getKey()
            ))
            ->map(fn (CashAccount $account) => $account->getKey())
            ->values()
            ->all();

        $rows = CashAccount::query()
            ->whereIn('id', $visibleIds)
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        $rows->getCollection()->transform(fn (CashAccount $account) => [
            'id' => $account->getKey(),
            'name_ar' => $account->name_ar,
            'name_en' => $account->name_en,
            'type' => $account->type,
            'currency' => $account->currency,
            'status' => $account->status,
            'masked_identifier' => $account->masked_identifier,
            'balance' => $this->permissions->userCan(
                $user, $business, 'cash_account.view_balances', branchId: $account->branch_id, cashAccountId: $account->getKey()
            ) ? $account->opening_balance : null,
        ]);

        return Inertia::render('Business/CashAccounts/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'accounts' => $rows,
        ]);
    }

    public function show(int $business, int $account): Response
    {
        $business = $this->accessibleBusiness($business);

        /** @var CashAccount $account */
        $account = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($account);

        Gate::authorize('view', $account);

        $user = $this->user();
        $canViewBalances = $this->permissions->userCan(
            $user, $business, 'cash_account.view_balances', branchId: $account->branch_id, cashAccountId: $account->getKey()
        );
        $canViewLedger = $this->permissions->userCan(
            $user, $business, 'cash_account.view_ledger', branchId: $account->branch_id, cashAccountId: $account->getKey()
        );

        return Inertia::render('Business/CashAccounts/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'account' => [
                'id' => $account->getKey(),
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
                'type' => $account->type,
                'currency' => $account->currency,
                'status' => $account->status,
                'masked_identifier' => $account->masked_identifier,
                'balance' => $canViewBalances ? $account->opening_balance : null,
                'opening_date' => $account->opening_date,
            ],
            'canViewBalances' => $canViewBalances,
            'canViewLedger' => $canViewLedger,
            // No movements exist yet — the ledger arrives at F5.7.
            // The empty list is the honest state, not a placeholder.
            'movements' => [],
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Actions\CreateCashAccountAction;
use App\Modules\Business\Actions\SetCashAccountStatusAction;
use App\Modules\Business\Actions\UpdateCashAccountAction;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Requests\StoreCashAccountRequest;
use App\Modules\Business\Requests\UpdateCashAccountRequest;
use App\Modules\Business\Services\PermissionService;
use App\Shared\LinkedRecords\LinkedRecordsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'canManage' => $this->permissions->userCan($this->user(), $business, 'cash_account.manage'),
        ]);
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [CashAccount::class, $business]);

        return Inertia::render('Business/CashAccounts/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'branches' => $this->branchOptions($business->getKey()),
            'members' => $this->memberOptions($business->getKey()),
            'types' => CashAccount::TYPES,
            'reconciliationPolicies' => CashAccount::RECONCILIATION_POLICIES,
        ]);
    }

    public function store(int $business, StoreCashAccountRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [CashAccount::class, $business]);

        $data = $request->validated();

        $account = app(CreateCashAccountAction::class)(
            $business,
            $data,
            $data['assigned_user_ids'] ?? [],
            $request->user(),
        );

        return redirect()->route('businesses.cash-accounts.show', [$business, $account])
            ->with('success', trans('cash_accounts.account_created'));
    }

    public function edit(int $business, int $account): Response
    {
        $business = $this->accessibleBusiness($business);

        /** @var CashAccount $account */
        $account = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($account);

        Gate::authorize('update', $account);

        return Inertia::render('Business/CashAccounts/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'account' => $this->accountData($account),
            'branches' => $this->branchOptions($business->getKey()),
            'members' => $this->memberOptions($business->getKey()),
            'types' => CashAccount::TYPES,
            'reconciliationPolicies' => CashAccount::RECONCILIATION_POLICIES,
        ]);
    }

    public function update(int $business, int $account, UpdateCashAccountRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        /** @var CashAccount $account */
        $account = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($account);

        Gate::authorize('update', $account);

        $data = $request->validated();

        app(UpdateCashAccountAction::class)(
            $business,
            $account,
            $data,
            $data['assigned_user_ids'] ?? null,
            $request->user(),
        );

        return redirect()->route('businesses.cash-accounts.show', [$business, $account])
            ->with('success', trans('cash_accounts.account_updated'));
    }

    public function setStatus(int $business, int $account, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        /** @var CashAccount $account */
        $account = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($account);

        Gate::authorize('setStatus', $account);

        $status = $request->validate([
            'status' => ['required', 'string', 'in:'.CashAccount::STATUS_ACTIVE.','.CashAccount::STATUS_FROZEN.','.CashAccount::STATUS_ARCHIVED],
        ])['status'];

        app(SetCashAccountStatusAction::class)($business, $account, $status, $request->user());

        return redirect()->route('businesses.cash-accounts.show', [$business, $account])
            ->with('success', trans('cash_accounts.status_changed'));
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

        $accountData = $this->accountData($account);
        $accountData['balance'] = $canViewBalances ? $account->opening_balance : null;

        return Inertia::render('Business/CashAccounts/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'account' => $accountData,
            'canViewBalances' => $canViewBalances,
            'canViewLedger' => $canViewLedger,
            'canManage' => $this->permissions->userCan($user, $business, 'cash_account.manage'),
            'linkedRecords' => app(LinkedRecordsService::class)->forRecordOrNull($business, $user, 'cash_account', $account->getKey()),
            'assignedUsers' => $account->assignedUsers()->get(['users.id', 'users.name'])->map(fn ($u) => [
                'id' => $u->getKey(),
                'name' => $u->name,
            ])->all(),
            // No movements exist yet — the ledger arrives at F5.7.
            // The empty list is the honest state, not a placeholder.
            'movements' => [],
        ]);
    }

    /** @return array<string, mixed> */
    private function accountData(CashAccount $account): array
    {
        return [
            'id' => $account->getKey(),
            'name_ar' => $account->name_ar,
            'name_en' => $account->name_en,
            'type' => $account->type,
            'branch_id' => $account->branch_id,
            'currency' => $account->currency,
            'status' => $account->status,
            'masked_identifier' => $account->masked_identifier,
            'opening_balance' => $account->opening_balance,
            'opening_date' => $account->opening_date,
            'reconciliation_policy' => $account->reconciliation_policy,
            'overdraft_allowed' => $account->overdraft_allowed,
            'allowed_methods' => $account->allowed_methods,
            'assigned_user_ids' => $account->assignedUsers()->pluck('users.id')->all(),
        ];
    }

    /** @return array<int, array{id: int, name_ar: string}> */
    private function branchOptions(int $businessId): array
    {
        return Branch::query()
            ->where('business_id', $businessId)
            ->orderBy('name_ar')
            ->get(['id', 'name_ar'])
            ->map(fn (Branch $branch) => [
                'id' => $branch->getKey(),
                'name_ar' => $branch->name_ar,
            ])->all();
    }

    /** @return array<int, array{id: int, name: string}> */
    private function memberOptions(int $businessId): array
    {
        return BusinessMember::query()
            ->where('business_id', $businessId)
            ->with('user:id,name')
            ->get()
            ->map(fn (BusinessMember $member) => [
                'id' => $member->user_id,
                'name' => $member->user->name,
            ])
            ->filter(fn (array $row) => $row['name'] !== '')
            ->values()
            ->all();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Actions\CreateCashAccountAction;
use App\Modules\Business\Actions\SetCashAccountStatusAction;
use App\Modules\Business\Actions\UpdateCashAccountAction;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Business\Requests\StoreCashAccountRequest;
use App\Modules\Business\Requests\UpdateCashAccountRequest;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Fx\Support\Currencies;
use App\Modules\Payments\Models\PaymentMethod;
use App\Shared\LinkedRecords\LinkedRecordsService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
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

    public function index(int $business, Request $request): Response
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

        // F9.1: the center shows the period's flows per account.
        // The period defaults to the current month (Africa/Cairo);
        // an unparseable date falls back to the month bound instead
        // of 500ing a read page.
        [$dateFrom, $dateTo] = $this->periodBounds($request);

        $lastReconciliations = CashReconciliation::query()
            ->where('business_id', $business->getKey())
            ->where('status', CashReconciliation::STATUS_COMPLETED)
            ->whereIn('cash_account_id', $visibleIds)
            ->orderByDesc('reconciliation_date')
            ->get(['cash_account_id', 'reconciliation_date'])
            ->mapWithKeys(fn (CashReconciliation $row) => [$row->cash_account_id => $row->reconciliation_date->toDateString()])
            ->all();

        $periodFlows = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->whereIn('cash_account_id', $visibleIds)
            ->whereIn('posting_status', [CashAccountMovement::STATUS_POSTED, CashAccountMovement::STATUS_REVERSED])
            ->whereBetween('transaction_at', [$dateFrom->startOfDay(), $dateTo->endOfDay()])
            ->selectRaw('cash_account_id, direction, SUM(signed_amount) as total')
            ->groupBy('cash_account_id', 'direction')
            ->get()
            ->groupBy('cash_account_id');

        // Batch C filters: name search + type/status/branch,
        // applied to the already permission-scoped id list.
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $type = is_string($request->query('type')) ? $request->query('type') : '';
        $status = is_string($request->query('status')) ? $request->query('status') : '';
        $branchId = $request->integer('branch_id');

        $rows = CashAccount::query()
            ->whereIn('id', $visibleIds)
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('name_ar', 'like', '%'.$search.'%')
                ->orWhere('name_en', 'like', '%'.$search.'%')))
            ->when(in_array($type, CashAccount::TYPES, true), fn ($query) => $query->where('type', $type))
            ->when(in_array($status, CashAccount::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($branchId !== 0, fn ($query) => $query->where('branch_id', $branchId))
            ->with('branch:id,name_ar')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        $rows->getCollection()->transform(function (CashAccount $account) use ($user, $business, $periodFlows, $lastReconciliations) {
            $canViewBalances = $this->permissions->userCan(
                $user, $business, 'cash_account.view_balances', branchId: $account->branch_id, cashAccountId: $account->getKey()
            );

            $flows = $periodFlows->get($account->getKey(), collect());
            $inflowRow = $flows->firstWhere('direction', CashAccountMovement::DIRECTION_IN);
            $outflowRow = $flows->firstWhere('direction', CashAccountMovement::DIRECTION_OUT);
            // A DB SUM returns an unscaled number ('114' on MySQL,
            // a float on SQLite — BigDecimal::of() rejects floats);
            // cast to string and guard the empty (null SUM) case.
            // The overview always shows 4dp money strings.
            $inflows = $inflowRow !== null && $inflowRow->total !== null
                ? (string) BigDecimal::of((string) $inflowRow->total)->toScale(4)
                : '0.0000';
            // Outflows are stored as negative signed amounts; the
            // overview shows the outflow magnitude as positive.
            $outflows = $outflowRow !== null && $outflowRow->total !== null
                ? (string) BigDecimal::of((string) $outflowRow->total)->negated()->toScale(4)
                : '0.0000';

            return [
                'id' => $account->getKey(),
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
                'type' => $account->type,
                'currency' => $account->currency,
                'status' => $account->status,
                'masked_identifier' => $account->masked_identifier,
                'branch_id' => $account->branch_id,
                'branch_name' => $account->branch?->name_ar,
                // F9.1: the opening balance is its own column; the
                // expected balance is opening + all posted/reversed
                // movements, never the opening alone.
                'opening_balance' => $canViewBalances ? $account->opening_balance : null,
                'period_inflows' => $canViewBalances ? $inflows : null,
                'period_outflows' => $canViewBalances ? $outflows : null,
                'expected_balance' => $canViewBalances ? CashAccountMovement::balanceFor($account) : null,
                'last_reconciliation_date' => $lastReconciliations[$account->getKey()] ?? null,
            ];
        });

        // Accounts are never collapsed into one opaque number:
        // a combined total exists only when every visible account
        // shares one currency. Sums use BigDecimal, never floats.
        $currencies = $rows->getCollection()->pluck('currency')->unique()->values()->all();
        $totals = null;
        if (count($currencies) === 1 && $rows->getCollection()->every(fn (array $row) => $row['expected_balance'] !== null)) {
            $sum = function (string $key) use ($rows): string {
                $total = BigDecimal::zero();

                foreach ($rows->getCollection() as $row) {
                    $total = $total->plus(BigDecimal::of($row[$key]));
                }

                return (string) $total->toScale(4);
            };

            $totals = [
                'currency' => $currencies[0],
                'opening_balance' => $sum('opening_balance'),
                'period_inflows' => $sum('period_inflows'),
                'period_outflows' => $sum('period_outflows'),
                'expected_balance' => $sum('expected_balance'),
            ];
        }

        return Inertia::render('Business/CashAccounts/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'accounts' => $rows,
            'period' => ['from' => $dateFrom->toDateString(), 'to' => $dateTo->toDateString()],
            'totals' => $totals,
            'filters' => [
                'q' => $search,
                'type' => in_array($type, CashAccount::TYPES, true) ? $type : null,
                'status' => in_array($status, CashAccount::STATUSES, true) ? $status : null,
                'branch_id' => $branchId === 0 ? null : $branchId,
            ],
            'types' => CashAccount::TYPES,
            'statuses' => CashAccount::STATUSES,
            'branches' => $this->branchOptions($business->getKey()),
            'canManage' => $this->permissions->userCan($this->user(), $business, 'cash_account.manage'),
        ]);
    }

    /**
     * The period bounds for the overview: the requested dates, or
     * the current month (Africa/Cairo) when absent or unparseable.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function periodBounds(Request $request): array
    {
        $now = CarbonImmutable::now('Africa/Cairo');

        // A non-string (array) value is unparseable too: it falls
        // back to the month bound like an invalid date string.
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        try {
            $from = is_string($dateFrom) && trim($dateFrom) !== ''
                ? CarbonImmutable::parse($dateFrom, 'Africa/Cairo')->startOfDay()
                : $now->startOfMonth();
        } catch (InvalidFormatException) {
            $from = $now->startOfMonth();
        }

        try {
            $to = is_string($dateTo) && trim($dateTo) !== ''
                ? CarbonImmutable::parse($dateTo, 'Africa/Cairo')->endOfDay()
                : $now->endOfMonth();
        } catch (InvalidFormatException) {
            $to = $now->endOfMonth();
        }

        if ($to->lessThan($from)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }

        return [$from, $to];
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
            'paymentMethods' => $this->paymentMethodOptions($business->getKey()),
            'currencies' => Currencies::all(),
            'baseCurrency' => $business->base_currency,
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
            'paymentMethods' => $this->paymentMethodOptions($business->getKey()),
            'currencies' => Currencies::all(),
            'baseCurrency' => $business->base_currency,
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
        // Batch C: the REAL current balance — opening + posted/
        // reversed movements (the same ledger math as the index
        // expected balance), never the opening alone.
        $accountData['balance'] = $canViewBalances ? CashAccountMovement::balanceFor($account) : null;
        $accountData['branch_name'] = $account->branch?->name_ar;

        $movements = $canViewLedger
            ? CashAccountMovement::query()
                ->where('business_id', $business->getKey())
                ->where('cash_account_id', $account->getKey())
                ->orderByDesc('id')
                ->limit(10)
                ->get(['id', 'movement_number', 'direction', 'signed_amount', 'currency', 'movement_type', 'source_number', 'posting_status', 'transaction_at'])
                ->map(fn (CashAccountMovement $movement) => [
                    'id' => $movement->getKey(),
                    'movement_number' => $movement->movement_number,
                    'direction' => $movement->direction,
                    'signed_amount' => $movement->signed_amount,
                    'currency' => $movement->currency,
                    'movement_type' => $movement->movement_type,
                    'source_number' => $movement->source_number,
                    'posting_status' => $movement->posting_status,
                    'transaction_at' => $movement->transaction_at->toDateTimeString(),
                ])->all()
            : [];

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
            'movements' => $movements,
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

    /**
     * The business's payment methods for the allowed-methods
     * multi-select: the stored value stays the method CODE
     * (the payments engine checks codes), the label is the name.
     *
     * @return array<int, array{code: string, name_ar: string, name_en: string, is_active: bool}>
     */
    private function paymentMethodOptions(int $businessId): array
    {
        return PaymentMethod::query()
            ->where('business_id', $businessId)
            ->orderBy('name_ar')
            ->get(['code', 'name_ar', 'name_en', 'is_active'])
            ->map(fn (PaymentMethod $method) => [
                'code' => $method->code,
                'name_ar' => $method->name_ar,
                'name_en' => $method->name_en,
                'is_active' => (bool) $method->is_active,
            ])->all();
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

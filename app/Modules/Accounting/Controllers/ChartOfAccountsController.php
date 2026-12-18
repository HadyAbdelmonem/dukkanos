<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Actions\CreateChartAccountAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Actions\SetChartAccountActiveAction;
use App\Modules\Accounting\Actions\UpdateChartAccountAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Requests\CreateChartAccountRequest;
use App\Modules\Accounting\Requests\UpdateChartAccountRequest;
use App\Modules\Business\Controllers\ResolvesBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Chart of accounts (F4.1): the tree (parents
 * before children, by code), the default-template
 * seed, custom create/edit, and (de)activation.
 * There is no delete endpoint — deactivation is
 * the only removal.
 */
final class ChartOfAccountsController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [ChartOfAccount::class, $business]);

        $accounts = ChartOfAccount::query()
            ->where('business_id', $business->getKey())
            ->orderBy('code')
            ->get(['id', 'parent_id', 'code', 'name_ar', 'name_en', 'account_type', 'normal_balance', 'is_system', 'is_active']);

        // Balance per account (base currency, debit − credit) in
        // ONE aggregate query over the journal lines.
        $balances = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.business_id', $business->getKey())
            ->groupBy('journal_entry_lines.gl_account_id')
            ->select([
                'journal_entry_lines.gl_account_id',
                DB::raw('SUM(journal_entry_lines.base_debit) as debit_sum'),
                DB::raw('SUM(journal_entry_lines.base_credit) as credit_sum'),
            ])
            ->get()
            ->keyBy('gl_account_id');

        return Inertia::render('Accounting/Chart/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'accounts' => $accounts->map(function (ChartOfAccount $account) use ($balances): array {
                $balance = $balances->get($account->getKey());
                $rawBalance = (float) ($balance->debit_sum ?? 0) - (float) ($balance->credit_sum ?? 0);

                return [
                    'id' => $account->getKey(),
                    'parent_id' => $account->parent_id,
                    'code' => $account->code,
                    'name_ar' => $account->name_ar,
                    'name_en' => $account->name_en,
                    'account_type' => $account->account_type,
                    'normal_balance' => $account->normal_balance,
                    'is_system' => $account->is_system,
                    'is_active' => $account->is_active,
                    // The balance reads on the account's own side: a
                    // credit-normal account in credit is positive, and an
                    // account sitting on the opposite side (cash in credit,
                    // a customer in debit) is negative. `balance_side` says
                    // which side the figure actually sits on, so the sign is
                    // never ambiguous.
                    'balance' => number_format(
                        $account->normal_balance === ChartOfAccount::NORMAL_CREDIT
                            ? $rawBalance * -1
                            : $rawBalance,
                        4, '.', '',
                    ),
                    'balance_side' => $rawBalance > 0
                        ? ChartOfAccount::NORMAL_DEBIT
                        : ($rawBalance < 0 ? ChartOfAccount::NORMAL_CREDIT : $account->normal_balance),
                ];
            })->all(),
            'types' => ChartOfAccount::TYPES,
            'normalBalances' => ChartOfAccount::NORMAL_BALANCES,
        ]);
    }

    public function seed(int $business): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [ChartOfAccount::class, $business]);

        app(SeedDefaultChartOfAccountsAction::class)(
            $business,
            request()->user(),
        );

        // The default mappings point at the template
        // accounts (F4.2); seeding them here keeps
        // the chart and its mappings in step.
        app(SeedDefaultAccountMappingsAction::class)(
            $business,
            request()->user(),
        );

        return redirect()->route('businesses.accounting.chart.index', $business)
            ->with('success', trans('accounting.chart_seeded'));
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [ChartOfAccount::class, $business]);

        return Inertia::render('Accounting/Chart/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'accounts' => $this->parentOptions($business->getKey()),
            'types' => ChartOfAccount::TYPES,
            'normalBalances' => ChartOfAccount::NORMAL_BALANCES,
        ]);
    }

    public function store(int $business, CreateChartAccountRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [ChartOfAccount::class, $business]);

        $account = app(CreateChartAccountAction::class)(
            $business,
            $request->validated(),
            $request->user(),
        );

        return redirect()->route('businesses.accounting.chart.index', $business)
            ->with('success', trans('accounting.chart_created', ['code' => $account->code]));
    }

    public function edit(int $business, int $account): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [ChartOfAccount::class, $business]);

        $account = $this->resolveAccount($business->getKey(), $account);
        Gate::authorize('update', [$account, $business]);

        return Inertia::render('Accounting/Chart/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'account' => [
                'id' => $account->getKey(),
                'parent_id' => $account->parent_id,
                'code' => $account->code,
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
                'account_type' => $account->account_type,
                'normal_balance' => $account->normal_balance,
                'is_system' => $account->is_system,
                'is_active' => $account->is_active,
            ],
            'accounts' => $this->parentOptions($business->getKey(), $account->getKey()),
        ]);
    }

    public function update(int $business, int $account, UpdateChartAccountRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $account = $this->resolveAccount($business->getKey(), $account);
        Gate::authorize('update', [$account, $business]);

        app(UpdateChartAccountAction::class)(
            $account,
            $request->validated(),
            $request->user(),
        );

        return redirect()->route('businesses.accounting.chart.index', $business)
            ->with('success', trans('accounting.chart_updated'));
    }

    public function setActive(int $business, int $account): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $account = $this->resolveAccount($business->getKey(), $account);
        Gate::authorize('update', [$account, $business]);

        $active = (bool) request()->boolean('is_active');

        app(SetChartAccountActiveAction::class)(
            $account,
            $active,
            request()->user(),
        );

        return redirect()->route('businesses.accounting.chart.index', $business)
            ->with('success', trans($active ? 'accounting.chart_activated' : 'accounting.chart_deactivated'));
    }

    private function resolveAccount(int $businessId, int $accountId): ChartOfAccount
    {
        return ChartOfAccount::query()
            ->where('business_id', $businessId)
            ->findOrFail($accountId);
    }

    /** @return list<array{id: int, code: string, name_ar: string, account_type: string}> */
    private function parentOptions(int $businessId, ?int $excludeId = null): array
    {
        return ChartOfAccount::query()
            ->where('business_id', $businessId)
            ->when($excludeId !== null, fn ($query) => $query->where('id', '!=', $excludeId))
            ->orderBy('code')
            ->get(['id', 'code', 'name_ar', 'account_type'])
            ->map(fn (ChartOfAccount $account) => [
                'id' => $account->getKey(),
                'code' => $account->code,
                'name_ar' => $account->name_ar,
                'account_type' => $account->account_type,
            ])->all();
    }
}

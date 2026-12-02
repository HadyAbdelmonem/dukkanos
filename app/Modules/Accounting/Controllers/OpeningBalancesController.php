<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Actions\PostOpeningBalancesAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Requests\PostOpeningBalancesRequest;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Accounting\Support\SystemAccountRole;
use App\Modules\Business\Controllers\ResolvesBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Opening balances wizard (F4.6): one page
 * with a section per category, posting one
 * balanced opening entry through the engine.
 */
final class OpeningBalancesController extends Controller
{
    use ResolvesBusiness;

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [JournalEntry::class, $business]);

        // The wizard shows each fixed category with
        // the account it maps to (or that it is
        // unmapped), so the user sees the problem
        // before submitting.
        $roles = ['cash', 'bank', 'e_wallet', 'receivables', 'inventory', 'payables', 'opening_balance_equity'];
        $mappings = [];

        foreach ($roles as $role) {
            $definition = SystemAccountRole::find($role);
            $account = AccountMappingResolver::accountFor($business, $role);

            $mappings[] = [
                'role' => $role,
                'name_ar' => $definition['name_ar'] ?? $role,
                'account' => $account === null ? null : [
                    'id' => $account->getKey(),
                    'code' => $account->code,
                    'name_ar' => $account->name_ar,
                ],
            ];
        }

        $accounts = ChartOfAccount::query()
            ->where('business_id', $business->getKey())
            ->orderBy('code')
            ->get(['id', 'code', 'name_ar', 'account_type', 'is_active'])
            ->map(fn (ChartOfAccount $account) => [
                'id' => $account->getKey(),
                'code' => $account->code,
                'name_ar' => $account->name_ar,
                'account_type' => $account->account_type,
                'is_active' => $account->is_active,
            ])->all();

        return Inertia::render('Accounting/OpeningBalances/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'mappings' => $mappings,
            'accounts' => $accounts,
        ]);
    }

    public function store(int $business, PostOpeningBalancesRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [JournalEntry::class, $business]);

        $data = $request->validated();

        $balances = [];
        foreach (['cash', 'bank', 'e_wallet', 'receivables', 'inventory', 'payables'] as $key) {
            $balances[$key] = (string) ($data['balances'][$key] ?? '0');
        }

        $otherLines = array_map(fn (array $line): array => [
            'gl_account_id' => (int) $line['gl_account_id'],
            'side' => $line['side'],
            'amount' => (string) $line['amount'],
        ], $data['other_lines'] ?? []);

        $entry = app(PostOpeningBalancesAction::class)(
            $business,
            CarbonImmutable::parse($data['posted_at']),
            $balances,
            $otherLines,
            $request->user(),
        );

        return redirect()->route('businesses.accounting.journals.show', [$business, $entry])
            ->with('success', trans('accounting.opening_posted'));
    }
}

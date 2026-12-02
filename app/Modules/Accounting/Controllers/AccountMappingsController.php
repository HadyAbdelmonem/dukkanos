<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SetAccountMappingAction;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Requests\SetAccountMappingRequest;
use App\Modules\Accounting\Support\SystemAccountRole;
use App\Modules\Business\Controllers\ResolvesBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Account mappings (F4.2): one row per system
 * role, editable per row with validation (the
 * account must be active, of a compatible type,
 * and in the same business). Setting the account
 * to null removes the mapping.
 */
final class AccountMappingsController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [AccountMapping::class, $business]);

        $mappings = AccountMapping::query()
            ->where('business_id', $business->getKey())
            ->get(['system_role', 'gl_account_id'])
            ->keyBy('system_role');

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

        $roles = array_map(function (array $role) use ($mappings) {
            $mapping = $mappings->get($role['key']);

            return [
                'key' => $role['key'],
                'group' => $role['group'],
                'name_ar' => $role['name_ar'],
                'name_en' => $role['name_en'],
                'allowed_types' => $role['allowed_types'],
                'gl_account_id' => $mapping?->gl_account_id,
            ];
        }, SystemAccountRole::roles());

        return Inertia::render('Accounting/Mappings/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'roles' => $roles,
            'accounts' => $accounts,
        ]);
    }

    public function seed(int $business): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('update', [AccountMapping::class, $business]);

        app(SeedDefaultAccountMappingsAction::class)(
            $business,
            request()->user(),
        );

        return redirect()->route('businesses.accounting.mappings.index', $business)
            ->with('success', trans('accounting.mappings_seeded'));
    }

    public function update(int $business, string $role, SetAccountMappingRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('update', [AccountMapping::class, $business]);

        app(SetAccountMappingAction::class)(
            $business,
            $request->validated()['system_role'],
            $request->validated()['gl_account_id'],
            $request->user(),
        );

        return redirect()->route('businesses.accounting.mappings.index', $business)
            ->with('success', trans('accounting.mapping_updated'));
    }
}

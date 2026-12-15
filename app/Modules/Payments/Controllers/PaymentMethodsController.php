<?php

declare(strict_types=1);

namespace App\Modules\Payments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Payments\Actions\CreatePaymentMethodAction;
use App\Modules\Payments\Actions\SetPaymentMethodActiveAction;
use App\Modules\Payments\Actions\UpdatePaymentMethodAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Requests\StorePaymentMethodRequest;
use App\Modules\Payments\Requests\UpdatePaymentMethodRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Payment methods (F5.5): list, create, edit
 * and activate/deactivate. All actions are
 * gated on `payment_method.edit_settings`.
 * Wallet methods are shown with their
 * manual-entry note (E5.2) — the system
 * never claims a provider verified them.
 */
final class PaymentMethodsController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [PaymentMethod::class, $business]);

        // Batch D: search + pagination (was a full get()).
        $query = PaymentMethod::query()->where('business_id', $business->getKey());

        $search = trim((string) request()->query('search', ''));
        if ($search !== '') {
            $query->where(function ($sub) use ($search): void {
                $sub->where('code', 'like', '%'.$search.'%')
                    ->orWhere('name_ar', 'like', '%'.$search.'%')
                    ->orWhere('name_en', 'like', '%'.$search.'%');
            });
        }

        $methods = $query->orderBy('id')->paginate(15)->withQueryString();

        return Inertia::render('Business/PaymentMethods/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'methods' => $methods->through(fn (PaymentMethod $method) => $this->methodData($method)),
            'filters' => ['search' => $search !== '' ? $search : null],
            'canManage' => Gate::allows('create', [PaymentMethod::class, $business]),
        ]);
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [PaymentMethod::class, $business]);

        return Inertia::render('Business/PaymentMethods/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'accounts' => $this->accountOptions($business->getKey()),
            'branches' => $this->branchOptions($business->getKey()),
            'transactionTypes' => PaymentMethod::TRANSACTION_TYPES,
        ]);
    }

    public function store(int $business, StorePaymentMethodRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [PaymentMethod::class, $business]);

        $data = $request->validated();

        $method = app(CreatePaymentMethodAction::class)(
            $business,
            $data,
            $data['allowed_account_ids'] ?? [],
            $request->user(),
        );

        return redirect()->route('businesses.payment-methods.index', [$business])
            ->with('success', trans('payment_methods.method_created'));
    }

    public function edit(int $business, int $method): Response
    {
        $business = $this->accessibleBusiness($business);

        /** @var PaymentMethod $method */
        $method = PaymentMethod::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($method);

        Gate::authorize('update', $method);

        return Inertia::render('Business/PaymentMethods/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'method' => $this->methodData($method),
            'accounts' => $this->accountOptions($business->getKey()),
            'branches' => $this->branchOptions($business->getKey()),
            'transactionTypes' => PaymentMethod::TRANSACTION_TYPES,
        ]);
    }

    public function update(int $business, int $method, UpdatePaymentMethodRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        /** @var PaymentMethod $method */
        $method = PaymentMethod::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($method);

        Gate::authorize('update', $method);

        $data = $request->validated();

        app(UpdatePaymentMethodAction::class)(
            $business,
            $method,
            $data,
            $data['allowed_account_ids'] ?? null,
            $request->user(),
        );

        return redirect()->route('businesses.payment-methods.index', [$business])
            ->with('success', trans('payment_methods.method_updated'));
    }

    public function setActive(int $business, int $method, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        /** @var PaymentMethod $method */
        $method = PaymentMethod::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($method);

        Gate::authorize('setActive', $method);

        $isActive = $request->validate([
            'is_active' => ['required', 'boolean'],
        ])['is_active'];

        app(SetPaymentMethodActiveAction::class)($business, $method, $isActive, $request->user());

        return redirect()->route('businesses.payment-methods.index', [$business])
            ->with('success', trans('payment_methods.status_changed'));
    }

    /** @return array<string, mixed> */
    private function methodData(PaymentMethod $method): array
    {
        return [
            'id' => $method->getKey(),
            'code' => $method->code,
            'name_ar' => $method->name_ar,
            'name_en' => $method->name_en,
            'icon' => $method->icon,
            'color' => $method->color,
            'is_active' => $method->is_active,
            'allowed_transaction_types' => $method->allowed_transaction_types,
            'default_account_id' => $method->default_account_id,
            'requires_reference' => $method->requires_reference,
            'requires_attachment' => $method->requires_attachment,
            'split_eligible' => $method->split_eligible,
            'is_manual_entry' => $method->is_manual_entry,
            'branch_ids' => $method->branch_ids,
            'allowed_account_ids' => $method->allowedAccounts()->pluck('cash_accounts.id')->all(),
        ];
    }

    /** @return array<int, array{id: int, name_ar: string, name_en: string}> */
    private function accountOptions(int $businessId): array
    {
        return CashAccount::query()
            ->where('business_id', $businessId)
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'name_en'])
            ->map(fn (CashAccount $account) => [
                'id' => $account->getKey(),
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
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
}

<?php

declare(strict_types=1);

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Parties\Actions\AnonymizeCustomerAction;
use App\Modules\Parties\Actions\BulkUpdateCustomersAction;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Parties\Actions\UpdateCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerGroup;
use App\Modules\Parties\Requests\StoreCustomerRequest;
use App\Modules\Parties\Requests\UpdateCustomerRequest;
use App\Modules\Parties\Services\CustomerDataExportService;
use App\Modules\Parties\Services\PartyBalanceService;
use App\Shared\Audit\AuditLogger;
use App\Shared\LinkedRecords\LinkedRecordsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Customers (F5.1): list, create, edit and
 * show. The opening journal (if any) is
 * linked from the show page.
 */
final class CustomersController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [Customer::class, $business]);

        $query = Customer::query()->where('business_id', $business->getKey())->with('group');

        if ($request->filled('group_id')) {
            $query->where('group_id', (int) $request->input('group_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('q')) {
            $q = '%'.$request->input('q').'%';
            $query->where(function ($inner) use ($q): void {
                $inner->where('name', 'like', $q)
                    ->orWhere('code', 'like', $q)
                    ->orWhere('phone', 'like', $q);
            });
        }

        $customers = $query->orderBy('name')->paginate(15)->withQueryString();

        // Batch B: balance/overdue for the displayed page only
        // (statement closing + aging, see PartyBalanceService).
        $balances = app(PartyBalanceService::class)->forParties(
            $business,
            'customer',
            array_map(fn (Customer $customer): int => (int) $customer->getKey(), $customers->items()),
        );
        $customers->through(fn (Customer $customer): array => [
            'id' => (int) $customer->getKey(),
            'code' => $customer->code,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'status' => $customer->status,
            'is_walk_in' => $customer->is_walk_in,
            'credit_limit' => $customer->credit_limit,
            'balance' => $balances[(int) $customer->getKey()]['balance'] ?? '0.0000',
            'overdue' => $balances[(int) $customer->getKey()]['overdue'] ?? '0.0000',
            'group' => $customer->group === null ? null : ['name_ar' => $customer->group->name_ar],
        ]);

        $groups = CustomerGroup::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'is_active'])
            ->map(fn (CustomerGroup $group) => [
                'id' => $group->getKey(),
                'name_ar' => $group->name_ar,
                'is_active' => $group->is_active,
            ])->all();

        return Inertia::render('Parties/Customers/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'customers' => $customers,
            'groups' => $groups,
            'filters' => $request->only(['group_id', 'status', 'q']),
            'canManage' => Gate::allows('create', [Customer::class, $business]),
        ]);
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [Customer::class, $business]);

        return Inertia::render('Parties/Customers/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'groups' => $this->groupOptions($business->getKey()),
            'priceLists' => $this->priceListOptions($business->getKey()),
            // The default credit limit for a new
            // customer (the business setting,
            // 50000 unless changed) — the form
            // pre-fills it when no limit is
            // entered.
            'default_credit_limit' => (string) ($business->settings->default_customer_credit_limit ?? '50000'),
        ]);
    }

    public function store(int $business, StoreCustomerRequest $request): RedirectResponse|JsonResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [Customer::class, $business]);

        $data = $request->validated();

        $customer = app(CreateCustomerAction::class)(
            $business,
            $data,
            $data['contacts'] ?? [],
            $data['addresses'] ?? [],
            $request->user(),
        );

        // The sales invoice form opens the
        // customer form in a modal and expects
        // the created customer back as JSON.
        if ($request->wantsJson()) {
            return response()->json([
                'id' => $customer->getKey(),
                'name' => $customer->name,
                'phone' => $customer->phone,
                'credit_limit' => $customer->credit_limit,
            ], 201);
        }

        return redirect()->route('businesses.parties.customers.show', [$business, $customer])
            ->with('success', trans('parties.customer_created'));
    }

    public function show(int $business, int $customer): Response
    {
        $business = $this->accessibleBusiness($business);

        $customer = $this->resolveCustomer($business->getKey(), $customer);
        Gate::authorize('view', [Customer::class, $business]);

        // Access log (F12.10, PDPL): the full-record view is the
        // sensitive access. The audit row carries the actor and the
        // customer id only — no personal data.
        AuditLogger::record('parties.customer_accessed', $customer, [
            'customer_id' => (int) $customer->getKey(),
        ], request()->user(), (int) $business->getKey());

        $customer->load(['group', 'contacts', 'addresses', 'defaultPriceList']);

        $openingEntry = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'customer_opening')
            ->where('source_id', $customer->getKey())
            ->first();

        $balance = app(PartyBalanceService::class)->forParty($business, 'customer', (int) $customer->getKey());

        return Inertia::render('Parties/Customers/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'customer' => $this->customerData($customer),
            'balance' => $balance['balance'],
            'overdue' => $balance['overdue'],
            'aging' => $balance['aging'],
            'canManage' => Gate::allows('update', [Customer::class, $business]),
            'canExportData' => Gate::allows('exportData', [Customer::class, $business]),
            'canAnonymize' => Gate::allows('anonymize', [Customer::class, $business]),
            'openingEntry' => $openingEntry === null ? null : [
                'id' => $openingEntry->getKey(),
                'document_number' => $openingEntry->document_number,
            ],
            'linkedRecords' => app(LinkedRecordsService::class)->forRecordOrNull($business, request()->user(), 'customer', $customer->getKey()),
        ]);
    }

    public function export(int $business, int $customer): StreamedResponse
    {
        $businessModel = $this->accessibleBusiness($business);

        $customerModel = $this->resolveCustomer($businessModel->getKey(), $customer);
        Gate::authorize('exportData', [Customer::class, $businessModel]);

        $data = app(CustomerDataExportService::class)->export($customerModel);

        AuditLogger::record('parties.customer_data_exported', $customerModel, [
            'customer_id' => (int) $customerModel->getKey(),
        ], request()->user(), (int) $businessModel->getKey());

        $filename = "customer-{$customerModel->getKey()}-data.json";

        return response()->streamDownload(
            fn () => print (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            $filename,
            ['Content-Type' => 'application/json'],
        );
    }

    public function anonymize(int $business, int $customer): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);

        $customerModel = $this->resolveCustomer($businessModel->getKey(), $customer);
        Gate::authorize('anonymize', [Customer::class, $businessModel]);

        app(AnonymizeCustomerAction::class)($businessModel, $customerModel, request()->user());

        return redirect()
            ->route('businesses.parties.customers.show', [
                'business' => $businessModel->getKey(),
                'customer' => $customerModel->getKey(),
            ])
            ->with('success', __('parties.customer_anonymized'));
    }

    public function edit(int $business, int $customer): Response
    {
        $business = $this->accessibleBusiness($business);

        $customer = $this->resolveCustomer($business->getKey(), $customer);
        Gate::authorize('update', [Customer::class, $business]);

        if ($customer->is_walk_in) {
            abort(403, trans('parties.walk_in_immutable'));
        }

        $customer->load(['contacts', 'addresses']);

        return Inertia::render('Parties/Customers/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'customer' => $this->customerData($customer),
            'groups' => $this->groupOptions($business->getKey()),
            'priceLists' => $this->priceListOptions($business->getKey()),
        ]);
    }

    public function bulkUpdate(int $business, Request $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('update', [Customer::class, $businessModel]);

        $validated = $request->validate([
            'customer_ids' => ['required', 'array', 'min:1'],
            'customer_ids.*' => ['integer'],
            'group_id' => ['sometimes', 'nullable', 'integer'],
            'credit_limit' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'payment_terms_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'status' => ['sometimes', 'nullable', 'string', 'in:active,blocked'],
        ]);

        $changes = array_filter(
            [
                'group_id' => $validated['group_id'] ?? null,
                'credit_limit' => isset($validated['credit_limit']) ? (string) $validated['credit_limit'] : null,
                'payment_terms_days' => $validated['payment_terms_days'] ?? null,
                'status' => $validated['status'] ?? null,
            ],
            fn ($value): bool => $value !== null,
        );

        $updated = app(BulkUpdateCustomersAction::class)(
            $businessModel,
            array_map('intval', $validated['customer_ids']),
            $changes,
            $request->user(),
        );

        return redirect()->route('businesses.parties.customers.index', $businessModel)
            ->with('success', trans('parties.bulk_updated', ['count' => $updated]));
    }

    public function update(int $business, int $customer, UpdateCustomerRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $customer = $this->resolveCustomer($business->getKey(), $customer);
        Gate::authorize('update', [Customer::class, $business]);

        if ($customer->is_walk_in) {
            abort(403, trans('parties.walk_in_immutable'));
        }

        $data = $request->validated();

        $customer = app(UpdateCustomerAction::class)(
            $business,
            $customer,
            $data,
            $data['contacts'] ?? [],
            $data['addresses'] ?? [],
            $request->user(),
        );

        return redirect()->route('businesses.parties.customers.show', [$business, $customer])
            ->with('success', trans('parties.customer_updated'));
    }

    private function resolveCustomer(int $businessId, int $customerId): Customer
    {
        return Customer::query()->where('business_id', $businessId)->findOrFail($customerId);
    }

    /** @return array<int, array<string, mixed>> */
    private function groupOptions(int $businessId): array
    {
        return CustomerGroup::query()
            ->where('business_id', $businessId)
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'is_active'])
            ->map(fn (CustomerGroup $group) => [
                'id' => $group->getKey(),
                'name_ar' => $group->name_ar,
                'is_active' => $group->is_active,
            ])->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function priceListOptions(int $businessId): array
    {
        return PriceList::query()
            ->where('business_id', $businessId)
            ->orderBy('name')
            ->get(['id', 'name', 'status'])
            ->map(fn (PriceList $list) => [
                'id' => $list->getKey(),
                'name' => $list->name,
                'status' => $list->status,
            ])->all();
    }

    /** @return array<string, mixed> */
    private function customerData(Customer $customer): array
    {
        return [
            'id' => $customer->getKey(),
            'code' => $customer->code,
            'name' => $customer->name,
            'group_id' => $customer->group_id,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'tax_id' => $customer->tax_id,
            'group_name' => $customer->group?->name_ar,
            'price_list_name' => $customer->defaultPriceList?->name,
            'credit_limit' => $customer->credit_limit,
            'payment_terms_days' => $customer->payment_terms_days,
            'default_price_list_id' => $customer->default_price_list_id,
            'status' => $customer->status,
            'notes' => $customer->notes,
            'opening_balance' => $customer->opening_balance,
            'tags' => $customer->tags,
            'is_walk_in' => $customer->is_walk_in,
            'merged_into_customer_id' => $customer->merged_into_customer_id,
            'merged_into_name' => $customer->mergedInto?->name,
            'marketing_consent' => $customer->marketing_consent,
            'contacts' => $customer->contacts->map(fn ($c) => [
                'id' => $c->getKey(),
                'name' => $c->name,
                'role' => $c->role,
                'phone' => $c->phone,
                'email' => $c->email,
                'is_primary' => $c->is_primary,
            ])->all(),
            'addresses' => $customer->addresses->map(fn ($a) => [
                'id' => $a->getKey(),
                'label' => $a->label,
                'governorate' => $a->governorate,
                'city' => $a->city,
                'address' => $a->address,
                'is_default' => $a->is_default,
            ])->all(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Modules\Parties\Actions\CreateSupplierAction;
use App\Modules\Parties\Actions\UpdateSupplierAction;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Requests\StoreSupplierRequest;
use App\Modules\Parties\Requests\UpdateSupplierRequest;
use App\Shared\LinkedRecords\LinkedRecordsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Suppliers (F5.2): list, create, edit and
 * show. The opening journal (if any) and
 * the linked supplier product codes are
 * shown on the show page.
 */
final class SuppliersController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [Supplier::class, $business]);

        $query = Supplier::query()->where('business_id', $business->getKey());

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

        $suppliers = $query->orderBy('name')->paginate(15)->withQueryString();

        return Inertia::render('Parties/Suppliers/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'suppliers' => $suppliers,
            'filters' => $request->only(['status', 'q']),
        ]);
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [Supplier::class, $business]);

        return Inertia::render('Parties/Suppliers/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
        ]);
    }

    public function store(int $business, StoreSupplierRequest $request): RedirectResponse|JsonResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [Supplier::class, $business]);

        $data = $request->validated();

        $supplier = app(CreateSupplierAction::class)(
            $business,
            $data,
            $data['contacts'] ?? [],
            $data['addresses'] ?? [],
            $request->user(),
        );

        // Quick-add from the purchase invoice
        // form: same create, JSON answer.
        if ($request->wantsJson()) {
            return response()->json(['supplier' => [
                'id' => $supplier->getKey(),
                'name' => $supplier->name,
                'code' => $supplier->code,
                'phone' => $supplier->phone,
                'payment_terms_days' => $supplier->payment_terms_days,
            ]], 201);
        }

        return redirect()->route('businesses.parties.suppliers.show', [$business, $supplier])
            ->with('success', trans('parties.supplier_created'));
    }

    public function show(int $business, int $supplier): Response
    {
        $business = $this->accessibleBusiness($business);

        $supplier = $this->resolveSupplier($business->getKey(), $supplier);
        Gate::authorize('view', [Supplier::class, $business]);

        $supplier->load(['contacts', 'addresses']);

        $openingEntry = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'supplier_opening')
            ->where('source_id', $supplier->getKey())
            ->first();

        $productCodes = SupplierProductCode::query()
            ->where('business_id', $business->getKey())
            ->where('supplier_id', $supplier->getKey())
            ->with('product')
            ->orderBy('supplier_code')
            ->get()
            ->map(fn (SupplierProductCode $code) => [
                'id' => $code->getKey(),
                'supplier_code' => $code->supplier_code,
                'supplier_name' => $code->supplier_name,
                'product' => $code->product === null ? null : [
                    'id' => $code->product->getKey(),
                    'name_ar' => $code->product->name_ar,
                ],
            ])->all();

        return Inertia::render('Parties/Suppliers/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'supplier' => $this->supplierData($supplier),
            'openingEntry' => $openingEntry === null ? null : [
                'id' => $openingEntry->getKey(),
                'document_number' => $openingEntry->document_number,
            ],
            'linkedRecords' => app(LinkedRecordsService::class)->forRecordOrNull($business, request()->user(), 'supplier', $supplier->getKey()),
            'productCodes' => $productCodes,
        ]);
    }

    public function edit(int $business, int $supplier): Response
    {
        $business = $this->accessibleBusiness($business);

        $supplier = $this->resolveSupplier($business->getKey(), $supplier);
        Gate::authorize('update', [Supplier::class, $business]);

        $supplier->load(['contacts', 'addresses']);

        return Inertia::render('Parties/Suppliers/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'supplier' => $this->supplierData($supplier),
        ]);
    }

    public function update(int $business, int $supplier, UpdateSupplierRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $supplier = $this->resolveSupplier($business->getKey(), $supplier);
        Gate::authorize('update', [Supplier::class, $business]);

        $data = $request->validated();

        $supplier = app(UpdateSupplierAction::class)(
            $business,
            $supplier,
            $data,
            $data['contacts'] ?? [],
            $data['addresses'] ?? [],
            $request->user(),
        );

        return redirect()->route('businesses.parties.suppliers.show', [$business, $supplier])
            ->with('success', trans('parties.supplier_updated'));
    }

    private function resolveSupplier(int $businessId, int $supplierId): Supplier
    {
        return Supplier::query()->where('business_id', $businessId)->findOrFail($supplierId);
    }

    /** @return array<string, mixed> */
    private function supplierData(Supplier $supplier): array
    {
        return [
            'id' => $supplier->getKey(),
            'code' => $supplier->code,
            'name' => $supplier->name,
            'phone' => $supplier->phone,
            'tax_id' => $supplier->tax_id,
            'payment_terms_days' => $supplier->payment_terms_days,
            'status' => $supplier->status,
            'notes' => $supplier->notes,
            'opening_balance' => $supplier->opening_balance,
            'tags' => $supplier->tags,
            'contacts' => $supplier->contacts->map(fn ($c) => [
                'id' => $c->getKey(),
                'name' => $c->name,
                'role' => $c->role,
                'phone' => $c->phone,
                'email' => $c->email,
                'is_primary' => $c->is_primary,
            ])->all(),
            'addresses' => $supplier->addresses->map(fn ($a) => [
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

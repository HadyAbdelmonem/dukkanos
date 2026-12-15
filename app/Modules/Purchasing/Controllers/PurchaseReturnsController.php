<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\SupplierSearchService;
use App\Modules\Purchasing\Actions\CreatePurchaseReturnAction;
use App\Modules\Purchasing\Actions\PostPurchaseReturnAction;
use App\Modules\Purchasing\Actions\UpdatePurchaseReturnAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Requests\StorePurchaseReturnRequest;
use App\Modules\Purchasing\Requests\UpdatePurchaseReturnRequest;
use App\Modules\Purchasing\Services\PurchaseReturnLineBuilder;
use App\Shared\Attribution\AttributionPresenter;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Purchase returns (F7.5): created from a
 * posted invoice (or without one, when the
 * business setting allows it), draft →
 * posted. The controller is thin: it
 * resolves the business + the return
 * in-business, gates on the policy, and
 * hands the work to the Actions.
 */
final class PurchaseReturnsController
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseReturn::class, $businessModel]);

        $returns = PurchaseReturn::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('supplier_id'), fn ($query, $supplierId) => $query->where('supplier_id', (int) $supplierId))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('document_number', 'like', '%'.$search.'%')
                ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', '%'.$search.'%'))
                ->orWhereHas('invoice', fn ($invoice) => $invoice->where('document_number', 'like', '%'.$search.'%'))))
            ->with('supplier:id,name', 'invoice:id,document_number')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (PurchaseReturn $return): array => [
                'id' => $return->getKey(),
                'document_number' => $return->document_number,
                'status' => $return->status,
                'disposition' => $return->disposition,
                'total_amount' => (string) $return->total_amount,
                'supplier' => $return->supplier !== null ? ['id' => $return->supplier->getKey(), 'name' => $return->supplier->name] : null,
                'invoice' => $return->invoice !== null ? ['id' => $return->invoice->getKey(), 'document_number' => $return->invoice->document_number] : null,
                'created_at' => $return->created_at->toDateString(),
            ]);

        return Inertia::render('Business/Purchasing/Returns', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'returns' => $returns,
            'filters' => [
                'supplier_id' => $request->query('supplier_id'),
                'status' => $request->query('status'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
                'search' => $request->query('search'),
            ],
            // Only the supplier the filter is on: the picker searches
            // the rest on the server (supplierLookup).
            'suppliers' => app(SupplierSearchService::class)->find($businessModel, $request->query('supplier_id')),
            'canManage' => Gate::allows('create', [PurchaseReturn::class, $businessModel]),
        ]);
    }

    public function create(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [PurchaseReturn::class, $businessModel]);

        $invoice = null;

        if (is_numeric($request->query('purchase_invoice_id'))) {
            $invoice = PurchaseInvoice::query()
                ->where('business_id', $businessModel->getKey())
                ->with(['supplier:id,name', 'lines.product:id,name_ar,sku', 'lines.variant:id,name', 'lines.unit:id,name_ar'])
                ->findOrFail((int) $request->query('purchase_invoice_id'));
        }

        return Inertia::render('Business/Purchasing/ReturnForm', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'purchaseReturn' => null,
            'invoice' => $invoice,
            'returnable' => $invoice !== null
                ? array_map(fn ($value): string => (string) $value, app(PurchaseReturnLineBuilder::class)->returnableByKey($invoice))
                : [],
            'stock' => [],
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'warehouses' => Warehouse::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name', 'warehouse_type as type'])
                ->all(),
            'products' => Product::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->all(),
            'productUnits' => $this->productUnits($businessModel->getKey()),
        ]);
    }

    public function store(StorePurchaseReturnRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [PurchaseReturn::class, $businessModel]);

        $invoice = null;

        if (is_numeric($request->query('purchase_invoice_id'))) {
            $invoice = PurchaseInvoice::query()
                ->where('business_id', $businessModel->getKey())
                ->findOrFail((int) $request->query('purchase_invoice_id'));
        }

        $purchaseReturn = app(CreatePurchaseReturnAction::class)(
            $businessModel, $invoice, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.purchasing.returns.show', [
                'business' => $businessModel->getKey(),
                'purchaseReturn' => $purchaseReturn->getKey(),
            ])
            ->with('success', __('purchasing.return_created'));
    }

    /**
     * The list filter's live supplier search: a GET that writes
     * nothing. The page used to carry every supplier of the shop in
     * its props to fill this dropdown.
     */
    public function supplierLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseReturn::class, $businessModel]);

        return response()->json([
            'suppliers' => app(SupplierSearchService::class)->search($businessModel, (string) $request->query('q', '')),
        ]);
    }

    public function show(int $business, int $purchaseReturn): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness($businessModel->getKey(), $purchaseReturn);

        Gate::authorize('view', $returnModel);

        $returnModel->load([
            'supplier:id,name',
            'invoice:id,document_number',
            'warehouse:id,name',
            'quarantineWarehouse:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        return Inertia::render('Business/Purchasing/ReturnShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'attribution' => AttributionPresenter::for($returnModel, $businessModel),
            'purchaseReturn' => $returnModel,
            'canManage' => Gate::allows('update', $returnModel),
        ]);
    }

    public function edit(int $business, int $purchaseReturn): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness($businessModel->getKey(), $purchaseReturn);

        Gate::authorize('update', $returnModel);

        if (! $returnModel->isDraft()) {
            abort(403, __('purchasing.return_not_draft'));
        }

        $returnModel->load([
            'supplier:id,name',
            'invoice.supplier:id,name',
            'invoice.lines.product:id,name_ar,sku',
            'invoice.lines.variant:id,name',
            'invoice.lines.unit:id,name_ar',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        // A draft return does not consume the
        // returnable pool (only posted returns
        // do), so the cap shown while editing is
        // the returnable as it stands. For a
        // no-invoice return the cap is the
        // on-hand balance per stored line.
        $stock = [];

        foreach ($returnModel->lines as $line) {
            $key = $line->product_id.':'.($line->variant_id ?? 0);
            $stock[$key] = (string) StockBalance::balanceFor(
                $businessModel->getKey(), (int) $returnModel->warehouse_id,
                (int) $line->product_id, $line->variant_id !== null ? (int) $line->variant_id : null,
            )->on_hand;
        }

        return Inertia::render('Business/Purchasing/ReturnForm', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'purchaseReturn' => $returnModel,
            'invoice' => $returnModel->invoice,
            'returnable' => $returnModel->invoice !== null
                ? array_map(fn ($value): string => (string) $value, app(PurchaseReturnLineBuilder::class)->returnableByKey($returnModel->invoice))
                : [],
            'stock' => $stock,
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'warehouses' => Warehouse::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name', 'warehouse_type as type'])
                ->all(),
            'products' => Product::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->all(),
            'productUnits' => $this->productUnits($businessModel->getKey()),
        ]);
    }

    public function update(UpdatePurchaseReturnRequest $request, int $business, int $purchaseReturn): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness($businessModel->getKey(), $purchaseReturn);

        Gate::authorize('update', $returnModel);

        $returnModel = app(UpdatePurchaseReturnAction::class)(
            $businessModel, $returnModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.purchasing.returns.show', [
                'business' => $businessModel->getKey(),
                'purchaseReturn' => $returnModel->getKey(),
            ])
            ->with('success', __('purchasing.return_updated'));
    }

    public function destroy(int $business, int $purchaseReturn): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness($businessModel->getKey(), $purchaseReturn);

        Gate::authorize('delete', $returnModel);

        if (! $returnModel->isDraft()) {
            abort(403, __('purchasing.return_not_draft'));
        }

        $documentNumber = $returnModel->document_number;

        $returnModel->lines()->delete();
        $returnModel->delete();

        AuditLogger::record('purchasing.return_deleted', $returnModel, [
            'document_number' => $documentNumber,
        ], $this->user(), $businessModel->getKey());

        return redirect()
            ->route('businesses.purchasing.returns.index', [
                'business' => $businessModel->getKey(),
            ])
            ->with('success', __('purchasing.return_deleted'));
    }

    public function post(int $business, int $purchaseReturn): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness($businessModel->getKey(), $purchaseReturn);

        Gate::authorize('post', $returnModel);

        $returnModel = app(PostPurchaseReturnAction::class)($businessModel, $returnModel, $this->user());

        return redirect()
            ->route('businesses.purchasing.returns.show', [
                'business' => $businessModel->getKey(),
                'purchaseReturn' => $returnModel->getKey(),
            ])
            ->with('success', __('purchasing.return_posted'));
    }

    private function returnInBusiness(int $businessId, int $returnId): PurchaseReturn
    {
        return PurchaseReturn::query()
            ->where('business_id', $businessId)
            ->findOrFail($returnId);
    }

    /**
     * @return list<array{product_id: int, unit_id: int, unit_name: string, unit_role: string, conversion_factor: string}>
     */
    private function productUnits(int $businessId): array
    {
        return ProductUnit::query()
            ->whereHas('product', fn ($query) => $query->where('business_id', $businessId))
            ->with('unit:id,name_ar')
            ->orderBy('product_id')
            ->orderBy('id')
            ->get(['product_id', 'unit_id', 'unit_role', 'conversion_factor'])
            ->map(fn (ProductUnit $row): array => [
                'product_id' => (int) $row->product_id,
                'unit_id' => (int) $row->unit_id,
                'unit_name' => $row->unit->name_ar,
                'unit_role' => (string) $row->unit_role,
                'conversion_factor' => (string) $row->conversion_factor,
            ])
            ->all();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\SupplierSearchService;
use App\Modules\Purchasing\Actions\CloseSupplierRmaAction;
use App\Modules\Purchasing\Actions\CreateSupplierRmaAction;
use App\Modules\Purchasing\Actions\LogSupplierRmaAction;
use App\Modules\Purchasing\Actions\ResolveSupplierRmaAction;
use App\Modules\Purchasing\Actions\SendSupplierRmaAction;
use App\Modules\Purchasing\Actions\UpdateSupplierRmaAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierRma;
use App\Modules\Purchasing\Requests\StoreSupplierRmaRequest;
use App\Modules\Purchasing\Requests\UpdateSupplierRmaRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Supplier RMA pages (F7.7): the index
 * (with the aging and the per-supplier
 * summary), the form, the show page, and
 * the lifecycle transitions (log / send /
 * resolve / close). The invoice id comes
 * from the query string on create; the
 * invoice's lines are the only lines an
 * RMA may claim. Creating directly from
 * the list (no invoice in the URL) shows
 * an invoice picker first: posted
 * invoices, filterable by supplier and
 * searchable by document number, and
 * picking one reloads the form with that
 * invoice's lines.
 */
final class SupplierRmasController
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SupplierRma::class, $businessModel]);

        $rmas = SupplierRma::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('supplier_id'), fn ($query, $supplierId) => $query->where('supplier_id', (int) $supplierId))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('document_number', 'like', '%'.$search.'%')
                ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', '%'.$search.'%'))))
            ->with('supplier:id,name', 'warehouse:id,name')
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (SupplierRma $rma): array => [
                'id' => $rma->getKey(),
                'document_number' => $rma->document_number,
                'status' => $rma->status,
                'supplier' => $rma->supplier !== null ? ['id' => $rma->supplier->getKey(), 'name' => $rma->supplier->name] : null,
                'warehouse' => $rma->warehouse !== null ? ['id' => $rma->warehouse->getKey(), 'name' => $rma->warehouse->name] : null,
                'created_at' => $rma->created_at->toDateString(),
                'logged_at' => $rma->logged_at !== null ? $rma->logged_at->toDateString() : null,
                'age_days' => $rma->logged_at !== null && ! $rma->isClosed() ? (int) $rma->logged_at->diffInDays(now()) : null,
                'total_amount' => $rma->totalAmount(),
            ]);

        $summary = DB::table('supplier_rmas')
            ->where('business_id', $businessModel->getKey())
            ->selectRaw('supplier_id, status, COUNT(*) as count')
            ->groupBy('supplier_id', 'status')
            ->get()
            ->map(fn ($row): array => [
                'supplier_id' => (int) $row->supplier_id,
                'status' => (string) $row->status,
                'count' => (int) $row->count,
            ])
            ->all();

        return Inertia::render('Business/Purchasing/Rmas', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'rmas' => $rmas,
            'filters' => [
                'supplier_id' => $request->query('supplier_id'),
                'status' => $request->query('status'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
                'search' => $request->query('search'),
            ],
            'summary' => $summary,
            // Only the supplier the filter is on: the picker searches
            // the rest on the server (supplierLookup).
            'suppliers' => app(SupplierSearchService::class)->find($businessModel, $request->query('supplier_id')),
            'canManage' => Gate::allows('create', [SupplierRma::class, $businessModel]),
        ]);
    }

    public function create(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [SupplierRma::class, $businessModel]);

        $invoice = $this->invoiceOf($businessModel, $request);

        return Inertia::render('Business/Purchasing/RmaForm', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'invoice' => $invoice !== null ? $this->invoiceShape($invoice) : null,
            'pickerInvoices' => $invoice === null ? $this->pickerInvoices($businessModel, $request) : [],
            'pickerFilters' => [
                'supplier_id' => $request->query('picker_supplier_id'),
                'search' => $request->query('picker_search'),
            ],
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'warehouses' => Warehouse::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name', 'warehouse_type'])
                ->all(),
        ]);
    }

    public function store(StoreSupplierRmaRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [SupplierRma::class, $businessModel]);

        $invoice = $this->invoiceOf($businessModel, $request);

        if ($invoice === null) {
            abort(422, __('purchasing.rma_invoice_required'));
        }

        $rma = app(CreateSupplierRmaAction::class)($businessModel, $invoice, $request->validated(), $request->user());

        return redirect()
            ->route('businesses.purchasing.rmas.show', [
                'business' => $businessModel->getKey(),
                'rma' => $rma->getKey(),
            ])
            ->with('success', __('purchasing.rma_created'));
    }

    /**
     * The list filter's live supplier search: a GET that writes
     * nothing. The page used to carry every supplier of the shop in
     * its props to fill this dropdown.
     */
    public function supplierLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SupplierRma::class, $businessModel]);

        return response()->json([
            'suppliers' => app(SupplierSearchService::class)->search($businessModel, (string) $request->query('q', '')),
        ]);
    }

    public function show(int $business, int $rma): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $rmaModel = $this->rmaOf($businessModel, $rma);

        Gate::authorize('view', $rmaModel);

        $rmaModel->load(['lines.product:id,name_ar,sku', 'lines.unit:id,name_ar', 'supplier:id,name', 'warehouse:id,name', 'quarantineWarehouse:id,name']);

        return Inertia::render('Business/Purchasing/RmaShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'rma' => [
                'id' => $rmaModel->getKey(),
                'document_number' => $rmaModel->document_number,
                'status' => $rmaModel->status,
                'reason' => $rmaModel->reason,
                'customer_return_reference' => $rmaModel->customer_return_reference,
                'warranty_until' => $rmaModel->warranty_until !== null ? $rmaModel->warranty_until->toDateString() : null,
                'out_of_warranty' => $rmaModel->out_of_warranty,
                'out_of_warranty_reason' => $rmaModel->out_of_warranty_reason,
                'rejected_disposition' => $rmaModel->rejected_disposition,
                'logged_at' => $rmaModel->logged_at !== null ? $rmaModel->logged_at->toDateString() : null,
                'sent_at' => $rmaModel->sent_at !== null ? $rmaModel->sent_at->toDateString() : null,
                'resolved_at' => $rmaModel->resolved_at !== null ? $rmaModel->resolved_at->toDateString() : null,
                'closed_at' => $rmaModel->closed_at !== null ? $rmaModel->closed_at->toDateString() : null,
                'supplier' => $rmaModel->supplier !== null ? ['id' => $rmaModel->supplier->getKey(), 'name' => $rmaModel->supplier->name] : null,
                'warehouse' => $rmaModel->warehouse !== null ? ['id' => $rmaModel->warehouse->getKey(), 'name' => $rmaModel->warehouse->name] : null,
                'quarantine_warehouse' => $rmaModel->quarantineWarehouse !== null ? ['id' => $rmaModel->quarantineWarehouse->getKey(), 'name' => $rmaModel->quarantineWarehouse->name] : null,
                'total_amount' => $rmaModel->totalAmount(),
                'lines' => $rmaModel->lines->map(fn ($line): array => [
                    'id' => $line->getKey(),
                    'product' => $line->product !== null ? ['id' => $line->product->getKey(), 'name_ar' => $line->product->name_ar, 'sku' => $line->product->sku] : null,
                    'unit' => $line->unit !== null ? ['id' => $line->unit->getKey(), 'name_ar' => $line->unit->name_ar] : null,
                    'unit_quantity' => $line->unit_quantity,
                    'base_quantity' => $line->base_quantity,
                    'cost_snapshot' => $line->cost_snapshot,
                    'defect_description' => $line->defect_description,
                    'serial_number' => $line->serial_number,
                ])->all(),
            ],
            'attachments' => Attachment::query()
                ->where('business_id', $businessModel->getKey())
                ->where('attachable_type', SupplierRma::class)
                ->where('attachable_id', $rmaModel->getKey())
                ->orderByDesc('id')
                ->get(['id', 'original_name', 'size', 'created_at'])
                ->all(),
            'canManage' => Gate::allows('update', $rmaModel),
            // F12.4: the delete button is shown only to holders
            // of attachments.delete (the manager template has
            // upload but not delete).
            'canDelete' => Gate::allows('deleteAny', [Attachment::class, $businessModel]),
        ]);
    }

    /**
     * Attach a file to an RMA (F12.4): the photo of the
     * defective item. Gates mirror the purchase invoice:
     * record `update` + `attachments.upload`.
     */
    public function attach(AttachmentUploadRequest $request, int $business, int $rma): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $rmaModel = $this->rmaOf($businessModel, $rma);

        Gate::authorize('update', $rmaModel);
        Gate::authorize('upload', [Attachment::class, $businessModel]);

        app(AttachmentService::class)->store($businessModel, $rmaModel, $request->file('file'), $request->user());

        return redirect()->route('businesses.purchasing.rmas.show', [$businessModel, $rmaModel]);
    }

    public function destroyAttachment(int $business, int $rma, int $attachment): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $rmaModel = $this->rmaOf($businessModel, $rma);

        Gate::authorize('update', $rmaModel);

        $row = Attachment::query()
            ->where('business_id', $businessModel->getKey())
            ->where('attachable_type', SupplierRma::class)
            ->where('attachable_id', $rmaModel->getKey())
            ->findOrFail($attachment);

        Gate::authorize('delete', $row);

        app(AttachmentService::class)->delete($row, request()->user());

        return redirect()->route('businesses.purchasing.rmas.show', [$businessModel, $rmaModel]);
    }

    public function edit(int $business, int $rma): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $rmaModel = $this->rmaOf($businessModel, $rma);

        Gate::authorize('update', $rmaModel);

        $invoice = $rmaModel->lines->first()?->invoiceLine?->invoice;

        return Inertia::render('Business/Purchasing/RmaForm', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'rma' => [
                'id' => $rmaModel->getKey(),
                'document_number' => $rmaModel->document_number,
                'status' => $rmaModel->status,
                'reason' => $rmaModel->reason,
                'customer_return_reference' => $rmaModel->customer_return_reference,
                'warranty_until' => $rmaModel->warranty_until !== null ? $rmaModel->warranty_until->toDateString() : null,
                'supplier_id' => $rmaModel->supplier_id,
                'warehouse_id' => $rmaModel->warehouse_id,
                'lines' => $rmaModel->lines->map(fn ($line): array => [
                    'purchase_invoice_line_id' => $line->purchase_invoice_line_id,
                    'unit_id' => $line->unit_id,
                    'unit_quantity' => $line->unit_quantity,
                    'defect_description' => $line->defect_description,
                    'serial_number' => $line->serial_number,
                ])->all(),
            ],
            'invoice' => $invoice !== null ? $this->invoiceShape($invoice) : null,
            'pickerInvoices' => [],
            'pickerFilters' => ['supplier_id' => null, 'search' => null],
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'warehouses' => Warehouse::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name', 'warehouse_type'])
                ->all(),
        ]);
    }

    public function update(UpdateSupplierRmaRequest $request, int $business, int $rma): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $rmaModel = $this->rmaOf($businessModel, $rma);

        Gate::authorize('update', $rmaModel);

        $invoice = $rmaModel->lines->first()?->invoiceLine?->invoice;

        if ($invoice === null) {
            abort(422, __('purchasing.rma_invoice_required'));
        }

        app(UpdateSupplierRmaAction::class)($businessModel, $rmaModel, $invoice, $request->validated(), $request->user());

        return redirect()
            ->route('businesses.purchasing.rmas.show', [
                'business' => $businessModel->getKey(),
                'rma' => $rmaModel->getKey(),
            ])
            ->with('success', __('purchasing.rma_updated'));
    }

    public function destroy(int $business, int $rma): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $rmaModel = $this->rmaOf($businessModel, $rma);

        Gate::authorize('delete', $rmaModel);

        if (! $rmaModel->isDraft()) {
            abort(422, __('purchasing.rma_not_draft'));
        }

        $rmaModel->delete();

        return redirect()
            ->route('businesses.purchasing.rmas.index', ['business' => $businessModel->getKey()])
            ->with('success', __('purchasing.rma_deleted'));
    }

    public function log(int $business, int $rma, Request $request): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $rmaModel = $this->rmaOf($businessModel, $rma);

        Gate::authorize('log', $rmaModel);

        app(LogSupplierRmaAction::class)($businessModel, $rmaModel, [
            'out_of_warranty' => $request->boolean('out_of_warranty'),
            'out_of_warranty_reason' => $request->input('out_of_warranty_reason'),
        ], $request->user());

        return redirect()
            ->route('businesses.purchasing.rmas.show', [
                'business' => $businessModel->getKey(),
                'rma' => $rmaModel->getKey(),
            ])
            ->with('success', __('purchasing.rma_logged'));
    }

    public function send(int $business, int $rma, Request $request): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $rmaModel = $this->rmaOf($businessModel, $rma);

        Gate::authorize('send', $rmaModel);

        app(SendSupplierRmaAction::class)($businessModel, $rmaModel, $request->user());

        return redirect()
            ->route('businesses.purchasing.rmas.show', [
                'business' => $businessModel->getKey(),
                'rma' => $rmaModel->getKey(),
            ])
            ->with('success', __('purchasing.rma_sent'));
    }

    public function resolve(Request $request, int $business, int $rma): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $rmaModel = $this->rmaOf($businessModel, $rma);

        Gate::authorize('resolve', $rmaModel);

        app(ResolveSupplierRmaAction::class)($businessModel, $rmaModel, [
            'outcome' => (string) $request->input('outcome', ''),
            'disposition' => $request->input('disposition'),
        ], $request->user());

        return redirect()
            ->route('businesses.purchasing.rmas.show', [
                'business' => $businessModel->getKey(),
                'rma' => $rmaModel->getKey(),
            ])
            ->with('success', __('purchasing.rma_resolved'));
    }

    public function close(int $business, int $rma, Request $request): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $rmaModel = $this->rmaOf($businessModel, $rma);

        Gate::authorize('close', $rmaModel);

        app(CloseSupplierRmaAction::class)($businessModel, $rmaModel, $request->user());

        return redirect()
            ->route('businesses.purchasing.rmas.show', [
                'business' => $businessModel->getKey(),
                'rma' => $rmaModel->getKey(),
            ])
            ->with('success', __('purchasing.rma_closed'));
    }

    private function rmaOf(Business $business, int $rma): SupplierRma
    {
        return SupplierRma::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($rma);
    }

    private function invoiceOf(Business $business, Request $request): ?PurchaseInvoice
    {
        if (! is_numeric($request->query('purchase_invoice_id'))) {
            return null;
        }

        return PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->findOrFail((int) $request->query('purchase_invoice_id'));
    }

    /**
     * The invoice picker behind a direct RMA
     * create: the latest posted purchase
     * invoices (an RMA may only claim a
     * posted invoice's lines), narrowed by
     * the chosen supplier and/or a document
     * number search.
     *
     * @return list<array{id: int, document_number: string, supplier_id: int, supplier_name: string, total_amount: string, posted_at: string|null}>
     */
    private function pickerInvoices(Business $business, Request $request): array
    {
        return PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', PurchaseInvoice::STATUS_POSTED)
            ->when(is_numeric($request->query('picker_supplier_id')), fn ($query) => $query->where('supplier_id', (int) $request->query('picker_supplier_id')))
            ->when($request->query('picker_search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('document_number', 'like', '%'.$search.'%')
                ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', '%'.$search.'%'))))
            ->with('supplier:id,name')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (PurchaseInvoice $invoice): array => [
                'id' => (int) $invoice->getKey(),
                'document_number' => $invoice->document_number,
                'supplier_id' => (int) $invoice->supplier_id,
                'supplier_name' => $invoice->supplier !== null ? $invoice->supplier->name : '',
                'total_amount' => (string) $invoice->total_amount,
                'posted_at' => $invoice->posted_at !== null ? $invoice->posted_at->toDateString() : null,
            ])
            ->all();
    }

    /** @return array{id: int, document_number: string, supplier_id: int, supplier_name: string, lines: list<array{id: int, product_id: int, product_name: string, sku: string, unit_id: int|null, unit_name: string|null, unit_quantity: string, cost_snapshot: string, base_quantity: string}>} */
    private function invoiceShape(PurchaseInvoice $invoice): array
    {
        $invoice->load(['supplier:id,name', 'lines.product:id,name_ar,sku', 'lines.unit:id,name_ar']);

        return [
            'id' => (int) $invoice->getKey(),
            'document_number' => $invoice->document_number,
            'supplier_id' => (int) $invoice->supplier_id,
            'supplier_name' => $invoice->supplier !== null ? $invoice->supplier->name : '',
            'lines' => $invoice->lines->map(fn ($line): array => [
                'id' => (int) $line->getKey(),
                'product_id' => (int) $line->product_id,
                'product_name' => $line->product !== null ? $line->product->name_ar : '',
                'sku' => $line->product !== null ? (string) $line->product->sku : '',
                'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                'unit_name' => $line->unit !== null ? $line->unit->name_ar : null,
                'unit_quantity' => (string) $line->unit_quantity,
                'cost_snapshot' => (string) $line->cost_snapshot,
                'base_quantity' => (string) $line->base_quantity,
            ])->all(),
        ];
    }
}

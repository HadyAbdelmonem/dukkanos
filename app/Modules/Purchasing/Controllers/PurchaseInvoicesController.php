<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Fx\Support\Currencies;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\UpdatePurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Requests\PostPurchaseInvoiceRequest;
use App\Modules\Purchasing\Requests\StorePurchaseInvoiceRequest;
use App\Modules\Purchasing\Requests\UpdatePurchaseInvoiceRequest;
use App\Modules\Purchasing\Services\PurchasePriceIntelligenceService;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Purchase invoices (F7.1): draft → posted.
 * The controller is thin: it resolves the
 * business + the invoice in-business, gates
 * on the policy, and hands the work to the
 * Actions. Attachments go through the F2.7
 * service with the invoice as the attachable.
 */
final class PurchaseInvoicesController
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseInvoice::class, $businessModel]);

        $invoices = PurchaseInvoice::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('supplier_id'), fn ($query, $supplierId) => $query->where('supplier_id', (int) $supplierId))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->with('supplier:id,name')
            ->orderByDesc('id')
            ->paginate(15);

        return Inertia::render('Business/Purchasing/Invoices', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'invoices' => $invoices,
            'filters' => [
                'supplier_id' => $request->query('supplier_id'),
                'status' => $request->query('status'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
            ],
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'canManage' => Gate::allows('create', [PurchaseInvoice::class, $businessModel]),
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [PurchaseInvoice::class, $businessModel]);

        return Inertia::render('Business/Purchasing/InvoiceForm', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'invoice' => null,
            'currencies' => Currencies::all(),
            'baseCurrency' => $businessModel->base_currency,
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->where('status', Supplier::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'branches' => $businessModel->branches()->orderBy('id')->get(['id', 'name_ar'])->all(),
            'products' => Product::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->all(),
            'productUnits' => $this->productUnits($businessModel->getKey()),
        ]);
    }

    public function store(StorePurchaseInvoiceRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [PurchaseInvoice::class, $businessModel]);

        $invoice = app(CreatePurchaseInvoiceAction::class)(
            $businessModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.purchasing.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoice->getKey(),
            ])
            ->with('success', __('purchasing.created'));
    }

    public function show(int $business, int $invoice): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness($businessModel->getKey(), $invoice);

        Gate::authorize('view', $invoiceModel);

        $invoiceModel->load([
            'supplier:id,name,code',
            'warehouse:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name_ar',
            'lines.unit:id,name_ar',
            'receipt',
        ]);

        return Inertia::render('Business/Purchasing/InvoiceShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'invoice' => $invoiceModel,
            'journalEntry' => $invoiceModel->journalEntry(),
            'allocatedAmount' => $invoiceModel->allocatedAmount(),
            'returnedAmount' => $invoiceModel->returnedAmount(),
            'costChanges' => $invoiceModel->isPosted() ? app(PurchasePriceIntelligenceService::class)->costChangesForInvoice($invoiceModel) : [],
            'canPay' => $invoiceModel->isPosted() && Gate::allows('create', [Payment::class, $businessModel]),
            'canReturn' => $invoiceModel->isPosted() && Gate::allows('create', [PurchaseReturn::class, $businessModel]),
            'attachments' => Attachment::query()
                ->where('business_id', $businessModel->getKey())
                ->where('attachable_type', PurchaseInvoice::class)
                ->where('attachable_id', $invoiceModel->getKey())
                ->orderByDesc('id')
                ->get(['id', 'original_name', 'size', 'created_at'])
                ->all(),
            'canManage' => Gate::allows('update', $invoiceModel),
        ]);
    }

    public function edit(int $business, int $invoice): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness($businessModel->getKey(), $invoice);

        Gate::authorize('update', $invoiceModel);

        if (! $invoiceModel->isDraft()) {
            abort(403, __('purchasing.not_draft'));
        }

        $invoiceModel->load('lines');

        return Inertia::render('Business/Purchasing/InvoiceForm', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'invoice' => $invoiceModel,
            'currencies' => Currencies::all(),
            'baseCurrency' => $businessModel->base_currency,
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->where('status', Supplier::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'branches' => $businessModel->branches()->orderBy('id')->get(['id', 'name_ar'])->all(),
            'products' => Product::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->all(),
            'productUnits' => $this->productUnits($businessModel->getKey()),
        ]);
    }

    public function update(UpdatePurchaseInvoiceRequest $request, int $business, int $invoice): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness($businessModel->getKey(), $invoice);

        Gate::authorize('update', $invoiceModel);

        app(UpdatePurchaseInvoiceAction::class)(
            $businessModel, $invoiceModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.purchasing.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoiceModel->getKey(),
            ])
            ->with('success', __('purchasing.updated'));
    }

    public function post(PostPurchaseInvoiceRequest $request, int $business, int $invoice): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness($businessModel->getKey(), $invoice);

        Gate::authorize('post', $invoiceModel);

        app(PostPurchaseInvoiceAction::class)(
            $businessModel, $invoiceModel, $request->validated('idempotency_key'), $request->user(),
        );

        return redirect()
            ->route('businesses.purchasing.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoiceModel->getKey(),
            ])
            ->with('success', __('purchasing.posted_message'));
    }

    public function destroy(int $business, int $invoice): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness($businessModel->getKey(), $invoice);

        Gate::authorize('delete', $invoiceModel);

        if (! $invoiceModel->isDraft()) {
            abort(403, __('purchasing.not_draft'));
        }

        $documentNumber = $invoiceModel->document_number;

        $invoiceModel->lines()->delete();
        $invoiceModel->delete();

        AuditLogger::record('purchasing.invoice_deleted', $invoiceModel, [
            'document_number' => $documentNumber,
        ], $this->user(), $businessModel->getKey());

        return redirect()
            ->route('businesses.purchasing.invoices.index', [
                'business' => $businessModel->getKey(),
            ])
            ->with('success', __('purchasing.deleted'));
    }

    public function uploadAttachment(AttachmentUploadRequest $request, int $business, int $invoice): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness($businessModel->getKey(), $invoice);

        Gate::authorize('update', $invoiceModel);
        Gate::authorize('upload', [Attachment::class, $businessModel]);

        app(AttachmentService::class)->store(
            $businessModel, $invoiceModel, $request->file('file'), $request->user(),
        );

        return redirect()
            ->route('businesses.purchasing.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoiceModel->getKey(),
            ])
            ->with('success', __('purchasing.attachment_uploaded'));
    }

    public function destroyAttachment(int $business, int $invoice, int $attachment): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness($businessModel->getKey(), $invoice);

        Gate::authorize('update', $invoiceModel);

        $row = Attachment::query()
            ->where('business_id', $businessModel->getKey())
            ->where('attachable_type', PurchaseInvoice::class)
            ->where('attachable_id', $invoiceModel->getKey())
            ->findOrFail($attachment);

        Gate::authorize('delete', $row);

        app(AttachmentService::class)->delete($row, $this->user());

        return redirect()
            ->route('businesses.purchasing.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoiceModel->getKey(),
            ]);
    }

    private function invoiceInBusiness(int $businessId, int $invoiceId): PurchaseInvoice
    {
        return PurchaseInvoice::query()
            ->where('business_id', $businessId)
            ->findOrFail($invoiceId);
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

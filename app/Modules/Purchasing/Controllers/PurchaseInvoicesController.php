<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\CatalogSearchService;
use App\Modules\Fx\Support\Currencies;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\SupplierSearchService;
use App\Modules\Parties\Services\AgingService;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CancelPurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\UpdatePurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Requests\PostPurchaseInvoiceRequest;
use App\Modules\Purchasing\Requests\StorePurchaseInvoiceRequest;
use App\Modules\Purchasing\Requests\UpdatePurchaseInvoiceRequest;
use App\Modules\Purchasing\Services\PurchaseInvoiceCalculator;
use App\Modules\Purchasing\Services\PurchaseInvoiceLineResolver;
use App\Modules\Purchasing\Services\PurchasePriceIntelligenceService;
use App\Shared\Attribution\AttributionPresenter;
use App\Shared\Audit\AuditLogger;
use App\Shared\Dates\BusinessTime;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('document_number', 'like', '%'.$search.'%')
                ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', '%'.$search.'%'))))
            ->with('supplier:id,name')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (PurchaseInvoice $invoice): array => [
                'id' => $invoice->getKey(),
                'document_number' => $invoice->document_number,
                'supplier_invoice_number' => $invoice->supplier_invoice_number,
                'due_date' => $invoice->due_date?->toDateString(),
                'status' => $invoice->status,
                'total_amount' => (string) $invoice->total_amount,
                'outstanding_amount' => $invoice->outstandingAmount(),
                'supplier' => $invoice->supplier !== null ? ['id' => $invoice->supplier->getKey(), 'name' => $invoice->supplier->name] : null,
                'created_at' => BusinessTime::wallDate($invoice->created_at),
            ]);

        return Inertia::render('Business/Purchasing/Invoices', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'invoices' => $invoices,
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
            // A new purchase invoice starts from the business VAT default.
            'defaultTaxInclusive' => (bool) ($businessModel->settings->tax_inclusive ?? false),
            ...$this->formOptions($businessModel),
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

    /**
     * The list filter's live supplier search: a GET that writes
     * nothing. The page used to carry every supplier of the shop in
     * its props to fill this dropdown.
     */
    public function supplierLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseInvoice::class, $businessModel]);

        return response()->json([
            'suppliers' => app(SupplierSearchService::class)->search($businessModel, (string) $request->query('q', '')),
        ]);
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
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
            'receipt',
        ]);

        return Inertia::render('Business/Purchasing/InvoiceShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'attribution' => AttributionPresenter::for($invoiceModel, $businessModel),
            'invoice' => $invoiceModel,
            'journalEntry' => $invoiceModel->journalEntry(),
            'allocatedAmount' => $invoiceModel->allocatedAmount(),
            'outstandingAmount' => $invoiceModel->outstandingAmount(),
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
            'canCancel' => $invoiceModel->isPosted() && Gate::allows('cancel', [PurchaseInvoice::class, $businessModel]),
        ]);
    }

    public function cancel(Request $request, int $business, int $invoice): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness($businessModel->getKey(), $invoice);

        Gate::authorize('cancel', [PurchaseInvoice::class, $businessModel]);

        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'max:500'],
        ], [
            'cancel_reason.required' => __('purchasing.cancel_reason_required'),
            'cancel_reason.max' => __('purchasing.cancel_reason_too_long'),
        ], [
            'cancel_reason' => __('purchasing.cancel_reason'),
        ]);

        $cancelled = app(CancelPurchaseInvoiceAction::class)(
            $businessModel,
            $invoiceModel,
            ['reason' => (string) $validated['cancel_reason']],
            $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['invoice' => $cancelled]);
        }

        return redirect()
            ->route('businesses.purchasing.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoiceModel->getKey(),
            ])
            ->with('success', __('purchasing.invoice_cancelled'));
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
            'defaultTaxInclusive' => (bool) ($businessModel->settings->tax_inclusive ?? false),
            ...$this->formOptions($businessModel),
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

        DB::transaction(function () use ($businessModel, $invoiceModel, $request): void {
            $posted = app(PostPurchaseInvoiceAction::class)(
                $businessModel, $invoiceModel, $request->validated('idempotency_key'), $request->user(),
            );

            // Split payments entered on the form
            // settle the supplier in the same
            // operation: ONE payment, splits out
            // of each chosen account.
            if (! empty($posted->payment_splits)) {
                $paid = array_reduce(
                    $posted->payment_splits,
                    fn (BigDecimal $sum, array $split): BigDecimal => $sum->plus(BigDecimal::of((string) $split['amount'])),
                    BigDecimal::zero(),
                );

                app(RecordPaymentAction::class)(
                    $businessModel,
                    [
                        'payment_type' => Payment::TYPE_PAYMENT,
                        'party_type' => 'supplier',
                        'party_id' => (int) $posted->supplier_id,
                        'branch_id' => $posted->branch_id !== null ? (int) $posted->branch_id : null,
                        'total_amount' => (string) $paid->toScale(4, RoundingMode::HalfUp),
                        'currency' => $posted->currency,
                    ],
                    $posted->payment_splits,
                    [[
                        'allocatable_type' => 'purchase_invoice',
                        'allocatable_id' => (int) $posted->getKey(),
                        'allocated_amount' => (string) $paid->toScale(4, RoundingMode::HalfUp),
                    ]],
                    $request->validated('idempotency_key').'-payment',
                    $request->user(),
                );
            }
        });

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

    /**
     * Live product search for the invoice
     * form (name / SKU / barcode, the F3.4
     * catalogue search), with the last
     * purchase cost and average cost per
     * base unit so the form can auto-fill
     * سعر الشراء, plus the on-hand quantity
     * in the chosen warehouse.
     */
    public function productLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseInvoice::class, $businessModel]);

        $query = trim((string) $request->query('q', ''));
        $warehouseId = $request->query('warehouse_id') !== null && is_numeric($request->query('warehouse_id'))
            ? (int) $request->query('warehouse_id')
            : null;
        $supplierId = $request->query('supplier_id') !== null && is_numeric($request->query('supplier_id'))
            ? (int) $request->query('supplier_id')
            : null;

        if ($query === '') {
            return response()->json(['products' => []]);
        }

        $results = app(CatalogSearchService::class)->search($businessModel, $query, 15);
        $intelligence = app(PurchasePriceIntelligenceService::class);

        $products = $results->getCollection()->map(function (Product $product) use ($businessModel, $warehouseId, $supplierId, $intelligence): array {
            $summary = $intelligence->summary($businessModel, (int) $product->getKey(), null, $supplierId);
            $baseUnit = $product->productUnits()
                ->where('unit_role', ProductUnit::ROLE_BASE)
                ->with('unit:id,name_ar')
                ->first();

            return [
                'id' => $product->getKey(),
                'sku' => $product->sku,
                'name_ar' => $product->name_ar,
                'name_en' => $product->name_en,
                'barcode' => $product->barcode,
                'unit_id' => $baseUnit !== null ? (int) $baseUnit->unit_id : null,
                'unit_name' => $baseUnit !== null && $baseUnit->unit !== null ? $baseUnit->unit->name_ar : null,
                'available_qty' => $warehouseId !== null
                    ? (string) StockBalance::balanceFor((int) $businessModel->getKey(), $warehouseId, (int) $product->getKey(), null)->on_hand
                    : null,
                'last_cost' => $summary['last_from_supplier']['cost'] ?? $summary['last_from_any']['cost'] ?? null,
                'average_cost' => $summary['average_cost'],
            ];
        })->all();

        return response()->json(['products' => $products]);
    }

    /**
     * Server-truth totals for the form: the
     * same resolver + calculator the draft
     * save uses, so the explained totals
     * stack (gross, discounts, freight,
     * tax, total) never drifts from the
     * saved document. Also returns the
     * supplier's outstanding balance for
     * the supplier strip.
     */
    public function pricingPreview(StorePurchaseInvoiceRequest $request, int $business): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [PurchaseInvoice::class, $businessModel]);

        $data = $request->validated();
        $resolved = app(PurchaseInvoiceLineResolver::class)->resolve($businessModel, $data['lines']);
        $calculator = app(PurchaseInvoiceCalculator::class);

        $gross = BigDecimal::zero();
        $lineDiscounts = BigDecimal::zero();
        $netSum = BigDecimal::zero();

        foreach ($resolved as $line) {
            $lineGross = BigDecimal::of($line['unit_quantity'])->multipliedBy($line['unit_cost']);
            $gross = $gross->plus($lineGross);
            $lineDiscounts = $lineDiscounts->plus($line['discount_amount']);
            $netSum = $netSum->plus($lineGross->minus($line['discount_amount']));
        }

        $invoiceAdjustmentDirection = ($data['invoice_adjustment_direction'] ?? 'discount') === 'addition'
            ? 'addition'
            : 'discount';
        $invoiceDiscount = ($data['discount_type'] ?? null) !== null
            ? $calculator->invoiceDiscountAmount((string) $data['discount_type'], isset($data['discount_value']) ? (string) $data['discount_value'] : null, $netSum, $invoiceAdjustmentDirection)
            : $calculator->invoiceDiscountAmount('amount', (string) ($data['discount_amount'] ?? '0'), $netSum, $invoiceAdjustmentDirection);
        $freight = (string) ($data['freight_amount'] ?? '0');

        $computed = $calculator->compute(
            $businessModel,
            $resolved,
            $freight,
            (string) ($data['freight_allocation'] ?? PurchaseInvoice::FREIGHT_BY_VALUE),
            $invoiceDiscount,
            (bool) ($data['is_tax_inclusive'] ?? false),
            CarbonImmutable::today(),
        );

        $supplier = Supplier::query()
            ->where('business_id', $businessModel->getKey())
            ->find((int) $data['supplier_id']);
        $outstanding = $supplier !== null
            ? app(AgingService::class)->forParty($businessModel, 'supplier', (int) $supplier->getKey(), CarbonImmutable::today())['total_outstanding']
            : null;

        return response()->json([
            'lines' => array_map(fn (array $line): array => [
                'tax_amount' => $line['tax_amount'],
                'tax_class' => $line['tax_class'],
                'line_total' => $line['line_total'],
                'discount_amount' => $line['discount_amount'],
                'adjustment_direction' => $line['adjustment_direction'],
            ], $computed['lines']),
            'gross' => (string) $gross->toScale(4, RoundingMode::HalfUp),
            'line_discounts' => (string) $lineDiscounts->toScale(4, RoundingMode::HalfUp),
            'invoice_discount' => $invoiceDiscount,
            'freight' => $freight,
            'tax_total' => $computed['tax_total'],
            'inventory_value' => $computed['inventory_value'],
            'total' => $computed['total'],
            'supplier_outstanding' => $outstanding,
        ]);
    }

    /** @return array<string, mixed> */
    private function formOptions(Business $businessModel): array
    {
        return [
            'currencies' => Currencies::all(),
            'baseCurrency' => $businessModel->base_currency,
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->where('status', Supplier::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'phone', 'payment_terms_days'])
                ->all(),
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'branches' => $businessModel->branches()->orderBy('id')->get(['id', 'name_ar'])->all(),
            'products' => Product::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->all(),
            'cashAccounts' => CashAccount::query()
                ->where('business_id', $businessModel->getKey())
                ->where('status', CashAccount::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'type'])
                ->all(),
            'paymentMethods' => PaymentMethod::query()
                ->where('business_id', $businessModel->getKey())
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'name_ar', 'code', 'requires_reference'])
                ->map(fn (PaymentMethod $method): array => [
                    'id' => (int) $method->getKey(),
                    'name' => $method->name_ar,
                    'code' => $method->code,
                    'requires_reference' => $method->requires_reference,
                ])
                ->all(),
            'productUnits' => $this->productUnits($businessModel->getKey()),
            'productVariants' => ProductVariant::query()
                ->whereHas('product', fn ($query) => $query->where('business_id', $businessModel->getKey()))
                ->where('is_active', true)
                ->orderBy('id')
                ->get(['id', 'product_id', 'name', 'sku'])
                ->all(),
        ];
    }

    /**
     * The purchase invoice on the shared printed-document layout.
     */
    public function print(int $business, int $invoice): \Illuminate\View\View
    {
        [$businessModel, $invoiceModel] = $this->printData($business, $invoice);

        return view('purchasing.invoices.print', $this->printViewData($businessModel, $invoiceModel));
    }

    public function pdf(int $business, int $invoice): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        [$businessModel, $invoiceModel] = $this->printData($business, $invoice);

        $html = view('purchasing.invoices.print', array_merge(
            $this->printViewData($businessModel, $invoiceModel),
            ['pdf' => true],
        ))->render();

        $path = app(\App\Modules\Business\Services\DocumentPdfService::class)->render($html);

        return response()
            ->download($path, $invoiceModel->document_number.'.pdf', ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend(true);
    }

    /**
     * @return array{0: \App\Modules\Business\Models\Business, 1: PurchaseInvoice}
     */
    private function printData(int $business, int $invoice): array
    {
        $businessModel = self::accessibleBusiness($business);
        $invoiceModel = $this->invoiceInBusiness($businessModel->getKey(), $invoice);

        Gate::authorize('view', $invoiceModel);

        $invoiceModel->load([
            'supplier:id,name,code',
            'warehouse:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        return [$businessModel, $invoiceModel];
    }

    /**
     * @return array<string, mixed>
     */
    private function printViewData(\App\Modules\Business\Models\Business $businessModel, PurchaseInvoice $invoiceModel): array
    {
        $doc = \App\Support\PrintedLines::build($invoiceModel->lines, $invoiceModel);

        return [
            'business' => $businessModel,
            'invoice' => $invoiceModel,
            'doc' => $doc,
            'settings' => $businessModel->settings()->firstOrFail(),
            'totalsForWords' => $doc['grand'],
        ];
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

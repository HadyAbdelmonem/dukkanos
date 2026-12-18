<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Services\DocumentPdfService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\CatalogSearchService;
use App\Modules\Fx\Support\Currencies;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Actions\CancelSalesInvoiceAction;
use App\Modules\Sales\Actions\CheckoutSaleAction;
use App\Modules\Sales\Actions\CopyAndCancelSalesInvoiceAction;
use App\Modules\Sales\Actions\CreateSalesInvoiceAction;
use App\Modules\Sales\Actions\PostSalesInvoiceAction;
use App\Modules\Sales\Actions\UpdateSalesInvoiceAction;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Requests\CancelSalesInvoiceRequest;
use App\Modules\Sales\Requests\CheckoutSalesInvoiceRequest;
use App\Modules\Sales\Requests\PostSalesInvoiceRequest;
use App\Modules\Sales\Requests\StoreSalesInvoiceRequest;
use App\Modules\Sales\Requests\UpdateSalesInvoiceRequest;
use App\Modules\Sales\Services\CollectionAgingService;
use App\Modules\Sales\Services\CreditControlService;
use App\Modules\Sales\Services\SalesPricingService;
use App\Modules\Sales\Services\SalesProfitService;
use App\Shared\Attribution\AttributionPresenter;
use App\Shared\LinkedRecords\LinkedRecordsRegistry;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Dates\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sales invoices (F8.2/F8.3): the draft cart,
 * its checkout, and its detail with the
 * Payments and Cash/Account Movements tabs
 * (F5.10 drill-down). The list (F8.3) has
 * server-side, tenant-scoped filters and an
 * outstanding column; the standalone form
 * (create + draft edit) lives beside the POS.
 */
final class SalesInvoicesController
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesInvoice::class, $businessModel]);

        $businessId = (int) $businessModel->getKey();

        $invoices = SalesInvoice::query()
            ->where('business_id', $businessId)
            ->when($request->query('customer_id'), fn ($query, $customerId) => $query->where('customer_id', (int) $customerId))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('q'), fn ($query, $q) => $query->where('document_number', 'like', '%'.$q.'%'))
            ->when($request->query('salesperson_id'), fn ($query, $salespersonId) => $query->where('salesperson_id', (int) $salespersonId))
            ->when($request->query('branch_id'), fn ($query, $branchId) => $query->where('branch_id', (int) $branchId))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            // Posted-date range (F10.1, E10.4): the dashboard's
            // sales tile is accrual by posted_at, so its drill-down
            // filters on the posting date, not the creation date —
            // a backdated invoice belongs to the day it was posted,
            // not the day its draft was created.
            ->when($request->query('posted_from'), fn ($query, $from) => $query->whereDate('posted_at', '>=', $from))
            ->when($request->query('posted_to'), fn ($query, $to) => $query->whereDate('posted_at', '<=', $to))
            // Outstanding = POSTED invoices with a
            // remaining balance: total less the
            // active allocations (the same
            // arithmetic as
            // SalesInvoice::outstandingAmount()).
            // Drafts are excluded even when their
            // full total is unpaid — they are
            // unconfirmed carts, not unpaid
            // customer balances (owner decision,
            // 2 Dec 2026).
            ->when($request->query('outstanding') === 'yes', fn ($query) => $query
                ->where('status', SalesInvoice::STATUS_POSTED)
                ->whereRaw(
                    "(total_amount - COALESCE((SELECT SUM(allocated_amount) FROM payment_allocations WHERE allocatable_type = 'sales_invoice' AND allocatable_id = CAST(sales_invoices.id AS CHAR) AND status = 'active'), 0)) > 0",
                ))
            ->with(['customer:id,name,code,payment_terms_days', 'salesperson:id,name', 'branch:id,name_ar'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        // F8.11: the invoice profit for the
        // page, batched (two whereIn queries,
        // not N+1). The mapped invoice carries
        // a 'profit' key only for permitted
        // viewers — a null and an absent key
        // must not be confused (a draft
        // legitimately has no profit).
        $canViewProfit = Gate::allows('viewProfit', [SalesInvoice::class, $businessModel]);

        $profits = $canViewProfit
            ? app(SalesProfitService::class)->forInvoices($businessModel, $invoices->getCollection())
            : [];

        $invoices = $invoices->through(fn (SalesInvoice $invoice) => [
            'id' => $invoice->getKey(),
            'document_number' => $invoice->document_number,
            'status' => $invoice->status,
            'total_amount' => $invoice->total_amount,
            'outstanding_amount' => $invoice->outstandingAmount(),
            // Effective due date: stored wins, else derived
            // from customer terms once posted (Batch E).
            'due_date' => $invoice->customer !== null
                ? CollectionAgingService::dueDateFor($invoice, $invoice->customer)
                : $invoice->due_date?->toDateString(),
            ...($canViewProfit ? ['profit' => $profits[(int) $invoice->getKey()] ?? null] : []),
            'notes' => $invoice->notes,
            'customer' => $invoice->customer !== null ? [
                'id' => $invoice->customer->getKey(),
                'name' => $invoice->customer->name,
                'code' => $invoice->customer->code,
            ] : null,
            'salesperson' => $invoice->salesperson !== null ? [
                'id' => $invoice->salesperson->getKey(),
                'name' => $invoice->salesperson->name,
            ] : null,
            'branch' => $invoice->branch !== null ? [
                'id' => $invoice->branch->getKey(),
                'name_ar' => $invoice->branch->name_ar,
            ] : null,
            'created_at' => BusinessTime::wall($invoice->created_at),
        ]);

        return Inertia::render('Business/Sales/SalesInvoices', [
            'business' => ['id' => $businessId, 'name' => $businessModel->name],
            'invoices' => $invoices,
            'filters' => [
                'q' => $request->query('q'),
                'customer_id' => $request->query('customer_id'),
                'status' => $request->query('status'),
                'salesperson_id' => $request->query('salesperson_id'),
                'branch_id' => $request->query('branch_id'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
                'posted_from' => $request->query('posted_from'),
                'posted_to' => $request->query('posted_to'),
                'outstanding' => $request->query('outstanding'),
            ],
            'branches' => $businessModel->branches()->orderBy('id')->get(['id', 'name_ar'])->all(),
            'salespeople' => $this->salespeople($businessId),
            // Only the customer the filter is already on: the dropdown
            // searches the rest on the server (customerLookup).
            'customers' => $this->selectedCustomer($businessId, $request->query('customer_id')),
            'canManage' => Gate::allows('create', [SalesInvoice::class, $businessModel]),
            'canViewProfit' => $canViewProfit,
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [SalesInvoice::class, $businessModel]);

        return Inertia::render('Business/Sales/SalesInvoiceForm', array_merge(
            [
                'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
                'invoice' => null,
                'canEditPrice' => $this->canEditPrice($businessModel),
                // A new invoice starts from the business VAT default so the
                // form's tax-inclusive hint matches how the shop prices stock.
                'defaultTaxInclusive' => (bool) ($businessModel->settings->tax_inclusive ?? false),
            ],
            $this->formOptions($businessModel),
        ));
    }

    public function edit(int $business, int $invoice): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness((int) $businessModel->getKey(), $invoice);

        // The policy requires a draft + the
        // sales.manage permission, so a posted
        // invoice refuses the form here too.
        Gate::authorize('update', [SalesInvoice::class, $businessModel, $invoiceModel]);

        $invoiceModel->load([
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
            'lines.cableRoll:id,roll_code',
        ]);

        return Inertia::render('Business/Sales/SalesInvoiceForm', array_merge(
            [
                'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
                'invoice' => $invoiceModel,
                'canEditPrice' => $this->canEditPrice($businessModel),
                'defaultTaxInclusive' => (bool) ($businessModel->settings->tax_inclusive ?? false),
            ],
            $this->formOptions($businessModel),
        ));
    }

    public function store(StoreSalesInvoiceRequest $request, int $business): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [SalesInvoice::class, $businessModel]);

        $validated = $request->validated();

        // Create and post together. Any refusal rolls back the draft, its
        // lines, the sequence and the audit entry with the posting itself.
        $invoice = DB::transaction(function () use ($businessModel, $validated, $request): SalesInvoice {
            $draft = app(CreateSalesInvoiceAction::class)($businessModel, $validated, $request->user());

            return ($validated['submit_action'] ?? 'draft') === 'post'
                ? $this->postSubmittedInvoice($businessModel, $draft, $validated, $request->user())
                : $draft;
        });

        // The POS saves the cart with a plain
        // fetch (no navigation) — it gets the
        // draft back as JSON. A non-JSON submit
        // comes from the standalone form, which
        // lands on the created invoice.
        if ($request->wantsJson()) {
            return response()->json(['invoice' => $invoice->fresh()], 201);
        }

        return redirect()
            ->route('businesses.sales.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoice->getKey(),
            ])
            ->with('success', __('sales.created'));
    }

    public function show(int $business, int $invoice): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness((int) $businessModel->getKey(), $invoice);

        Gate::authorize('view', [SalesInvoice::class, $businessModel, $invoiceModel]);

        $invoiceModel->load([
            'customer:id,name,code,phone,is_walk_in,credit_limit,payment_terms_days',
            'warehouse:id,name',
            'branch:id,name_ar',
            'salesperson:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
            'lines.cableRoll:id,roll_code',
        ]);

        // F8.11: profit is permission-gated.
        // Without sales.view_profit the cost
        // snapshot must not reach the page
        // props at all — the lines are hidden
        // before serialization.
        $canViewProfit = Gate::allows('viewProfit', [SalesInvoice::class, $businessModel, $invoiceModel]);

        if (! $canViewProfit) {
            $invoiceModel->lines->each(fn (SalesInvoiceLine $line) => $line->makeHidden('cost_snapshot'));
        }

        $allocationIds = PaymentAllocation::query()
            ->where('allocatable_type', 'sales_invoice')
            ->where('allocatable_id', (string) $invoiceModel->getKey())
            ->where('status', 'active')
            ->pluck('payment_id');

        $payments = $this->paymentsFor($businessModel, $invoiceModel);

        $stockMovements = StockMovement::query()
            ->where('business_id', $businessModel->getKey())
            ->where('source_type', 'sales_invoice')
            ->where('source_id', $invoiceModel->getKey())
            ->with(['product:id,name_ar', 'warehouse:id,name'])
            ->orderBy('id')
            ->get();

        $accountMovements = CashAccountMovement::query()
            ->where('business_id', $businessModel->getKey())
            ->where('source_type', 'payment')
            ->whereIn('source_id', $allocationIds)
            ->with(['account:id,name_ar,name_en,type'])
            ->orderBy('id')
            ->get();

        return Inertia::render('Business/Sales/SalesInvoiceShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'attribution' => AttributionPresenter::for($invoiceModel, $businessModel, $payments->map(fn ($payment): array => [
                'key' => 'collected_by',
                'user_id' => $payment->approved_by !== null ? (int) $payment->approved_by : ($payment->created_by !== null ? (int) $payment->created_by : null),
                'at' => $payment->approved_at ?? $payment->created_at,
                'document_number' => $payment->document_number,
            ])->all()),
            'invoice' => $invoiceModel,
            'journalEntry' => $invoiceModel->journalEntry(),
            'reversalJournalEntry' => $invoiceModel->isCancelled() ? $invoiceModel->reversalJournalEntry : null,
            'cancelledBy' => $invoiceModel->isCancelled() ? $invoiceModel->cancelledBy : null,
            'copiedFrom' => $invoiceModel->copied_from_invoice_id !== null ? $invoiceModel->copiedFrom : null,
            'allocatedAmount' => $invoiceModel->allocatedAmount(),
            'outstandingAmount' => $invoiceModel->outstandingAmount(),
            'effectiveDueDate' => $invoiceModel->customer !== null
                ? CollectionAgingService::dueDateFor($invoiceModel, $invoiceModel->customer)
                : $invoiceModel->due_date?->toDateString(),
            'payments' => $payments,
            'stockMovements' => $stockMovements,
            'accountMovements' => $accountMovements,
            'linkedRecords' => LinkedRecordsRegistry::resolve($businessModel, request()->user(), 'sales_invoice', $invoiceModel->getKey()),
            // F12.3: the WhatsApp click-to-send link
            // (null when the customer has no phone).
            'whatsappUrl' => $this->whatsappUrl($businessModel, $invoiceModel),
            'canManage' => Gate::allows('update', [SalesInvoice::class, $businessModel, $invoiceModel]),
            'canPost' => Gate::allows('post', [SalesInvoice::class, $businessModel, $invoiceModel]),
            'canCancel' => Gate::allows('cancel', [SalesInvoice::class, $businessModel, $invoiceModel]),
            // F8.11: the invoice/line profit
            // (null for drafts and cancelled
            // invoices, and for viewers without
            // sales.view_profit).
            'profit' => $canViewProfit ? app(SalesProfitService::class)->forInvoice($businessModel, $invoiceModel) : null,
            // F8.6: the credit that posting this
            // draft would create (display only —
            // the post action re-checks). Null
            // once posted: the credit exists.
            // Computed on the UNPAID part: a cash
            // draft creates no credit, a partial
            // one only its remainder.
            'credit' => $invoiceModel->isDraft() && $invoiceModel->customer !== null
                ? app(CreditControlService::class)->creditPosition(
                    $businessModel,
                    $invoiceModel->customer,
                    (string) $invoiceModel->total_amount,
                    CarbonImmutable::today(),
                    $invoiceModel->unpaidAmount(),
                )
                : null,
        ]);
    }

    /**
     * The standalone form's product lookup
     * (live autocomplete): barcode, SKU,
     * supplier code, or Arabic text (F3.4).
     * Each result carries the base-unit price
     * from the applicable price list and the
     * on-hand in the selected warehouse
     * (base units), so the form can show the
     * price and the availability before the
     * preview runs.
     */
    /**
     * The list filter's live customer search: a GET that writes
     * nothing. The page used to carry every customer of the shop in
     * its props to fill this dropdown — 30,000 rows, 2.7 MB of a
     * 3.8 MB page, 149 MB of memory and ~4.8 s to build it. Same
     * name / code / phone match the dropdown did in the browser.
     */
    public function customerLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesInvoice::class, $businessModel]);

        $query = trim((string) $request->query('q', ''));

        if ($query === '') {
            return response()->json(['customers' => []]);
        }

        $like = '%'.$query.'%';

        $customers = Customer::query()
            ->where('business_id', $businessModel->getKey())
            ->where(function ($group) use ($like): void {
                $group->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            })
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'code', 'phone']);

        return response()->json([
            'customers' => $customers->map(fn (Customer $customer): array => [
                'id' => (int) $customer->getKey(),
                'name' => (string) $customer->name,
                'code' => (string) $customer->code,
                'phone' => $customer->phone !== null ? (string) $customer->phone : null,
            ])->all(),
        ]);
    }

    public function productLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesInvoice::class, $businessModel]);

        $query = trim((string) $request->query('q', ''));
        $warehouseId = $request->query('warehouse_id') !== null && is_numeric($request->query('warehouse_id'))
            ? (int) $request->query('warehouse_id')
            : null;

        if ($query === '') {
            return response()->json(['products' => []]);
        }

        $results = app(CatalogSearchService::class)->search($businessModel, $query, 15);
        $pricing = app(SalesPricingService::class);

        $products = $results->getCollection()->map(function (Product $product) use ($businessModel, $warehouseId, $pricing): array {
            $base = $pricing->baseUnitPrice($businessModel, $product);

            $availableQty = null;

            if ($warehouseId !== null) {
                $availableQty = (string) StockBalance::balanceFor(
                    (int) $businessModel->getKey(), $warehouseId, (int) $product->getKey(), null,
                )->on_hand;
            }

            return [
                'id' => $product->getKey(),
                'sku' => $product->sku,
                'name_ar' => $product->name_ar,
                'name_en' => $product->name_en,
                'barcode' => $product->barcode,
                'unit_price' => $base['unit_price'],
                'available_qty' => $availableQty,
                'unit_id' => $base['unit_id'],
                'unit_name' => $base['unit_name'],
            ];
        })->all();

        return response()->json(['products' => $products]);
    }

    public function print(int $business, int $invoice): View
    {
        [$businessModel, $invoiceModel] = $this->printData($business, $invoice);

        return view('sales.invoices.print', $this->printViewData($businessModel, $invoiceModel));
    }

    /**
     * The invoice as a PDF download (F12.3): the same A4
     * print Blade rendered through mPDF. The Blade gets
     * `$pdf = true` so the logo resolves to a disk path
     * (mPDF cannot follow a relative URL) and the Print
     * button is hidden.
     */
    public function pdf(int $business, int $invoice): BinaryFileResponse
    {
        [$businessModel, $invoiceModel] = $this->printData($business, $invoice);

        $html = view('sales.invoices.print', array_merge(
            $this->printViewData($businessModel, $invoiceModel),
            ['pdf' => true],
        ))->render();

        $path = app(DocumentPdfService::class)->render($html);

        return response()
            ->download($path, $invoiceModel->document_number.'.pdf', ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend(true);
    }

    /**
     * @return array{0: Business, 1: SalesInvoice}
     */
    private function printData(int $business, int $invoice): array
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness((int) $businessModel->getKey(), $invoice);

        Gate::authorize('view', [SalesInvoice::class, $businessModel, $invoiceModel]);

        $invoiceModel->load([
            'customer:id,name,code,is_walk_in,credit_limit,payment_terms_days',
            'warehouse:id,name',
            'branch:id,name_ar',
            'salesperson:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
            'lines.cableRoll:id,roll_code',
        ]);

        return [$businessModel, $invoiceModel];
    }

    /**
     * @return array<string, mixed>
     */
    private function printViewData(Business $businessModel, SalesInvoice $invoiceModel): array
    {
        $doc = \App\Support\PrintedLines::build($invoiceModel->lines, $invoiceModel);

        return [
            'business' => $businessModel,
            'invoice' => $invoiceModel,
            'doc' => $doc,
            'payments' => $this->paymentsFor($businessModel, $invoiceModel),
            'allocatedAmount' => $invoiceModel->allocatedAmount(),
            'outstandingAmount' => $invoiceModel->outstandingAmount(),
            'settings' => $businessModel->settings()->firstOrFail(),
            // Printed documents (18 Dec 2026): the layout prints this
            // amount in words under the totals.
            'totalsForWords' => $doc['grand'],
        ];
    }

    /**
     * The WhatsApp click-to-send link (the F8.7 quotation
     * pattern): the document number, the total and the
     * outstanding, addressed to the customer's phone.
     * Null when the customer has no phone. Click-to-send
     * only — nothing is ever auto-sent.
     */
    private function whatsappUrl(Business $business, SalesInvoice $invoice): ?string
    {
        $customer = $invoice->customer;

        if ($customer === null || trim((string) $customer->phone) === '') {
            return null;
        }

        $phone = preg_replace('/[^0-9]/', '', (string) $customer->phone) ?? '';

        if ($phone === '') {
            return null;
        }

        $text = __('sales.invoice').' '.$invoice->document_number
            .' — '.$business->name
            .' — '.__('sales.total').': '.MoneyFormatter::format($invoice->total_amount, $invoice->currency)
            .' — '.__('sales.outstanding').': '.MoneyFormatter::format($invoice->outstandingAmount(), $invoice->currency)
            .' — '.__('sales.status').': '.__('sales.'.$invoice->status);

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }

    public function receipt(int $business, int $invoice): View|RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness((int) $businessModel->getKey(), $invoice);

        Gate::authorize('view', [SalesInvoice::class, $businessModel, $invoiceModel]);

        // A draft has no payments and nothing to receipt: stay
        // inside the app (back to the invoice with an Arabic flash
        // error) instead of the raw abort page.
        if ($invoiceModel->isDraft()) {
            return redirect()
                ->route('businesses.sales.invoices.show', [
                    'business' => $businessModel->getKey(),
                    'invoice' => $invoiceModel->getKey(),
                ])
                ->with('error', __('sales.receipt_draft_refused'));
        }

        $invoiceModel->load([
            'customer:id,name,code,is_walk_in,credit_limit,payment_terms_days',
            'warehouse:id,name',
            'branch:id,name_ar',
            'salesperson:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
            'lines.cableRoll:id,roll_code',
        ]);

        return view('sales.invoices.receipt', [
            'business' => $businessModel,
            'invoice' => $invoiceModel,
            'payments' => $this->paymentsFor($businessModel, $invoiceModel),
            'allocatedAmount' => $invoiceModel->allocatedAmount(),
            'outstandingAmount' => $invoiceModel->outstandingAmount(),
            'settings' => $businessModel->settings()->firstOrFail(),
        ]);
    }

    /**
     * Posted payments allocated to the invoice, with their splits
     * (method + destination account incl. its masked identifier —
     * the receipt shows split methods with masked account names).
     *
     * @return Collection<int, Payment>
     */
    private function paymentsFor(Business $businessModel, SalesInvoice $invoiceModel): Collection
    {
        $allocationIds = PaymentAllocation::query()
            ->where('allocatable_type', 'sales_invoice')
            ->where('allocatable_id', (string) $invoiceModel->getKey())
            ->where('status', 'active')
            ->pluck('payment_id');

        return Payment::query()
            ->where('business_id', $businessModel->getKey())
            ->whereIn('id', $allocationIds)
            ->with(['splits.method:id,code,name_ar', 'splits.account:id,name_ar,name_en,type,masked_identifier'])
            ->orderBy('id')
            ->get();
    }

    public function update(UpdateSalesInvoiceRequest $request, int $business, int $invoice): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness((int) $businessModel->getKey(), $invoice);

        Gate::authorize('update', [SalesInvoice::class, $businessModel, $invoiceModel]);

        $validated = $request->validated();

        $updated = app(UpdateSalesInvoiceAction::class)(
            $businessModel, $invoiceModel, $validated, $request->user(),
        );

        // Edit mode `submit_action=post` (حفظ وترحيل)
        // posts the just-updated draft in the same
        // submit, exactly like the store path —
        // before this it was silently dropped and
        // the invoice stayed a draft.
        if (($validated['submit_action'] ?? 'draft') === 'post') {
            $updated = $this->postSubmittedInvoice($businessModel, $updated, $validated, $request->user());
        }

        if ($request->wantsJson()) {
            return response()->json(['invoice' => $updated]);
        }

        return redirect()
            ->route('businesses.sales.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoiceModel->getKey(),
            ])
            ->with('success', __('sales.updated'));
    }

    public function post(PostSalesInvoiceRequest $request, int $business, int $invoice): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness((int) $businessModel->getKey(), $invoice);

        Gate::authorize('post', [SalesInvoice::class, $businessModel, $invoiceModel]);

        // The amount paid in the same operation
        // comes from the stored payment type:
        // a cash invoice pays its full total,
        // a partial one its stored amount, a
        // credit one nothing — the credit
        // created is the total minus this.
        if (! empty($invoiceModel->payment_splits)) {
            app(CheckoutSaleAction::class)(
                $businessModel, $invoiceModel, [
                    'idempotency_key' => $request->validated('idempotency_key'),
                    'splits' => $invoiceModel->payment_splits,
                    'approval' => $request->validated('approval'),
                ], $request->user(),
            );
        } else {
            app(PostSalesInvoiceAction::class)(
                $businessModel, $invoiceModel, $request->validated('idempotency_key'), $request->user(), $request->validated('approval'), $invoiceModel->payingNow(),
            );
        }

        return redirect()
            ->route('businesses.sales.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoiceModel->getKey(),
            ])
            ->with('success', __('sales.posted_message'));
    }

    public function checkout(CheckoutSalesInvoiceRequest $request, int $business, int $invoice): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness((int) $businessModel->getKey(), $invoice);

        Gate::authorize('post', [SalesInvoice::class, $businessModel, $invoiceModel]);

        app(CheckoutSaleAction::class)(
            $businessModel, $invoiceModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.sales.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoiceModel->getKey(),
            ])
            ->with('success', __('sales.checkout_message'));
    }

    public function cancel(CancelSalesInvoiceRequest $request, int $business, int $invoice): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness((int) $businessModel->getKey(), $invoice);

        Gate::authorize('cancel', [SalesInvoice::class, $businessModel, $invoiceModel]);

        $cancelled = app(CancelSalesInvoiceAction::class)(
            $businessModel, $invoiceModel, ['reason' => $request->validated('cancel_reason')], $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['invoice' => $cancelled]);
        }

        return redirect()
            ->route('businesses.sales.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoiceModel->getKey(),
            ])
            ->with('success', __('sales.invoice_cancelled'));
    }

    public function copyAndCancel(CancelSalesInvoiceRequest $request, int $business, int $invoice): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = $this->invoiceInBusiness((int) $businessModel->getKey(), $invoice);

        Gate::authorize('cancel', [SalesInvoice::class, $businessModel, $invoiceModel]);

        ['copy' => $copy, 'cancelled' => $cancelled] = app(CopyAndCancelSalesInvoiceAction::class)(
            $businessModel, $invoiceModel, ['reason' => $request->validated('cancel_reason')], $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['copy' => $copy, 'invoice' => $cancelled], 201);
        }

        return redirect()
            ->route('businesses.sales.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $copy->getKey(),
            ])
            ->with('success', __('sales.invoice_copied_cancelled'));
    }

    /**
     * Post a form-submitted draft (create or
     * edit): a credit invoice posts with no
     * payment, a cash / partial one checks out
     * with one split for the amount due now
     * (the total, or the stored partial amount).
     *
     * @param  array<string, mixed>  $validated
     */
    private function postSubmittedInvoice(Business $businessModel, SalesInvoice $invoice, array $validated, ?User $actor): SalesInvoice
    {
        $fresh = $invoice->fresh();

        if ($fresh->payment_type === SalesInvoice::PAYMENT_CREDIT) {
            app(PostSalesInvoiceAction::class)(
                $businessModel, $fresh, (string) Str::uuid(), $actor, $validated['approval'] ?? null, $fresh->payingNow(),
            );
        } else {
            $amount = $fresh->payment_type === SalesInvoice::PAYMENT_PARTIAL
                ? (string) $fresh->paid_amount
                : (string) $fresh->total_amount;

            app(CheckoutSaleAction::class)(
                $businessModel, $fresh, [
                    'idempotency_key' => (string) Str::uuid(),
                    'splits' => ! empty($fresh->payment_splits) ? $fresh->payment_splits : [[
                        'payment_method_id' => (int) $validated['payment_method_id'],
                        'cash_account_id' => (int) $validated['cash_account_id'],
                        'amount' => $amount,
                    ]],
                    'approval' => $validated['approval'] ?? null,
                ], $actor,
            );
        }

        return $invoice->fresh();
    }

    /**
     * The selects the standalone form needs
     * (F8.3): active customers, warehouses,
     * branches, salespeople, active products
     * with their units and variants.
     *
     * @return array<string, mixed>
     */
    private function formOptions(Business $businessModel): array
    {
        $businessId = (int) $businessModel->getKey();

        return [
            'customers' => Customer::query()
                ->where('business_id', $businessId)
                ->where('status', Customer::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'phone', 'is_walk_in', 'credit_limit', 'payment_terms_days'])
                ->all(),
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'branches' => $businessModel->branches()->orderBy('id')->get(['id', 'name_ar'])->all(),
            'salespeople' => $this->salespeople($businessId),
            // The cash/partial submit: the
            // active cash accounts and payment
            // methods the one-split checkout
            // can use.
            'cashAccounts' => CashAccount::query()
                ->where('business_id', $businessId)
                ->where('status', CashAccount::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'type'])
                ->all(),
            'paymentMethods' => PaymentMethod::query()
                ->where('business_id', $businessId)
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
            'products' => Product::query()
                ->where('business_id', $businessId)
                ->where('status', Product::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->all(),
            'productUnits' => $this->productUnits($businessId),
            'productVariants' => ProductVariant::query()
                ->whereHas('product', fn ($query) => $query->where('business_id', $businessId))
                ->where('is_active', true)
                ->orderBy('product_id')
                ->orderBy('id')
                ->get(['id', 'product_id', 'name'])
                ->map(fn (ProductVariant $variant): array => [
                    'id' => (int) $variant->getKey(),
                    'product_id' => (int) $variant->product_id,
                    'name' => $variant->name,
                ])
                ->all(),
            // The quick-add customer modal pre-fills
            // its credit limit with the business
            // default (same source as the customer
            // form / CreateCustomerAction).
            'default_customer_credit_limit' => (string) ($businessModel->settings->default_customer_credit_limit ?? '50000'),
            // F14.6: the currency selector (the 17
            // supported codes) + the base currency.
            'currencies' => Currencies::LIST,
            'baseCurrency' => $businessModel->settings !== null && $businessModel->settings->currency !== ''
                ? $businessModel->settings->currency
                : 'EGP',
        ];
    }

    /**
     * Whether the current user may edit a
     * sale line's unit price (the
     * `sales.edit_price` permission — owner
     * + manager, never cashier).
     */
    private function canEditPrice(Business $businessModel): bool
    {
        $user = request()->user();

        return $user !== null && app(PermissionService::class)->userCan($user, $businessModel, 'sales.edit_price');
    }

    /**
     * The users who may be the salesperson:
     * active members of the business (F2.4).
     *
     * @return array<int, array{id: int, name: string}>
     */
    /**
     * The one customer the filter is currently on, so the box shows
     * its name without the page carrying the whole book.
     *
     * @return list<array{id: int, name: string, code: string, phone: string|null}>
     */
    private function selectedCustomer(int $businessId, mixed $customerId): array
    {
        if (! is_numeric($customerId)) {
            return [];
        }

        $customer = Customer::query()
            ->where('business_id', $businessId)
            ->whereKey((int) $customerId)
            ->first(['id', 'name', 'code', 'phone']);

        if ($customer === null) {
            return [];
        }

        return [[
            'id' => (int) $customer->getKey(),
            'name' => (string) $customer->name,
            'code' => (string) $customer->code,
            'phone' => $customer->phone !== null ? (string) $customer->phone : null,
        ]];
    }

    private function salespeople(int $businessId): array
    {
        return BusinessMember::query()
            ->where('business_id', $businessId)
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->with('user:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn (BusinessMember $member): array => [
                'id' => (int) $member->user_id,
                'name' => $member->user->name,
            ])
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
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

    private function invoiceInBusiness(int $businessId, int $invoiceId): SalesInvoice
    {
        return SalesInvoice::query()
            ->where('business_id', $businessId)
            ->findOrFail($invoiceId);
    }
}

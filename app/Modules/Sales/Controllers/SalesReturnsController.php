<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Services\CustomerSearchService;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Actions\CompleteExchangeAction;
use App\Modules\Sales\Actions\CreateExchangeSaleAction;
use App\Modules\Sales\Actions\CreateSalesReturnAction;
use App\Modules\Sales\Actions\CancelSalesReturnAction;
use App\Modules\Sales\Actions\DeleteSalesReturnAction;
use App\Modules\Sales\Actions\PostSalesReturnAction;
use App\Modules\Sales\Actions\UpdateSalesReturnAction;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Requests\CompleteExchangeRequest;
use App\Modules\Sales\Requests\CreateExchangeSaleRequest;
use App\Modules\Sales\Requests\CancelSalesReturnRequest;
use App\Modules\Sales\Requests\PostSalesReturnRequest;
use App\Modules\Sales\Requests\StoreSalesReturnRequest;
use App\Modules\Sales\Requests\UpdateSalesReturnRequest;
use App\Modules\Sales\Services\SalesReturnLineBuilder;
use App\Shared\Attribution\AttributionPresenter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sales returns (F8.9): the list (with
 * customer/status/type/disposition
 * filters), create, show (lines + the
 * linked invoice + the settlement +
 * the exchange), edit, the posting, the
 * exchange sale + its completion, the
 * print view, and the draft-only delete.
 * The linked invoice's returnable lines
 * come from `returnable` (JSON) for the
 * create form.
 */
final class SalesReturnsController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesReturn::class, $businessModel]);

        $businessId = (int) $businessModel->getKey();

        $returns = SalesReturn::query()
            ->where('business_id', $businessId)
            ->when($request->query('customer_id'), fn ($query, $customerId) => $query->where('customer_id', (int) $customerId))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('return_type'), fn ($query, $type) => $query->where('return_type', $type))
            ->when($request->query('disposition'), fn ($query, $disposition) => $query->where('disposition', $disposition))
            ->when($request->query('q'), fn ($query, $q) => $query->where('document_number', 'like', '%'.$q.'%'))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->with(['customer:id,name,code', 'invoice:id,document_number'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (SalesReturn $salesReturn) => [
                'id' => $salesReturn->getKey(),
                'document_number' => $salesReturn->document_number,
                'status' => $salesReturn->status,
                'return_type' => $salesReturn->return_type,
                'disposition' => $salesReturn->disposition,
                'settlement' => $salesReturn->settlement,
                'total_amount' => $salesReturn->total_amount,
                'reason' => $salesReturn->reason,
                'customer' => $salesReturn->customer !== null ? [
                    'id' => $salesReturn->customer->getKey(),
                    'name' => $salesReturn->customer->name,
                    'code' => $salesReturn->customer->code,
                ] : null,
                'invoice' => $salesReturn->invoice !== null ? [
                    'id' => $salesReturn->invoice->getKey(),
                    'document_number' => $salesReturn->invoice->document_number,
                ] : null,
                'created_at' => $salesReturn->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('Business/Sales/SalesReturns', [
            'business' => ['id' => $businessId, 'name' => $businessModel->name],
            'returns' => $returns,
            // Only the customer the filter is on: the picker searches the
            // rest on the server (customerLookup).
            'customers' => app(CustomerSearchService::class)->find($businessModel, $request->query('customer_id')),
            'filters' => $request->only(['customer_id', 'status', 'return_type', 'disposition', 'q', 'date_from', 'date_to']),
            'statuses' => [SalesReturn::STATUS_DRAFT, SalesReturn::STATUS_POSTED],
            'returnTypes' => [SalesReturn::TYPE_LINKED, SalesReturn::TYPE_NO_INVOICE],
            'dispositions' => SalesReturn::DISPOSITIONS,
            'canManage' => Gate::allows('create', [SalesReturn::class, $businessModel]),
            'canCreateUnlinked' => Gate::allows('createUnlinked', [SalesReturn::class, $businessModel]),
        ]);
    }

    public function create(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [SalesReturn::class, $businessModel]);

        // Prefill from an invoice (?sales_invoice_id=): the form
        // opens with that invoice's items, each with its
        // returnable base quantity (sold minus already-returned) —
        // the same payload as the `returnable` endpoint. A missing
        // invoice 404s; a draft (not posted) is refused.
        $prefillInvoice = null;
        $prefillId = $request->query('sales_invoice_id');

        if ($prefillId !== null && is_numeric($prefillId)) {
            $invoiceModel = SalesInvoice::query()
                ->where('business_id', (int) $businessModel->getKey())
                ->findOrFail((int) $prefillId);

            if (! $invoiceModel->isPosted()) {
                throw ValidationException::withMessages([
                    'invoice' => trans('sales.return_invoice_not_posted'),
                ]);
            }

            $builder = app(SalesReturnLineBuilder::class);
            $returnable = $builder->returnableByKey($invoiceModel);

            $invoiceModel->load([
                'lines.product:id,name_ar,sku',
                'lines.variant:id,name',
                'lines.unit:id,name_ar',
            ]);

            $prefillInvoice = [
                'id' => $invoiceModel->getKey(),
                'document_number' => $invoiceModel->document_number,
                'customer_id' => $invoiceModel->customer_id,
                'warehouse_id' => $invoiceModel->warehouse_id,
                'total_amount' => $invoiceModel->total_amount,
                'lines' => $invoiceModel->lines->map(fn ($line): array => [
                    'id' => $line->getKey(),
                    'product_id' => $line->product_id,
                    'variant_id' => $line->variant_id,
                    'unit_id' => $line->unit_id,
                    'unit_quantity' => $line->unit_quantity,
                    'base_quantity' => $line->base_quantity,
                    'line_total' => $line->line_total,
                    'tax_amount' => $line->tax_amount,
                    'cable_roll_id' => $line->cable_roll_id,
                    'returnable_base_quantity' => (string) ($returnable[$line->product_id.':'.($line->variant_id ?? 0)] ?? '0.000'),
                    'product' => $line->product !== null ? [
                        'id' => $line->product->getKey(),
                        'name_ar' => $line->product->name_ar,
                        'sku' => $line->product->sku,
                    ] : null,
                    'variant' => $line->variant !== null ? [
                        'id' => $line->variant->getKey(),
                        'name' => $line->variant->name,
                    ] : null,
                    'unit' => $line->unit !== null ? [
                        'id' => $line->unit->getKey(),
                        'name_ar' => $line->unit->name_ar,
                    ] : null,
                ])->all(),
            ];
        }

        return Inertia::render('Business/Sales/SalesReturnForm', array_merge(
            [
                'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
                'salesReturn' => null,
                'prefillInvoice' => $prefillInvoice,
            ],
            $this->formOptions($businessModel),
        ));
    }

    public function store(StoreSalesReturnRequest $request, int $business): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $validated = $request->validated();

        if (($validated['sales_invoice_id'] ?? null) === null) {
            Gate::authorize('createUnlinked', [SalesReturn::class, $businessModel]);
        } else {
            Gate::authorize('create', [SalesReturn::class, $businessModel]);
        }

        $invoice = ($validated['sales_invoice_id'] ?? null) !== null
            ? SalesInvoice::query()->where('business_id', (int) $businessModel->getKey())->find((int) $validated['sales_invoice_id'])
            : null;

        $salesReturn = app(CreateSalesReturnAction::class)(
            $businessModel, $invoice, $validated, $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['salesReturn' => $salesReturn->fresh()], 201);
        }

        return redirect()
            ->route('businesses.sales.returns.show', [
                'business' => $businessModel->getKey(),
                'salesReturn' => $salesReturn->getKey(),
            ])
            ->with('success', __('sales.return_created'));
    }

    /**
     * The list filter's live customer search: a GET that writes
     * nothing. The page used to carry every customer of the shop in
     * its props to fill this dropdown.
     */
    public function customerLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesReturn::class, $businessModel]);

        return response()->json([
            'customers' => app(CustomerSearchService::class)->search($businessModel, (string) $request->query('q', '')),
        ]);
    }

    public function show(int $business, int $salesReturn): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness((int) $businessModel->getKey(), $salesReturn);

        Gate::authorize('view', [SalesReturn::class, $businessModel, $returnModel]);

        $returnModel->load([
            'customer:id,name,code,phone,is_walk_in,credit_limit,payment_terms_days',
            'branch:id,name_ar',
            'warehouse:id,name',
            'quarantineWarehouse:id,name',
            'invoice:id,document_number,status,total_amount,posted_at',
            'appliedToInvoice:id,document_number,status,total_amount',
            'refundPayment:id,document_number,total_amount',
            'exchangeInvoice:id,document_number,status,total_amount',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        $offsetInvoices = [];

        if ($returnModel->isDraft() && ! $returnModel->customer->is_walk_in) {
            $offsetInvoices = SalesInvoice::query()
                ->where('business_id', (int) $businessModel->getKey())
                ->where('customer_id', (int) $returnModel->customer_id)
                ->where('status', SalesInvoice::STATUS_POSTED)
                ->where('id', '!=', (int) ($returnModel->sales_invoice_id ?? 0))
                ->orderBy('posted_at')
                ->get()
                ->map(fn (SalesInvoice $invoice): array => [
                    'id' => $invoice->getKey(),
                    'document_number' => $invoice->document_number,
                    'total_amount' => $invoice->total_amount,
                    'outstanding_amount' => $invoice->outstandingAmount(),
                ])
                ->filter(fn (array $row): bool => (float) $row['outstanding_amount'] > 0)
                ->values()
                ->all();
        }

        return Inertia::render('Business/Sales/SalesReturnShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'attribution' => AttributionPresenter::for($returnModel, $businessModel),
            'salesReturn' => $returnModel,
            'offsetInvoices' => $offsetInvoices,
            'canManage' => Gate::allows('update', [SalesReturn::class, $businessModel, $returnModel]),
            'canPost' => Gate::allows('post', [SalesReturn::class, $businessModel, $returnModel]),
            'canExchange' => Gate::allows('exchange', [SalesReturn::class, $businessModel, $returnModel]),
            'canCancel' => Gate::allows('cancel', [SalesReturn::class, $businessModel, $returnModel]),
            'canDelete' => Gate::allows('delete', [SalesReturn::class, $businessModel, $returnModel]),
            'warehouses' => $businessModel->warehouses()->select('id', 'name')->orderBy('name')->get(),
            'paymentMethods' => PaymentMethod::query()->where('business_id', (int) $businessModel->getKey())->orderBy('name_ar')->get(['id', 'name_ar', 'name_en']),
            'cashAccounts' => $businessModel->cashAccounts()->select('id', 'name_ar', 'name_en', 'type')->orderBy('name_ar')->get(),
        ]);
    }

    public function edit(int $business, int $salesReturn): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness((int) $businessModel->getKey(), $salesReturn);

        Gate::authorize('update', [SalesReturn::class, $businessModel, $returnModel]);

        $returnModel->load([
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        return Inertia::render('Business/Sales/SalesReturnForm', array_merge(
            [
                'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
                'salesReturn' => $returnModel,
            ],
            $this->formOptions($businessModel),
        ));
    }

    public function update(UpdateSalesReturnRequest $request, int $business, int $salesReturn): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness((int) $businessModel->getKey(), $salesReturn);

        Gate::authorize('update', [SalesReturn::class, $businessModel, $returnModel]);

        $updated = app(UpdateSalesReturnAction::class)(
            $businessModel, $returnModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['salesReturn' => $updated]);
        }

        return redirect()
            ->route('businesses.sales.returns.show', [
                'business' => $businessModel->getKey(),
                'salesReturn' => $returnModel->getKey(),
            ])
            ->with('success', __('sales.return_updated'));
    }

    public function post(PostSalesReturnRequest $request, int $business, int $salesReturn): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness((int) $businessModel->getKey(), $salesReturn);

        Gate::authorize('post', [SalesReturn::class, $businessModel, $returnModel]);

        $posted = app(PostSalesReturnAction::class)(
            $businessModel, $returnModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['salesReturn' => $posted]);
        }

        return redirect()
            ->route('businesses.sales.returns.show', [
                'business' => $businessModel->getKey(),
                'salesReturn' => $returnModel->getKey(),
            ])
            ->with('success', __('sales.return_posted'));
    }

    public function exchangeSale(CreateExchangeSaleRequest $request, int $business, int $salesReturn): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness((int) $businessModel->getKey(), $salesReturn);

        Gate::authorize('exchange', [SalesReturn::class, $businessModel, $returnModel]);

        $invoice = app(CreateExchangeSaleAction::class)(
            $businessModel, $returnModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['invoice' => $invoice], 201);
        }

        return redirect()
            ->route('businesses.sales.returns.show', [
                'business' => $businessModel->getKey(),
                'salesReturn' => $returnModel->getKey(),
            ])
            ->with('success', __('sales.exchange_sale_created'));
    }

    public function completeExchange(CompleteExchangeRequest $request, int $business, int $salesReturn): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness((int) $businessModel->getKey(), $salesReturn);

        Gate::authorize('exchange', [SalesReturn::class, $businessModel, $returnModel]);

        $posted = app(CompleteExchangeAction::class)(
            $businessModel, $returnModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['salesReturn' => $posted]);
        }

        return redirect()
            ->route('businesses.sales.returns.show', [
                'business' => $businessModel->getKey(),
                'salesReturn' => $returnModel->getKey(),
            ])
            ->with('success', __('sales.exchange_completed'));
    }

    /**
     * Server preview of a return's value/tax/total (Batch E):
     * the same SalesReturnLineBuilder the create/update actions
     * use, so the form shows exact amounts before saving.
     * Writes nothing.
     */
    public function preview(StoreSalesReturnRequest $request, int $business): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesReturn::class, $businessModel]);

        $validated = $request->validated();

        $invoice = ($validated['sales_invoice_id'] ?? null) !== null
            ? SalesInvoice::query()->where('business_id', (int) $businessModel->getKey())->find((int) $validated['sales_invoice_id'])
            : null;

        if (($validated['sales_invoice_id'] ?? null) !== null && $invoice === null) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => trans('sales.return_invoice_not_posted'),
            ]);
        }

        $built = app(SalesReturnLineBuilder::class)->build(
            $businessModel,
            $invoice,
            (int) $validated['warehouse_id'],
            (string) $validated['disposition'],
            $validated['lines'],
        );

        return response()->json([
            'lines' => array_map(fn (array $line): array => [
                'product_id' => $line['product_id'],
                'sales_invoice_line_id' => $line['sales_invoice_line_id'],
                'unit_quantity' => $line['unit_quantity'],
                'unit_price' => BigDecimal::of((string) $line['unit_quantity'])->isPositive()
                    ? BigDecimal::of((string) $line['line_total'])
                        ->dividedBy(BigDecimal::of((string) $line['unit_quantity']), 4, RoundingMode::HalfUp)
                        ->__toString()
                    : '0.0000',
                'value_amount' => $line['value_amount'],
                'tax_amount' => $line['tax_amount'],
                'line_total' => $line['line_total'],
            ], $built['lines']),
            'subtotal' => $built['subtotal'],
            'tax' => $built['tax'],
            'total' => $built['total'],
        ]);
    }

    /**
     * The linked invoice's lines with
     * their returnable base quantities,
     * for the create form.
     */
    public function returnable(int $business, int $invoice): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesReturn::class, $businessModel]);

        $invoiceModel = SalesInvoice::query()
            ->where('business_id', (int) $businessModel->getKey())
            ->findOrFail($invoice);

        if (! $invoiceModel->isPosted()) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.return_invoice_not_posted'),
            ]);
        }

        $builder = app(SalesReturnLineBuilder::class);
        $returnable = $builder->returnableByKey($invoiceModel);

        $invoiceModel->load([
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        return response()->json([
            'invoice' => [
                'id' => $invoiceModel->getKey(),
                'document_number' => $invoiceModel->document_number,
                'customer_id' => $invoiceModel->customer_id,
                'warehouse_id' => $invoiceModel->warehouse_id,
                'total_amount' => $invoiceModel->total_amount,
            ],
            'lines' => $invoiceModel->lines->map(fn ($line): array => [
                'id' => $line->getKey(),
                'product_id' => $line->product_id,
                'variant_id' => $line->variant_id,
                'unit_id' => $line->unit_id,
                'unit_quantity' => $line->unit_quantity,
                'base_quantity' => $line->base_quantity,
                'line_total' => $line->line_total,
                'tax_amount' => $line->tax_amount,
                'cable_roll_id' => $line->cable_roll_id,
                'returnable_base_quantity' => (string) ($returnable[$line->product_id.':'.($line->variant_id ?? 0)] ?? '0.000'),
                'product' => $line->product !== null ? [
                    'id' => $line->product->getKey(),
                    'name_ar' => $line->product->name_ar,
                    'sku' => $line->product->sku,
                ] : null,
                'variant' => $line->variant !== null ? [
                    'id' => $line->variant->getKey(),
                    'name' => $line->variant->name,
                ] : null,
                'unit' => $line->unit !== null ? [
                    'id' => $line->unit->getKey(),
                    'name_ar' => $line->unit->name_ar,
                ] : null,
            ])->all(),
        ]);
    }

    /**
     * The sales return as a PDF, from the same view as the print page.
     */
    public function pdf(int $business, int $salesReturn): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $returnModel = $this->returnInBusiness((int) $businessModel->getKey(), $salesReturn);

        Gate::authorize('view', [SalesReturn::class, $businessModel, $returnModel]);

        $returnModel->load([
            'customer:id,name,code,phone',
            'branch:id,name_ar',
            'invoice:id,document_number',
            'appliedToInvoice:id,document_number',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        $doc = \App\Support\PrintedLines::build($returnModel->lines, $returnModel);

        $html = view('sales.returns.print', [
            'business' => $businessModel,
            'salesReturn' => $returnModel,
            'doc' => $doc,
            'settings' => $businessModel->settings()->firstOrFail(),
            'totalsForWords' => $doc['grand'],
            'pdf' => true,
        ])->render();

        $path = app(\App\Modules\Business\Services\DocumentPdfService::class)->render($html);

        return response()
            ->download($path, $returnModel->document_number.'.pdf', ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend(true);
    }
    public function print(int $business, int $salesReturn): View
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness((int) $businessModel->getKey(), $salesReturn);

        Gate::authorize('view', [SalesReturn::class, $businessModel, $returnModel]);

        $returnModel->load([
            'customer:id,name,code,phone',
            'warehouse:id,name',
            'quarantineWarehouse:id,name',
            'invoice:id,document_number',
            'appliedToInvoice:id,document_number',
            'exchangeInvoice:id,document_number',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        $doc = \App\Support\PrintedLines::build($returnModel->lines, $returnModel);

        return view('sales.returns.print', [
            'business' => $businessModel,
            'salesReturn' => $returnModel,
            'doc' => $doc,
            'settings' => $businessModel->settings()->firstOrFail(),
            'totalsForWords' => $doc['grand'],
        ]);
    }

    /**
     * Cancel a posted return by reversal: the goods leave the warehouse
     * again, the journal reverses and the receivable comes back. The
     * document keeps its history (status, reason, who and when).
     */
    public function cancel(CancelSalesReturnRequest $request, int $business, int $salesReturn): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness((int) $businessModel->getKey(), $salesReturn);

        Gate::authorize('cancel', [SalesReturn::class, $businessModel, $returnModel]);

        $cancelled = app(CancelSalesReturnAction::class)(
            $businessModel, $returnModel, ['reason' => $request->validated('cancel_reason')], $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['return' => $cancelled]);
        }

        return redirect()
            ->route('businesses.sales.returns.show', [
                'business' => $businessModel->getKey(),
                'salesReturn' => $returnModel->getKey(),
            ])
            ->with('success', __('sales.return_cancelled'));
    }

    public function destroy(int $business, int $salesReturn): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $returnModel = $this->returnInBusiness((int) $businessModel->getKey(), $salesReturn);

        Gate::authorize('delete', [SalesReturn::class, $businessModel, $returnModel]);

        app(DeleteSalesReturnAction::class)($businessModel, $returnModel, request()->user());

        return redirect()
            ->route('businesses.sales.returns.index', ['business' => $businessModel->getKey()])
            ->with('success', __('sales.return_deleted'));
    }

    /** @return array<string, mixed> */
    private function formOptions(Business $businessModel): array
    {
        $businessId = (int) $businessModel->getKey();

        return [
            'customers' => Customer::query()
                ->where('business_id', $businessId)
                ->where('status', Customer::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'phone', 'is_walk_in'])
                ->all(),
            'warehouses' => $businessModel->warehouses()->orderBy('name')->get(['id', 'name', 'warehouse_type'])->all(),
            'quarantineWarehouses' => $businessModel->warehouses()
                ->where('warehouse_type', Warehouse::TYPE_QUARANTINE)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'postedInvoices' => SalesInvoice::query()
                ->where('business_id', $businessId)
                ->where('status', SalesInvoice::STATUS_POSTED)
                ->with('customer:id,name')
                ->orderByDesc('id')
                ->limit(50)
                ->get(['id', 'document_number', 'customer_id', 'warehouse_id', 'total_amount', 'posted_at'])
                ->map(fn (SalesInvoice $invoice): array => [
                    'id' => (int) $invoice->getKey(),
                    'document_number' => $invoice->document_number,
                    'customer_id' => (int) $invoice->customer_id,
                    'customer_name' => $invoice->customer?->name,
                    'warehouse_id' => $invoice->warehouse_id !== null ? (int) $invoice->warehouse_id : null,
                    'total_amount' => (string) $invoice->total_amount,
                    'posted_at' => $invoice->posted_at?->toDateString(),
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
            'salesReturnPolicy' => $businessModel->settings !== null
                ? $businessModel->settings->sales_return_policy
                : null,
        ];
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

    private function returnInBusiness(int $businessId, int $returnId): SalesReturn
    {
        return SalesReturn::query()
            ->where('business_id', $businessId)
            ->findOrFail($returnId);
    }
}

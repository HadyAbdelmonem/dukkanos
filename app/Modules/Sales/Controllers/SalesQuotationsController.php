<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\DocumentPdfService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Services\CustomerSearchService;
use App\Modules\Sales\Actions\AcceptQuotationAction;
use App\Modules\Sales\Actions\ConvertQuotationAction;
use App\Modules\Sales\Actions\ConvertQuotationToOrderAction;
use App\Modules\Sales\Actions\CreateQuotationAction;
use App\Modules\Sales\Actions\DeleteQuotationAction;
use App\Modules\Sales\Actions\ExpireQuotationsAction;
use App\Modules\Sales\Actions\RejectQuotationAction;
use App\Modules\Sales\Actions\SendQuotationAction;
use App\Modules\Sales\Actions\UpdateQuotationAction;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Requests\ConvertQuotationRequest;
use App\Modules\Sales\Requests\ConvertQuotationToOrderRequest;
use App\Modules\Sales\Requests\StoreQuotationRequest;
use App\Modules\Sales\Requests\UpdateQuotationRequest;
use App\Shared\Attribution\AttributionPresenter;
use App\Shared\Dates\DisplayDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Quotations (F8.7): the list (with
 * status/customer/date filters), create,
 * show (lines + revisions + the WhatsApp
 * share link), edit, the lifecycle
 * (send/accept/reject/convert), the print
 * view, and the draft-only delete. The
 * index + show run the lazy expiry first
 * (F8.7 decision 5).
 */
final class SalesQuotationsController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [Quotation::class, $businessModel]);

        app(ExpireQuotationsAction::class)($businessModel);

        $businessId = (int) $businessModel->getKey();

        $quotations = Quotation::query()
            ->where('business_id', $businessId)
            ->when($request->query('customer_id'), fn ($query, $customerId) => $query->where('customer_id', (int) $customerId))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('q'), fn ($query, $q) => $query->where('document_number', 'like', '%'.$q.'%'))
            ->when($request->query('salesperson_id'), fn ($query, $salespersonId) => $query->where('salesperson_id', (int) $salespersonId))
            ->when($request->query('branch_id'), fn ($query, $branchId) => $query->where('branch_id', (int) $branchId))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->with(['customer:id,name,code', 'salesperson:id,name', 'branch:id,name_ar'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Quotation $quotation) => [
                'id' => $quotation->getKey(),
                'document_number' => $quotation->document_number,
                'status' => $quotation->status,
                'version' => (int) $quotation->version,
                'valid_until' => $quotation->valid_until !== null ? $quotation->valid_until->toDateString() : null,
                'total_amount' => $quotation->total_amount,
                'notes' => $quotation->notes,
                'customer' => $quotation->customer !== null ? [
                    'id' => $quotation->customer->getKey(),
                    'name' => $quotation->customer->name,
                    'code' => $quotation->customer->code,
                ] : null,
                'salesperson' => $quotation->salesperson !== null ? [
                    'id' => $quotation->salesperson->getKey(),
                    'name' => $quotation->salesperson->name,
                ] : null,
                'branch' => $quotation->branch !== null ? [
                    'id' => $quotation->branch->getKey(),
                    'name_ar' => $quotation->branch->name_ar,
                ] : null,
                'created_at' => $quotation->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('Business/Sales/Quotations', [
            'business' => ['id' => $businessId, 'name' => $businessModel->name],
            'quotations' => $quotations,
            // Only the customer the filter is on: the picker searches the
            // rest on the server (customerLookup).
            'customers' => app(CustomerSearchService::class)->find($businessModel, $request->query('customer_id')),
            'salespeople' => $businessModel->members()->with('user:id,name')->get()->map(fn ($member) => [
                'id' => $member->user_id,
                'name' => $member->user !== null ? $member->user->name : '',
            ]),
            'branches' => $businessModel->branches()->select('id', 'name_ar')->orderBy('name_ar')->get(),
            'filters' => $request->only(['customer_id', 'status', 'q', 'salesperson_id', 'branch_id', 'date_from', 'date_to']),
            'statuses' => Quotation::STATUSES,
            'canManage' => Gate::allows('create', [Quotation::class, $businessModel]),
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [Quotation::class, $businessModel]);

        return Inertia::render('Business/Sales/QuotationForm', array_merge(
            [
                'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
                'quotation' => null,
                'defaultTaxInclusive' => (bool) ($businessModel->settings->tax_inclusive ?? false),
            ],
            $this->formOptions($businessModel),
        ));
    }

    public function store(StoreQuotationRequest $request, int $business): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [Quotation::class, $businessModel]);

        $quotation = app(CreateQuotationAction::class)(
            $businessModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['quotation' => $quotation->fresh()], 201);
        }

        return redirect()
            ->route('businesses.sales.quotations.show', [
                'business' => $businessModel->getKey(),
                'quotation' => $quotation->getKey(),
            ])
            ->with('success', __('sales.quotation_created'));
    }

    /**
     * The list filter's live customer search: a GET that writes
     * nothing. The page used to carry every customer of the shop in
     * its props to fill this dropdown.
     */
    public function customerLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [Quotation::class, $businessModel]);

        return response()->json([
            'customers' => app(CustomerSearchService::class)->search($businessModel, (string) $request->query('q', '')),
        ]);
    }

    public function show(int $business, int $quotation): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('view', [Quotation::class, $businessModel, $quotationModel]);

        app(ExpireQuotationsAction::class)($businessModel);
        $quotationModel->refresh();

        $quotationModel->load([
            'customer:id,name,code,phone,is_walk_in',
            'branch:id,name_ar',
            'salesperson:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
            'revisions.creator:id,name',
            'convertedInvoice:id,document_number,status',
            'convertedOrder:id,document_number,status',
        ]);

        return Inertia::render('Business/Sales/QuotationShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'attribution' => AttributionPresenter::for($quotationModel, $businessModel),
            'quotation' => $quotationModel,
            'whatsappUrl' => $this->whatsappUrl($businessModel, $quotationModel),
            'canManage' => Gate::allows('update', [Quotation::class, $businessModel, $quotationModel]),
            'canSend' => Gate::allows('send', [Quotation::class, $businessModel, $quotationModel]),
            'canAccept' => Gate::allows('accept', [Quotation::class, $businessModel, $quotationModel]),
            'canReject' => Gate::allows('reject', [Quotation::class, $businessModel, $quotationModel]),
            'canConvert' => Gate::allows('convert', [Quotation::class, $businessModel, $quotationModel]),
            'canDelete' => Gate::allows('delete', [Quotation::class, $businessModel, $quotationModel]),
            'warehouses' => $businessModel->warehouses()->select('id', 'name')->orderBy('name')->get(),
        ]);
    }

    public function edit(int $business, int $quotation): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('update', [Quotation::class, $businessModel, $quotationModel]);

        $quotationModel->load([
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        return Inertia::render('Business/Sales/QuotationForm', array_merge(
            [
                'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
                'quotation' => $quotationModel,
                'defaultTaxInclusive' => (bool) ($businessModel->settings->tax_inclusive ?? false),
            ],
            $this->formOptions($businessModel),
        ));
    }

    public function update(UpdateQuotationRequest $request, int $business, int $quotation): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('update', [Quotation::class, $businessModel, $quotationModel]);

        $updated = app(UpdateQuotationAction::class)(
            $businessModel, $quotationModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['quotation' => $updated]);
        }

        return redirect()
            ->route('businesses.sales.quotations.show', [
                'business' => $businessModel->getKey(),
                'quotation' => $quotationModel->getKey(),
            ])
            ->with('success', __('sales.quotation_updated'));
    }

    public function send(int $business, int $quotation): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('send', [Quotation::class, $businessModel, $quotationModel]);

        app(SendQuotationAction::class)($businessModel, $quotationModel, request()->user());

        return redirect()
            ->route('businesses.sales.quotations.show', [
                'business' => $businessModel->getKey(),
                'quotation' => $quotationModel->getKey(),
            ])
            ->with('success', __('sales.quotation_sent'));
    }

    public function accept(int $business, int $quotation): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('accept', [Quotation::class, $businessModel, $quotationModel]);

        app(AcceptQuotationAction::class)($businessModel, $quotationModel, request()->user());

        return redirect()
            ->route('businesses.sales.quotations.show', [
                'business' => $businessModel->getKey(),
                'quotation' => $quotationModel->getKey(),
            ])
            ->with('success', __('sales.quotation_accepted'));
    }

    public function reject(int $business, int $quotation): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('reject', [Quotation::class, $businessModel, $quotationModel]);

        app(RejectQuotationAction::class)($businessModel, $quotationModel, request()->user());

        return redirect()
            ->route('businesses.sales.quotations.show', [
                'business' => $businessModel->getKey(),
                'quotation' => $quotationModel->getKey(),
            ])
            ->with('success', __('sales.quotation_rejected'));
    }

    public function convert(ConvertQuotationRequest $request, int $business, int $quotation): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('convert', [Quotation::class, $businessModel, $quotationModel]);

        $invoice = app(ConvertQuotationAction::class)(
            $businessModel, $quotationModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['invoice' => $invoice], 201);
        }

        return redirect()
            ->route('businesses.sales.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoice->getKey(),
            ])
            ->with('success', __('sales.quotation_converted'));
    }

    public function convertToOrder(ConvertQuotationToOrderRequest $request, int $business, int $quotation): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('convert', [Quotation::class, $businessModel, $quotationModel]);

        $order = app(ConvertQuotationToOrderAction::class)(
            $businessModel, $quotationModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['order' => $order], 201);
        }

        return redirect()
            ->route('businesses.sales.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $order->getKey(),
            ])
            ->with('success', __('sales.quotation_converted_to_order'));
    }

    public function print(int $business, int $quotation): View
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('view', [Quotation::class, $businessModel, $quotationModel]);

        $quotationModel->load([
            'customer:id,name,code,phone',
            'branch:id,name_ar',
            'salesperson:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        $doc = \App\Support\PrintedLines::build($quotationModel->lines, (float) $quotationModel->discount_amount);

        return view('sales.quotations.print', [
            'business' => $businessModel,
            'quotation' => $quotationModel,
            'settings' => $businessModel->settings()->firstOrFail(),
            // Printed documents (18 Dec 2026): the layout prints this
            // amount in words under the totals.
            'doc' => $doc,
            'totalsForWords' => $doc['grand'],
        ]);
    }

    /**
     * The quotation as a PDF download (F12.3): the same
     * print Blade rendered through mPDF, `$pdf = true`
     * so the Print button is hidden.
     */
    public function pdf(int $business, int $quotation): BinaryFileResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('view', [Quotation::class, $businessModel, $quotationModel]);

        $quotationModel->load([
            'customer:id,name,code,phone',
            'branch:id,name_ar',
            'salesperson:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        $doc = \App\Support\PrintedLines::build($quotationModel->lines, (float) $quotationModel->discount_amount);

        $html = view('sales.quotations.print', [
            'business' => $businessModel,
            'quotation' => $quotationModel,
            'settings' => $businessModel->settings()->firstOrFail(),
            'doc' => $doc,
            'totalsForWords' => $doc['grand'],
            'pdf' => true,
        ])->render();

        $path = app(DocumentPdfService::class)->render($html);

        return response()
            ->download($path, $quotationModel->document_number.'.pdf', ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend(true);
    }

    public function destroy(int $business, int $quotation): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $quotationModel = $this->quotationInBusiness((int) $businessModel->getKey(), $quotation);

        Gate::authorize('delete', [Quotation::class, $businessModel, $quotationModel]);

        app(DeleteQuotationAction::class)($businessModel, $quotationModel, request()->user());

        return redirect()
            ->route('businesses.sales.quotations.index', ['business' => $businessModel->getKey()])
            ->with('success', __('sales.quotation_deleted'));
    }

    /**
     * The form options (the F8.3 invoice
     * form's shape, minus the warehouse —
     * a quotation holds no stock).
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
                ->get(['id', 'name', 'code', 'phone', 'is_walk_in'])
                ->all(),
            'branches' => $businessModel->branches()->orderBy('id')->get(['id', 'name_ar'])->all(),
            'salespeople' => $this->salespeople($businessId),
            'products' => Product::query()
                ->where('business_id', $businessId)
                ->where('status', Product::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->all(),
            'productUnits' => $this->productUnits($businessId),
            'canEditPrice' => $this->canEditPrice($businessModel),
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
        ];
    }

    /**
     * Whether the current user may edit a
     * quotation line's unit price (the
     * `sales.edit_price` permission — owner
     * + manager, never cashier), mirroring
     * the sales invoice form.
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
    private function salespeople(int $businessId): array
    {
        return BusinessMember::query()
            ->where('business_id', $businessId)
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->with('user:id,name')
            ->get()
            ->map(fn (BusinessMember $member): array => [
                'id' => (int) $member->user_id,
                'name' => $member->user !== null ? $member->user->name : '',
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

    private function quotationInBusiness(int $businessId, int $quotationId): Quotation
    {
        return Quotation::query()
            ->where('business_id', $businessId)
            ->findOrFail($quotationId);
    }

    /**
     * The WhatsApp click-to-send link (the
     * F9.6 pattern): the document number,
     * the total and the validity, addressed
     * to the customer's phone. Null when
     * the customer has no phone.
     */
    private function whatsappUrl(Business $business, Quotation $quotation): ?string
    {
        $customer = $quotation->customer;

        if ($customer === null || trim((string) $customer->phone) === '') {
            return null;
        }

        $phone = preg_replace('/[^0-9]/', '', (string) $customer->phone) ?? '';

        if ($phone === '') {
            return null;
        }

        $text = __('sales.quotation').' '.$quotation->document_number
            .' — '.$business->name
            .' — '.__('sales.total').': '.$quotation->total_amount.' '.$quotation->currency
            .' — '.__('sales.quotation_valid_until').': '.(DisplayDate::date($quotation->valid_until) ?? '');

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }
}

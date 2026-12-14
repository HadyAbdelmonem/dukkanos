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
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Actions\CancelSalesOrderAction;
use App\Modules\Sales\Actions\ConfirmSalesOrderAction;
use App\Modules\Sales\Actions\CreateSalesOrderAction;
use App\Modules\Sales\Actions\DeleteSalesOrderAction;
use App\Modules\Sales\Actions\FulfillSalesOrderAction;
use App\Modules\Sales\Actions\RecordOrderDepositAction;
use App\Modules\Sales\Actions\UpdateSalesOrderAction;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Requests\CancelSalesOrderRequest;
use App\Modules\Sales\Requests\FulfillSalesOrderRequest;
use App\Modules\Sales\Requests\RecordDepositRequest;
use App\Modules\Sales\Requests\StoreSalesOrderRequest;
use App\Modules\Sales\Requests\UpdateSalesOrderRequest;
use App\Shared\Attribution\AttributionPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sales orders (F8.8): the list (with
 * status/customer/date/awaiting-arrival
 * filters), create, show (lines +
 * deposits + fulfillment invoices), edit,
 * the lifecycle (confirm/fulfill/cancel),
 * the deposit recording, the print view,
 * and the draft-only delete.
 */
final class SalesOrdersController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesOrder::class, $businessModel]);

        $businessId = (int) $businessModel->getKey();

        $orders = SalesOrder::query()
            ->where('business_id', $businessId)
            ->when($request->query('customer_id'), fn ($query, $customerId) => $query->where('customer_id', (int) $customerId))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('q'), fn ($query, $q) => $query->where('document_number', 'like', '%'.$q.'%'))
            ->when($request->query('salesperson_id'), fn ($query, $salespersonId) => $query->where('salesperson_id', (int) $salespersonId))
            ->when($request->query('branch_id'), fn ($query, $branchId) => $query->where('branch_id', (int) $branchId))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($request->query('awaiting') === '1', fn ($query) => $query->whereHas('lines', fn ($lines) => $lines->where('awaiting_arrival', true)))
            ->with(['customer:id,name,code', 'salesperson:id,name', 'branch:id,name_ar'])
            ->withCount(['lines as awaiting_lines_count' => fn ($query) => $query->where('awaiting_arrival', true)])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (SalesOrder $order) => [
                'id' => $order->getKey(),
                'document_number' => $order->document_number,
                'status' => $order->status,
                'total_amount' => $order->total_amount,
                'notes' => $order->notes,
                'awaiting_lines_count' => (int) $order->awaiting_lines_count,
                'delivery_date' => $order->delivery_date?->toDateString(),
                'customer' => $order->customer !== null ? [
                    'id' => $order->customer->getKey(),
                    'name' => $order->customer->name,
                    'code' => $order->customer->code,
                ] : null,
                'salesperson' => $order->salesperson !== null ? [
                    'id' => $order->salesperson->getKey(),
                    'name' => $order->salesperson->name,
                ] : null,
                'branch' => $order->branch !== null ? [
                    'id' => $order->branch->getKey(),
                    'name_ar' => $order->branch->name_ar,
                ] : null,
                'created_at' => $order->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('Business/Sales/SalesOrders', [
            'business' => ['id' => $businessId, 'name' => $businessModel->name],
            'orders' => $orders,
            // Only the customer the filter is on: the picker searches the
            // rest on the server (customerLookup).
            'customers' => app(CustomerSearchService::class)->find($businessModel, $request->query('customer_id')),
            'salespeople' => $businessModel->members()->with('user:id,name')->get()->map(fn ($member) => [
                'id' => $member->user_id,
                'name' => $member->user !== null ? $member->user->name : '',
            ]),
            'branches' => $businessModel->branches()->select('id', 'name_ar')->orderBy('name_ar')->get(),
            'filters' => $request->only(['customer_id', 'status', 'q', 'salesperson_id', 'branch_id', 'date_from', 'date_to', 'awaiting']),
            'statuses' => SalesOrder::STATUSES,
            'canManage' => Gate::allows('create', [SalesOrder::class, $businessModel]),
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [SalesOrder::class, $businessModel]);

        return Inertia::render('Business/Sales/SalesOrderForm', array_merge(
            [
                'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
                'order' => null,
                'defaultTaxInclusive' => (bool) ($businessModel->settings->tax_inclusive ?? false),
            ],
            $this->formOptions($businessModel),
        ));
    }

    public function store(StoreSalesOrderRequest $request, int $business): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [SalesOrder::class, $businessModel]);

        $order = app(CreateSalesOrderAction::class)(
            $businessModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['order' => $order->fresh()], 201);
        }

        return redirect()
            ->route('businesses.sales.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $order->getKey(),
            ])
            ->with('success', __('sales.order_created'));
    }

    /**
     * The list filter's live customer search: a GET that writes
     * nothing. The page used to carry every customer of the shop in
     * its props to fill this dropdown.
     */
    public function customerLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesOrder::class, $businessModel]);

        return response()->json([
            'customers' => app(CustomerSearchService::class)->search($businessModel, (string) $request->query('q', '')),
        ]);
    }

    public function show(int $business, int $order): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness((int) $businessModel->getKey(), $order);

        Gate::authorize('view', [SalesOrder::class, $businessModel, $orderModel]);

        $orderModel->load([
            'customer:id,name,code,phone,is_walk_in,credit_limit,payment_terms_days',
            'branch:id,name_ar',
            'salesperson:id,name',
            'warehouse:id,name',
            'quotation:id,document_number',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
            'deposits.payment:id,document_number,total_amount,status',
            'deposits.refundPayment:id,document_number',
            'deposits.forfeitJournalEntry:id,document_number',
        ]);

        $invoices = SalesInvoice::query()
            ->where('business_id', (int) $businessModel->getKey())
            ->where('sales_order_id', $orderModel->getKey())
            ->orderBy('id')
            ->get(['id', 'document_number', 'status', 'total_amount', 'posted_at']);

        return Inertia::render('Business/Sales/SalesOrderShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'attribution' => AttributionPresenter::for($orderModel, $businessModel),
            'order' => $orderModel,
            'invoices' => $invoices,
            'depositPolicy' => $businessModel->settings !== null ? $businessModel->settings->deposit_policy : null,
            'depositFeePercent' => $businessModel->settings !== null ? $businessModel->settings->deposit_fee_percent : null,
            'canManage' => Gate::allows('update', [SalesOrder::class, $businessModel, $orderModel]),
            'canConfirm' => Gate::allows('confirm', [SalesOrder::class, $businessModel, $orderModel]),
            'canFulfill' => Gate::allows('fulfill', [SalesOrder::class, $businessModel, $orderModel]),
            'canDeposit' => Gate::allows('deposit', [SalesOrder::class, $businessModel, $orderModel]),
            'canCancel' => Gate::allows('cancel', [SalesOrder::class, $businessModel, $orderModel]),
            'canDelete' => Gate::allows('delete', [SalesOrder::class, $businessModel, $orderModel]),
            'warehouses' => $businessModel->warehouses()->select('id', 'name')->orderBy('name')->get(),
            'paymentMethods' => PaymentMethod::query()->where('business_id', (int) $businessModel->getKey())->orderBy('name_ar')->get(['id', 'name_ar', 'name_en']),
            'cashAccounts' => $businessModel->cashAccounts()->select('id', 'name_ar', 'name_en', 'type')->orderBy('name_ar')->get(),
        ]);
    }

    public function edit(int $business, int $order): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness((int) $businessModel->getKey(), $order);

        Gate::authorize('update', [SalesOrder::class, $businessModel, $orderModel]);

        $orderModel->load([
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        return Inertia::render('Business/Sales/SalesOrderForm', array_merge(
            [
                'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
                'order' => $orderModel,
                'defaultTaxInclusive' => (bool) ($businessModel->settings->tax_inclusive ?? false),
            ],
            $this->formOptions($businessModel),
        ));
    }

    public function update(UpdateSalesOrderRequest $request, int $business, int $order): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness((int) $businessModel->getKey(), $order);

        Gate::authorize('update', [SalesOrder::class, $businessModel, $orderModel]);

        $updated = app(UpdateSalesOrderAction::class)(
            $businessModel, $orderModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['order' => $updated]);
        }

        return redirect()
            ->route('businesses.sales.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $orderModel->getKey(),
            ])
            ->with('success', __('sales.order_updated'));
    }

    public function confirm(int $business, int $order): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness((int) $businessModel->getKey(), $order);

        Gate::authorize('confirm', [SalesOrder::class, $businessModel, $orderModel]);

        app(ConfirmSalesOrderAction::class)($businessModel, $orderModel, request()->user());

        return redirect()
            ->route('businesses.sales.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $orderModel->getKey(),
            ])
            ->with('success', __('sales.order_confirmed'));
    }

    public function deposit(RecordDepositRequest $request, int $business, int $order): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness((int) $businessModel->getKey(), $order);

        Gate::authorize('deposit', [SalesOrder::class, $businessModel, $orderModel]);

        $deposit = app(RecordOrderDepositAction::class)(
            $businessModel, $orderModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['deposit' => $deposit->fresh()], 201);
        }

        return redirect()
            ->route('businesses.sales.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $orderModel->getKey(),
            ])
            ->with('success', __('sales.order_deposit_recorded'));
    }

    public function fulfill(FulfillSalesOrderRequest $request, int $business, int $order): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness((int) $businessModel->getKey(), $order);

        Gate::authorize('fulfill', [SalesOrder::class, $businessModel, $orderModel]);

        $invoice = app(FulfillSalesOrderAction::class)(
            $businessModel, $orderModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['invoice' => $invoice], 201);
        }

        return redirect()
            ->route('businesses.sales.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoice->getKey(),
            ])
            ->with('success', __('sales.order_fulfilled'));
    }

    public function cancel(CancelSalesOrderRequest $request, int $business, int $order): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness((int) $businessModel->getKey(), $order);

        Gate::authorize('cancel', [SalesOrder::class, $businessModel, $orderModel]);

        app(CancelSalesOrderAction::class)(
            $businessModel, $orderModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.sales.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $orderModel->getKey(),
            ])
            ->with('success', __('sales.order_cancelled'));
    }

    public function print(int $business, int $order): View
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness((int) $businessModel->getKey(), $order);

        Gate::authorize('view', [SalesOrder::class, $businessModel, $orderModel]);

        $orderModel->load([
            'customer:id,name,code,phone',
            'branch:id,name_ar',
            'salesperson:id,name',
            'warehouse:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
            'deposits.payment:id,document_number,total_amount',
        ]);

        return view('sales.orders.print', [
            'business' => $businessModel,
            'order' => $orderModel,
        ]);
    }

    /**
     * The same document as the print view, rendered to a PDF
     * (the F8.7 quotation pattern): one HTML source, so the
     * paper copy and the file can never disagree.
     */
    public function pdf(int $business, int $order): BinaryFileResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness((int) $businessModel->getKey(), $order);

        Gate::authorize('view', [SalesOrder::class, $businessModel, $orderModel]);

        $orderModel->load([
            'customer:id,name,code,phone',
            'branch:id,name_ar',
            'salesperson:id,name',
            'warehouse:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
            'deposits.payment:id,document_number,total_amount',
        ]);

        $html = view('sales.orders.print', [
            'business' => $businessModel,
            'order' => $orderModel,
            'pdf' => true,
        ])->render();

        $path = app(DocumentPdfService::class)->render($html);

        return response()
            ->download($path, $orderModel->document_number.'.pdf', ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend(true);
    }

    public function destroy(int $business, int $order): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness((int) $businessModel->getKey(), $order);

        Gate::authorize('delete', [SalesOrder::class, $businessModel, $orderModel]);

        app(DeleteSalesOrderAction::class)($businessModel, $orderModel, request()->user());

        return redirect()
            ->route('businesses.sales.orders.index', ['business' => $businessModel->getKey()])
            ->with('success', __('sales.order_deleted'));
    }

    /**
     * The form options (the F8.7 quotation
     * form's shape, plus the warehouse — an
     * order may reserve stock — and the
     * payment methods + cash accounts for
     * the deposit form.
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
            'branches' => $businessModel->branches()->orderBy('id')->get(['id', 'name_ar'])->all(),
            'salespeople' => $this->salespeople($businessId),
            'warehouses' => $businessModel->warehouses()->select('id', 'name')->orderBy('name')->get()->all(),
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
            'canEditPrice' => $this->canEditPrice($businessModel),
            'paymentMethods' => PaymentMethod::query()->where('business_id', $businessId)->orderBy('name_ar')->get(['id', 'name_ar', 'name_en'])->all(),
            'cashAccounts' => $businessModel->cashAccounts()->select('id', 'name_ar', 'name_en', 'type')->orderBy('name_ar')->get()->all(),
        ];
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

    private function canEditPrice(Business $businessModel): bool
    {
        $user = request()->user();

        return $user !== null && app(PermissionService::class)->userCan($user, $businessModel, 'sales.edit_price');
    }

    private function orderInBusiness(int $businessId, int $orderId): SalesOrder
    {
        return SalesOrder::query()
            ->where('business_id', $businessId)
            ->findOrFail($orderId);
    }
}

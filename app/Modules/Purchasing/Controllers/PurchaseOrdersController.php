<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Actions\ApprovePurchaseOrderAction;
use App\Modules\Purchasing\Actions\CancelPurchaseOrderAction;
use App\Modules\Purchasing\Actions\ClosePurchaseOrderAction;
use App\Modules\Purchasing\Actions\ConvertPurchaseOrderAction;
use App\Modules\Purchasing\Actions\CreatePurchaseOrderAction;
use App\Modules\Purchasing\Actions\UpdatePurchaseOrderAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Requests\StorePurchaseOrderRequest;
use App\Modules\Purchasing\Requests\UpdatePurchaseOrderRequest;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Purchase orders (F7.2): draft → approved →
 * partially_received → received → closed
 * (cancelled is terminal from draft /
 * approved). The controller is thin: it
 * resolves the business + the order
 * in-business, gates on the policy, and
 * hands the work to the Actions.
 */
final class PurchaseOrdersController
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseOrder::class, $businessModel]);

        $orders = PurchaseOrder::query()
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
            ->through(fn (PurchaseOrder $order): array => [
                'id' => $order->getKey(),
                'document_number' => $order->document_number,
                'status' => $order->status,
                'total_amount' => (string) $order->totalAmount(),
                'supplier' => $order->supplier !== null ? ['id' => $order->supplier->getKey(), 'name' => $order->supplier->name] : null,
                'created_at' => $order->created_at->toDateString(),
            ]);

        return Inertia::render('Business/Purchasing/Orders', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'orders' => $orders,
            'filters' => [
                'supplier_id' => $request->query('supplier_id'),
                'status' => $request->query('status'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
                'search' => $request->query('search'),
            ],
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'canManage' => Gate::allows('create', [PurchaseOrder::class, $businessModel]),
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [PurchaseOrder::class, $businessModel]);

        return Inertia::render('Business/Purchasing/OrderForm', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'order' => null,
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

    public function store(StorePurchaseOrderRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [PurchaseOrder::class, $businessModel]);

        $order = app(CreatePurchaseOrderAction::class)(
            $businessModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.purchasing.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $order->getKey(),
            ])
            ->with('success', __('purchasing.order_created'));
    }

    public function show(int $business, int $order): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness($businessModel->getKey(), $order);

        Gate::authorize('view', $orderModel);

        $orderModel->load([
            'supplier:id,name,code',
            'warehouse:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name_ar',
            'lines.unit:id,name_ar',
            'invoices:id,purchase_order_id,document_number,status,total_amount',
        ]);

        return Inertia::render('Business/Purchasing/OrderShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'order' => $orderModel,
            'totalAmount' => (string) $orderModel->totalAmount(),
            'canManage' => Gate::allows('update', $orderModel),
        ]);
    }

    public function edit(int $business, int $order): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness($businessModel->getKey(), $order);

        Gate::authorize('update', $orderModel);

        if (! $orderModel->isDraft()) {
            abort(403, __('purchasing.order_not_draft'));
        }

        $orderModel->load([
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name_ar',
            'lines.unit:id,name_ar',
        ]);

        return Inertia::render('Business/Purchasing/OrderForm', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'order' => $orderModel,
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

    public function update(UpdatePurchaseOrderRequest $request, int $business, int $order): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness($businessModel->getKey(), $order);

        Gate::authorize('update', $orderModel);

        $orderModel = app(UpdatePurchaseOrderAction::class)(
            $businessModel, $orderModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.purchasing.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $orderModel->getKey(),
            ])
            ->with('success', __('purchasing.order_updated'));
    }

    public function destroy(int $business, int $order): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness($businessModel->getKey(), $order);

        Gate::authorize('delete', $orderModel);

        if (! $orderModel->isDraft()) {
            abort(403, __('purchasing.order_not_draft'));
        }

        $documentNumber = $orderModel->document_number;

        $orderModel->lines()->delete();
        $orderModel->delete();

        AuditLogger::record('purchasing.order_deleted', $orderModel, [
            'document_number' => $documentNumber,
        ], $this->user(), $businessModel->getKey());

        return redirect()
            ->route('businesses.purchasing.orders.index', [
                'business' => $businessModel->getKey(),
            ])
            ->with('success', __('purchasing.order_deleted'));
    }

    public function approve(int $business, int $order): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness($businessModel->getKey(), $order);

        Gate::authorize('approve', $orderModel);

        $orderModel = app(ApprovePurchaseOrderAction::class)($orderModel, $this->user());

        return redirect()
            ->route('businesses.purchasing.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $orderModel->getKey(),
            ])
            ->with('success', __('purchasing.order_approved'));
    }

    public function convert(int $business, int $order): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness($businessModel->getKey(), $order);

        Gate::authorize('convert', $orderModel);

        /** @var PurchaseInvoice $invoice */
        $invoice = app(ConvertPurchaseOrderAction::class)($businessModel, $orderModel, $this->user());

        return redirect()
            ->route('businesses.purchasing.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoice->getKey(),
            ])
            ->with('success', __('purchasing.order_converted'));
    }

    public function close(int $business, int $order): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness($businessModel->getKey(), $order);

        Gate::authorize('close', $orderModel);

        $orderModel = app(ClosePurchaseOrderAction::class)($orderModel, $this->user());

        return redirect()
            ->route('businesses.purchasing.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $orderModel->getKey(),
            ])
            ->with('success', __('purchasing.order_closed'));
    }

    public function cancel(int $business, int $order): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = $this->orderInBusiness($businessModel->getKey(), $order);

        Gate::authorize('cancel', $orderModel);

        $orderModel = app(CancelPurchaseOrderAction::class)($orderModel, $this->user());

        return redirect()
            ->route('businesses.purchasing.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $orderModel->getKey(),
            ])
            ->with('success', __('purchasing.order_cancelled'));
    }

    private function orderInBusiness(int $businessId, int $orderId): PurchaseOrder
    {
        return PurchaseOrder::query()
            ->where('business_id', $businessId)
            ->findOrFail($orderId);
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

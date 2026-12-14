<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\SupplierSearchService;
use App\Modules\Purchasing\Actions\CreatePurchaseReceiptAction;
use App\Modules\Purchasing\Actions\PostPurchaseReceiptAction;
use App\Modules\Purchasing\Actions\UpdatePurchaseReceiptAction;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Modules\Purchasing\Requests\StorePurchaseReceiptRequest;
use App\Modules\Purchasing\Requests\UpdatePurchaseReceiptRequest;
use App\Modules\Purchasing\Services\PurchaseOrderStatusService;
use App\Shared\Attribution\AttributionPresenter;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Purchase receipts (F7.3): a receipt is
 * created from an order (draft → posted)
 * and posts the stock movements. The
 * controller is thin: it resolves the
 * business + the receipt in-business, gates
 * on the policy, and hands the work to the
 * Actions. The label button posts the
 * receipt's lines to the F3.8 label-print
 * endpoint (the item shape is its contract).
 */
final class PurchaseReceiptsController
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseReceipt::class, $businessModel]);

        $receipts = PurchaseReceipt::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('supplier_id'), fn ($query, $supplierId) => $query->whereHas('order', fn ($order) => $order->where('supplier_id', (int) $supplierId)))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('received_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('received_at', '<=', $to))
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('document_number', 'like', '%'.$search.'%')
                ->orWhereHas('order', fn ($order) => $order->where('document_number', 'like', '%'.$search.'%')
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', '%'.$search.'%')))))
            ->with(['order:id,document_number,supplier_id', 'order.supplier:id,name'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (PurchaseReceipt $receipt): array => [
                'id' => $receipt->getKey(),
                'document_number' => $receipt->document_number,
                'status' => $receipt->status,
                'order' => $receipt->order !== null ? ['id' => $receipt->order->getKey(), 'document_number' => $receipt->order->document_number] : null,
                'supplier' => $receipt->order?->supplier !== null ? ['id' => $receipt->order->supplier->getKey(), 'name' => $receipt->order->supplier->name] : null,
                'received_at' => $receipt->received_at->toDateString(),
            ]);

        return Inertia::render('Business/Purchasing/Receipts', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'receipts' => $receipts,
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
            'canManage' => Gate::allows('create', [PurchaseReceipt::class, $businessModel]),
        ]);
    }

    public function create(int $business, int $order): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = PurchaseOrder::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($order);

        Gate::authorize('create', [PurchaseReceipt::class, $businessModel]);

        $orderModel->load([
            'supplier:id,name',
            'warehouse:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        $remaining = app(PurchaseOrderStatusService::class)->remainingToReceiveByKey($orderModel);

        return Inertia::render('Business/Purchasing/ReceiptForm', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'receipt' => null,
            'order' => $orderModel,
            'remaining' => array_map(fn ($value): string => (string) $value, $remaining),
            'productUnits' => $this->productUnits($businessModel->getKey()),
        ]);
    }

    public function store(StorePurchaseReceiptRequest $request, int $business, int $order): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $orderModel = PurchaseOrder::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($order);

        Gate::authorize('create', [PurchaseReceipt::class, $businessModel]);

        $receipt = app(CreatePurchaseReceiptAction::class)(
            $businessModel, $orderModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.purchasing.receipts.show', [
                'business' => $businessModel->getKey(),
                'receipt' => $receipt->getKey(),
            ])
            ->with('success', __('purchasing.receipt_created'));
    }

    /**
     * The list filter's live supplier search: a GET that writes
     * nothing. The page used to carry every supplier of the shop in
     * its props to fill this dropdown.
     */
    public function supplierLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseReceipt::class, $businessModel]);

        return response()->json([
            'suppliers' => app(SupplierSearchService::class)->search($businessModel, (string) $request->query('q', '')),
        ]);
    }

    public function show(int $business, int $receipt): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $receiptModel = $this->receiptInBusiness($businessModel->getKey(), $receipt);

        Gate::authorize('view', $receiptModel);

        $receiptModel->load([
            'order:id,document_number,supplier_id',
            'order.supplier:id,name',
            'invoice:id,document_number',
            'warehouse:id,name',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        return Inertia::render('Business/Purchasing/ReceiptShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'attribution' => AttributionPresenter::for($receiptModel, $businessModel),
            'receipt' => $receiptModel,
            'canManage' => Gate::allows('update', $receiptModel),
        ]);
    }

    public function edit(int $business, int $receipt): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $receiptModel = $this->receiptInBusiness($businessModel->getKey(), $receipt);

        Gate::authorize('update', $receiptModel);

        if (! $receiptModel->isDraft()) {
            // A posted receipt cannot be edited — but this is a
            // business rule, not a permission failure, so it must
            // not look like a 403: render the receipt inside the
            // app with an Arabic explanation and the next steps
            // (a purchase return, or a stock adjustment) instead.
            // A user who genuinely lacks the permission never
            // reaches here: Gate::authorize above still 403s.
            $receiptModel->load([
                'order:id,document_number,supplier_id',
                'order.supplier:id,name',
                'invoice:id,document_number',
                'warehouse:id,name',
                'lines.product:id,name_ar,sku',
                'lines.variant:id,name',
                'lines.unit:id,name_ar',
            ]);

            $returnRoute = ['business' => $businessModel->getKey()];

            if ($receiptModel->invoice !== null) {
                $returnRoute['purchase_invoice_id'] = $receiptModel->invoice->getKey();
            }

            return Inertia::render('Business/Purchasing/ReceiptShow', [
                'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
                'receipt' => $receiptModel,
                'canManage' => Gate::allows('update', $receiptModel),
                'editRefused' => [
                    'message' => __('purchasing.receipt_posted_cannot_edit'),
                    'returnUrl' => route('businesses.purchasing.returns.create', $returnRoute),
                    'adjustmentUrl' => route('businesses.inventory.adjustments.create', [
                        'business' => $businessModel->getKey(),
                    ]),
                ],
            ]);
        }

        $receiptModel->load([
            'warehouse:id,name',
            'order.supplier:id,name',
            'order.warehouse:id,name',
            'order.lines.product:id,name_ar,sku',
            'order.lines.variant:id,name',
            'order.lines.unit:id,name_ar',
            'lines.product:id,name_ar,sku',
            'lines.variant:id,name',
            'lines.unit:id,name_ar',
        ]);

        // A draft receipt does not consume the
        // remaining-to-receive pool (only posted
        // receipts do), so the cap shown while
        // editing is the remaining as it stands.
        $remaining = $receiptModel->order !== null
            ? app(PurchaseOrderStatusService::class)->remainingToReceiveByKey($receiptModel->order)
            : [];

        return Inertia::render('Business/Purchasing/ReceiptForm', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'receipt' => $receiptModel,
            'order' => $receiptModel->order,
            'remaining' => array_map(fn ($value): string => (string) $value, $remaining),
            'productUnits' => $this->productUnits($businessModel->getKey()),
        ]);
    }

    public function update(UpdatePurchaseReceiptRequest $request, int $business, int $receipt): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $receiptModel = $this->receiptInBusiness($businessModel->getKey(), $receipt);

        Gate::authorize('update', $receiptModel);

        $receiptModel = app(UpdatePurchaseReceiptAction::class)(
            $businessModel, $receiptModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.purchasing.receipts.show', [
                'business' => $businessModel->getKey(),
                'receipt' => $receiptModel->getKey(),
            ])
            ->with('success', __('purchasing.receipt_updated'));
    }

    public function destroy(int $business, int $receipt): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $receiptModel = $this->receiptInBusiness($businessModel->getKey(), $receipt);

        Gate::authorize('delete', $receiptModel);

        if (! $receiptModel->isDraft()) {
            abort(403, __('purchasing.receipt_not_draft'));
        }

        $documentNumber = $receiptModel->document_number;

        $receiptModel->lines()->delete();
        $receiptModel->delete();

        AuditLogger::record('purchasing.receipt_deleted', $receiptModel, [
            'document_number' => $documentNumber,
        ], $this->user(), $businessModel->getKey());

        return redirect()
            ->route('businesses.purchasing.receipts.index', [
                'business' => $businessModel->getKey(),
            ])
            ->with('success', __('purchasing.receipt_deleted'));
    }

    public function post(int $business, int $receipt): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $receiptModel = $this->receiptInBusiness($businessModel->getKey(), $receipt);

        Gate::authorize('post', $receiptModel);

        $receiptModel = app(PostPurchaseReceiptAction::class)($businessModel, $receiptModel, $this->user());

        return redirect()
            ->route('businesses.purchasing.receipts.show', [
                'business' => $businessModel->getKey(),
                'receipt' => $receiptModel->getKey(),
            ])
            ->with('success', __('purchasing.receipt_posted'));
    }

    private function receiptInBusiness(int $businessId, int $receiptId): PurchaseReceipt
    {
        return PurchaseReceipt::query()
            ->where('business_id', $businessId)
            ->findOrFail($receiptId);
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

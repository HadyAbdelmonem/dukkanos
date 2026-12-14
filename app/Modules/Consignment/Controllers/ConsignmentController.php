<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Support\CatalogSearchService;
use App\Modules\Consignment\Actions\CreateConsignmentReceiptAction;
use App\Modules\Consignment\Actions\CreateConsignmentReturnAction;
use App\Modules\Consignment\Actions\PostConsignmentReturnAction;
use App\Modules\Consignment\Actions\ReceiveConsignmentReceiptAction;
use App\Modules\Consignment\Models\ConsignmentReceipt;
use App\Modules\Consignment\Models\ConsignmentReceiptLine;
use App\Modules\Consignment\Models\ConsignmentReturn;
use App\Modules\Consignment\Requests\StoreConsignmentReceiptRequest;
use App\Modules\Consignment\Requests\StoreConsignmentReturnRequest;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\SupplierSearchService;
use App\Shared\Attribution\AttributionPresenter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Consignment (F15.3): receipts (create, receive), unsold
 * returns (create, post), and the show pages. All require
 * `consignment.manage` (owner/manager/accountant). The
 * settlement itself is the normal supplier payment flow —
 * the payable is a posted purchase invoice (D3/D6).
 */
final class ConsignmentController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [ConsignmentReceipt::class, $businessModel]);

        $receipts = ConsignmentReceipt::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('supplier_id'), fn ($query, $supplierId) => $query->where('supplier_id', (int) $supplierId))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('document_number', 'like', '%'.$search.'%')
                ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', '%'.$search.'%'))))
            ->with(['supplier:id,name', 'warehouse:id,name', 'lines'])
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'receipts_page')
            ->withQueryString()
            ->through(fn (ConsignmentReceipt $receipt): array => [
                'id' => $receipt->getKey(),
                'document_number' => $receipt->document_number,
                'supplier_name' => $receipt->supplier->name,
                'warehouse_name' => $receipt->warehouse->name,
                'status' => $receipt->status,
                'total_value' => $this->totalValue($receipt->lines->map(
                    fn (ConsignmentReceiptLine $line): array => [(string) $line->quantity, (string) $line->agreed_unit_cost],
                )->all()),
                'created_at' => $receipt->created_at->toDateString(),
            ]);

        $returns = ConsignmentReturn::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('supplier_id'), fn ($query, $supplierId) => $query->where('supplier_id', (int) $supplierId))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('document_number', 'like', '%'.$search.'%')
                ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', '%'.$search.'%'))))
            ->with(['supplier:id,name', 'warehouse:id,name', 'lines.lot'])
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'returns_page')
            ->withQueryString()
            ->through(fn (ConsignmentReturn $consignmentReturn): array => [
                'id' => $consignmentReturn->getKey(),
                'document_number' => $consignmentReturn->document_number,
                'supplier_name' => $consignmentReturn->supplier->name,
                'warehouse_name' => $consignmentReturn->warehouse->name,
                'status' => $consignmentReturn->status,
                'total_value' => $this->totalValue($consignmentReturn->lines->map(
                    fn ($line): array => [(string) $line->quantity, (string) $line->lot->agreed_unit_cost],
                )->all()),
                'created_at' => $consignmentReturn->created_at->toDateString(),
            ]);

        $lots = DB::table('consignment_receipt_lines')
            ->join('consignment_receipts', 'consignment_receipts.id', '=', 'consignment_receipt_lines.consignment_receipt_id')
            ->where('consignment_receipts.business_id', $businessModel->getKey())
            ->where('consignment_receipts.status', ConsignmentReceipt::STATUS_RECEIVED)
            ->where('consignment_receipt_lines.quantity_remaining', '>', '0')
            ->selectRaw('consignment_receipt_lines.product_id, SUM(consignment_receipt_lines.quantity_remaining) as on_hand, SUM(consignment_receipt_lines.quantity_remaining * consignment_receipt_lines.agreed_unit_cost) as value_amount')
            ->groupBy('consignment_receipt_lines.product_id')
            ->get();

        $products = Product::query()
            ->where('business_id', $businessModel->getKey())
            ->whereIn('id', $lots->pluck('product_id')->all())
            ->get(['id', 'name_ar', 'sku']);

        $stock = $lots->map(function ($row) use ($products): array {
            $product = $products->firstWhere('id', (int) $row->product_id);

            return [
                'product_name' => $product !== null ? (string) $product->name_ar : '',
                'sku' => $product !== null ? (string) $product->sku : '',
                'on_hand' => (string) $row->on_hand,
                'value_amount' => (string) $row->value_amount,
            ];
        })->all();

        return Inertia::render('Business/Consignment/Index', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'receipts' => $receipts,
            'returns' => $returns,
            'stock' => $stock,
            'filters' => [
                'supplier_id' => $request->query('supplier_id'),
                'status' => $request->query('status'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
                'search' => $request->query('search'),
            ],
            // Only the supplier the filter is on: the picker searches
            // the rest on the server (5,000 suppliers was 203 KB here).
            'suppliers' => app(SupplierSearchService::class)->find($businessModel, $request->query('supplier_id')),
        ]);
    }

    /**
     * The list filter's live supplier search: a GET that writes nothing.
     */
    public function supplierLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [ConsignmentReceipt::class, $businessModel]);

        return response()->json([
            'suppliers' => app(SupplierSearchService::class)->search($businessModel, (string) $request->query('q', '')),
        ]);
    }

    public function createReceipt(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [ConsignmentReceipt::class, $businessModel]);

        return Inertia::render('Business/Consignment/CreateReceipt', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'suppliers' => Supplier::query()->where('business_id', $businessModel->getKey())->orderBy('name')->get(['id', 'name'])->map(fn (Supplier $supplier): array => [
                'id' => (int) $supplier->getKey(),
                'name' => $supplier->name,
            ])->all(),
            'warehouses' => Warehouse::query()->where('business_id', $businessModel->getKey())->where('warehouse_type', Warehouse::TYPE_CONSIGNMENT)->orderBy('name')->get(['id', 'name', 'supplier_id'])->map(fn (Warehouse $warehouse): array => [
                'id' => (int) $warehouse->getKey(),
                'name' => $warehouse->name,
                'supplier_id' => $warehouse->supplier_id !== null ? (int) $warehouse->supplier_id : null,
            ])->all(),
            'products' => Product::query()->where('business_id', $businessModel->getKey())->orderBy('name_ar')->get(['id', 'name_ar', 'sku'])->map(fn (Product $product): array => [
                'id' => (int) $product->getKey(),
                'name' => $product->name_ar,
                'sku' => $product->sku,
            ])->all(),
            'units' => Unit::query()->where('business_id', $businessModel->getKey())->orderBy('name_ar')->get(['id', 'name_ar'])->map(fn (Unit $unit): array => [
                'id' => (int) $unit->getKey(),
                'name_ar' => $unit->name_ar,
            ])->all(),
        ]);
    }

    /**
     * Live product search for the receipt
     * form (name / SKU / barcode, the F3.4
     * catalogue search), gated on
     * `consignment.manage` like the form
     * itself — the purchasing lookup needs
     * `purchase.view`, which a consignment
     * user may not hold.
     */
    public function productLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [ConsignmentReceipt::class, $businessModel]);

        $query = trim((string) $request->query('q', ''));

        if ($query === '') {
            return response()->json(['products' => []]);
        }

        $results = app(CatalogSearchService::class)->search($businessModel, $query, 15);

        $products = $results->getCollection()->map(function (Product $product): array {
            $baseUnit = $product->productUnits()
                ->where('unit_role', ProductUnit::ROLE_BASE)
                ->with('unit:id,name_ar')
                ->first();

            return [
                'id' => (int) $product->getKey(),
                'sku' => $product->sku,
                'name_ar' => $product->name_ar,
                'barcode' => $product->barcode,
                'unit_id' => $baseUnit !== null ? (int) $baseUnit->unit_id : null,
                'unit_name' => $baseUnit !== null && $baseUnit->unit !== null ? $baseUnit->unit->name_ar : null,
            ];
        })->all();

        return response()->json(['products' => $products]);
    }

    public function storeReceipt(int $business, StoreConsignmentReceiptRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [ConsignmentReceipt::class, $businessModel]);

        $receipt = app(CreateConsignmentReceiptAction::class)($businessModel, $request->validated(), $this->user());

        return redirect()
            ->route('businesses.consignment.receipts.show', ['business' => $businessModel->getKey(), 'receipt' => $receipt->getKey()]);
    }

    public function showReceipt(int $business, int $receipt): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $receiptModel = $this->receiptInBusiness($businessModel->getKey(), $receipt);
        Gate::authorize('view', [ConsignmentReceipt::class, $businessModel, $receiptModel]);

        return Inertia::render('Business/Consignment/ShowReceipt', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'attribution' => AttributionPresenter::for($receiptModel, $businessModel),
            'receipt' => [
                'id' => $receiptModel->getKey(),
                'document_number' => $receiptModel->document_number,
                'supplier_name' => $receiptModel->supplier->name,
                'warehouse_name' => $receiptModel->warehouse->name,
                'status' => $receiptModel->status,
                'notes' => $receiptModel->notes,
                'created_at' => $receiptModel->created_at->toDateString(),
                'total_value' => $this->totalValue($receiptModel->lines->map(
                    fn (ConsignmentReceiptLine $line): array => [(string) $line->quantity, (string) $line->agreed_unit_cost],
                )->all()),
                'lines' => $receiptModel->lines->map(fn (ConsignmentReceiptLine $line): array => [
                    'id' => $line->getKey(),
                    'product_name' => $line->product->name_ar,
                    'sku' => $line->product->sku,
                    'quantity' => (string) $line->quantity,
                    'agreed_unit_cost' => (string) $line->agreed_unit_cost,
                    'line_total' => $this->totalValue([[(string) $line->quantity, (string) $line->agreed_unit_cost]]),
                    'quantity_remaining' => (string) $line->quantity_remaining,
                ])->all(),
            ],
        ]);
    }

    public function receiveReceipt(int $business, int $receipt): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $receiptModel = $this->receiptInBusiness($businessModel->getKey(), $receipt);
        Gate::authorize('receive', [ConsignmentReceipt::class, $businessModel, $receiptModel]);

        app(ReceiveConsignmentReceiptAction::class)($businessModel, $receiptModel, $this->user());

        return redirect()
            ->route('businesses.consignment.receipts.show', ['business' => $businessModel->getKey(), 'receipt' => $receiptModel->getKey()]);
    }

    public function createReturn(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('createReturn', [ConsignmentReturn::class, $businessModel]);

        $lots = ConsignmentReceiptLine::query()
            ->join('consignment_receipts', 'consignment_receipts.id', '=', 'consignment_receipt_lines.consignment_receipt_id')
            ->where('consignment_receipts.business_id', $businessModel->getKey())
            ->where('consignment_receipts.status', ConsignmentReceipt::STATUS_RECEIVED)
            ->where('consignment_receipt_lines.quantity_remaining', '>', '0')
            ->select('consignment_receipt_lines.*')
            ->with(['product:id,name_ar,sku', 'receipt:id,document_number,supplier_id,warehouse_id'])
            ->orderBy('consignment_receipts.id')
            ->orderBy('consignment_receipt_lines.sort_order')
            ->get()
            ->map(fn (ConsignmentReceiptLine $line): array => [
                'id' => $line->getKey(),
                'product_name' => $line->product->name_ar,
                'sku' => $line->product->sku,
                'agreed_unit_cost' => (string) $line->agreed_unit_cost,
                'receipt_number' => $line->receipt->document_number,
                'supplier_id' => (int) $line->receipt->supplier_id,
                'warehouse_id' => (int) $line->receipt->warehouse_id,
                'quantity_remaining' => (string) $line->quantity_remaining,
            ])
            ->all();

        return Inertia::render('Business/Consignment/CreateReturn', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'suppliers' => Supplier::query()->where('business_id', $businessModel->getKey())->orderBy('name')->get(['id', 'name'])->map(fn (Supplier $supplier): array => [
                'id' => (int) $supplier->getKey(),
                'name' => $supplier->name,
            ])->all(),
            'warehouses' => Warehouse::query()->where('business_id', $businessModel->getKey())->where('warehouse_type', Warehouse::TYPE_CONSIGNMENT)->orderBy('name')->get(['id', 'name', 'supplier_id'])->map(fn (Warehouse $warehouse): array => [
                'id' => (int) $warehouse->getKey(),
                'name' => $warehouse->name,
                'supplier_id' => $warehouse->supplier_id !== null ? (int) $warehouse->supplier_id : null,
            ])->all(),
            'lots' => $lots,
        ]);
    }

    public function storeReturn(int $business, StoreConsignmentReturnRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('createReturn', [ConsignmentReturn::class, $businessModel]);

        $consignmentReturn = app(CreateConsignmentReturnAction::class)($businessModel, $request->validated(), $this->user());

        return redirect()
            ->route('businesses.consignment.returns.show', ['business' => $businessModel->getKey(), 'return' => $consignmentReturn->getKey()]);
    }

    public function showReturn(int $business, int $consignmentReturn): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $returnModel = $this->returnInBusiness($businessModel->getKey(), $consignmentReturn);
        Gate::authorize('view', [ConsignmentReturn::class, $businessModel, $returnModel]);

        return Inertia::render('Business/Consignment/ShowReturn', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'attribution' => AttributionPresenter::for($returnModel, $businessModel),
            'return' => [
                'id' => $returnModel->getKey(),
                'document_number' => $returnModel->document_number,
                'supplier_name' => $returnModel->supplier->name,
                'warehouse_name' => $returnModel->warehouse->name,
                'status' => $returnModel->status,
                'reason' => $returnModel->reason,
                'created_at' => $returnModel->created_at->toDateString(),
                'total_value' => $this->totalValue($returnModel->lines->map(
                    fn ($line): array => [(string) $line->quantity, (string) $line->lot->agreed_unit_cost],
                )->all()),
                'lines' => $returnModel->lines->map(fn ($line): array => [
                    'id' => $line->getKey(),
                    'product_name' => $line->lot->product->name_ar,
                    'sku' => $line->lot->product->sku,
                    'quantity' => (string) $line->quantity,
                    'agreed_unit_cost' => (string) $line->lot->agreed_unit_cost,
                    'line_total' => $this->totalValue([[(string) $line->quantity, (string) $line->lot->agreed_unit_cost]]),
                ])->all(),
            ],
        ]);
    }

    public function postReturn(int $business, int $consignmentReturn): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $returnModel = $this->returnInBusiness($businessModel->getKey(), $consignmentReturn);
        Gate::authorize('postReturn', [ConsignmentReturn::class, $businessModel, $returnModel]);

        app(PostConsignmentReturnAction::class)($businessModel, $returnModel, $this->user());

        return redirect()
            ->route('businesses.consignment.returns.show', ['business' => $businessModel->getKey(), 'return' => $returnModel->getKey()]);
    }

    /**
     * Printable consignment receipt for the
     * consignor (the purchase-order print
     * pattern: a standalone Blade view).
     */
    public function printReceipt(int $business, int $receipt): View
    {
        $businessModel = $this->accessibleBusiness($business);
        $receiptModel = $this->receiptInBusiness($businessModel->getKey(), $receipt);
        Gate::authorize('view', [ConsignmentReceipt::class, $businessModel, $receiptModel]);

        $receiptModel->load(['supplier:id,name', 'warehouse:id,name', 'lines.product:id,name_ar,sku']);

        return view('consignment.receipt-print', [
            'business' => $businessModel,
            'receipt' => $receiptModel,
            'totalValue' => $this->totalValue($receiptModel->lines->map(
                fn (ConsignmentReceiptLine $line): array => [(string) $line->quantity, (string) $line->agreed_unit_cost],
            )->all()),
        ]);
    }

    /** Printable consignment return for the consignor. */
    public function printReturn(int $business, int $consignmentReturn): View
    {
        $businessModel = $this->accessibleBusiness($business);
        $returnModel = $this->returnInBusiness($businessModel->getKey(), $consignmentReturn);
        Gate::authorize('view', [ConsignmentReturn::class, $businessModel, $returnModel]);

        $returnModel->load(['supplier:id,name', 'warehouse:id,name', 'lines.lot.product:id,name_ar,sku']);

        return view('consignment.return-print', [
            'business' => $businessModel,
            'return' => $returnModel,
            'totalValue' => $this->totalValue($returnModel->lines->map(
                fn ($line): array => [(string) $line->quantity, (string) $line->lot->agreed_unit_cost],
            )->all()),
        ]);
    }

    /**
     * Sum of quantity × agreed unit cost
     * pairs at 4dp — the memo value of the
     * consignment stock, never a payable.
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    private function totalValue(array $pairs): string
    {
        $total = BigDecimal::zero();

        foreach ($pairs as [$quantity, $unitCost]) {
            $total = $total->plus(BigDecimal::of($quantity)->multipliedBy(BigDecimal::of($unitCost)));
        }

        return (string) $total->toScale(4, RoundingMode::HalfUp);
    }

    private function receiptInBusiness(int $businessId, int $receiptId): ConsignmentReceipt
    {
        $receipt = ConsignmentReceipt::query()->where('business_id', $businessId)->find($receiptId);

        if ($receipt === null) {
            abort(404);
        }

        return $receipt;
    }

    private function returnInBusiness(int $businessId, int $returnId): ConsignmentReturn
    {
        $consignmentReturn = ConsignmentReturn::query()->where('business_id', $businessId)->find($returnId);

        if ($consignmentReturn === null) {
            abort(404);
        }

        return $consignmentReturn;
    }
}

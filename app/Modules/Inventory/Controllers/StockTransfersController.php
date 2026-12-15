<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Actions\ApproveStockTransferAction;
use App\Modules\Inventory\Actions\CancelStockTransferAction;
use App\Modules\Inventory\Actions\CreateStockTransferAction;
use App\Modules\Inventory\Actions\DispatchStockTransferAction;
use App\Modules\Inventory\Actions\ReceiveStockTransferAction;
use App\Modules\Inventory\Actions\ReverseStockTransferAction;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\ReceiveStockTransferRequest;
use App\Modules\Inventory\Requests\StoreStockTransferRequest;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock transfers (F6.5): the list, the
 * create form, the show page, and the
 * workflow (approve / dispatch / receive /
 * cancel / reverse).
 */
final class StockTransfersController
{
    use ResolvesBusiness;

    public function index(Request $request, int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $transfers = StockTransfer::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('warehouse_id'), fn ($query, $warehouseId) => $query->where(fn ($inner) => $inner
                ->where('from_warehouse_id', $warehouseId)
                ->orWhere('to_warehouse_id', $warehouseId)))
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('transfer_number', 'like', '%'.$search.'%')
                ->orWhereHas('fromWarehouse', fn ($warehouse) => $warehouse->where('name', 'like', '%'.$search.'%'))
                ->orWhereHas('toWarehouse', fn ($warehouse) => $warehouse->where('name', 'like', '%'.$search.'%'))))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->with(['fromWarehouse:id,name', 'toWarehouse:id,name', 'lines:id,stock_transfer_id,quantity,unit_cost'])
            ->withCount('lines')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(function (StockTransfer $transfer): array {
                $totalQuantity = BigDecimal::zero();
                $totalValue = BigDecimal::zero();
                foreach ($transfer->lines as $line) {
                    $totalQuantity = $totalQuantity->plus(BigDecimal::of($line->quantity));
                    $totalValue = $totalValue->plus(
                        BigDecimal::of($line->quantity)->multipliedBy(BigDecimal::of($line->unit_cost)),
                    );
                }

                return [
                    'id' => $transfer->getKey(),
                    'transfer_number' => $transfer->transfer_number,
                    'status' => $transfer->status,
                    'from_warehouse' => $transfer->fromWarehouse !== null ? [
                        'id' => $transfer->fromWarehouse->getKey(),
                        'name' => $transfer->fromWarehouse->name,
                    ] : null,
                    'to_warehouse' => $transfer->toWarehouse !== null ? [
                        'id' => $transfer->toWarehouse->getKey(),
                        'name' => $transfer->toWarehouse->name,
                    ] : null,
                    'lines_count' => $transfer->lines_count,
                    'total_quantity' => (string) $totalQuantity->toScale(3, RoundingMode::HalfUp),
                    'total_value' => (string) $totalValue->toScale(4, RoundingMode::HalfUp),
                    'created_at' => $transfer->created_at?->toDateString(),
                ];
            });

        return Inertia::render('Business/Inventory/Transfers', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'transfers' => $transfers,
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'statuses' => StockTransfer::STATUSES,
            'filters' => [
                'search' => $request->query('search'),
                'status' => $request->query('status'),
                'warehouse_id' => $request->query('warehouse_id'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
            ],
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        return Inertia::render('Business/Inventory/TransferCreate', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
        ]);
    }

    public function store(StoreStockTransferRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $transfer = app(CreateStockTransferAction::class)($businessModel, $request->validated(), $request->user());

        return redirect()->route('businesses.inventory.transfers.show', [
            'business' => $businessModel->getKey(),
            'transfer' => $transfer->getKey(),
        ]);
    }

    public function show(int $business, int $transfer): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $transferModel = StockTransfer::query()
            ->where('business_id', $businessModel->getKey())
            ->with([
                'fromWarehouse:id,name',
                'toWarehouse:id,name',
                'quarantineWarehouse:id,name',
                'lines.product:id,name_ar,sku',
                'lines.product.productUnits' => fn ($query) => $query->where('unit_role', 'base'),
                'lines.product.productUnits.unit:id,name_ar,symbol',
                'lines.variant:id,name,sku',
            ])
            ->findOrFail($transfer);

        $totalQuantity = BigDecimal::zero();
        $totalValue = BigDecimal::zero();
        foreach ($transferModel->lines as $line) {
            $totalQuantity = $totalQuantity->plus(BigDecimal::of($line->quantity));
            $totalValue = $totalValue->plus(
                BigDecimal::of($line->quantity)->multipliedBy(BigDecimal::of($line->unit_cost)),
            );
        }

        return Inertia::render('Business/Inventory/TransferShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'transfer' => [
                'id' => $transferModel->getKey(),
                'transfer_number' => $transferModel->transfer_number,
                'status' => $transferModel->status,
                'in_transit' => $transferModel->in_transit,
                'from_warehouse' => $transferModel->fromWarehouse !== null ? [
                    'id' => $transferModel->fromWarehouse->getKey(),
                    'name' => $transferModel->fromWarehouse->name,
                ] : null,
                'to_warehouse' => $transferModel->toWarehouse !== null ? [
                    'id' => $transferModel->toWarehouse->getKey(),
                    'name' => $transferModel->toWarehouse->name,
                ] : null,
                'quarantine_warehouse' => $transferModel->quarantineWarehouse !== null ? [
                    'id' => $transferModel->quarantineWarehouse->getKey(),
                    'name' => $transferModel->quarantineWarehouse->name,
                ] : null,
                'notes' => $transferModel->notes,
                'created_at' => $transferModel->created_at?->toDateString(),
                'total_quantity' => (string) $totalQuantity->toScale(3, RoundingMode::HalfUp),
                'total_value' => (string) $totalValue->toScale(4, RoundingMode::HalfUp),
                'lines' => $transferModel->lines->map(fn ($line): array => [
                    'id' => $line->getKey(),
                    'product_id' => $line->product_id,
                    'product' => $line->product !== null ? [
                        'id' => $line->product->getKey(),
                        'name_ar' => $line->product->name_ar,
                        'sku' => $line->product->sku,
                        'unit' => $line->product->productUnits->first()?->unit?->name_ar,
                    ] : null,
                    'variant' => $line->variant !== null ? [
                        'id' => $line->variant->getKey(),
                        'name' => $line->variant->name,
                    ] : null,
                    'quantity' => (string) $line->quantity,
                    'received_quantity' => (string) $line->received_quantity,
                    'damaged_quantity' => (string) $line->damaged_quantity,
                    'quarantined_quantity' => (string) $line->quarantined_quantity,
                    'unit_cost' => (string) $line->unit_cost,
                ])->all(),
            ],
        ]);
    }

    public function approve(Request $request, int $business, int $transfer): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $transferModel = $this->transferFor($businessModel, $transfer);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(ApproveStockTransferAction::class)($transferModel, $request->user());

        return redirect()->route('businesses.inventory.transfers.show', [
            'business' => $business,
            'transfer' => $transferModel->getKey(),
        ]);
    }

    public function dispatch(Request $request, int $business, int $transfer): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $transferModel = $this->transferFor($businessModel, $transfer);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(DispatchStockTransferAction::class)($transferModel, $request->user());

        return redirect()->route('businesses.inventory.transfers.show', [
            'business' => $business,
            'transfer' => $transferModel->getKey(),
        ]);
    }

    public function receive(ReceiveStockTransferRequest $request, int $business, int $transfer): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $transferModel = $this->transferFor($businessModel, $transfer);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(ReceiveStockTransferAction::class)($transferModel, $request->validated()['receipts'], $request->user());

        return redirect()->route('businesses.inventory.transfers.show', [
            'business' => $business,
            'transfer' => $transferModel->getKey(),
        ]);
    }

    public function cancel(Request $request, int $business, int $transfer): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $transferModel = $this->transferFor($businessModel, $transfer);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(CancelStockTransferAction::class)($transferModel, $request->user());

        return redirect()->route('businesses.inventory.transfers.index', [
            'business' => $business,
        ]);
    }

    public function reverse(Request $request, int $business, int $transfer): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $transferModel = $this->transferFor($businessModel, $transfer);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $reversal = app(ReverseStockTransferAction::class)($transferModel, $request->user());

        return redirect()->route('businesses.inventory.transfers.show', [
            'business' => $business,
            'transfer' => $reversal->getKey(),
        ]);
    }

    private function transferFor(Business $business, int $transfer): StockTransfer
    {
        return StockTransfer::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($transfer);
    }
}

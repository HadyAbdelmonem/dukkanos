<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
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

    public function index(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $transfers = StockTransfer::query()
            ->where('business_id', $businessModel->getKey())
            ->orderByDesc('id')
            ->paginate(15);

        return Inertia::render('Business/Inventory/Transfers', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'transfers' => $transfers,
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        return Inertia::render('Business/Inventory/TransferCreate', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            // Active products for the picker: the form used
            // to take a raw product id typed by hand, which
            // no one can know by heart.
            'products' => Product::query()
                ->where('business_id', $businessModel->getKey())
                ->where('status', Product::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->all(),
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
            ->with('lines')
            ->findOrFail($transfer);

        return Inertia::render('Business/Inventory/TransferShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'transfer' => $transferModel,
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

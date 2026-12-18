<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Inventory\Actions\ApproveStockAdjustmentAction;
use App\Modules\Inventory\Actions\CreateStockAdjustmentAction;
use App\Modules\Inventory\Actions\ReverseStockAdjustmentAction;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\StoreStockAdjustmentRequest;
use App\Modules\Inventory\Support\StockAdjustmentReason;
use App\Shared\Attribution\AttributionPresenter;
use App\Shared\Dates\BusinessTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock adjustments (F6.4): the list, the
 * create form, and the approval.
 */
final class StockAdjustmentsController
{
    use ResolvesBusiness;

    public function index(Request $request, int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $adjustments = StockAdjustment::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('warehouse_id'), fn ($query, $warehouseId) => $query->where('warehouse_id', $warehouseId))
            ->when($request->query('search'), fn ($query, $search) => $query->whereHas(
                'product',
                fn ($product) => $product
                    ->where('name_ar', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%'),
            ))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->with(['product:id,name_ar,sku', 'warehouse:id,name', 'variant:id,name,sku'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (StockAdjustment $adjustment): array => [
                'id' => $adjustment->getKey(),
                'product' => $adjustment->product !== null ? [
                    'id' => $adjustment->product->getKey(),
                    'name_ar' => $adjustment->product->name_ar,
                    'sku' => $adjustment->product->sku,
                ] : null,
                'variant' => $adjustment->variant !== null ? [
                    'id' => $adjustment->variant->getKey(),
                    'name' => $adjustment->variant->name,
                ] : null,
                'warehouse' => $adjustment->warehouse !== null ? [
                    'id' => $adjustment->warehouse->getKey(),
                    'name' => $adjustment->warehouse->name,
                ] : null,
                'quantity' => (string) $adjustment->quantity,
                'unit_cost' => (string) $adjustment->unit_cost,
                'value' => (string) $adjustment->value,
                'reason' => $adjustment->reason,
                'status' => $adjustment->status,
                'created_at' => BusinessTime::wallDate($adjustment->created_at),
                'reversed_at' => $adjustment->reversed_at?->toDateTimeString(),
                'reversal_reason' => $adjustment->reversal_reason,
                'attribution' => AttributionPresenter::for($adjustment, $businessModel),
            ]);

        return Inertia::render('Business/Inventory/Adjustments', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'adjustments' => $adjustments,
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'statuses' => StockAdjustment::STATUSES,
            'filters' => [
                'search' => $request->query('search'),
                'status' => $request->query('status'),
                'warehouse_id' => $request->query('warehouse_id'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
            ],
            'canManage' => Gate::allows('manageStock', [Warehouse::class, $businessModel]),
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        return Inertia::render('Business/Inventory/AdjustmentCreate', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'reasons' => StockAdjustmentReason::REASONS,
        ]);
    }

    public function store(StoreStockAdjustmentRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(CreateStockAdjustmentAction::class)($businessModel, $request->validated(), $request->user());

        return redirect()->route('businesses.inventory.adjustments.index', [
            'business' => $businessModel->getKey(),
        ]);
    }

    public function approve(Request $request, int $business, int $adjustment): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $adjustmentModel = StockAdjustment::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($adjustment);

        app(ApproveStockAdjustmentAction::class)($adjustmentModel, $request->user());

        return redirect()->route('businesses.inventory.adjustments.index', [
            'business' => $businessModel->getKey(),
        ]);
    }

    public function reverse(Request $request, int $business, int $adjustment): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $adjustmentModel = StockAdjustment::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($adjustment);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'reason.required' => __('stock.reversal_reason_required'),
            'reason.max' => __('stock.reversal_reason_too_long'),
        ], [
            'reason' => __('stock.reversal_reason'),
        ]);

        app(ReverseStockAdjustmentAction::class)(
            $adjustmentModel,
            ['reason' => (string) $validated['reason']],
            $request->user(),
        );

        return redirect()->route('businesses.inventory.adjustments.index', [
            'business' => $businessModel->getKey(),
        ])->with('success', __('stock.adjustment_reversed'));
    }
}

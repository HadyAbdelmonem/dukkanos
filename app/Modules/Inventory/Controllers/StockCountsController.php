<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use App\Modules\Inventory\Actions\ApplyStockCountAction;
use App\Modules\Inventory\Actions\CountStockCountAction;
use App\Modules\Inventory\Actions\CreateStockCountAction;
use App\Modules\Inventory\Actions\ReviewStockCountAction;
use App\Modules\Inventory\Actions\SnapshotStockCountAction;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\CountStockCountRequest;
use App\Modules\Inventory\Requests\StoreStockCountRequest;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock counts (F6.6): the list, the
 * create form, the show page, and the
 * workflow (snapshot / count / review /
 * apply).
 */
final class StockCountsController
{
    use ResolvesBusiness;

    public function index(Request $request, int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $counts = StockCount::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('warehouse_id'), fn ($query, $warehouseId) => $query->where('warehouse_id', $warehouseId))
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('count_number', 'like', '%'.$search.'%')
                ->orWhereHas('warehouse', fn ($warehouse) => $warehouse->where('name', 'like', '%'.$search.'%'))))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->with('warehouse:id,name')
            ->withCount('lines')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (StockCount $count): array => [
                'id' => $count->getKey(),
                'count_number' => $count->count_number,
                'status' => $count->status,
                'warehouse' => $count->warehouse !== null ? [
                    'id' => $count->warehouse->getKey(),
                    'name' => $count->warehouse->name,
                ] : null,
                'lines_count' => $count->lines_count,
                'created_at' => $count->created_at?->toDateString(),
            ]);

        return Inertia::render('Business/Inventory/Counts', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'counts' => $counts,
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'statuses' => StockCount::STATUSES,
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

        return Inertia::render('Business/Inventory/CountCreate', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            // Optional count scope (Batch C): one category only.
            'categories' => Category::query()
                ->where('business_id', $businessModel->getKey())
                ->where('status', Category::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar'])
                ->all(),
        ]);
    }

    public function store(StoreStockCountRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $count = app(CreateStockCountAction::class)($businessModel, $request->validated(), $request->user());

        return redirect()->route('businesses.inventory.counts.show', [
            'business' => $businessModel->getKey(),
            'count' => $count->getKey(),
        ]);
    }

    public function show(int $business, int $count): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $countModel = StockCount::query()
            ->where('business_id', $businessModel->getKey())
            ->with([
                'warehouse:id,name',
                'lines.product:id,name_ar,sku',
                'lines.product.productUnits' => fn ($query) => $query->where('unit_role', 'base'),
                'lines.product.productUnits.unit:id,name_ar,symbol',
                'lines.variant:id,name,sku',
            ])
            ->findOrFail($count);

        $varianceTotal = BigDecimal::zero();
        foreach ($countModel->lines as $line) {
            $varianceTotal = $varianceTotal->plus(BigDecimal::of($line->variance));
        }

        return Inertia::render('Business/Inventory/CountShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'count' => [
                'id' => $countModel->getKey(),
                'count_number' => $countModel->count_number,
                'status' => $countModel->status,
                'warehouse' => $countModel->warehouse !== null ? [
                    'id' => $countModel->warehouse->getKey(),
                    'name' => $countModel->warehouse->name,
                ] : null,
                'notes' => $countModel->notes,
                'created_at' => $countModel->created_at?->toDateString(),
                'variance_total' => (string) $varianceTotal->toScale(3, RoundingMode::HalfUp),
                'lines' => $countModel->lines->map(fn ($line): array => [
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
                    'snapshot_quantity' => (string) $line->snapshot_quantity,
                    'counted_quantity' => $line->counted_quantity !== null ? (string) $line->counted_quantity : null,
                    'variance' => (string) $line->variance,
                ])->all(),
            ],
        ]);
    }

    public function snapshot(Request $request, int $business, int $count): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $countModel = $this->countFor($businessModel, $count);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(SnapshotStockCountAction::class)($countModel, [], $request->user());

        return redirect()->route('businesses.inventory.counts.show', [
            'business' => $businessModel->getKey(),
            'count' => $countModel->getKey(),
        ]);
    }

    public function count(CountStockCountRequest $request, int $business, int $count): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $countModel = $this->countFor($businessModel, $count);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(CountStockCountAction::class)($countModel, $request->validated()['counts'], $request->user());

        return redirect()->route('businesses.inventory.counts.show', [
            'business' => $businessModel->getKey(),
            'count' => $countModel->getKey(),
        ]);
    }

    public function review(Request $request, int $business, int $count): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $countModel = $this->countFor($businessModel, $count);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(ReviewStockCountAction::class)($countModel, $request->user());

        return redirect()->route('businesses.inventory.counts.show', [
            'business' => $businessModel->getKey(),
            'count' => $countModel->getKey(),
        ]);
    }

    public function apply(Request $request, int $business, int $count): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $countModel = $this->countFor($businessModel, $count);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(ApplyStockCountAction::class)($countModel, $request->user());

        return redirect()->route('businesses.inventory.counts.show', [
            'business' => $businessModel->getKey(),
            'count' => $countModel->getKey(),
        ]);
    }

    private function countFor(Business $business, int $count): StockCount
    {
        return StockCount::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($count);
    }
}

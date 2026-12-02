<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Actions\ApplyStockCountAction;
use App\Modules\Inventory\Actions\CountStockCountAction;
use App\Modules\Inventory\Actions\CreateStockCountAction;
use App\Modules\Inventory\Actions\ReviewStockCountAction;
use App\Modules\Inventory\Actions\SnapshotStockCountAction;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\CountStockCountRequest;
use App\Modules\Inventory\Requests\StoreStockCountRequest;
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

    public function index(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $counts = StockCount::query()
            ->where('business_id', $businessModel->getKey())
            ->orderByDesc('id')
            ->paginate(15);

        return Inertia::render('Business/Inventory/Counts', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'counts' => $counts,
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        return Inertia::render('Business/Inventory/CountCreate', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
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
            ->with('lines')
            ->findOrFail($count);

        return Inertia::render('Business/Inventory/CountShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'count' => $countModel,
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

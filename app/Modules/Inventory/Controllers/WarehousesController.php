<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Actions\CreateWarehouseAction;
use App\Modules\Inventory\Actions\SeedFirstWarehouseAction;
use App\Modules\Inventory\Actions\SetWarehouseStatusAction;
use App\Modules\Inventory\Actions\UpdateWarehouseAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\StoreWarehouseRequest;
use App\Modules\Inventory\Requests\UpdateWarehouseRequest;
use App\Modules\Parties\Models\Supplier;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Warehouse master data (F6.1): list,
 * create, edit, show, archive/reactivate.
 * The list is filtered per-record — a user
 * sees only the warehouses their scope
 * allows.
 */
final class WarehousesController
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [Warehouse::class, $businessModel]);

        // The first warehouse is seeded from the wizard's name
        // when the business has none yet (F6.1, E3.15).
        app(SeedFirstWarehouseAction::class)($businessModel, $this->user());

        $warehouses = Warehouse::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('q'), fn ($query, $q) => $query->where('name', 'like', '%'.trim((string) $q).'%'))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('branch_id'), fn ($query, $branchId) => $query->where('branch_id', $branchId))
            ->with('branch:id,name_ar')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        $warehouses->setCollection(
            $warehouses->getCollection()->filter(
                fn (Warehouse $warehouse): bool => Gate::allows('view', $warehouse),
            )->values(),
        );

        return Inertia::render('Business/Warehouses/Index', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $warehouses->through(fn (Warehouse $warehouse) => [
                'id' => $warehouse->getKey(),
                'name' => $warehouse->name,
                'branch_id' => $warehouse->branch_id,
                'branch_name' => $warehouse->branch?->name_ar,
                'warehouse_type' => $warehouse->warehouse_type,
                'status' => $warehouse->status,
            ]),
            'branches' => $businessModel->branches()->orderBy('id')->get(['id', 'name_ar'])->all(),
            'filters' => [
                'q' => $request->query('q'),
                'status' => $request->query('status'),
                'branch_id' => $request->query('branch_id'),
            ],
            'canManage' => Gate::allows('create', [Warehouse::class, $businessModel]),
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [Warehouse::class, $businessModel]);

        return Inertia::render('Business/Warehouses/Create', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'canCreateBranch' => Gate::allows('createBranch', $businessModel),
            'branches' => $businessModel->branches()->orderBy('id')->get(['id', 'name_ar'])->all(),
            // Consignment warehouses name their supplier (Batch C).
            'suppliers' => $this->suppliers($businessModel),
        ]);
    }

    public function store(StoreWarehouseRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [Warehouse::class, $businessModel]);

        $warehouse = app(CreateWarehouseAction::class)($businessModel, $request->validated(), $request->user());

        return redirect()->route('businesses.warehouses.show', [
            'business' => $businessModel->getKey(),
            'warehouse' => $warehouse->getKey(),
        ]);
    }

    public function show(int $business, int $warehouse): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $warehouseModel = $this->warehouseFor($businessModel, $warehouse);

        Gate::authorize('view', $warehouseModel);

        $balances = StockBalance::query()
            ->where('business_id', $businessModel->getKey())
            ->where('warehouse_id', $warehouseModel->getKey());

        $stockValue = BigDecimal::zero();
        foreach ((clone $balances)->get(['on_hand', 'average_cost']) as $balance) {
            $stockValue = $stockValue->plus(
                BigDecimal::of($balance->on_hand)->multipliedBy(BigDecimal::of($balance->average_cost)),
            );
        }

        $lastMovement = StockMovement::query()
            ->where('business_id', $businessModel->getKey())
            ->where('warehouse_id', $warehouseModel->getKey())
            ->max('created_at');

        return Inertia::render('Business/Warehouses/Show', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouse' => $this->warehouseData($warehouseModel),
            'summary' => [
                'product_count' => (clone $balances)->distinct()->count('product_id'),
                'stock_value' => (string) $stockValue->toScale(4, RoundingMode::HalfUp),
                'last_movement_at' => $lastMovement !== null ? (string) $lastMovement : null,
            ],
            'canManage' => Gate::allows('update', $warehouseModel),
            'canViewStock' => Gate::allows('viewStock', $warehouseModel),
            'canManageStock' => Gate::allows('manageStock', [Warehouse::class, $businessModel]),
        ]);
    }

    public function edit(int $business, int $warehouse): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $warehouseModel = $this->warehouseFor($businessModel, $warehouse);

        Gate::authorize('update', $warehouseModel);

        return Inertia::render('Business/Warehouses/Edit', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouse' => $this->warehouseData($warehouseModel),
            'suppliers' => $this->suppliers($businessModel),
        ]);
    }

    public function update(UpdateWarehouseRequest $request, int $business, int $warehouse): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $warehouseModel = $this->warehouseFor($businessModel, $warehouse);

        Gate::authorize('update', $warehouseModel);

        app(UpdateWarehouseAction::class)($businessModel, $warehouseModel, $request->validated(), $request->user());

        return redirect()->route('businesses.warehouses.show', [
            'business' => $businessModel->getKey(),
            'warehouse' => $warehouseModel->getKey(),
        ]);
    }

    public function setStatus(Request $request, int $business, int $warehouse): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $warehouseModel = $this->warehouseFor($businessModel, $warehouse);

        Gate::authorize('setStatus', $warehouseModel);

        $data = $request->validate([
            'status' => ['required', 'string', 'in:active,archived'],
        ]);

        app(SetWarehouseStatusAction::class)($businessModel, $warehouseModel, $data['status'], $request->user());

        return redirect()->route('businesses.warehouses.show', [
            'business' => $businessModel->getKey(),
            'warehouse' => $warehouseModel->getKey(),
        ]);
    }

    /** @return array<int, array{id: int, name: string}> */
    private function suppliers(Business $business): array
    {
        return Supplier::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Supplier $supplier): array => [
                'id' => (int) $supplier->getKey(),
                'name' => $supplier->name,
            ])
            ->all();
    }

    private function warehouseFor(Business $business, int $warehouse): Warehouse
    {
        return Warehouse::query()->where('business_id', $business->getKey())->findOrFail($warehouse);
    }

    /** @return array<string, mixed> */
    private function warehouseData(Warehouse $warehouse): array
    {
        return [
            'id' => $warehouse->getKey(),
            'name' => $warehouse->name,
            'branch_id' => $warehouse->branch_id,
            'branch_name' => $warehouse->branch?->name_ar,
            'warehouse_type' => $warehouse->warehouse_type,
            'supplier_id' => $warehouse->supplier_id,
            'supplier_name' => $warehouse->supplier?->name,
            'status' => $warehouse->status,
        ];
    }
}

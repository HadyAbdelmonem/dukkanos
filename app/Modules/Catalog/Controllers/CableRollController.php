<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Actions\ChangeCableRollStatusAction;
use App\Modules\Catalog\Actions\CreateCableRollAction;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Requests\ChangeCableRollStatusRequest;
use App\Modules\Catalog\Requests\CreateCableRollRequest;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cable rolls (F3.12): list (filter by product /
 * status), create, detail with the immutable event
 * history, and guarded status transitions. There is
 * no update or delete endpoint — a roll's cost and
 * history are immutable, and only the cut workflow
 * (F6.12) changes the remaining length.
 */
final class CableRollController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [CableRoll::class, $business]);

        $rolls = CableRoll::query()
            ->where('business_id', $business->getKey())
            ->when($request->query('product_id'), fn ($query, $id) => $query->where('product_id', $id))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('q'), function ($query, $q): void {
                $term = '%'.trim((string) $q).'%';
                $query->where(fn ($inner) => $inner
                    ->where('roll_code', 'like', $term)
                    ->orWhere('barcode', 'like', $term));
            })
            ->with('product:id,name_ar,sku')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Catalog/CableRolls/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'rolls' => $rolls->through(fn (CableRoll $roll) => [
                'id' => $roll->getKey(),
                'roll_code' => $roll->roll_code,
                'barcode' => $roll->barcode,
                'product_name' => $roll->product->name_ar,
                'product_sku' => $roll->product->sku,
                'original_length_m' => $roll->original_length_m,
                'remaining_length_m' => $roll->remaining_length_m,
                'cost_per_meter' => $roll->cost_per_meter,
                'status' => $roll->status,
            ]),
            'products' => Product::query()
                ->where('business_id', $business->getKey())
                ->where('status', Product::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->map(fn (Product $product) => [
                    'id' => $product->getKey(),
                    'name_ar' => $product->name_ar,
                    'sku' => $product->sku,
                ])->all(),
            'statuses' => CableRoll::STATUSES,
            'filters' => [
                'product_id' => $request->query('product_id'),
                'status' => $request->query('status'),
                'q' => $request->query('q'),
            ],
        ]);
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [CableRoll::class, $business]);

        return Inertia::render('Catalog/CableRolls/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'products' => Product::query()
                ->where('business_id', $business->getKey())
                ->where('status', Product::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->map(fn (Product $product) => [
                    'id' => $product->getKey(),
                    'name_ar' => $product->name_ar,
                    'sku' => $product->sku,
                ])->all(),
            'suppliers' => Supplier::query()
                ->where('business_id', $business->getKey())
                ->where('status', Supplier::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'warehouses' => $business->warehouses()
                ->orderBy('id')
                ->get(['id', 'name'])
                ->all(),
        ]);
    }

    public function store(int $business, CreateCableRollRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [CableRoll::class, $business]);

        $product = Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail((int) $request->validated()['product_id']);

        $roll = app(CreateCableRollAction::class)(
            $business,
            $product,
            $request->validated(),
            $request->user(),
        );

        return redirect()->route('businesses.catalog.cable_rolls.show', [$business, $roll])
            ->with('success', trans('catalog.roll_created'));
    }

    public function show(int $business, int $roll): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [CableRoll::class, $business]);

        $roll = CableRoll::query()
            ->where('business_id', $business->getKey())
            ->with(['product:id,name_ar,sku', 'events'])
            ->findOrFail($roll);

        return Inertia::render('Catalog/CableRolls/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'roll' => [
                'id' => $roll->getKey(),
                'roll_code' => $roll->roll_code,
                'barcode' => $roll->barcode,
                'product_name' => $roll->product->name_ar,
                'product_sku' => $roll->product->sku,
                'original_length_m' => $roll->original_length_m,
                'remaining_length_m' => $roll->remaining_length_m,
                'total_cost' => $roll->total_cost,
                'cost_per_meter' => $roll->cost_per_meter,
                'supplier_id' => $roll->supplier_id,
                'supplier_name' => $roll->supplier_id !== null
                    ? Supplier::query()
                        ->where('business_id', $business->getKey())
                        ->whereKey($roll->supplier_id)
                        ->value('name')
                    : null,
                'receipt_reference' => $roll->receipt_reference,
                'warehouse_id' => $roll->warehouse_id,
                'warehouse_name' => $roll->warehouse?->name,
                'status' => $roll->status,
            ],
            'events' => $roll->events->map(fn ($event) => [
                'id' => $event->getKey(),
                'type' => $event->type,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'length_m' => $event->length_m,
                'created_at' => $event->created_at->toDateTimeString(),
            ])->all(),
            'allowedTransitions' => CableRoll::TRANSITIONS[$roll->status] ?? [],
            'canChangeStatus' => Gate::allows('update', [$roll, $business]),
            'canManageStock' => $roll->warehouse_id !== null && Gate::allows('manageStock', [Warehouse::class, $business]),
            'warehouses' => $business->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
        ]);
    }

    public function changeStatus(int $business, int $roll, ChangeCableRollStatusRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $roll = CableRoll::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($roll);
        Gate::authorize('update', [$roll, $business]);

        app(ChangeCableRollStatusAction::class)(
            $roll,
            $request->validated()['status'],
            $request->user(),
        );

        return redirect()->route('businesses.catalog.cable_rolls.show', [$business, $roll])
            ->with('success', trans('catalog.roll_status_updated'));
    }
}

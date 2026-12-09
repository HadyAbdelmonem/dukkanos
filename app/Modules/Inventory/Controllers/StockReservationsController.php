<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Actions\CancelStockReservationAction;
use App\Modules\Inventory\Actions\ConsumeStockReservationAction;
use App\Modules\Inventory\Actions\CreateStockReservationAction;
use App\Modules\Inventory\Actions\ReleaseStockReservationAction;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\StoreStockReservationRequest;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock reservations (F6.8): the list,
 * the create form, the show page, and
 * the workflow (release / consume /
 * cancel).
 */
final class StockReservationsController
{
    use ResolvesBusiness;

    public function index(Request $request, int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $reservations = StockReservation::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('warehouse_id'), fn ($query, $warehouseId) => $query->where('warehouse_id', $warehouseId))
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('reservation_number', 'like', '%'.$search.'%')
                ->orWhere('source_number', 'like', '%'.$search.'%')
                ->orWhereHas('product', fn ($product) => $product
                    ->where('name_ar', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%'))))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->with(['product:id,name_ar,sku', 'warehouse:id,name', 'variant:id,name,sku'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (StockReservation $reservation): array => [
                'id' => $reservation->getKey(),
                'reservation_number' => $reservation->reservation_number,
                'status' => $reservation->status,
                'product' => $reservation->product !== null ? [
                    'id' => $reservation->product->getKey(),
                    'name_ar' => $reservation->product->name_ar,
                    'sku' => $reservation->product->sku,
                ] : null,
                'variant' => $reservation->variant !== null ? [
                    'id' => $reservation->variant->getKey(),
                    'name' => $reservation->variant->name,
                ] : null,
                'warehouse' => $reservation->warehouse !== null ? [
                    'id' => $reservation->warehouse->getKey(),
                    'name' => $reservation->warehouse->name,
                ] : null,
                'quantity' => (string) $reservation->quantity,
                'outstanding_quantity' => $reservation->outstandingQuantity(),
                'source_number' => $reservation->source_number,
                'expires_at' => $reservation->expires_at?->toDateString(),
                'created_at' => $reservation->created_at?->toDateString(),
            ]);

        return Inertia::render('Business/Inventory/Reservations', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'reservations' => $reservations,
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'statuses' => StockReservation::STATUSES,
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

        return Inertia::render('Business/Inventory/ReservationCreate', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
        ]);
    }

    public function store(StoreStockReservationRequest $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $reservation = app(CreateStockReservationAction::class)($businessModel, $request->validated(), $request->user());

        return redirect()->route('businesses.inventory.reservations.show', [
            'business' => $businessModel->getKey(),
            'reservation' => $reservation->getKey(),
        ]);
    }

    public function show(int $business, int $reservation): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $reservationModel = StockReservation::query()
            ->where('business_id', $businessModel->getKey())
            ->with([
                'product:id,name_ar,sku',
                'product.productUnits' => fn ($query) => $query->where('unit_role', 'base'),
                'product.productUnits.unit:id,name_ar,symbol',
                'warehouse:id,name',
                'variant:id,name,sku',
            ])
            ->findOrFail($reservation);

        $remaining = BigDecimal::of((string) $reservationModel->quantity)
            ->minus(BigDecimal::of((string) $reservationModel->released_quantity))
            ->minus(BigDecimal::of((string) $reservationModel->consumed_quantity));

        return Inertia::render('Business/Inventory/ReservationShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'reservation' => [
                'id' => $reservationModel->getKey(),
                'reservation_number' => $reservationModel->reservation_number,
                'status' => $reservationModel->status,
                'quantity' => (string) $reservationModel->quantity,
                'released_quantity' => (string) $reservationModel->released_quantity,
                'consumed_quantity' => (string) $reservationModel->consumed_quantity,
                'remaining_quantity' => (string) $remaining->toScale(3, RoundingMode::HalfUp),
                'product' => $reservationModel->product !== null ? [
                    'id' => $reservationModel->product->getKey(),
                    'name_ar' => $reservationModel->product->name_ar,
                    'sku' => $reservationModel->product->sku,
                    'unit' => $reservationModel->product->productUnits->first()?->unit?->name_ar,
                ] : null,
                'variant' => $reservationModel->variant !== null ? [
                    'id' => $reservationModel->variant->getKey(),
                    'name' => $reservationModel->variant->name,
                    'sku' => $reservationModel->variant->sku,
                ] : null,
                'warehouse' => $reservationModel->warehouse !== null ? [
                    'id' => $reservationModel->warehouse->getKey(),
                    'name' => $reservationModel->warehouse->name,
                ] : null,
                'source_type' => $reservationModel->source_type,
                'source_number' => $reservationModel->source_number,
                'expires_at' => $reservationModel->expires_at?->toDateTimeString(),
                'notes' => $reservationModel->notes,
                'created_at' => $reservationModel->created_at?->toDateString(),
            ],
        ]);
    }

    public function release(Request $request, int $business, int $reservation): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $reservationModel = $this->reservationFor($businessModel, $reservation);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $request->validate([
            'quantity' => ['nullable', 'numeric', 'gt:0'],
        ]);

        app(ReleaseStockReservationAction::class)($reservationModel, [
            'quantity' => $request->input('quantity'),
        ], $request->user());

        return redirect()->route('businesses.inventory.reservations.show', [
            'business' => $businessModel->getKey(),
            'reservation' => $reservationModel->getKey(),
        ]);
    }

    public function consume(Request $request, int $business, int $reservation): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $reservationModel = $this->reservationFor($businessModel, $reservation);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        app(ConsumeStockReservationAction::class)($reservationModel, [
            'quantity' => (string) $request->input('quantity'),
        ], $request->user());

        return redirect()->route('businesses.inventory.reservations.show', [
            'business' => $businessModel->getKey(),
            'reservation' => $reservationModel->getKey(),
        ]);
    }

    public function cancel(Request $request, int $business, int $reservation): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $reservationModel = $this->reservationFor($businessModel, $reservation);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(CancelStockReservationAction::class)($reservationModel, $request->user());

        return redirect()->route('businesses.inventory.reservations.show', [
            'business' => $businessModel->getKey(),
            'reservation' => $reservationModel->getKey(),
        ]);
    }

    private function reservationFor(Business $business, int $reservation): StockReservation
    {
        return StockReservation::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($reservation);
    }
}

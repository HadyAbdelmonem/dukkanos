<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Actions\CancelStockReservationAction;
use App\Modules\Inventory\Actions\ConsumeStockReservationAction;
use App\Modules\Inventory\Actions\CreateStockReservationAction;
use App\Modules\Inventory\Actions\ReleaseStockReservationAction;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\StoreStockReservationRequest;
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
            ->when($request->query('status') !== null, fn ($query) => $query->where('status', $request->query('status')))
            ->when($request->query('warehouse_id') !== null, fn ($query) => $query->where('warehouse_id', $request->query('warehouse_id')))
            ->orderByDesc('id')
            ->paginate(15);

        return Inertia::render('Business/Inventory/Reservations', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'reservations' => $reservations,
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        return Inertia::render('Business/Inventory/ReservationCreate', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'products' => Product::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('id')
                ->get(['id', 'name_ar'])
                ->all(),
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

        $reservationModel = $this->reservationFor($businessModel, $reservation);

        return Inertia::render('Business/Inventory/ReservationShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'reservation' => $reservationModel,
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

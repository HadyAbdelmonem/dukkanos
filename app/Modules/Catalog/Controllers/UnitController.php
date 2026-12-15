<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\CreateUnitAction;
use App\Modules\Catalog\Actions\DeleteUnitAction;
use App\Modules\Catalog\Actions\UpdateUnitAction;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Requests\CreateUnitRequest;
use App\Modules\Catalog\Requests\UpdateUnitRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Unit screens (F3.2). Units are always resolved through their
 * business — a foreign business or unit id 404s before any policy
 * runs.
 */
final class UnitController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Unit::class, $business]);

        $rows = Unit::query()
            ->where('business_id', $business->getKey())
            ->when($request->query('q'), function ($query, $q): void {
                $term = '%'.trim((string) $q).'%';
                $query->where(fn ($inner) => $inner
                    ->where('name_ar', 'like', $term)
                    ->orWhere('name_en', 'like', $term)
                    ->orWhere('symbol', 'like', $term));
            })
            ->withCount('productUnits')
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Catalog/Units/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'units' => $rows,
            'filters' => ['q' => $request->query('q')],
        ]);
    }

    public function store(
        int $business,
        CreateUnitRequest $request,
        CreateUnitAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('create', [Unit::class, $business]);

        $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.units.index', $business)
            ->with('success', trans('units.unit_created'));
    }

    public function edit(int $business, int $unit): Response
    {
        $business = $this->accessibleBusiness($business);
        $unit = $this->unitOf($business, $unit);

        Gate::authorize('update', $unit);

        return Inertia::render('Catalog/Units/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'unit' => [
                'id' => $unit->getKey(),
                'name_ar' => $unit->name_ar,
                'name_en' => $unit->name_en,
                'symbol' => $unit->symbol,
                'precision' => $unit->precision,
            ],
        ]);
    }

    public function update(
        int $business,
        int $unit,
        UpdateUnitRequest $request,
        UpdateUnitAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $unit = $this->unitOf($business, $unit);

        Gate::authorize('update', $unit);

        $action($unit, $request->validated(), $this->user());

        return redirect()->route('businesses.units.index', $business)
            ->with('success', trans('units.unit_updated'));
    }

    public function destroy(
        int $business,
        int $unit,
        DeleteUnitAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $unit = $this->unitOf($business, $unit);

        Gate::authorize('delete', $unit);

        $action($unit, $this->user());

        return redirect()->route('businesses.units.index', $business)
            ->with('success', trans('units.unit_deleted'));
    }

    private function unitOf(Business $business, int $id): Unit
    {
        return Unit::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }
}

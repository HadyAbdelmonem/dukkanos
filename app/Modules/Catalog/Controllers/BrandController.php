<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ArchiveBrandAction;
use App\Modules\Catalog\Actions\CreateBrandAction;
use App\Modules\Catalog\Actions\UpdateBrandAction;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Requests\CreateBrandRequest;
use App\Modules\Catalog\Requests\UpdateBrandRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Brand screens (F3.1). Brands are always resolved through their
 * business — a foreign business or brand id 404s before any policy
 * runs.
 */
final class BrandController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Brand::class, $business]);

        $rows = Brand::query()
            ->where('business_id', $business->getKey())
            ->withCount('products')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Catalog/Brands/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'brands' => $rows,
        ]);
    }

    public function store(
        int $business,
        CreateBrandRequest $request,
        CreateBrandAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('create', [Brand::class, $business]);

        $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.brands.index', $business)
            ->with('success', trans('catalog.brand_created'));
    }

    public function edit(int $business, int $brand): Response
    {
        $business = $this->accessibleBusiness($business);
        $brand = $this->brandOf($business, $brand);

        Gate::authorize('update', $brand);

        return Inertia::render('Catalog/Brands/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'brand' => [
                'id' => $brand->getKey(),
                'name' => $brand->name,
                'logo_path' => $brand->logo_path,
                'is_active' => $brand->is_active,
            ],
        ]);
    }

    public function update(
        int $business,
        int $brand,
        UpdateBrandRequest $request,
        UpdateBrandAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $brand = $this->brandOf($business, $brand);

        Gate::authorize('update', $brand);

        $action($brand, $request->validated(), $this->user());

        return redirect()->route('businesses.brands.index', $business)
            ->with('success', trans('catalog.brand_updated'));
    }

    public function archive(
        int $business,
        int $brand,
        ArchiveBrandAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $brand = $this->brandOf($business, $brand);

        Gate::authorize('archive', $brand);

        $action($brand, $this->user());

        return redirect()->route('businesses.brands.index', $business)
            ->with('success', trans('catalog.brand_archived'));
    }

    private function brandOf(Business $business, int $id): Brand
    {
        return Brand::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }
}

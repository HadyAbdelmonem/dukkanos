<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ArchivePriceListAction;
use App\Modules\Catalog\Actions\CreatePriceListAction;
use App\Modules\Catalog\Actions\UpdatePriceListAction;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Requests\CreatePriceListRequest;
use App\Modules\Catalog\Requests\UpdatePriceListRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Price-list screens (F3.3). Lists are always resolved through
 * their business — a foreign business or list id 404s before
 * any policy runs.
 */
final class PriceListController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [PriceList::class, $business]);

        $rows = PriceList::query()
            ->where('business_id', $business->getKey())
            ->withCount('prices')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Catalog/PriceLists/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'priceLists' => $rows,
        ]);
    }

    public function store(
        int $business,
        CreatePriceListRequest $request,
        CreatePriceListAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('create', [PriceList::class, $business]);

        $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.price-lists.index', $business)
            ->with('success', trans('pricing.price_list_created'));
    }

    public function edit(int $business, int $priceList): Response
    {
        $business = $this->accessibleBusiness($business);
        $list = $this->listOf($business, $priceList);

        Gate::authorize('update', $list);

        return Inertia::render('Catalog/PriceLists/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'priceList' => [
                'id' => $list->getKey(),
                'name' => $list->name,
                'status' => $list->status,
            ],
        ]);
    }

    public function update(
        int $business,
        int $priceList,
        UpdatePriceListRequest $request,
        UpdatePriceListAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $list = $this->listOf($business, $priceList);

        Gate::authorize('update', $list);

        $action($list, $request->validated(), $this->user());

        return redirect()->route('businesses.price-lists.index', $business)
            ->with('success', trans('pricing.price_list_updated'));
    }

    public function archive(
        int $business,
        int $priceList,
        ArchivePriceListAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $list = $this->listOf($business, $priceList);

        Gate::authorize('archive', $list);

        $action($list, $this->user());

        return redirect()->route('businesses.price-lists.index', $business)
            ->with('success', trans('pricing.price_list_archived'));
    }

    private function listOf(Business $business, int $id): PriceList
    {
        return PriceList::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }
}

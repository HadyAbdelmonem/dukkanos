<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\CatalogSearchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catalogue search (F3.4, ADR-009). Read-only; permission
 * `catalog.view` (all roles). The service owns the hybrid
 * query plan and the ranking.
 */
final class CatalogSearchController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly CatalogSearchService $search,
    ) {}

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Product::class, $business]);

        $query = (string) $request->query('q', '');

        $results = $query === ''
            ? null
            : $this->search->search($business, $query);

        return Inertia::render('Catalog/Search/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'query' => $query,
            'results' => $results === null ? null : $results->through(fn (Product $product): array => [
                'id' => $product->getKey(),
                'name_ar' => $product->name_ar,
                'name_en' => $product->name_en,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'status' => $product->status,
            ]),
        ]);
    }
}

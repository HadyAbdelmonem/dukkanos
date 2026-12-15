<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Support\CatalogSearchService;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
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

    /**
     * Live product lookup for pickers (Batch B: related
     * product on the product card). Same search service and
     * catalog.view gate as the search page; JSON, capped.
     */
    public function lookup(int $business, Request $request): JsonResponse
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Product::class, $business]);

        $query = trim((string) $request->query('q', ''));
        $excludeId = $request->query('exclude_id');

        if ($query === '') {
            return response()->json(['products' => []]);
        }

        $found = $this->search->search($business, $query, 15)
            ->getCollection()
            ->reject(fn (Product $product): bool => is_numeric($excludeId) && (int) $product->getKey() === (int) $excludeId)
            ->values();

        // Batch C: inventory pickers need the variant list, the
        // base unit and (for stock managers only) the balance
        // per warehouse, so a form can show current/available
        // stock and current average cost before saving. Stock
        // and cost stay hidden from plain catalog viewers.
        $found->load([
            'variants' => fn ($variants) => $variants->where('is_active', true)->orderBy('id'),
            'productUnits' => fn ($units) => $units->where('unit_role', ProductUnit::ROLE_BASE),
            'productUnits.unit:id,name_ar,symbol',
        ]);

        $balancesByProduct = collect();
        if (Gate::allows('manageStock', [Warehouse::class, $business]) && $found->isNotEmpty()) {
            $balancesByProduct = StockBalance::query()
                ->where('business_id', $business->getKey())
                ->whereIn('product_id', $found->map(fn (Product $product): int => (int) $product->getKey())->all())
                ->orderBy('warehouse_id')
                ->get()
                ->groupBy('product_id');
        }

        $products = $found
            ->map(function (Product $product) use ($balancesByProduct): array {
                $baseUnit = $product->productUnits->first()?->unit;

                return [
                    'id' => $product->getKey(),
                    'name_ar' => $product->name_ar,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'unit' => $baseUnit?->name_ar,
                    'unit_symbol' => $baseUnit?->symbol,
                    'variants' => $product->variants->map(fn ($variant): array => [
                        'id' => $variant->getKey(),
                        'name' => $variant->name,
                        'sku' => $variant->sku,
                        'barcode' => $variant->barcode,
                    ])->values()->all(),
                    'stock_by_warehouse' => ($balancesByProduct->get((int) $product->getKey()) ?? collect())
                        ->map(fn (StockBalance $balance): array => [
                            'warehouse_id' => $balance->warehouse_id,
                            'variant_id' => $balance->variant_id,
                            'on_hand' => (string) $balance->on_hand,
                            'reserved' => (string) $balance->reserved,
                            'available' => (string) BigDecimal::of((string) $balance->on_hand)
                                ->minus(BigDecimal::of((string) $balance->reserved))
                                ->toScale(3, RoundingMode::HalfUp),
                            'average_cost' => (string) $balance->average_cost,
                        ])->values()->all(),
                ];
            })
            ->all();

        return response()->json(['products' => $products]);
    }

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Product::class, $business]);

        $query = (string) $request->query('q', '');

        $results = $query === ''
            ? null
            : $this->search->search($business, $query);

        // Batch D enrichment, batched (no per-row queries):
        // category name, available stock total and the Retail
        // price for the base unit. Stock stays hidden from
        // plain catalog viewers, as in the lookup endpoint.
        $stockByProduct = [];
        $priceByProduct = [];
        if ($results !== null && $results->isNotEmpty()) {
            $ids = $results->getCollection()
                ->map(fn (Product $product): int => (int) $product->getKey())
                ->all();
            $results->getCollection()->load([
                'category:id,name_ar',
                'productUnits' => fn ($units) => $units->where('unit_role', ProductUnit::ROLE_BASE),
            ]);

            if (Gate::allows('manageStock', [Warehouse::class, $business])) {
                foreach ($ids as $id) {
                    $stockByProduct[$id] = '0.000';
                }
                $stockRows = StockBalance::query()
                    ->where('business_id', $business->getKey())
                    ->whereIn('product_id', $ids)
                    ->selectRaw('product_id, sum(on_hand - reserved) as available')
                    ->groupBy('product_id')
                    ->get();
                foreach ($stockRows as $row) {
                    $stockByProduct[(int) $row->product_id] = (string) BigDecimal::of((string) $row->getAttribute('available'))
                        ->toScale(3, RoundingMode::HalfUp);
                }
            }

            $retailList = PriceList::query()
                ->where('business_id', $business->getKey())
                ->where('name', 'Retail')
                ->first();
            if ($retailList !== null) {
                $priceRows = ProductPrice::query()
                    ->where('business_id', $business->getKey())
                    ->whereIn('product_id', $ids)
                    ->where('price_list_id', $retailList->getKey())
                    ->whereNull('variant_id')
                    ->where('min_quantity', '<=', 1)
                    ->orderByDesc('min_quantity')
                    ->get()
                    ->groupBy('product_id');
                foreach ($results->getCollection() as $product) {
                    $rows = $priceRows->get((int) $product->getKey());
                    if ($rows === null || $rows->isEmpty()) {
                        continue;
                    }
                    $baseUnitId = $product->productUnits->first()?->unit_id;
                    $chosen = $rows->first(fn (ProductPrice $row): bool => $baseUnitId !== null && $row->unit_id === $baseUnitId)
                        ?? $rows->first();
                    $priceByProduct[(int) $product->getKey()] = $chosen->price;
                }
            }
        }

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
                'category_name' => $product->category?->name_ar,
                'stock_available' => $stockByProduct[(int) $product->getKey()] ?? null,
                'price' => $priceByProduct[(int) $product->getKey()] ?? null,
            ]),
        ]);
    }
}

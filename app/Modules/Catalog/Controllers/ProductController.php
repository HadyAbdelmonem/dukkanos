<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ArchiveProductAction;
use App\Modules\Catalog\Actions\CreateProductAction;
use App\Modules\Catalog\Actions\UpdateProductAction;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\ProductRelationship;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Requests\CreateProductRequest;
use App\Modules\Catalog\Requests\UpdateProductRequest;
use App\Modules\Catalog\Support\DuplicateDetector;
use App\Modules\Catalog\Support\PriceResolver;
use App\Modules\Catalog\Support\RelatedProductsService;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierPrice;
use App\Modules\Purchasing\Services\PurchasePriceIntelligenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Product screens (F3.1). Products are always resolved through
 * their business — a foreign business or product id 404s before
 * any policy runs.
 */
final class ProductController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Product::class, $business]);

        $rows = Product::query()
            ->where('business_id', $business->getKey())
            ->with(['category:id,name_ar', 'brand:id,name'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('category_id'), fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->query('type'), fn ($q, $type) => $q->where('product_type', $type))
            ->orderBy('name_ar')
            ->paginate(15)
            ->withQueryString();

        $categories = Category::query()
            ->where('business_id', $business->getKey())
            ->active()
            ->orderBy('name_ar')
            ->get(['id', 'name_ar']);

        return Inertia::render('Catalog/Products/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'products' => $rows,
            'categories' => $categories,
            'filters' => $request->only(['status', 'category_id', 'type']),
        ]);
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('create', [Product::class, $business]);

        return Inertia::render('Catalog/Products/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'categories' => $this->categoryOptions($business),
            'brands' => $this->brandOptions($business),
        ]);
    }

    public function store(
        int $business,
        CreateProductRequest $request,
        CreateProductAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('create', [Product::class, $business]);

        $product = $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.product_created'));
    }

    public function show(int $business, int $product): Response
    {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('view', $product);

        $product->load(['category:id,name_ar', 'brand:id,name', 'variants', 'attributes', 'aliases', 'productUnits.unit:id,name_ar,symbol,precision']);

        $units = Unit::query()
            ->where('business_id', $business->getKey())
            ->ordered()
            ->get(['id', 'name_ar', 'symbol', 'precision']);

        $priceLists = PriceList::query()
            ->where('business_id', $business->getKey())
            ->where('status', PriceList::STATUS_ACTIVE)
            ->orderBy('name')
            ->get(['id', 'name']);

        $prices = ProductPrice::query()
            ->where('business_id', $business->getKey())
            ->where('product_id', $product->getKey())
            ->with(['unit:id,name_ar', 'priceList:id,name', 'variant:id,name'])
            ->orderBy('unit_id')
            ->orderBy('price_list_id')
            ->orderBy('min_quantity')
            ->get();

        // Factor-suggested defaults for unit prices that do not
        // exist yet (F3.3): base-unit price × factor, keyed
        // "{unit_id}:{price_list_id}".
        $resolver = new PriceResolver;
        $suggested = [];
        foreach ($product->productUnits as $assignment) {
            if ($assignment->isBase()) {
                continue;
            }
            foreach ($priceLists as $list) {
                $suggestion = $resolver->suggestedPrice($product, $assignment->unit_id, $list->getKey());
                if ($suggestion !== null) {
                    $suggested[$assignment->unit_id.':'.$list->getKey()] = $suggestion;
                }
            }
        }

        $images = Attachment::query()
            ->where('business_id', $business->getKey())
            ->where('attachable_type', Product::class)
            ->where('attachable_id', $product->getKey())
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'original_name', 'mime_type', 'size', 'created_at']);

        // Supplier codes (F3.5): the supplier's own code + name
        // for this product, for matching supplier invoices (F7).
        $supplierCodes = SupplierProductCode::query()
            ->where('business_id', $business->getKey())
            ->where('product_id', $product->getKey())
            ->orderBy('id')
            ->get(['id', 'supplier_id', 'supplier_code', 'supplier_name']);

        $relatedService = app(RelatedProductsService::class);
        $relations = $relatedService->forProduct($product);

        return Inertia::render('Catalog/Products/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'relationships' => $relations->map(function ($relation) use ($relatedService, $product) {
                $other = $relatedService->otherSide($relation, $product);

                return [
                    'id' => $relation->getKey(),
                    'type' => $relation->type,
                    'related_product_id' => $other->getKey(),
                    'related_product_name' => $other->name_ar,
                ];
            })->values()->all(),
            'relationshipTypes' => ProductRelationship::TYPES,
            'product' => [
                'id' => $product->getKey(),
                'name_ar' => $product->name_ar,
                'name_en' => $product->name_en,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'tax_class' => $product->tax_class,
                'product_type' => $product->product_type,
                'status' => $product->status,
                'minimum_stock' => $product->minimum_stock,
                'reorder_quantity' => $product->reorder_quantity,
                'default_supplier_id' => $product->default_supplier_id,
                'category' => $product->category !== null ? ['id' => $product->category->id, 'name_ar' => $product->category->name_ar] : null,
                'brand' => $product->brand !== null ? ['id' => $product->brand->id, 'name' => $product->brand->name] : null,
                'variants' => $product->variants->map(fn ($v) => [
                    'id' => $v->getKey(), 'name' => $v->name, 'sku' => $v->sku,
                    'barcode' => $v->barcode, 'is_active' => $v->is_active,
                ])->all(),
                'attributes' => $product->attributes->map(fn ($a) => [
                    'id' => $a->getKey(), 'attribute_name' => $a->attribute_name,
                    'attribute_type' => $a->attribute_type, 'attribute_value' => $a->attribute_value,
                    'options' => $a->options,
                ])->all(),
                'aliases' => $product->aliases->map(fn ($a) => [
                    'id' => $a->getKey(), 'alias' => $a->alias,
                ])->all(),
                'product_units' => $product->productUnits->map(fn ($u) => [
                    'id' => $u->getKey(),
                    'unit_id' => $u->unit_id,
                    'unit_name' => $u->unit->name_ar,
                    'unit_symbol' => $u->unit->symbol,
                    'unit_role' => $u->unit_role,
                    'conversion_factor' => $u->conversion_factor,
                    'barcode' => $u->barcode,
                ])->all(),
            ],
            'units' => $units->map(fn ($u) => [
                'id' => $u->getKey(), 'name_ar' => $u->name_ar,
                'symbol' => $u->symbol, 'precision' => $u->precision,
            ])->all(),
            'price_lists' => $priceLists->map(fn ($l) => [
                'id' => $l->getKey(), 'name' => $l->name,
            ])->all(),
            'prices' => $prices->map(fn ($p) => [
                'id' => $p->getKey(),
                'variant_id' => $p->variant_id,
                'variant_name' => $p->variant?->name,
                'unit_id' => $p->unit_id,
                'unit_name' => $p->unit->name_ar,
                'price_list_id' => $p->price_list_id,
                'price_list_name' => $p->priceList->name,
                'price' => $p->price,
                'minimum_price' => $p->minimum_price,
                'target_margin_percent' => $p->target_margin_percent,
                'min_quantity' => $p->min_quantity,
            ])->all(),
            'suggested_prices' => $suggested,
            'supplier_codes' => $supplierCodes->map(fn ($c) => [
                'id' => $c->getKey(),
                'supplier_id' => $c->supplier_id,
                'supplier_code' => $c->supplier_code,
                'supplier_name' => $c->supplier_name,
            ])->all(),
            'duplicate_candidates' => $this->duplicateCandidates($product),
            'supplier_prices' => $this->supplierPrices($business, $product),
            'suppliers' => Supplier::query()
                ->where('business_id', $business->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'images' => $images->map(fn ($img) => [
                'id' => $img->getKey(),
                'original_name' => $img->original_name,
                'mime_type' => $img->mime_type,
                'size' => $img->size,
                'created_at' => $img->created_at->format('Y-m-d H:i'),
            ])->all(),
        ]);
    }

    /**
     * The F7.6 "Supplier prices" tab: the
     * posted invoice history (newest
     * first, with the currency per point),
     * the four summary numbers, the
     * staff-entered quotes, the sparkline
     * points, and the substitute /
     * compatible suggestions (F3.11).
     *
     * @return array{summary: array{last_from_supplier: array{cost: string, date: string, currency: string, document_number: string}|null, last_from_any: array{cost: string, date: string, currency: string, document_number: string}|null, lowest_12m: string|null, average_cost: string|null, threshold: string}, history: list<array{cost: string, date: string, currency: string, supplier_id: int, supplier_name: string, document_number: string, base_quantity: string, invoice_id: int}>, quotes: list<array{id: int, supplier_id: int, supplier_name: string, price: string, currency: string, verified: bool, valid_from: string|null, valid_until: string|null}>, sparkline: list<array{date: string, cost: string}>, substitutes: list<array{id: int, name_ar: string, type: string}>}
     */
    private function supplierPrices(Business $business, Product $product): array
    {
        $intelligence = app(PurchasePriceIntelligenceService::class);
        $history = $intelligence->history($business, (int) $product->getKey(), null, null);
        $summary = $intelligence->summary($business, (int) $product->getKey(), null, null);

        $quotes = SupplierPrice::query()
            ->where('business_id', $business->getKey())
            ->where('product_id', $product->getKey())
            ->with('supplier:id,name')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (SupplierPrice $quote): array => [
                'id' => (int) $quote->getKey(),
                'supplier_id' => (int) $quote->supplier_id,
                'supplier_name' => $quote->supplier !== null ? $quote->supplier->name : '',
                'price' => (string) $quote->price,
                'currency' => $quote->currency,
                'verified' => (bool) $quote->verified,
                'valid_from' => $quote->valid_from !== null ? $quote->valid_from->toDateString() : null,
                'valid_until' => $quote->valid_until !== null ? $quote->valid_until->toDateString() : null,
            ])
            ->all();

        $sparkline = array_map(
            fn (array $point): array => ['date' => $point['date'], 'cost' => $point['cost']],
            array_reverse(array_filter($history, fn (array $point): bool => $point['currency'] === $business->base_currency)),
        );

        $relatedService = app(RelatedProductsService::class);
        $substitutes = $relatedService->forProduct($product)
            ->filter(fn ($relation): bool => in_array($relation->type, [ProductRelationship::TYPE_SUBSTITUTE, ProductRelationship::TYPE_COMPATIBLE], true))
            ->map(function ($relation) use ($relatedService, $product): array {
                $other = $relatedService->otherSide($relation, $product);

                return [
                    'id' => (int) $other->getKey(),
                    'name_ar' => $other->name_ar,
                    'type' => $relation->type,
                ];
            })
            ->values()
            ->all();

        return [
            'summary' => $summary,
            'history' => $history,
            'quotes' => $quotes,
            'sparkline' => $sparkline,
            'substitutes' => $substitutes,
        ];
    }

    public function edit(int $business, int $product): Response
    {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('update', $product);

        return Inertia::render('Catalog/Products/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'product' => [
                'id' => $product->getKey(),
                'name_ar' => $product->name_ar,
                'name_en' => $product->name_en,
                'category_id' => $product->category_id,
                'brand_id' => $product->brand_id,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'scale_item_code' => $product->scale_item_code,
                'tax_class' => $product->tax_class,
                'product_type' => $product->product_type,
                'minimum_stock' => $product->minimum_stock,
                'reorder_quantity' => $product->reorder_quantity,
                'default_supplier_id' => $product->default_supplier_id,
            ],
            'categories' => $this->categoryOptions($business),
            'brands' => $this->brandOptions($business),
        ]);
    }

    public function update(
        int $business,
        int $product,
        UpdateProductRequest $request,
        UpdateProductAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('update', $product);

        $action($product, $request->validated(), $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('catalog.product_updated'));
    }

    public function archive(
        int $business,
        int $product,
        ArchiveProductAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('archive', $product);

        $action($product, $this->user());

        return redirect()->route('businesses.products.index', $business)
            ->with('success', trans('catalog.product_archived'));
    }

    private function productOf(Business $business, int $id): Product
    {
        return Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }

    /** @return array<int, array{id: int, name_ar: string}> */
    private function categoryOptions(Business $business): array
    {
        return Category::query()
            ->where('business_id', $business->getKey())
            ->active()
            ->orderBy('name_ar')
            ->get(['id', 'name_ar'])
            ->map(fn ($c) => ['id' => $c->id, 'name_ar' => $c->name_ar])
            ->all();
    }

    /**
     * Possible duplicates of the product, for the merge UI
     * (F3.6).
     *
     * @return array<int, array{id: int, name_ar: string, sku: string, barcode: string|null, matched_on: array<int, string>}>
     */
    private function duplicateCandidates(Product $product): array
    {
        $detector = new DuplicateDetector;

        return $detector->candidatesFor($product)->map(
            fn (Product $candidate) => [
                'id' => $candidate->getKey(),
                'name_ar' => $candidate->name_ar,
                'sku' => $candidate->sku,
                'barcode' => $candidate->barcode,
                'matched_on' => $detector->matchedOn($product, $candidate),
            ],
        )->all();
    }

    /** @return array<int, array{id: int, name: string}> */
    private function brandOptions(Business $business): array
    {
        return Brand::query()
            ->where('business_id', $business->getKey())
            ->active()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])
            ->all();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\CatalogUniqueness;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Update a product (F3.1). Same scope + uniqueness checks as
 * create (ignoring the product itself). Changing a variant-type
 * product to another type is refused while it has active variants.
 * Every change rebuilds the product's search text.
 *
 * @param  array{name_ar?: string, name_en?: string|null, category_id?: int, brand_id?: int|null, sku?: string, barcode?: string|null, product_type?: string, tax_class?: string, scale_item_code?: string|null, minimum_stock?: string, reorder_quantity?: string, weight_kg?: string|null, volume_m3?: string|null, default_supplier_id?: int|null}  $data
 */
final class UpdateProductAction extends Action
{
    protected function handle(mixed ...$args): Product
    {
        /** @var Product $product */
        /** @var User $actor */
        [$product, $data, $actor] = $args;
        $businessId = $product->business_id;

        if (isset($data['category_id'])) {
            $category = Category::query()->where('business_id', $businessId)->find($data['category_id']);
            if ($category === null) {
                throw ValidationException::withMessages([
                    'category_id' => trans('catalog.category_not_found'),
                ]);
            }
        }

        if (array_key_exists('brand_id', $data) && $data['brand_id'] !== null) {
            $brand = Brand::query()->where('business_id', $businessId)->find($data['brand_id']);
            if ($brand === null || ! $brand->is_active) {
                throw ValidationException::withMessages([
                    'brand_id' => trans('catalog.brand_not_found'),
                ]);
            }
        }

        if (isset($data['sku']) && CatalogUniqueness::skuTaken($businessId, $data['sku'], $product->getKey())) {
            throw ValidationException::withMessages([
                'sku' => trans('catalog.sku_taken'),
            ]);
        }

        if (array_key_exists('barcode', $data) && $data['barcode'] !== null
            && CatalogUniqueness::barcodeTaken($businessId, $data['barcode'], $product->getKey())) {
            throw ValidationException::withMessages([
                'barcode' => trans('catalog.barcode_taken'),
            ]);
        }

        if (isset($data['product_type']) && $data['product_type'] !== Product::TYPE_VARIANT
            && $product->isVariantType()
            && $product->variants()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'product_type' => trans('catalog.product_has_variants'),
            ]);
        }

        $before = $product->only([
            'name_ar', 'name_en', 'category_id', 'brand_id', 'sku', 'barcode',
            'tax_class', 'scale_item_code', 'product_type', 'minimum_stock', 'reorder_quantity', 'weight_kg', 'volume_m3', 'default_supplier_id',
        ]);

        $product->update(array_filter([
            'name_ar' => $data['name_ar'] ?? null,
            'name_en' => $data['name_en'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'brand_id' => $data['brand_id'] ?? null,
            'sku' => $data['sku'] ?? null,
            'barcode' => $data['barcode'] ?? null,
            'tax_class' => $data['tax_class'] ?? null,
            'scale_item_code' => $data['scale_item_code'] ?? null,
            'product_type' => $data['product_type'] ?? null,
            'minimum_stock' => $data['minimum_stock'] ?? null,
            'reorder_quantity' => $data['reorder_quantity'] ?? null,
            'weight_kg' => $data['weight_kg'] ?? null,
            'volume_m3' => $data['volume_m3'] ?? null,
            'default_supplier_id' => $data['default_supplier_id'] ?? null,
        ], fn ($v, $k) => array_key_exists($k, $data), ARRAY_FILTER_USE_BOTH));

        app(ProductSearchTextService::class)->rebuild($product->fresh());

        $after = $product->fresh()->only(array_keys($before));
        $changes = [];
        foreach ($after as $field => $new) {
            if ((string) $before[$field] !== (string) $new) {
                $changes[$field] = ['old' => $before[$field], 'new' => $new];
            }
        }

        AuditLogger::record('products.updated', $product, $changes, $actor, $businessId);

        return $product;
    }
}

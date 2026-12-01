<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\CatalogUniqueness;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Catalog\Support\TaxCalculator;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Create a product (F3.1). The category must belong to the business;
 * the brand, when given, must belong to the business and be active.
 * SKU is unique per business; barcode, when given, is unique per
 * business across products and variants.
 *
 * @param  array{name_ar: string, name_en?: string|null, category_id: int, brand_id?: int|null, sku: string, barcode?: string|null, product_type?: string, minimum_stock?: string, reorder_quantity?: string, default_supplier_id?: int|null}  $data
 */
final class CreateProductAction extends Action
{
    protected function handle(mixed ...$args): Product
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;
        $businessId = (int) $business->getKey();

        $category = Category::query()->where('business_id', $businessId)->find($data['category_id']);
        if ($category === null) {
            throw ValidationException::withMessages([
                'category_id' => trans('catalog.category_not_found'),
            ]);
        }

        if (($data['brand_id'] ?? null) !== null) {
            $brand = Brand::query()->where('business_id', $businessId)->find($data['brand_id']);
            if ($brand === null || ! $brand->is_active) {
                throw ValidationException::withMessages([
                    'brand_id' => trans('catalog.brand_not_found'),
                ]);
            }
        }

        if (CatalogUniqueness::skuTaken($businessId, $data['sku'])) {
            throw ValidationException::withMessages([
                'sku' => trans('catalog.sku_taken'),
            ]);
        }

        if (($data['barcode'] ?? null) !== null && CatalogUniqueness::barcodeTaken($businessId, $data['barcode'])) {
            throw ValidationException::withMessages([
                'barcode' => trans('catalog.barcode_taken'),
            ]);
        }

        $product = Product::create([
            'business_id' => $businessId,
            'category_id' => $data['category_id'],
            'brand_id' => $data['brand_id'] ?? null,
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'sku' => $data['sku'],
            'barcode' => $data['barcode'] ?? null,
            'product_type' => $data['product_type'] ?? Product::TYPE_STOCK,
            'tax_class' => $data['tax_class'] ?? TaxCalculator::CLASS_EXEMPT,
            'scale_item_code' => $data['scale_item_code'] ?? null,
            'status' => Product::STATUS_ACTIVE,
            'minimum_stock' => $data['minimum_stock'] ?? '0',
            'reorder_quantity' => $data['reorder_quantity'] ?? '0',
            'default_supplier_id' => $data['default_supplier_id'] ?? null,
        ]);

        app(ProductSearchTextService::class)->rebuild($product);

        AuditLogger::record('products.created', $product, [], $actor, $businessId);

        return $product;
    }
}

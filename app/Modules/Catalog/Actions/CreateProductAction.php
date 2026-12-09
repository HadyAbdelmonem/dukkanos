<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Support\CatalogUniqueness;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Catalog\Support\SeedDefaultPriceList;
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
 * @param  array{name_ar: string, name_en?: string|null, category_id: int, brand_id?: int|null, sku: string, barcode?: string|null, product_type?: string, tax_class?: string, scale_item_code?: string|null, minimum_stock?: string, reorder_quantity?: string, weight_kg?: string|null, volume_m3?: string|null, default_supplier_id?: int|null, base_unit_id?: int|null, sale_price?: string|null}  $data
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
            'weight_kg' => $data['weight_kg'] ?? '0',
            'volume_m3' => $data['volume_m3'] ?? '0',
        ]);

        // Sellable immediately (Batch B): assign the base unit
        // and, when a sale price was given, price it in the
        // default Retail list (seeded on demand, exactly like
        // catalog import — a business without a list yet gets
        // one instead of an error). Same transaction as the
        // product (Action base), so a bad unit/price rolls the
        // whole creation back.
        if (($data['base_unit_id'] ?? null) !== null) {
            app(SetProductUnitAction::class)($product, [
                'unit_id' => $data['base_unit_id'],
                'unit_role' => ProductUnit::ROLE_BASE,
                'conversion_factor' => '1',
            ], $actor);
        }

        if (($data['sale_price'] ?? null) !== null && ($data['base_unit_id'] ?? null) !== null) {
            $list = app(SeedDefaultPriceList::class)->for($business);
            app(SetProductPriceAction::class)($product, [
                'unit_id' => $data['base_unit_id'],
                'price_list_id' => (int) $list->getKey(),
                'price' => $data['sale_price'],
            ], $actor);
        }

        app(ProductSearchTextService::class)->rebuild($product);

        AuditLogger::record('products.created', $product, [], $actor, $businessId);

        return $product;
    }
}

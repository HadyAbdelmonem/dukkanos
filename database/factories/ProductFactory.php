<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\ProductSearchTextService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'category_id' => Category::factory(),
            'brand_id' => null,
            'name_ar' => 'منتج '.$this->faker->unique()->word(),
            'name_en' => $this->faker->unique()->word().' Product',
            'search_text' => null,
            'sku' => 'SKU-'.$this->faker->unique()->bothify('######'),
            'barcode' => null,
            'product_type' => Product::TYPE_STOCK,
            'status' => Product::STATUS_ACTIVE,
            'minimum_stock' => '0',
            'reorder_quantity' => '0',
            'default_supplier_id' => null,
        ];
    }

    /**
     * A factory-created product is complete: its normalised
     * `search_text` is built, exactly as `CreateProductAction`
     * creates it (F3.4 — a product without search_text is
     * unfindable, and the factory is the path seeders and
     * tests use).
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Product $product): void {
            app(ProductSearchTextService::class)->rebuild($product);
        });
    }
}

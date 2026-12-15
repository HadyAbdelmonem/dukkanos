<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductPrice>
 */
class ProductPriceFactory extends Factory
{
    protected $model = ProductPrice::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'product_id' => Product::factory(),
            'variant_id' => null,
            'unit_id' => Unit::factory(),
            'price_list_id' => PriceList::factory(),
            'price' => '10.0000',
            'minimum_price' => null,
            'target_margin_percent' => null,
            'min_quantity' => '1.000',
        ];
    }
}

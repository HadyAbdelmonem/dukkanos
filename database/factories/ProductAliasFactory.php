<?php

namespace Database\Factories;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAlias;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductAlias>
 */
class ProductAliasFactory extends Factory
{
    protected $model = ProductAlias::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'alias' => 'alias-'.$this->faker->unique()->word(),
        ];
    }
}

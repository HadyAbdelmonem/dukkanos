<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\SupplierProductCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierProductCode>
 */
class SupplierProductCodeFactory extends Factory
{
    protected $model = SupplierProductCode::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'product_id' => Product::factory(),
            'supplier_id' => null,
            'supplier_code' => $this->faker->unique()->bothify('SUP-####'),
            'supplier_name' => null,
        ];
    }
}

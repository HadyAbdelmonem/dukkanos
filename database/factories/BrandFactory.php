<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Brand;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Brand>
 */
class BrandFactory extends Factory
{
    protected $model = Brand::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => $this->faker->unique()->company(),
            'logo_path' => null,
            'is_active' => true,
        ];
    }
}

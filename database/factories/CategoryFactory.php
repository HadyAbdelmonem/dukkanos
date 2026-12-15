<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'parent_id' => null,
            'name_ar' => 'تصنيف '.$this->faker->unique()->word(),
            'name_en' => $this->faker->unique()->word().' Category',
            'status' => Category::STATUS_ACTIVE,
        ];
    }
}

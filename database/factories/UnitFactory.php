<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    protected $model = Unit::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name_ar' => 'وحدة '.$this->faker->unique()->word(),
            'name_en' => $this->faker->unique()->word().' Unit',
            'symbol' => $this->faker->unique()->lexify('??'),
            'precision' => 0,
        ];
    }
}

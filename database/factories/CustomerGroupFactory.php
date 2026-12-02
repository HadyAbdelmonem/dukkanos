<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\CustomerGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerGroup>
 */
class CustomerGroupFactory extends Factory
{
    protected $model = CustomerGroup::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name_ar' => 'مجموعة '.$this->faker->unique()->word(),
            'name_en' => $this->faker->unique()->word().' Group',
            'is_active' => true,
        ];
    }
}

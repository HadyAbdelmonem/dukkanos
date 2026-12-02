<?php

namespace Database\Factories;

use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerContact>
 */
class CustomerContactFactory extends Factory
{
    protected $model = CustomerContact::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'name' => $this->faker->name(),
            'role' => null,
            'phone' => '+201'.str_pad((string) $this->faker->unique()->numberBetween(0, 999999999), 9, '0', STR_PAD_LEFT),
            'email' => null,
            'is_primary' => false,
        ];
    }
}

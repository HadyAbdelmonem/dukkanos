<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'group_id' => null,
            'code' => 'CUS-'.str_pad((string) $this->faker->unique()->numberBetween(1, 99999), 4, '0', STR_PAD_LEFT),
            'name' => $this->faker->name(),
            'phone' => '+201'.str_pad((string) $this->faker->unique()->numberBetween(0, 999999999), 9, '0', STR_PAD_LEFT),
            'tax_id' => null,
            'credit_limit' => '0.0000',
            'payment_terms_days' => 0,
            'default_price_list_id' => null,
            'status' => Customer::STATUS_ACTIVE,
            'notes' => null,
            'opening_balance' => '0.0000',
            'tags' => null,
            'is_walk_in' => false,
        ];
    }
}

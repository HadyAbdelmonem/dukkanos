<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'code' => 'SUP-'.str_pad((string) $this->faker->unique()->numberBetween(1, 99999), 4, '0', STR_PAD_LEFT),
            'name' => $this->faker->company(),
            'phone' => '+201'.str_pad((string) $this->faker->unique()->numberBetween(0, 999999999), 9, '0', STR_PAD_LEFT),
            'tax_id' => null,
            'payment_terms_days' => 0,
            'status' => Supplier::STATUS_ACTIVE,
            'notes' => null,
            'opening_balance' => '0.0000',
            'tags' => null,
            'is_walk_in' => false,
        ];
    }
}

<?php

namespace Database\Factories;

use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Models\SupplierContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierContact>
 */
class SupplierContactFactory extends Factory
{
    protected $model = SupplierContact::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'name' => $this->faker->name(),
            'role' => null,
            'phone' => '+201'.str_pad((string) $this->faker->unique()->numberBetween(0, 999999999), 9, '0', STR_PAD_LEFT),
            'email' => null,
            'is_primary' => false,
        ];
    }
}

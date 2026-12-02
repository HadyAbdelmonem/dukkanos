<?php

namespace Database\Factories;

use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Models\SupplierAddress;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierAddress>
 */
class SupplierAddressFactory extends Factory
{
    protected $model = SupplierAddress::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'label' => 'warehouse',
            'governorate' => 'Cairo',
            'city' => null,
            'address' => null,
            'is_default' => false,
        ];
    }
}

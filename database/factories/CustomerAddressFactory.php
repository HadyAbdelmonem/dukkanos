<?php

namespace Database\Factories;

use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerAddress;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerAddress>
 */
class CustomerAddressFactory extends Factory
{
    protected $model = CustomerAddress::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'label' => 'home',
            'governorate' => 'Fayoum',
            'city' => null,
            'address' => null,
            'is_default' => false,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Purchasing\Models\SupplierPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierPrice>
 */
final class SupplierPriceFactory extends Factory
{
    protected $model = SupplierPrice::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'supplier_id' => 1,
            'product_id' => 1,
            'variant_id' => null,
            'unit_id' => null,
            'price' => '10.0000',
            'currency' => 'EGP',
            'verified' => false,
            'valid_from' => null,
            'valid_until' => null,
            'source' => 'manual',
            'created_by' => null,
        ];
    }
}

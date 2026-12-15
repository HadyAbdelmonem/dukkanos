<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Purchasing\Models\PurchaseOrderLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrderLine>
 */
final class PurchaseOrderLineFactory extends Factory
{
    protected $model = PurchaseOrderLine::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'purchase_order_id' => 1,
            'product_id' => 1,
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1.000',
            'conversion_factor_snapshot' => '1.00000000',
            'base_quantity' => '1.000',
            'unit_cost' => '10.0000',
        ];
    }
}

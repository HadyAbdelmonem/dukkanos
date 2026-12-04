<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Sales\Models\SalesOrderLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesOrderLine>
 */
final class SalesOrderLineFactory extends Factory
{
    protected $model = SalesOrderLine::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'sales_order_id' => 1,
            'product_id' => 1,
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1.000',
            'conversion_factor_snapshot' => '1.00000000',
            'base_quantity' => '1.000',
            'unit_price' => '0.0000',
            'discount_percent' => '0.00',
            'discount_amount' => '0.0000',
            'allocated_discount_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'line_total' => '0.0000',
            'is_tax_inclusive' => false,
            'fulfilled_quantity' => '0.000',
            'awaiting_arrival' => false,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Sales\Models\SalesReturnLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesReturnLine>
 */
final class SalesReturnLineFactory extends Factory
{
    protected $model = SalesReturnLine::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'sales_return_id' => 1,
            'sales_invoice_line_id' => null,
            'product_id' => 1,
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1.000',
            'conversion_factor_snapshot' => '1.000000',
            'base_quantity' => '1.000',
            'cost_snapshot' => '0.0000',
            'tax_amount' => '0.00',
            'line_total' => '0.0000',
        ];
    }
}

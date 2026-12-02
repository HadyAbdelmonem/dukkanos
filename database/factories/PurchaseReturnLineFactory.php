<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Purchasing\Models\PurchaseReturnLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseReturnLine>
 */
final class PurchaseReturnLineFactory extends Factory
{
    protected $model = PurchaseReturnLine::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'purchase_return_id' => 1,
            'purchase_invoice_line_id' => null,
            'product_id' => 1,
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1.000',
            'conversion_factor_snapshot' => '1.00000000',
            'base_quantity' => '1.000',
            'cost_snapshot' => '10.0000',
            'tax_amount' => '0.00',
            'line_total' => '10.0000',
        ];
    }
}

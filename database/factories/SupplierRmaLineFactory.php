<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Purchasing\Models\SupplierRmaLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierRmaLine>
 */
final class SupplierRmaLineFactory extends Factory
{
    protected $model = SupplierRmaLine::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'supplier_rma_id' => 1,
            'purchase_invoice_line_id' => 1,
            'product_id' => 1,
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1.000',
            'conversion_factor_snapshot' => '1.00000000',
            'base_quantity' => '1.000',
            'cost_snapshot' => '10.0000',
            'defect_description' => null,
            'serial_number' => null,
        ];
    }
}

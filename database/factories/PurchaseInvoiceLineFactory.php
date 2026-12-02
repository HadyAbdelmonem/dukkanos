<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Purchasing\Models\PurchaseInvoiceLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseInvoiceLine>
 */
final class PurchaseInvoiceLineFactory extends Factory
{
    protected $model = PurchaseInvoiceLine::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'purchase_invoice_id' => 1,
            'product_id' => 1,
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1.000',
            'conversion_factor_snapshot' => '1.00000000',
            'base_quantity' => '1.000',
            'unit_cost' => '10.0000',
            'discount_amount' => '0.0000',
            'allocated_discount_amount' => '0.0000',
            'allocated_freight_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'line_total' => '10.0000',
            'cost_snapshot' => '10.0000',
        ];
    }
}

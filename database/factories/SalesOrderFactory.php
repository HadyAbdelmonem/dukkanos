<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesOrder>
 */
final class SalesOrderFactory extends Factory
{
    protected $model = SalesOrder::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'branch_id' => null,
            'customer_id' => 1,
            'salesperson_id' => null,
            'quotation_id' => null,
            'warehouse_id' => null,
            'document_number' => 'SO-0001',
            'status' => SalesOrder::STATUS_DRAFT,
            'discount_amount' => '0.0000',
            'is_tax_inclusive' => false,
            'subtotal_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'total_amount' => '0.0000',
            'currency' => 'EGP',
            'exchange_rate' => '1.000000',
            'notes' => null,
            'created_by' => null,
            'confirmed_at' => null,
            'cancelled_at' => null,
            'cancel_reason' => null,
        ];
    }
}

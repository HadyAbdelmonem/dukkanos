<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesInvoice>
 */
final class SalesInvoiceFactory extends Factory
{
    protected $model = SalesInvoice::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'branch_id' => null,
            'customer_id' => 1,
            'warehouse_id' => null,
            'document_number' => 'INV-0001',
            'status' => SalesInvoice::STATUS_DRAFT,
            'discount_amount' => '0.0000',
            'is_tax_inclusive' => false,
            'subtotal_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'total_amount' => '0.0000',
            'currency' => 'EGP',
            'exchange_rate' => '1.00000000',
            'idempotency_key' => null,
            'request_hash' => null,
            'created_by' => null,
            'salesperson_id' => null,
            'posted_at' => null,
            'notes' => null,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Sales\Models\Quotation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quotation>
 */
final class QuotationFactory extends Factory
{
    protected $model = Quotation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'branch_id' => null,
            'customer_id' => 1,
            'salesperson_id' => null,
            'converted_invoice_id' => null,
            'document_number' => 'QTN-0001',
            'status' => Quotation::STATUS_DRAFT,
            'version' => 1,
            'valid_until' => null,
            'discount_amount' => '0.0000',
            'is_tax_inclusive' => false,
            'subtotal_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'total_amount' => '0.0000',
            'currency' => 'EGP',
            'exchange_rate' => '1.000000',
            'notes' => null,
            'created_by' => null,
            'accepted_at' => null,
        ];
    }
}

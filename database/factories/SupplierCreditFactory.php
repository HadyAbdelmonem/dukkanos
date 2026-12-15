<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Purchasing\Models\SupplierCredit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierCredit>
 */
final class SupplierCreditFactory extends Factory
{
    protected $model = SupplierCredit::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'supplier_id' => 1,
            'purchase_invoice_id' => null,
            'supplier_rma_id' => null,
            'document_number' => 'CRN-'.fake()->unique()->numberBetween(1, 999999),
            'amount' => '10.0000',
            'currency' => 'EGP',
            'posted_at' => null,
            'created_by' => null,
        ];
    }
}

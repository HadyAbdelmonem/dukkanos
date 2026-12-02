<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Purchasing\Models\SupplierRma;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierRma>
 */
final class SupplierRmaFactory extends Factory
{
    protected $model = SupplierRma::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'supplier_id' => 1,
            'warehouse_id' => 1,
            'quarantine_warehouse_id' => null,
            'document_number' => 'RMA-'.fake()->unique()->numberBetween(1, 999999),
            'status' => SupplierRma::STATUS_DRAFT,
            'reason' => null,
            'customer_return_reference' => null,
            'warranty_until' => null,
            'out_of_warranty' => false,
            'out_of_warranty_reason' => null,
            'rejected_disposition' => null,
            'logged_at' => null,
            'sent_at' => null,
            'resolved_at' => null,
            'closed_at' => null,
            'created_by' => null,
        ];
    }
}

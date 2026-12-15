<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Purchasing\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrder>
 */
final class PurchaseOrderFactory extends Factory
{
    protected $model = PurchaseOrder::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'branch_id' => null,
            'supplier_id' => 1,
            'warehouse_id' => null,
            'document_number' => 'PO-0001',
            'status' => PurchaseOrder::STATUS_APPROVED,
            'created_by' => null,
            'approved_by' => null,
            'notes' => null,
        ];
    }
}

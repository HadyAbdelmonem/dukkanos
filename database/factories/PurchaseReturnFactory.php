<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Purchasing\Models\PurchaseReturn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseReturn>
 */
final class PurchaseReturnFactory extends Factory
{
    protected $model = PurchaseReturn::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'purchase_invoice_id' => 1,
            'supplier_id' => 1,
            'warehouse_id' => 1,
            'quarantine_warehouse_id' => null,
            'document_number' => 'PRT-0001',
            'status' => PurchaseReturn::STATUS_DRAFT,
            'return_type' => PurchaseReturn::TYPE_LINKED,
            'disposition' => PurchaseReturn::DISPOSITION_RESTOCK,
            'reason' => null,
            'total_amount' => '0.0000',
            'created_by' => null,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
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
            // Real related factories, never literal ids: on MySQL
            // the auto-increment counter survives rolled-back test
            // transactions, so id 1 may not exist when a later
            // test runs (CI #18: EstimateLabellingTest created a
            // return without purchase_invoice_id and the literal
            // 1 failed with 1452).
            'business_id' => Business::factory(),
            'purchase_invoice_id' => PurchaseInvoice::factory(),
            'supplier_id' => Supplier::factory(),
            'warehouse_id' => Warehouse::factory(),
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

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesReturn>
 */
final class SalesReturnFactory extends Factory
{
    protected $model = SalesReturn::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'branch_id' => null,
            'sales_invoice_id' => null,
            'customer_id' => 1,
            'warehouse_id' => 1,
            'quarantine_warehouse_id' => null,
            'applied_to_invoice_id' => null,
            'refund_payment_id' => null,
            'exchange_invoice_id' => null,
            'document_number' => 'SRT-0001',
            'status' => SalesReturn::STATUS_DRAFT,
            'return_type' => SalesReturn::TYPE_LINKED,
            'disposition' => SalesReturn::DISPOSITION_RESTOCK,
            'settlement' => SalesReturn::SETTLEMENT_CREDIT,
            'reason' => null,
            'total_amount' => '0.0000',
            'applied_amount' => '0.0000',
            'created_by' => null,
        ];
    }
}

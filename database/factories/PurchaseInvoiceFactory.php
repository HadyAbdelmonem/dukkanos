<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseInvoice>
 */
final class PurchaseInvoiceFactory extends Factory
{
    protected $model = PurchaseInvoice::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            // Real related factories, never literal ids: on MySQL
            // the auto-increment counter survives rolled-back test
            // transactions, so id 1 may not exist when a later
            // test runs (CI #18 — the PurchaseReturn factory
            // creates an invoice through this default).
            'business_id' => Business::factory(),
            'branch_id' => null,
            'supplier_id' => Supplier::factory(),
            'warehouse_id' => null,
            'purchase_order_id' => null,
            'document_number' => 'PI-0001',
            'status' => PurchaseInvoice::STATUS_DRAFT,
            'freight_amount' => '0.0000',
            'freight_allocation' => PurchaseInvoice::FREIGHT_BY_VALUE,
            'discount_amount' => '0.0000',
            'is_tax_inclusive' => false,
            'total_amount' => '0.0000',
            'currency' => 'EGP',
            'exchange_rate' => '1.00000000',
            'idempotency_key' => null,
            'request_hash' => null,
            'created_by' => null,
            'posted_at' => null,
            'notes' => null,
        ];
    }
}

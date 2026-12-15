<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Purchasing\Models\PurchaseReceipt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseReceipt>
 */
final class PurchaseReceiptFactory extends Factory
{
    protected $model = PurchaseReceipt::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'purchase_invoice_id' => 1,
            'purchase_order_id' => null,
            'warehouse_id' => 1,
            'document_number' => 'PI-0001',
            'status' => PurchaseReceipt::STATUS_POSTED,
            'received_at' => now(),
            'created_by' => null,
            'notes' => null,
        ];
    }
}

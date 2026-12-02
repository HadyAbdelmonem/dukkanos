<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Inventory\Models\StockTransfer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockTransfer>
 */
final class StockTransferFactory extends Factory
{
    protected $model = StockTransfer::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'from_warehouse_id' => 1,
            'to_warehouse_id' => 2,
            'quarantine_warehouse_id' => null,
            'transfer_number' => 'TRF-0001',
            'in_transit' => false,
            'status' => StockTransfer::STATUS_DRAFT,
            'created_by' => null,
            'approved_by' => null,
            'dispatched_by' => null,
            'received_by' => null,
            'reversed_by_id' => null,
            'notes' => null,
        ];
    }
}

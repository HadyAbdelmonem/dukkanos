<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Support\StockAdjustmentReason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockAdjustment>
 */
final class StockAdjustmentFactory extends Factory
{
    protected $model = StockAdjustment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'warehouse_id' => 1,
            'product_id' => 1,
            'variant_id' => null,
            'quantity' => '1.000',
            'unit_cost' => '10.0000',
            'value' => '10.0000',
            'reason' => StockAdjustmentReason::OTHER,
            'status' => StockAdjustment::STATUS_POSTED,
            'created_by' => null,
            'approved_by' => null,
            'stock_movement_id' => null,
            'journal_entry_id' => null,
            'notes' => null,
        ];
    }
}

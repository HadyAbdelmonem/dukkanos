<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockMovement> */
final class StockMovementFactory extends Factory
{
    protected $model = StockMovement::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'warehouse_id' => 1,
            'product_id' => 1,
            'variant_id' => null,
            'cable_roll_id' => null,
            'movement_type' => StockMovement::TYPE_OPENING,
            'source_type' => 'opening_stock',
            'source_id' => null,
            'source_number' => null,
            'unit_id' => null,
            'unit_quantity' => '10.000',
            'conversion_factor_snapshot' => '1.00000000',
            'base_quantity' => '10.000',
            'unit_cost' => '0.0000',
            'reversal_id' => null,
            'created_by' => null,
        ];
    }
}

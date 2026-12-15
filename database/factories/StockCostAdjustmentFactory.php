<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Inventory\Models\StockCostAdjustment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockCostAdjustment> */
final class StockCostAdjustmentFactory extends Factory
{
    protected $model = StockCostAdjustment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'old_average_cost' => '25.0000',
            'new_average_cost' => '30.0000',
            'on_hand' => '10.000',
            'value_delta' => '50.0000',
        ];
    }
}

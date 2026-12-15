<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Inventory\Models\StockCostCorrection;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockCostCorrection> */
final class StockCostCorrectionFactory extends Factory
{
    protected $model = StockCostCorrection::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'provisional_cost' => '25.0000',
            'actual_cost' => '30.0000',
            'quantity' => '2.000',
            'amount' => '10.0000',
        ];
    }
}

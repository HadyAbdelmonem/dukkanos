<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Inventory\Models\StockBalance;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockBalance> */
final class StockBalanceFactory extends Factory
{
    protected $model = StockBalance::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'warehouse_id' => 1,
            'product_id' => 1,
            'variant_id' => null,
            'variant_key' => 0,
            'on_hand' => '0.000',
            'reserved' => '0.000',
            'average_cost' => '0.0000',
            'provisional_quantity' => '0.000',
            'provisional_cost' => '0.0000',
        ];
    }
}

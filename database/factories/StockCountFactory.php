<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Inventory\Models\StockCount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCount>
 */
final class StockCountFactory extends Factory
{
    protected $model = StockCount::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'warehouse_id' => 1,
            'count_number' => 'CNT-0001',
            'status' => StockCount::STATUS_DRAFT,
            'created_by' => null,
            'reviewed_by' => null,
            'applied_by' => null,
            'notes' => null,
        ];
    }
}

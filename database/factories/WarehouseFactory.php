<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Warehouse> */
final class WarehouseFactory extends Factory
{
    protected $model = Warehouse::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => 1,
            'branch_id' => 1,
            'name' => fake()->words(2, true),
            'warehouse_type' => Warehouse::TYPE_SELLABLE,
            'status' => Warehouse::STATUS_ACTIVE,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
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
            // Real related factories, never literal ids: on MySQL
            // the auto-increment counter survives rolled-back test
            // transactions, so id 1 may not exist when a later
            // test runs (CI #18: VatReturnTest created a warehouse
            // with only business_id overridden and the literal
            // branch_id 1 failed with 1452).
            'business_id' => Business::factory(),
            'branch_id' => Branch::factory(),
            'name' => fake()->words(2, true),
            'warehouse_type' => Warehouse::TYPE_SELLABLE,
            'status' => Warehouse::STATUS_ACTIVE,
        ];
    }
}

<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceHistory>
 */
class PriceHistoryFactory extends Factory
{
    protected $model = PriceHistory::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'product_id' => Product::factory(),
            'variant_id' => null,
            'unit_id' => null,
            'price_list_id' => null,
            'changed_by' => null,
            'change_type' => PriceHistory::TYPE_PRICE,
            'old_value' => null,
            'new_value' => '10.0000',
            'reason' => null,
            'batch_id' => null,
        ];
    }
}

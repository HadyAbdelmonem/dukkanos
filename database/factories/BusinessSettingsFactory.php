<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusinessSettings>
 */
class BusinessSettingsFactory extends Factory
{
    protected $model = BusinessSettings::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'currency' => 'EGP',
            'timezone' => 'Africa/Cairo',
            'fiscal_year_start' => '01-01',
            'negative_stock_allowed' => false,
            'return_policy' => BusinessSettings::RETURN_LINKED_ONLY,
            'shortage_policy' => BusinessSettings::SHORTAGE_BUSINESS_LOSS,
            'rounding_mode' => BusinessSettings::ROUNDING_HALF_UP,
            'approval_threshold_amount' => null,
        ];
    }
}

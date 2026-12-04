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
            'sales_return_policy' => BusinessSettings::RETURN_LINKED_ONLY,
            'shortage_policy' => BusinessSettings::SHORTAGE_BUSINESS_LOSS,
            'rounding_mode' => BusinessSettings::ROUNDING_HALF_UP,
            'approval_threshold_amount' => null,
            'below_cost_policy' => BusinessSettings::BELOW_COST_WARN,
            'discount_limits' => BusinessSettings::DEFAULT_DISCOUNT_LIMITS,
            'credit_policy' => BusinessSettings::CREDIT_WARN,
            'overdue_block_threshold' => '0.0000',
            'deposit_policy' => BusinessSettings::DEPOSIT_REFUND,
            'deposit_fee_percent' => '0.00',
        ];
    }
}

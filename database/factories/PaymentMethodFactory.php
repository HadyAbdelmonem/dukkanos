<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Payments\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentMethod>
 */
final class PaymentMethodFactory extends Factory
{
    protected $model = PaymentMethod::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'code' => 'cash',
            'name_ar' => 'نقدي',
            'name_en' => 'Cash',
            'icon' => 'cash',
            'color' => '#10B981',
            'is_active' => true,
            'allowed_transaction_types' => ['sale', 'receipt', 'payment', 'refund', 'transfer'],
            'default_account_id' => null,
            'requires_reference' => false,
            'requires_attachment' => false,
            'split_eligible' => true,
            'is_manual_entry' => false,
            'branch_ids' => null,
        ];
    }
}

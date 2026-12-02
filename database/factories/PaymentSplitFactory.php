<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\CashAccount;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Models\PaymentSplit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentSplit>
 */
final class PaymentSplitFactory extends Factory
{
    protected $model = PaymentSplit::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory(),
            'payment_method_id' => PaymentMethod::factory(),
            'cash_account_id' => CashAccount::factory(),
            'amount' => '1000.0000',
            'external_reference' => null,
            'verification_status' => PaymentSplit::VERIFICATION_STAFF_RECORDED,
        ];
    }
}

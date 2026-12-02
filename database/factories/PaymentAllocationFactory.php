<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentAllocation>
 */
final class PaymentAllocationFactory extends Factory
{
    protected $model = PaymentAllocation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory(),
            'allocatable_type' => 'sales_invoice',
            'allocatable_id' => '1',
            'allocated_amount' => '1000.0000',
            'status' => PaymentAllocation::STATUS_ACTIVE,
            'reversed_by_id' => null,
        ];
    }
}

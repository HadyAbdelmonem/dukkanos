<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
final class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'branch_id' => null,
            'document_number' => 'PAY-0001',
            'payment_type' => Payment::TYPE_RECEIPT,
            'party_id' => null,
            'party_type' => null,
            'total_amount' => '1000.0000',
            'currency' => 'EGP',
            'exchange_rate' => '1.00000000',
            'status' => Payment::STATUS_POSTED,
            'idempotency_key' => 'test-'.fake()->uuid(),
            'request_hash' => hash('sha256', 'test'),
            'has_duplicate_reference' => false,
            'created_by' => User::factory(),
        ];
    }
}

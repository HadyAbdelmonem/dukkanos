<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashAccountMovement>
 */
final class CashAccountMovementFactory extends Factory
{
    protected $model = CashAccountMovement::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'branch_id' => null,
            'cash_account_id' => CashAccount::factory(),
            'movement_number' => 'MOV-0001',
            'direction' => CashAccountMovement::DIRECTION_IN,
            'signed_amount' => '1000.0000',
            'currency' => 'EGP',
            'movement_type' => 'customer_collection',
            'source_type' => 'payment',
            'source_id' => '1',
            'source_number' => 'PAY-0001',
            'counterparty_id' => null,
            'counterparty_type' => null,
            'payment_method_id' => null,
            'external_reference' => null,
            'transaction_at' => now(),
            'recorded_at' => now(),
            'posting_status' => CashAccountMovement::STATUS_POSTED,
            // Real user, never a literal id: MySQL auto-increment
            // survives rolled-back test transactions, so user 1
            // may not exist when a later test runs (CI #49).
            'created_by' => User::factory(),
        ];
    }
}

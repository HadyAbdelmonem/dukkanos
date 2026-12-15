<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\InternalTransfer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InternalTransfer>
 */
final class InternalTransferFactory extends Factory
{
    protected $model = InternalTransfer::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'branch_id' => null,
            'from_account_id' => CashAccount::factory(),
            'to_account_id' => CashAccount::factory(),
            'transfer_number' => 'TRF-0001',
            'amount' => '1000.0000',
            'fee_amount' => '0.0000',
            'currency' => 'EGP',
            'in_transit' => false,
            'status' => InternalTransfer::STATUS_APPROVED,
            'created_by' => User::factory(),
        ];
    }
}

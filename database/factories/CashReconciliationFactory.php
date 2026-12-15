<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashReconciliation>
 */
final class CashReconciliationFactory extends Factory
{
    protected $model = CashReconciliation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'cash_account_id' => CashAccount::factory(),
            'reconciliation_date' => now()->toDateString(),
            'expected_closing' => '1000.0000',
            'counted_closing' => '1000.0000',
            'variance' => '0.0000',
            'status' => CashReconciliation::STATUS_DRAFT,
            // A real user, never a literal id: on MySQL the
            // auto-increment counter survives rolled-back test
            // transactions, so id 1 may not exist when a later
            // test runs (CI #15: 1452 on the center test).
            'counted_by' => User::factory(),
        ];
    }
}

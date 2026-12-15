<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Business\Models\ReconciliationMatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReconciliationMatch>
 */
final class ReconciliationMatchFactory extends Factory
{
    protected $model = ReconciliationMatch::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'cash_reconciliation_id' => CashReconciliation::factory(),
            'cash_account_movement_id' => CashAccountMovement::factory(),
            'statement_reference' => 'STMT-0001',
            'matched_by' => 1,
        ];
    }
}

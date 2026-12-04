<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\BankStatement;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankStatement>
 */
final class BankStatementFactory extends Factory
{
    protected $model = BankStatement::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'cash_account_id' => CashAccount::factory(),
            'period_from' => '2026-12-01',
            'period_to' => '2026-12-09',
            'opening_balance' => '0.0000',
            'closing_balance' => '0.0000',
            'status' => BankStatement::STATUS_DRAFT,
            'source_filename' => null,
            'imported_by' => null,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\BankStatementItem;
use App\Modules\Business\Models\BankStatementMatch;
use App\Modules\Business\Models\CashAccountMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankStatementMatch>
 */
final class BankStatementMatchFactory extends Factory
{
    protected $model = BankStatementMatch::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'bank_statement_item_id' => BankStatementItem::factory(),
            'cash_account_movement_id' => CashAccountMovement::factory(),
            'matched_by' => null,
            'matched_at' => '2026-12-09 12:00:00',
        ];
    }
}

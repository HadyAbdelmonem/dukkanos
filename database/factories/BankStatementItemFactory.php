<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\BankStatement;
use App\Modules\Business\Models\BankStatementItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankStatementItem>
 */
final class BankStatementItemFactory extends Factory
{
    protected $model = BankStatementItem::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'bank_statement_id' => BankStatement::factory(),
            'occurred_on' => '2026-12-03',
            'reference' => null,
            'description' => null,
            'amount' => '0.0000',
        ];
    }
}

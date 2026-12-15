<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Sales\Models\SalesOrderDeposit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesOrderDeposit>
 */
final class SalesOrderDepositFactory extends Factory
{
    protected $model = SalesOrderDeposit::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'sales_order_id' => 1,
            'payment_id' => 1,
            'status' => SalesOrderDeposit::STATUS_ACTIVE,
            'applied_amount' => '0.0000',
            'refunded_amount' => '0.0000',
            'forfeited_amount' => '0.0000',
            'refund_payment_id' => null,
            'forfeit_journal_entry_id' => null,
        ];
    }
}

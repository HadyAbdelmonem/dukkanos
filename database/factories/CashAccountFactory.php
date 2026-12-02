<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashAccount>
 */
final class CashAccountFactory extends Factory
{
    protected $model = CashAccount::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            // The branch must belong to the SAME business as the
            // account (same pattern as AttachmentFactory's
            // attachable_id derivation).
            'branch_id' => fn (array $attributes) => Branch::factory()->create([
                'business_id' => $attributes['business_id'],
            ])->getKey(),
            'name_ar' => 'الخزنة الرئيسية',
            'name_en' => 'Main Cashbox',
            'type' => CashAccount::TYPE_CASHBOX,
            'currency' => 'EGP',
            'status' => CashAccount::STATUS_ACTIVE,
            'masked_identifier' => null,
            'opening_balance' => '0.0000',
            'opening_date' => null,
            'reconciliation_policy' => 'none',
            'overdraft_allowed' => false,
            'allowed_methods' => null,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Parties\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;

/**
 * Ensures the system walk-in customer (F5.3)
 * exists for a business. Idempotent: calling
 * it twice creates one row. The walk-in
 * customer is the cash-only customer of the
 * POS — credit limit 0, payment terms 0,
 * no phone, no opening balance, and it can
 * never be edited (see UpdateCustomerAction).
 */
final class EnsureWalkInCustomerAction extends Action
{
    public const CODE = 'WALK-IN';

    public const NAME = 'عميل نقدي';

    protected function handle(mixed ...$args): Customer
    {
        /** @var Business $business */
        [$business] = $args;

        return Customer::firstOrCreate(
            ['business_id' => $business->getKey(), 'is_walk_in' => true],
            [
                'group_id' => null,
                'code' => self::CODE,
                'name' => self::NAME,
                'phone' => null,
                'tax_id' => null,
                'credit_limit' => '0.0000',
                'payment_terms_days' => 0,
                'default_price_list_id' => null,
                'status' => Customer::STATUS_ACTIVE,
                'notes' => null,
                'opening_balance' => '0.0000',
                'tags' => null,
            ],
        );
    }
}

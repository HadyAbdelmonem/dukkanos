<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Approval rule (F2.9, E2.7). One rule per (business, action):
 * amounts at or above `threshold_amount` need approval (a null
 * threshold means approval is always required), and `maker_checker`
 * says whether the approver must differ from the maker.
 *
 * @property int $id
 * @property int $business_id
 * @property string $action
 * @property string|null $threshold_amount
 * @property bool $maker_checker
 * @property bool $enabled
 */
#[Fillable(['business_id', 'action', 'threshold_amount', 'maker_checker', 'enabled'])]
final class ApprovalRule extends Model
{
    use BelongsToBusiness;

    public const ACTION_CASH_TRANSFER = 'cash_transfer';

    public const ACTION_CASH_PAYOUT = 'cash_payout';

    public const ACTION_PAYMENT_REVERSAL = 'payment_reversal';

    public const ACTION_ADJUSTMENT = 'adjustment';

    public const ACTION_STOCK_TRANSFER = 'stock_transfer';

    public const ACTION_PURCHASE_ORDER = 'purchase_order';

    public const ACTIONS = [
        self::ACTION_CASH_TRANSFER,
        self::ACTION_CASH_PAYOUT,
        self::ACTION_PAYMENT_REVERSAL,
        self::ACTION_ADJUSTMENT,
        self::ACTION_STOCK_TRANSFER,
        self::ACTION_PURCHASE_ORDER,
    ];

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'maker_checker' => 'boolean',
            'enabled' => 'boolean',
        ];
    }
}

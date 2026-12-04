<?php

declare(strict_types=1);

namespace App\Modules\Tax\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Payments\Models\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One withholding deduction on one payment. `direction`
 * payable: the shop deducted from a payment to a supplier and
 * owes the amount to the ETA (until remitted). `direction`
 * receivable: the customer deducted from a payment to the shop
 * and the amount is a tax credit (until claimed). The
 * certificate is a free-text reference recorded afterwards —
 * the shop issues it to the supplier (payable) or the customer
 * issues it to the shop (receivable); the system generates no
 * certificate numbers.
 *
 * @property int $id
 * @property int $business_id
 * @property int $payment_id
 * @property int|null $rule_id
 * @property string $direction
 * @property string $party_type
 * @property int $party_id
 * @property string $category
 * @property string $rate
 * @property string $base_amount
 * @property string $withheld_amount
 * @property string|null $certificate_number
 * @property Carbon|null $certificate_date
 * @property string $status
 * @property Carbon $period_start
 * @property Carbon|null $remitted_at
 * @property Carbon|null $claimed_at
 */
final class WithholdingDeduction extends Model
{
    public const DIRECTION_PAYABLE = 'payable';

    public const DIRECTION_RECEIVABLE = 'receivable';

    public const STATUS_PENDING = 'pending';

    public const STATUS_REMITTED = 'remitted';

    public const STATUS_CLAIMED = 'claimed';

    public const STATUS_REVERSED = 'reversed';

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'payment_id',
        'rule_id',
        'direction',
        'party_type',
        'party_id',
        'category',
        'rate',
        'base_amount',
        'withheld_amount',
        'certificate_number',
        'certificate_date',
        'status',
        'period_start',
        'remitted_at',
        'claimed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'base_amount' => 'decimal:4',
            'withheld_amount' => 'decimal:4',
            'certificate_date' => 'date',
            'period_start' => 'date',
            'remitted_at' => 'datetime',
            'claimed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<WithholdingRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(WithholdingRule::class);
    }
}

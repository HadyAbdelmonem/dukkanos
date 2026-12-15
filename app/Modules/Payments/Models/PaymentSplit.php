<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use App\Modules\Business\Models\CashAccount;
use Database\Factories\PaymentSplitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One method/account leg of a payment (F5.6).
 * The split amounts must sum to the payment
 * total exactly.
 *
 * @property int $id
 * @property int $payment_id
 * @property int $payment_method_id
 * @property int $cash_account_id
 * @property string $amount
 * @property string|null $external_reference
 * @property string $verification_status
 */
#[Fillable(['payment_id', 'payment_method_id', 'cash_account_id', 'amount', 'external_reference', 'verification_status'])]
final class PaymentSplit extends Model
{
    /** @use HasFactory<PaymentSplitFactory> */
    use HasFactory;

    public const VERIFICATION_STAFF_RECORDED = 'staff_recorded';

    /** @var array<string, string> */
    protected $casts = [
        'amount' => 'decimal:4',
    ];

    protected static function newFactory(): PaymentSplitFactory
    {
        return PaymentSplitFactory::new();
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }
}

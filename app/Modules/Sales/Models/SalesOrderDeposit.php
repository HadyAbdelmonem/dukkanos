<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Payments\Models\Payment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\SalesOrderDepositFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The link between a sales order and one of
 * its deposits (F8.8). The deposit itself is
 * an F5.6 payment (a receipt with no
 * allocations — an unapplied customer
 * advance); this row ties it to the order and
 * tracks what happened to it. The original
 * payment row is never edited or deleted, so
 * the deposit stays traceable (E8.12).
 *
 * @property int $id
 * @property int $sales_order_id
 * @property int $payment_id
 * @property string $status
 * @property string $applied_amount
 * @property string $refunded_amount
 * @property string $forfeited_amount
 * @property int|null $refund_payment_id
 * @property int|null $forfeit_journal_entry_id
 */
#[Fillable(['sales_order_id', 'payment_id', 'status', 'applied_amount', 'refunded_amount', 'forfeited_amount', 'refund_payment_id', 'forfeit_journal_entry_id'])]
final class SalesOrderDeposit extends Model
{
    /** @use HasFactory<SalesOrderDepositFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_FORFEITED = 'forfeited';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_APPLIED,
        self::STATUS_REFUNDED,
        self::STATUS_FORFEITED,
    ];

    protected static function newFactory(): SalesOrderDepositFactory
    {
        return SalesOrderDepositFactory::new();
    }

    protected function casts(): array
    {
        return [
            'applied_amount' => 'decimal:4',
            'refunded_amount' => 'decimal:4',
            'forfeited_amount' => 'decimal:4',
        ];
    }

    /**
     * The status the amounts imply: active while a
     * remainder exists; once settled, the applied
     * state wins over refunded over forfeited
     * (a mixed deposit did its job — the rest
     * was returned or kept).
     */
    public function deriveStatus(): string
    {
        if (BigDecimal::of($this->remainderAmount())->isPositive()) {
            return self::STATUS_ACTIVE;
        }

        if (BigDecimal::of($this->applied_amount)->isPositive()) {
            return self::STATUS_APPLIED;
        }

        if (BigDecimal::of($this->refunded_amount)->isPositive()) {
            return self::STATUS_REFUNDED;
        }

        return self::STATUS_FORFEITED;
    }

    /** The deposit amount not yet applied, refunded or forfeited. */
    public function remainderAmount(): string
    {
        return (string) BigDecimal::of($this->payment->total_amount)
            ->minus(BigDecimal::of($this->applied_amount))
            ->minus(BigDecimal::of($this->refunded_amount))
            ->minus(BigDecimal::of($this->forfeited_amount))
            ->toScale(4, RoundingMode::HalfUp);
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function refundPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'refund_payment_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function forfeitJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'forfeit_journal_entry_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Installments\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer installment plan (F15.1): one active plan per
 * POSTED sales invoice. The contract balance (total_amount)
 * is the invoice total minus the down payment; the down
 * payment is recorded at creation as a receipt allocating
 * to the invoice. The plan snapshots the late-fee policy
 * at creation (no interest, no fees by default).
 *
 * @property int $id
 * @property int $business_id
 * @property int $customer_id
 * @property int $sales_invoice_id
 * @property string|null $guarantor_name
 * @property string|null $guarantor_phone
 * @property string|null $guarantor_national_id
 * @property string $down_payment_amount
 * @property int|null $down_payment_payment_id
 * @property string $total_amount
 * @property int $installment_count
 * @property string $interval
 * @property CarbonImmutable $start_date
 * @property string $late_fee_percent
 * @property int $late_fee_grace_days
 * @property string $status
 * @property int $restructure_count
 * @property string|null $notes
 * @property int $created_by
 */
final class InstallmentPlan extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const INTERVAL_WEEKLY = 'weekly';

    public const INTERVAL_MONTHLY = 'monthly';

    public const INTERVALS = [
        self::INTERVAL_WEEKLY,
        self::INTERVAL_MONTHLY,
    ];

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'customer_id',
        'sales_invoice_id',
        'guarantor_name',
        'guarantor_phone',
        'guarantor_national_id',
        'down_payment_amount',
        'down_payment_payment_id',
        'total_amount',
        'installment_count',
        'interval',
        'start_date',
        'late_fee_percent',
        'late_fee_grace_days',
        'status',
        'restructure_count',
        'notes',
        'created_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'down_payment_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'late_fee_percent' => 'decimal:2',
            'start_date' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function salesInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function downPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'down_payment_payment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<InstallmentRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(InstallmentRow::class)->orderBy('number');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }
}

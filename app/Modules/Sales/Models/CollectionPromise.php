<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A promise to pay (F9.6, E9.9). The promise stores the customer's
 * total outstanding at creation (`outstanding_at_promise`) so
 * kept/broken is derived, never guessed: kept when the outstanding
 * has dropped by at least the promised amount, broken when the
 * promised date passed without that drop. A broken promise never
 * flips back to kept — a late payment earns a new promise.
 *
 * @property int $id
 * @property int $business_id
 * @property int $customer_id
 * @property int|null $sales_invoice_id
 * @property string $amount
 * @property string $outstanding_at_promise
 * @property Carbon $promised_date
 * @property string|null $note
 * @property string $status
 * @property int|null $created_by
 * @property Carbon|null $resolved_at
 * @property string|null $cancelled_reason
 */
#[Fillable(['business_id', 'customer_id', 'sales_invoice_id', 'amount', 'outstanding_at_promise', 'promised_date', 'note', 'status', 'created_by', 'resolved_at', 'cancelled_reason'])]
final class CollectionPromise extends Model
{
    use BelongsToBusiness;

    public const STATUS_PROMISED = 'promised';

    public const STATUS_KEPT = 'kept';

    public const STATUS_BROKEN = 'broken';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PROMISED,
        self::STATUS_KEPT,
        self::STATUS_BROKEN,
        self::STATUS_CANCELLED,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'outstanding_at_promise' => 'decimal:4',
            'promised_date' => 'date',
            'resolved_at' => 'datetime',
        ];
    }

    public function isPromised(): bool
    {
        return $this->status === self::STATUS_PROMISED;
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A collection note / call-log entry (F9.6, E9.9): the human record
 * of a collections contact — a call, a visit, a message, or
 * anything else — with its outcome. A note never moves money; a
 * note with outcome `promised` does not create a promise on its
 * own (the promise is a separate record, created explicitly).
 *
 * @property int $id
 * @property int $business_id
 * @property int $customer_id
 * @property int|null $sales_invoice_id
 * @property string $type
 * @property string $note
 * @property string $outcome
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'customer_id', 'sales_invoice_id', 'type', 'note', 'outcome', 'created_by'])]
final class CollectionNote extends Model
{
    use BelongsToBusiness;

    public const TYPE_CALL = 'call';

    public const TYPE_VISIT = 'visit';

    public const TYPE_MESSAGE = 'message';

    public const TYPE_OTHER = 'other';

    public const TYPES = [
        self::TYPE_CALL,
        self::TYPE_VISIT,
        self::TYPE_MESSAGE,
        self::TYPE_OTHER,
    ];

    public const OUTCOME_PROMISED = 'promised';

    public const OUTCOME_PAID = 'paid';

    public const OUTCOME_NO_ANSWER = 'no_answer';

    public const OUTCOME_REFUSED = 'refused';

    public const OUTCOME_OTHER = 'other';

    public const OUTCOMES = [
        self::OUTCOME_PROMISED,
        self::OUTCOME_PAID,
        self::OUTCOME_NO_ANSWER,
        self::OUTCOME_REFUSED,
        self::OUTCOME_OTHER,
    ];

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

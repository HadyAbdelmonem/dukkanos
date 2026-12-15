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
 * A collection reminder (F9.6, E9.9): the history of every reminder
 * sent (or attempted) to a customer. Delivery is never claimed
 * without provider confirmation: a WhatsApp click-to-send reminder
 * is `clicked` when the user opens the link — nothing more — and
 * `delivered` exists only for a future provider webhook. SMS and
 * email have no provider configured in v1, so those reminders are
 * recorded as `not_sent` with the reason `no_provider_configured`.
 *
 * @property int $id
 * @property int $business_id
 * @property int $customer_id
 * @property int|null $sales_invoice_id
 * @property string $channel
 * @property string $template_key
 * @property string $rendered_text
 * @property string $status
 * @property string|null $provider_reference
 * @property string|null $failure_reason
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'customer_id', 'sales_invoice_id', 'channel', 'template_key', 'rendered_text', 'status', 'provider_reference', 'failure_reason', 'created_by'])]
final class CollectionReminder extends Model
{
    use BelongsToBusiness;

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const CHANNEL_SMS = 'sms';

    public const CHANNEL_EMAIL = 'email';

    public const CHANNELS = [
        self::CHANNEL_WHATSAPP,
        self::CHANNEL_SMS,
        self::CHANNEL_EMAIL,
    ];

    public const TEMPLATE_FIRST = 'first';

    public const TEMPLATE_OVERDUE = 'overdue';

    public const TEMPLATE_FINAL = 'final';

    public const TEMPLATES = [
        self::TEMPLATE_FIRST,
        self::TEMPLATE_OVERDUE,
        self::TEMPLATE_FINAL,
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_CLICKED = 'clicked';

    public const STATUS_SENT = 'sent';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_FAILED = 'failed';

    public const STATUS_NOT_SENT = 'not_sent';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CLICKED,
        self::STATUS_SENT,
        self::STATUS_DELIVERED,
        self::STATUS_FAILED,
        self::STATUS_NOT_SENT,
    ];

    public const FAILURE_NO_PROVIDER = 'no_provider_configured';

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

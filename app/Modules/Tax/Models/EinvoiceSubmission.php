<?php

declare(strict_types=1);

namespace App\Modules\Tax\Models;

use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One e-invoice / e-receipt submission (F13.4): the ETA
 * document for one posted sales invoice (or sales return),
 * with its lifecycle (draft → built → submitted → cleared /
 * rejected / cancelled), the ETA UUIDs, the stored payload
 * (a retry resubmits this exact payload — never a rebuilt
 * one) and the attempt count. The submission posts NO
 * journal: the invoice's journal already exists from
 * posting, and a duplicate submission must never duplicate
 * the invoice or its journal.
 *
 * @property int $id
 * @property int $business_id
 * @property string $document_type
 * @property int $document_id
 * @property string $channel
 * @property string $idempotency_key
 * @property string $status
 * @property string|null $submission_uuid
 * @property string|null $document_uuid
 * @property string|null $qr_code
 * @property array<string, mixed>|null $payload
 * @property int $attempts
 * @property string|null $last_error
 * @property Carbon|null $submitted_at
 * @property Carbon|null $cleared_at
 */
final class EinvoiceSubmission extends Model
{
    public const DOCUMENT_SALES_INVOICE = 'sales_invoice';

    public const DOCUMENT_SALES_RETURN = 'sales_return';

    public const DOCUMENT_TYPES = [
        self::DOCUMENT_SALES_INVOICE,
        self::DOCUMENT_SALES_RETURN,
    ];

    public const CHANNEL_B2B = 'b2b';

    public const CHANNEL_B2C = 'b2c';

    public const CHANNELS = [
        self::CHANNEL_B2B,
        self::CHANNEL_B2C,
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_BUILT = 'built';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_CLEARED = 'cleared';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_BUILT,
        self::STATUS_SUBMITTED,
        self::STATUS_CLEARED,
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
    ];

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'document_type',
        'document_id',
        'channel',
        'idempotency_key',
        'status',
        'submission_uuid',
        'document_uuid',
        'qr_code',
        'payload',
        'attempts',
        'last_error',
        'submitted_at',
        'cleared_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'submitted_at' => 'datetime',
            'cleared_at' => 'datetime',
        ];
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_CLEARED,
            self::STATUS_REJECTED,
            self::STATUS_CANCELLED,
        ], true);
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}

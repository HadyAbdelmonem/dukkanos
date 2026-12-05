<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A consignment receipt (F15.3): stock received from the
 * consignor into a consignment warehouse, WITHOUT creating
 * a payable and WITHOUT a journal — the stock is not ours.
 * The receipt lines ARE the lots (the memo record); the
 * agreed cost per line is the cost the payable is created
 * at when the stock sells (D2/D3).
 *
 * @property int $id
 * @property int $business_id
 * @property int $supplier_id
 * @property int $warehouse_id
 * @property string $document_number
 * @property string $status
 * @property string|null $notes
 * @property int|null $created_by
 */
final class ConsignmentReceipt extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_RECEIVED = 'received';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_RECEIVED,
        self::STATUS_CANCELLED,
    ];

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'supplier_id',
        'warehouse_id',
        'document_number',
        'status',
        'notes',
        'created_by',
    ];

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ConsignmentReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ConsignmentReceiptLine::class)->orderBy('sort_order');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isReceived(): bool
    {
        return $this->status === self::STATUS_RECEIVED;
    }
}

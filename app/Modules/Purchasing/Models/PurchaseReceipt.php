<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\PurchaseReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A stock receipt (F7.1 + F7.3). Posting an
 * invoice creates one receipt per invoice
 * (its lines are the movement quantities);
 * a standalone receipt is created from an
 * order instead (goods in, invoice later)
 * and posts the movements itself. A receipt
 * never posts a journal — the GL inventory
 * moves when the invoice posts.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $purchase_invoice_id
 * @property int|null $purchase_order_id
 * @property int $warehouse_id
 * @property string $document_number
 * @property string $status
 * @property Carbon $received_at
 * @property Carbon|null $receipt_date
 * @property string|null $supplier_delivery_note_number
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property string|null $notes
 */
#[Fillable(['business_id', 'purchase_invoice_id', 'purchase_order_id', 'warehouse_id', 'document_number', 'status', 'received_at', 'receipt_date', 'supplier_delivery_note_number', 'created_by', 'notes', 'posted_at'])]
final class PurchaseReceipt extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    use BelongsToBusiness;

    /** @use HasFactory<PurchaseReceiptFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    protected static function newFactory(): PurchaseReceiptFactory
    {
        return PurchaseReceiptFactory::new();
    }

    protected function casts(): array
    {
        return [
            'posted_by_backfilled_at' => 'datetime',
            'posted_at' => 'datetime',
            'received_at' => 'datetime',
            'receipt_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<PurchaseInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    /** @return HasMany<PurchaseReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReceiptLine::class);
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

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    /**
     * Who made the document effective (Phase 20, F20.1).
     *
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\StockCountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stock count (F6.6): snapshot → count →
 * variance review → approve → adjustment.
 * The snapshot is immutable — later
 * movements do not change it. Applying is
 * a one-time act: a count whose status is
 * not `reviewed` refuses, and each line
 * refuses a second apply.
 *
 * @property int $id
 * @property int $business_id
 * @property int $warehouse_id
 * @property int|null $category_id
 * @property string $count_number
 * @property string $status
 * @property int|null $created_by
 * @property int|null $reviewed_by
 * @property int|null $applied_by
 * @property string|null $notes
 */
#[Fillable(['business_id', 'warehouse_id', 'category_id', 'count_number', 'status', 'created_by', 'reviewed_by', 'applied_by', 'notes'])]
final class StockCount extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<StockCountFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_COUNTING = 'counting';

    public const STATUS_REVIEWED = 'reviewed';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_COUNTING,
        self::STATUS_REVIEWED,
        self::STATUS_APPLIED,
        self::STATUS_CANCELLED,
    ];

    protected static function newFactory(): StockCountFactory
    {
        return StockCountFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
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

    /** @return HasMany<StockCountLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class);
    }
}

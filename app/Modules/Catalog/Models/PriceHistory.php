<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\PriceHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One price/cost/floor change (F3.3, E3.4). Immutable:
 * `UPDATED_AT = null`, no update path anywhere. A later edit
 * appends a new row; history is never rewritten.
 *
 * @property int $id
 * @property int $business_id
 * @property int $product_id
 * @property int|null $product_price_id
 * @property int|null $variant_id
 * @property int|null $unit_id
 * @property int|null $price_list_id
 * @property int|null $changed_by
 * @property string $change_type
 * @property string|null $old_value
 * @property string|null $new_value
 * @property string|null $reason
 * @property string|null $batch_id
 */
#[Fillable(['business_id', 'product_id', 'product_price_id', 'variant_id', 'unit_id', 'price_list_id', 'changed_by', 'change_type', 'old_value', 'new_value', 'reason', 'batch_id'])]
final class PriceHistory extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<PriceHistoryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * The table keeps the ERD name (singular) — Eloquent would
     * pluralize this model to `price_histories`.
     */
    protected $table = 'price_history';

    public const TYPE_PRICE = 'price';

    public const TYPE_COST = 'cost';

    public const TYPE_PRICE_FLOOR = 'price_floor';

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'old_value' => 'decimal:4',
        'new_value' => 'decimal:4',
    ];

    protected static function newFactory(): PriceHistoryFactory
    {
        return PriceHistoryFactory::new();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

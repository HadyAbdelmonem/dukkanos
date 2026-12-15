<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a cable roll's history (F3.12):
 * append-only. Rows are never updated or deleted —
 * there is no endpoint and no Action for it. `cut`
 * and `cost_adjusted` are reserved for F6.12.
 *
 * @property int $id
 * @property int $business_id
 * @property int $cable_roll_id
 * @property string $type
 * @property string|null $from_status
 * @property string|null $to_status
 * @property string|null $length_m
 * @property int|null $actor_id
 * @property string|null $note
 */
#[Fillable(['business_id', 'cable_roll_id', 'type', 'from_status', 'to_status', 'length_m', 'actor_id', 'note'])]
final class CableRollEvent extends Model
{
    public const TYPE_CREATED = 'created';

    public const TYPE_OPENED = 'opened';

    public const TYPE_STATUS_CHANGED = 'status_changed';

    public const TYPE_CUT = 'cut';

    public const TYPE_COST_ADJUSTED = 'cost_adjusted';

    public const TYPE_NOTE = 'note';

    public const TYPE_TRANSFER = 'transfer';

    public const TYPE_DAMAGE = 'damage';

    public const TYPE_SCRAP = 'scrap';

    public const TYPE_RETURN = 'return';

    protected $casts = [
        'length_m' => 'decimal:3',
    ];

    /** @return BelongsTo<CableRoll, $this> */
    public function roll(): BelongsTo
    {
        return $this->belongsTo(CableRoll::class, 'cable_roll_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an unsold return (F15.3): a quantity taken
 * back from a SPECIFIC lot — the lot is explicit, so the
 * return never has to guess which receipt the stock came
 * from.
 *
 * @property int $id
 * @property int $consignment_return_id
 * @property int $consignment_receipt_line_id
 * @property string $quantity
 * @property int $sort_order
 */
final class ConsignmentReturnLine extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'consignment_return_id',
        'consignment_receipt_line_id',
        'quantity',
        'sort_order',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'quantity' => 'decimal:3',
    ];

    /** @return BelongsTo<ConsignmentReturn, $this> */
    public function consignmentReturn(): BelongsTo
    {
        return $this->belongsTo(ConsignmentReturn::class, 'consignment_return_id');
    }

    /** @return BelongsTo<ConsignmentReceiptLine, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(ConsignmentReceiptLine::class, 'consignment_receipt_line_id');
    }
}

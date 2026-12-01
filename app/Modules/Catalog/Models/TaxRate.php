<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A tax rate (F3.9): a percentage effective over a date
 * range. `rate` and `effective_from` are immutable once
 * created — a rate change is a NEW record (the old one
 * is closed), so posted documents never change
 * retroactively.
 *
 * @property int $id
 * @property int $business_id
 * @property string $name
 * @property string $rate
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property bool $is_active
 */
final class TaxRate extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'name',
        'rate',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'rate' => 'decimal:2',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'is_active' => 'boolean',
    ];

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}

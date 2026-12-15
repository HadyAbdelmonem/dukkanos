<?php

declare(strict_types=1);

namespace App\Modules\Tax\Models;

use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A withholding rule (خصم وإضافة): the rate for one category
 * of payment, in force over an effective date range. Rules are
 * config-driven — no rate is hardcoded anywhere in the engine.
 * The reference rates are Minister of Finance Decree 405/2018:
 * 1% supplies / purchases / contracting, 3% services, 5%
 * commissions / brokerage and professional fees.
 *
 * @property int $id
 * @property int $business_id
 * @property string $category
 * @property string $rate
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property string $minimum_amount
 * @property bool $is_active
 */
final class WithholdingRule extends Model
{
    public const CATEGORY_SUPPLIES = 'supplies';

    public const CATEGORY_CONTRACTING = 'contracting';

    public const CATEGORY_SERVICES = 'services';

    public const CATEGORY_COMMISSIONS = 'commissions';

    public const CATEGORY_PROFESSIONAL = 'professional';

    public const CATEGORIES = [
        self::CATEGORY_SUPPLIES,
        self::CATEGORY_CONTRACTING,
        self::CATEGORY_SERVICES,
        self::CATEGORY_COMMISSIONS,
        self::CATEGORY_PROFESSIONAL,
    ];

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'category',
        'rate',
        'effective_from',
        'effective_to',
        'minimum_amount',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'minimum_amount' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}

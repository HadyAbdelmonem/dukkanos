<?php

declare(strict_types=1);

namespace App\Modules\Tax\Models;

use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A stamp duty rule (ضريبة الدمغة): the duty for one document
 * type, in force over an effective date range. Rules are
 * config-driven — no rate is hardcoded anywhere in the engine.
 * The duty is either a fixed amount per document or a
 * percentage of the document value, with an optional minimum
 * document total (below it no duty is assessed) and an
 * optional cap on the duty. The Stamp Tax Law (Law 111/1980)
 * has two kinds — a fixed tax per document and a proportional
 * tax on the value — and the shop's accountant decides which
 * of the shop's documents are dutiable and at what rate.
 *
 * @property int $id
 * @property int $business_id
 * @property string $document_type
 * @property string $calculation
 * @property string|null $amount
 * @property string|null $rate
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property string $minimum_amount
 * @property string|null $maximum_amount
 * @property bool $is_active
 */
final class StampDutyRule extends Model
{
    public const DOCUMENT_SALES_INVOICE = 'sales_invoice';

    public const DOCUMENT_RECEIPT = 'receipt';

    public const DOCUMENT_CONTRACT = 'contract';

    public const DOCUMENT_TYPES = [
        self::DOCUMENT_SALES_INVOICE,
        self::DOCUMENT_RECEIPT,
        self::DOCUMENT_CONTRACT,
    ];

    public const CALCULATION_FIXED = 'fixed';

    public const CALCULATION_PERCENTAGE = 'percentage';

    public const CALCULATIONS = [
        self::CALCULATION_FIXED,
        self::CALCULATION_PERCENTAGE,
    ];

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'document_type',
        'calculation',
        'amount',
        'rate',
        'effective_from',
        'effective_to',
        'minimum_amount',
        'maximum_amount',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'rate' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'minimum_amount' => 'decimal:4',
            'maximum_amount' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}

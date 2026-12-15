<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One monthly accounting period (F4.3). A closed
 * period refuses postings (enforced by F4.4's
 * PostingService); reopening is an explicit,
 * audited act and never rewrites history.
 *
 * @property int $id
 * @property int $business_id
 * @property string $fiscal_year
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property string $status
 */
#[Fillable(['business_id', 'fiscal_year', 'period_start', 'period_end', 'status'])]
final class AccountingPeriod extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
    ];

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Tax\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One filed VAT return (F13.1). The numbers as filed: a filed
 * return is frozen, so it never changes even when documents
 * are later corrected (corrections go in the next period via
 * credit notes). The breakdown is the computation snapshot
 * (sub-ledger + GL + reconciliation) as filed.
 *
 * @property int $id
 * @property int $business_id
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property string $status
 * @property string $output_vat
 * @property string $input_vat
 * @property string $carried_forward_in
 * @property string $carried_forward_out
 * @property string $net_payable
 * @property array<string, mixed>|null $breakdown
 * @property int|null $filed_by
 * @property Carbon|null $filed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class VatReturn extends Model
{
    use BelongsToBusiness;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_FILED = 'filed';

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'period_start',
        'period_end',
        'status',
        'output_vat',
        'input_vat',
        'carried_forward_in',
        'carried_forward_out',
        'net_payable',
        'breakdown',
        'filed_by',
        'filed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'output_vat' => 'decimal:4',
            'input_vat' => 'decimal:4',
            'carried_forward_in' => 'decimal:4',
            'carried_forward_out' => 'decimal:4',
            'net_payable' => 'decimal:4',
            'breakdown' => 'array',
            'filed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function filer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'filed_by');
    }
}

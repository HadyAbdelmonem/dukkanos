<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One payroll month for the whole shop (HR, Dec 2026). While it is a
 * draft the payslips can still be recalculated; closing it posts the
 * money to every employee statement and locks the numbers.
 */
final class PayrollRun extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'business_id',
        'period',
        'status',
        'employees_count',
        'gross_total',
        'insurance_total',
        'employer_insurance_total',
        'tax_total',
        'net_total',
        'notes',
        'created_by',
        'closed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'gross_total' => 'decimal:4',
            'insurance_total' => 'decimal:4',
            'employer_insurance_total' => 'decimal:4',
            'tax_total' => 'decimal:4',
            'net_total' => 'decimal:4',
        ];
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    /** @return HasMany<Payslip, $this> */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class)->orderBy('id');
    }
}

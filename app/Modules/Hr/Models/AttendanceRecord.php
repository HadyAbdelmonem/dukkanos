<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One employee's day (HR, Dec 2026). The status is what the owner
 * marked; the times are the ones he typed, stored as HH:MM strings so
 * nothing is converted or guessed.
 */
/**
 * @property int $id
 * @property int $business_id
 * @property int $employee_id
 * @property CarbonImmutable $date
 * @property string $status
 * @property string|null $check_in
 * @property string|null $check_out
 * @property string|null $notes
 * @property int|null $created_by
 */
final class AttendanceRecord extends Model
{
    public const STATUS_PRESENT = 'present';

    public const STATUS_ABSENT = 'absent';

    public const STATUS_LEAVE = 'leave';

    public const STATUS_REST = 'rest';

    public const STATUSES = [
        self::STATUS_PRESENT,
        self::STATUS_ABSENT,
        self::STATUS_LEAVE,
        self::STATUS_REST,
    ];

    protected $fillable = [
        'business_id',
        'employee_id',
        'date',
        'status',
        'check_in',
        'check_out',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    /**
     * TIME columns read back as HH:MM, the shape the sheet uses.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function checkIn(): Attribute
    {
        return Attribute::get(fn (?string $value): ?string => $value === null ? null : substr($value, 0, 5));
    }

    /** @return Attribute<string|null, string|null> */
    protected function checkOut(): Attribute
    {
        return Attribute::get(fn (?string $value): ?string => $value === null ? null : substr($value, 0, 5));
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}

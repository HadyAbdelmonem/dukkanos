<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One employee's day (HR, Dec 2026). The status is what the owner
 * marked; the times are the ones he typed, stored as HH:MM strings so
 * nothing is converted or guessed.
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

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}

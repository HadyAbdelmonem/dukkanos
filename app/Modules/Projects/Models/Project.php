<?php

declare(strict_types=1);

namespace App\Modules\Projects\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesReturn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A client project / contractor job (F15.2): the client, the
 * site, the dates and the status. Quotations, orders, invoices,
 * returns and expenses link to it (nullable project_id); payments
 * link DERIVED through their allocations to the project's
 * invoices, never directly. Closing the project blocks every
 * new link (D2/D6).
 *
 * @property int $id
 * @property int $business_id
 * @property int $customer_id
 * @property string $code
 * @property string $name
 * @property string|null $site_address
 * @property CarbonImmutable|null $start_date
 * @property CarbonImmutable|null $expected_end_date
 * @property string $status
 * @property string|null $notes
 * @property int $created_by
 */
final class Project extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_ON_HOLD,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'customer_id',
        'code',
        'name',
        'site_address',
        'start_date',
        'expected_end_date',
        'status',
        'notes',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'start_date' => 'date',
        'expected_end_date' => 'date',
    ];

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isClosed(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true);
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ProjectBoqLine, $this> */
    public function boqLines(): HasMany
    {
        return $this->hasMany(ProjectBoqLine::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<Quotation, $this> */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    /** @return HasMany<SalesOrder, $this> */
    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /** @return HasMany<SalesInvoice, $this> */
    public function salesInvoices(): HasMany
    {
        return $this->hasMany(SalesInvoice::class);
    }

    /** @return HasMany<SalesReturn, $this> */
    public function salesReturns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }
}

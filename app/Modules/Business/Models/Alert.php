<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * One alert (F10.5, E10.6): an open condition on one entity
 * for one rule. `dedup_key` is
 * `{rule_key}:{entity_type}:{entity_id}` — the evaluator
 * firstOrCreates among OPEN alerts only, so a condition
 * that clears and re-breaks creates a NEW row. `url` is
 * the stored deep link (a plain path under
 * /businesses/{id}/, never external). `meta` carries the
 * numbers for the list — never a cost figure (the
 * below-cost rule names the invoice only).
 *
 * @property int $id
 * @property int $business_id
 * @property int $alert_rule_id
 * @property string $rule_key
 * @property string $severity
 * @property string $title_key
 * @property array<string, string>|null $title_params
 * @property string|null $entity_type
 * @property int|null $entity_id
 * @property string $dedup_key
 * @property string $status
 * @property Carbon|null $resolved_at
 * @property string $url
 * @property array<string, string>|null $meta
 * @property string|null $recipient_read_at Only selected by
 *                                          the alert center index query (the viewer's read state).
 */
#[Fillable(['business_id', 'alert_rule_id', 'rule_key', 'severity', 'title_key', 'title_params', 'entity_type', 'entity_id', 'dedup_key', 'status', 'resolved_at', 'url', 'meta'])]
final class Alert extends Model
{
    use BelongsToBusiness;

    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_RESOLVED,
    ];

    public const SEVERITY_INFO = 'info';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_CRITICAL = 'critical';

    protected function casts(): array
    {
        return [
            'title_params' => 'array',
            'meta' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<AlertRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }

    /** @return HasMany<AlertRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(AlertRecipient::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    /**
     * Exclude alerts whose rule $userId unsubscribed from
     * in $businessId. A missing subscription row means
     * subscribed, so only an explicit enabled=false row
     * hides the rule. The recipient rows are kept: the
     * check happens at READ time, so re-subscribing
     * restores the alerts (an alert that fired while the
     * user was unsubscribed has no recipient row and stays
     * hidden — it was never delivered to them).
     *
     * @param  Builder<Alert>  $query
     */
    public function scopeNotUnsubscribed(Builder $query, int $businessId, int $userId): void
    {
        $query->whereNotExists(fn (QueryBuilder $sub): QueryBuilder => $sub->selectRaw('1')
            ->from('alert_subscriptions')
            ->whereColumn('alert_subscriptions.rule_key', 'alerts.rule_key')
            ->where('alert_subscriptions.business_id', $businessId)
            ->where('alert_subscriptions.user_id', $userId)
            ->where('alert_subscriptions.enabled', false));
    }
}

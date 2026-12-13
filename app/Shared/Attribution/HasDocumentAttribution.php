<?php

declare(strict_types=1);

namespace App\Shared\Attribution;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Phase 20 (F20.1/F20.2/F20.3, P20-ADR-01): server-set document
 * attribution.
 *
 * A document model using this trait declares:
 * - `ATTRIBUTION_POSTED_STATUSES`: the statuses that mean the
 *   document has been made effective (posted / sent / confirmed /
 *   recognised). Entering one of them stamps `posted_by` from the
 *   authenticated user in the same write as the status change, so
 *   every posting path — POS checkout, consignment, exchange,
 *   fulfilment, a future action — is covered and a failed posting
 *   rolls the stamp back with the status.
 * - optionally `ATTRIBUTION_STATUS_COLUMN` (default `status`;
 *   cash movements use `posting_status`),
 * - optionally `ATTRIBUTION_CONFIRM_ON_CREATE = true` for money
 *   documents confirmed at recording time (payments, cash
 *   movements): the confirmer reuses `approved_by`.
 *
 * Attribution is never accepted from a payload: the
 * RejectAttributionPayload middleware refuses any request carrying
 * an attribution field, these columns are not mass-assignable, and
 * a transition performed by a signed-in user overwrites any preset
 * `posted_by` with that user. A system/console transition with no
 * authenticated user keeps a preset value, else falls back to
 * `created_by` (the actor the action recorded server-side).
 *
 * @mixin Model
 */
trait HasDocumentAttribution
{
    protected static function bootHasDocumentAttribution(): void
    {
        static::creating(function (Model $model): void {
            $status = $model->getAttribute(static::attributionStatusColumn());

            if (is_string($status) && in_array($status, static::attributionPostedStatuses(), true)) {
                if ($model->getAttribute('posted_by') === null) {
                    $model->setAttribute('posted_by', $model->getAttribute('created_by') ?? Auth::id());
                }
                if ($model->getAttribute('posted_at') === null) {
                    $model->setAttribute('posted_at', now());
                }
            }

            if (static::attributionConfirmOnCreate() && $model->getAttribute('approved_by') === null) {
                $model->setAttribute('approved_by', $model->getAttribute('created_by') ?? Auth::id());
                if ($model->getAttribute('approved_at') === null) {
                    $model->setAttribute('approved_at', now());
                }
            } elseif ($model->getAttribute('approved_by') !== null && $model->getAttribute('approved_at') === null
                && in_array('approved_at', $model->getFillable(), true)) {
                $model->setAttribute('approved_at', now());
            }
        });

        static::updating(function (Model $model): void {
            $column = static::attributionStatusColumn();
            $status = $model->getAttribute($column);
            $original = $model->getOriginal($column);

            if ($model->isDirty($column)
                && is_string($status)
                && in_array($status, static::attributionPostedStatuses(), true)
                && ! (is_string($original) && in_array($original, static::attributionPostedStatuses(), true))) {
                $actorId = Auth::id();
                if ($actorId !== null) {
                    // Observed posting: the signed-in poster wins
                    // over any preset value, and the row is no
                    // longer a backfilled inference.
                    $model->setAttribute('posted_by', $actorId);
                    $model->setAttribute('posted_by_backfilled_at', null);
                } elseif ($model->getAttribute('posted_by') === null) {
                    $model->setAttribute('posted_by', $model->getAttribute('created_by'));
                }
                if ($model->getAttribute('posted_at') === null) {
                    $model->setAttribute('posted_at', now());
                }
            }

            if ($model->isDirty('approved_by')
                && $model->getAttribute('approved_by') !== null
                && ! $model->isDirty('approved_at')
                && in_array('approved_at', $model->getFillable(), true)) {
                $model->setAttribute('approved_at', now());
            }
        });
    }

    /** @return list<string> */
    protected static function attributionPostedStatuses(): array
    {
        /** @var list<string> */
        return defined(static::class.'::ATTRIBUTION_POSTED_STATUSES')
            ? constant(static::class.'::ATTRIBUTION_POSTED_STATUSES')
            : [];
    }

    protected static function attributionStatusColumn(): string
    {
        return defined(static::class.'::ATTRIBUTION_STATUS_COLUMN')
            ? (string) constant(static::class.'::ATTRIBUTION_STATUS_COLUMN')
            : 'status';
    }

    protected static function attributionConfirmOnCreate(): bool
    {
        return defined(static::class.'::ATTRIBUTION_CONFIRM_ON_CREATE')
            && (bool) constant(static::class.'::ATTRIBUTION_CONFIRM_ON_CREATE');
    }
}

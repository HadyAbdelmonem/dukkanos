<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\CollectionPromise;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Cancels an open promise (F9.6, E9.9). Only a `promised` promise
 * can be cancelled, with a reason; a kept or broken promise is
 * history and is never rewritten.
 *
 * @param  array{reason: string}  $data
 */
final class CancelCollectionPromiseAction extends Action
{
    protected function handle(mixed ...$args): CollectionPromise
    {
        /** @var Business $business */
        /** @var CollectionPromise $promise */
        /** @var array{reason: string} $data */
        /** @var User $actor */
        [$business, $promise, $data, $actor] = $args;

        if ((int) $promise->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'promise' => trans('collections.promise_not_found'),
            ]);
        }

        if (! $promise->isPromised()) {
            throw ValidationException::withMessages([
                'promise' => trans('collections.promise_not_cancellable'),
            ]);
        }

        $reason = trim((string) $data['reason']);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => trans('collections.cancel_reason_required'),
            ]);
        }

        $promise->update([
            'status' => CollectionPromise::STATUS_CANCELLED,
            'cancelled_reason' => $reason,
            'resolved_at' => now(),
        ]);

        AuditLogger::record('collections.promise_cancelled', $promise, [
            'reason' => $reason,
        ], $actor, (int) $business->getKey());

        return $promise->fresh();
    }
}

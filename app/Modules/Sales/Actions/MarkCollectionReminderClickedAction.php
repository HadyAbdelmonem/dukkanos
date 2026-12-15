<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\CollectionReminder;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Marks a WhatsApp reminder as clicked (F9.6, E9.9): the user
 * opened the wa.me link. Only a `pending` reminder moves — a
 * second click is a no-op, and a reminder in any other status
 * is refused. `clicked` is the strongest claim v1 makes: the
 * link was opened, nothing more. Delivery is never claimed.
 */
final class MarkCollectionReminderClickedAction extends Action
{
    protected function handle(mixed ...$args): CollectionReminder
    {
        /** @var Business $business */
        /** @var CollectionReminder $reminder */
        /** @var User $actor */
        [$business, $reminder, $actor] = $args;

        if ((int) $reminder->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'reminder' => trans('collections.reminder_not_found'),
            ]);
        }

        if ($reminder->status === CollectionReminder::STATUS_CLICKED) {
            return $reminder;
        }

        if ($reminder->status !== CollectionReminder::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'reminder' => trans('collections.reminder_not_pending'),
            ]);
        }

        $reminder->update(['status' => CollectionReminder::STATUS_CLICKED]);

        AuditLogger::record('collections.reminder_clicked', $reminder, [
            'channel' => $reminder->channel,
        ], $actor, (int) $business->getKey());

        return $reminder->fresh();
    }
}

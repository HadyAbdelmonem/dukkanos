<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\CableRollEvent;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Changes a cable roll's status (F3.12): only the
 * transitions in `CableRoll::TRANSITIONS` are
 * allowed, `depleted` is terminal, and depletion
 * is refused while any length remains. Every
 * transition appends an immutable history event
 * and an audit entry.
 */
final class ChangeCableRollStatusAction extends Action
{
    protected function handle(mixed ...$args): CableRoll
    {
        /** @var CableRoll $roll */
        /** @var User $actor */
        [$roll, $status, $actor] = $args;

        if ($roll->status === $status) {
            throw ValidationException::withMessages([
                'status' => trans('catalog.roll_status_same'),
            ]);
        }

        if (! $roll->canTransitionTo($status)) {
            throw ValidationException::withMessages([
                'status' => trans('catalog.roll_status_invalid'),
            ]);
        }

        if ($status === CableRoll::STATUS_DEPLETED
            && BigDecimal::of($roll->remaining_length_m)->isPositive()) {
            throw ValidationException::withMessages([
                'status' => trans('catalog.roll_depleted_remaining'),
            ]);
        }

        $from = $roll->status;
        $roll->update(['status' => $status]);

        CableRollEvent::create([
            'business_id' => $roll->business_id,
            'cable_roll_id' => $roll->getKey(),
            'type' => $status === CableRoll::STATUS_OPENED
                ? CableRollEvent::TYPE_OPENED
                : CableRollEvent::TYPE_STATUS_CHANGED,
            'from_status' => $from,
            'to_status' => $status,
            'length_m' => $roll->remaining_length_m,
            'actor_id' => $actor->getKey(),
        ]);

        AuditLogger::record('cable_rolls.status_changed', $roll, [
            'from' => $from,
            'to' => $status,
        ], $actor, $roll->business_id);

        return $roll;
    }
}

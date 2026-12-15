<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\WarrantyClaim;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Moves a warranty claim to its next status (F8.15). Only the
 * transitions in WarrantyClaim::TRANSITIONS are allowed — any other
 * move is refused. The actor and the notes are recorded on the
 * claim and in the audit log.
 *
 * @param  array{status: string, resolution_notes?: string|null}  $data
 */
final class ChangeWarrantyClaimStatusAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var WarrantyClaim $claim */
        /** @var array{status: string, resolution_notes?: string|null} $data */
        /** @var User $actor */
        [$business, $claim, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $claim->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'claim' => trans('warranty.claim_not_found'),
            ]);
        }

        $status = $data['status'];

        if (! in_array($status, WarrantyClaim::STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => trans('warranty.claim_status_invalid'),
            ]);
        }

        if (! $claim->canTransitionTo($status)) {
            throw ValidationException::withMessages([
                'status' => trans('warranty.claim_transition_invalid'),
            ]);
        }

        $notes = isset($data['resolution_notes']) && trim((string) $data['resolution_notes']) !== ''
            ? trim((string) $data['resolution_notes'])
            : null;

        $old = $claim->status;

        $claim->update([
            'status' => $status,
            'resolution_notes' => $notes ?? $claim->resolution_notes,
            'decided_by' => (int) $actor->getKey(),
            'decided_at' => CarbonImmutable::now(),
        ]);

        AuditLogger::record('warranty.claim_status_changed', $claim, [
            'old' => $old,
            'new' => $status,
            'resolution_notes' => $notes,
        ], $actor, $businessId);

        return $claim->fresh();
    }
}

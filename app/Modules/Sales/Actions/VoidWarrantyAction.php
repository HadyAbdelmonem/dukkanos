<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\Warranty;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Voids a warranty card (F8.15). The card is never deleted — voiding
 * keeps the record and its claims for the audit trail. A voided card
 * accepts no new claims and cannot be edited. The reason is required.
 */
final class VoidWarrantyAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var Warranty $warranty */
        /** @var string $reason */
        /** @var User $actor */
        [$business, $warranty, $reason, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $warranty->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'warranty' => trans('warranty.not_found'),
            ]);
        }

        if ($warranty->isVoided()) {
            throw ValidationException::withMessages([
                'warranty' => trans('warranty.already_voided'),
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'void_reason' => trans('warranty.void_reason_required'),
            ]);
        }

        $warranty->update([
            'status' => Warranty::STATUS_VOIDED,
            'voided_by' => (int) $actor->getKey(),
            'voided_at' => CarbonImmutable::now(),
            'void_reason' => trim($reason),
        ]);

        AuditLogger::record('warranty.voided', $warranty, [
            'void_reason' => trim($reason),
        ], $actor, $businessId);

        return $warranty->fresh();
    }
}

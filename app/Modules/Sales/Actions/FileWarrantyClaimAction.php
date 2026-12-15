<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\Warranty;
use App\Modules\Sales\Models\WarrantyClaim;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Files a warranty claim (F8.15). The warranty must be active and
 * unexpired — filing on a voided or expired card is refused. The
 * claim starts in `filed`; its status moves only through
 * ChangeWarrantyClaimStatusAction.
 */
final class FileWarrantyClaimAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var Warranty $warranty */
        /** @var string $description */
        /** @var User $actor */
        [$business, $warranty, $description, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $warranty->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'warranty' => trans('warranty.not_found'),
            ]);
        }

        if ($warranty->isVoided()) {
            throw ValidationException::withMessages([
                'warranty' => trans('warranty.card_voided'),
            ]);
        }

        if ($warranty->isExpired()) {
            throw ValidationException::withMessages([
                'warranty' => trans('warranty.expired'),
            ]);
        }

        if (trim($description) === '') {
            throw ValidationException::withMessages([
                'description' => trans('warranty.claim_description_required'),
            ]);
        }

        $claim = WarrantyClaim::create([
            'business_id' => $businessId,
            'warranty_id' => (int) $warranty->getKey(),
            'status' => WarrantyClaim::STATUS_FILED,
            'description' => trim($description),
            'created_by' => (int) $actor->getKey(),
        ]);

        AuditLogger::record('warranty.claim_filed', $claim, [
            'warranty_id' => (int) $warranty->getKey(),
            'warranty_number' => $warranty->warranty_number,
        ], $actor, $businessId);

        return $claim;
    }
}

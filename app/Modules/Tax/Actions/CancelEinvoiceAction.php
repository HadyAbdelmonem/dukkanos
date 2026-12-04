<?php

declare(strict_types=1);

namespace App\Modules\Tax\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Tax\Models\EinvoiceSubmission;
use App\Modules\Tax\Services\EinvoiceGatewayResolver;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a submitted (not yet cleared) submission at the
 * ETA (F13.4), within the ETA time window. A cleared,
 * rejected or already-cancelled submission cannot be
 * cancelled (refused).
 */
final class CancelEinvoiceAction extends Action
{
    protected function handle(mixed ...$args): EinvoiceSubmission
    {
        /** @var Business $business */
        /** @var EinvoiceSubmission $submission */
        /** @var User $actor */
        [$business, $submission, $actor] = $args;

        if ($submission->status !== EinvoiceSubmission::STATUS_SUBMITTED) {
            throw ValidationException::withMessages([
                'einvoice' => trans('einvoice.submission_not_cancellable'),
            ]);
        }

        if ($submission->submission_uuid === null) {
            throw ValidationException::withMessages([
                'einvoice' => trans('einvoice.submission_has_no_uuid'),
            ]);
        }

        $resolver = app(EinvoiceGatewayResolver::class);
        $connection = $resolver->connectionFor($business) ?? throw ValidationException::withMessages([
            'einvoice' => trans('einvoice.no_connection'),
        ]);

        $gateway = $resolver->for($business);
        $gateway->cancel($connection, $submission->submission_uuid);

        $submission->update(['status' => EinvoiceSubmission::STATUS_CANCELLED]);

        AuditLogger::record('tax.einvoice_cancelled', $submission, [
            'submission_uuid' => $submission->submission_uuid,
        ], $actor, (int) $business->getKey());

        return $submission;
    }
}

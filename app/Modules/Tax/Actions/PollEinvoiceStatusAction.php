<?php

declare(strict_types=1);

namespace App\Modules\Tax\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Tax\Models\EinvoiceSubmission;
use App\Modules\Tax\Services\EinvoiceGatewayResolver;
use App\Modules\Tax\Services\EinvoiceRejectedException;
use App\Modules\Tax\Services\EinvoiceRetryableException;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Polls the ETA for one submitted submission (F13.4) and
 * maps the external status onto the local one. An unknown
 * external status is logged and ignored — it never crashes
 * the poll and never flips the local status. A retryable
 * gateway failure leaves the submission as it is (the retry
 * command picks it up); a rejection marks it rejected.
 */
final class PollEinvoiceStatusAction extends Action
{
    protected function handle(mixed ...$args): EinvoiceSubmission
    {
        /** @var Business $business */
        /** @var EinvoiceSubmission $submission */
        /** @var User $actor */
        [$business, $submission, $actor] = $args;

        if ($submission->status !== EinvoiceSubmission::STATUS_SUBMITTED) {
            throw ValidationException::withMessages([
                'einvoice' => trans('einvoice.submission_not_pollable'),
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

        try {
            $result = $gateway->poll($connection, $submission->submission_uuid);
        } catch (EinvoiceRetryableException $exception) {
            $submission->update(['last_error' => $exception->getMessage()]);

            return $submission;
        } catch (EinvoiceRejectedException $exception) {
            $submission->update([
                'status' => EinvoiceSubmission::STATUS_REJECTED,
                'last_error' => $exception->getMessage().($exception->errorCodes !== [] ? ' ('.implode(', ', $exception->errorCodes).')' : ''),
            ]);

            AuditLogger::record('tax.einvoice_rejected', $submission, [
                'submission_uuid' => $submission->submission_uuid,
                'error_codes' => $exception->errorCodes,
            ], $actor, (int) $business->getKey());

            return $submission;
        }

        $external = strtolower($result['status']);

        if ($external === 'cleared' || $external === 'valid') {
            $submission->update([
                'status' => EinvoiceSubmission::STATUS_CLEARED,
                'document_uuid' => $result['document_uuid'] ?? $submission->document_uuid,
                'qr_code' => $result['qr_code'] ?? $submission->qr_code,
                'cleared_at' => CarbonImmutable::now()->toDateTimeString(),
            ]);

            AuditLogger::record('tax.einvoice_cleared', $submission, [
                'submission_uuid' => $submission->submission_uuid,
            ], $actor, (int) $business->getKey());

            return $submission;
        }

        if ($external === 'rejected' || $external === 'invalid') {
            $codes = $result['error_codes'] ?? [];

            $submission->update([
                'status' => EinvoiceSubmission::STATUS_REJECTED,
                'last_error' => 'The ETA rejected the document.'.($codes !== [] ? ' ('.implode(', ', $codes).')' : ''),
            ]);

            AuditLogger::record('tax.einvoice_rejected', $submission, [
                'submission_uuid' => $submission->submission_uuid,
                'error_codes' => $codes,
            ], $actor, (int) $business->getKey());

            return $submission;
        }

        // An unknown external status is logged and ignored —
        // the local status does not move on a status the
        // system does not understand.
        Log::warning('einvoice.unknown_status', [
            'business_id' => $business->getKey(),
            'submission_id' => $submission->getKey(),
            'submission_uuid' => $submission->submission_uuid,
            'external_status' => $external,
        ]);

        return $submission;
    }
}

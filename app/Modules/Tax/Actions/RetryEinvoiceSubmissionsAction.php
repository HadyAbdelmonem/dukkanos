<?php

declare(strict_types=1);

namespace App\Modules\Tax\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Tax\Models\EinvoiceConnection;
use App\Modules\Tax\Models\EinvoiceSubmission;
use App\Modules\Tax\Services\EinvoiceGatewayResolver;
use App\Modules\Tax\Services\EinvoiceRejectedException;
use App\Modules\Tax\Services\EinvoiceRetryableException;
use Illuminate\Support\Facades\Log;

/**
 * Retries the submitted-but-not-cleared submissions of one
 * business (F13.4). Each retry resubmits the STORED payload
 * — never a rebuilt one. If the gateway answers with a
 * DIFFERENT submission UUID than the one already stored,
 * the retry is refused and logged (recording it would
 * orphan the first submission — a duplicate external
 * submission must never be created). A retryable failure
 * raises the attempt count; a rejection marks the
 * submission rejected. Submissions at the max attempt
 * count are left for a human.
 */
final class RetryEinvoiceSubmissionsAction extends Action
{
    /** @return array{retried: int, rejected: int, refused: int} */
    protected function handle(mixed ...$args): array
    {
        /** @var Business $business */
        [$business] = $args;

        $maxAttempts = (int) config('einvoice.max_attempts', 5);
        $resolver = app(EinvoiceGatewayResolver::class);
        $gateway = $resolver->for($business);
        $connection = $resolver->connectionFor($business);

        $submissions = EinvoiceSubmission::query()
            ->where('business_id', $business->getKey())
            ->where('status', EinvoiceSubmission::STATUS_SUBMITTED)
            ->where('attempts', '<', $maxAttempts)
            ->orderBy('id')
            ->get();

        $retried = 0;
        $rejected = 0;
        $refused = 0;

        foreach ($submissions as $submission) {
            if ($submission->payload === null) {
                continue;
            }

            $effectiveConnection = $connection ?? $this->sandboxConnection($business);

            try {
                $result = $gateway->submit($effectiveConnection, $submission->payload);
            } catch (EinvoiceRetryableException $exception) {
                $submission->update([
                    'attempts' => $submission->attempts + 1,
                    'last_error' => $exception->getMessage(),
                ]);

                continue;
            } catch (EinvoiceRejectedException $exception) {
                $submission->update([
                    'status' => EinvoiceSubmission::STATUS_REJECTED,
                    'attempts' => $submission->attempts + 1,
                    'last_error' => $exception->getMessage().($exception->errorCodes !== [] ? ' ('.implode(', ', $exception->errorCodes).')' : ''),
                ]);
                $rejected++;

                continue;
            }

            // A different UUID than the stored one means the
            // gateway created a SECOND external submission —
            // refuse to record it and log it for a human.
            if ($submission->submission_uuid !== null && $result['submission_uuid'] !== $submission->submission_uuid) {
                Log::error('einvoice.duplicate_submission_uuid', [
                    'business_id' => $business->getKey(),
                    'submission_id' => $submission->getKey(),
                    'stored_uuid' => $submission->submission_uuid,
                    'returned_uuid' => $result['submission_uuid'],
                ]);
                $refused++;

                continue;
            }

            $submission->update([
                'submission_uuid' => $result['submission_uuid'],
                'document_uuid' => $result['document_uuid'],
                'attempts' => $submission->attempts + 1,
                'last_error' => null,
            ]);
            $retried++;
        }

        return ['retried' => $retried, 'rejected' => $rejected, 'refused' => $refused];
    }

    private function sandboxConnection(Business $business): EinvoiceConnection
    {
        return new EinvoiceConnection([
            'business_id' => $business->getKey(),
            'environment' => 'sandbox',
            'seller_tin' => '000000000',
            'branch_id' => '0',
            'status' => 'disconnected',
        ]);
    }
}

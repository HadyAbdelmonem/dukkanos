<?php

declare(strict_types=1);

namespace App\Modules\Tax\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Tax\Models\EinvoiceConnection;
use App\Modules\Tax\Models\EinvoiceSubmission;
use App\Modules\Tax\Services\BuildEinvoiceDocumentAction;
use App\Modules\Tax\Services\DocumentSigner;
use App\Modules\Tax\Services\EinvoiceGatewayResolver;
use App\Modules\Tax\Services\EinvoiceRejectedException;
use App\Modules\Tax\Services\EinvoiceRetryableException;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Submits one posted document to the ETA (F13.4).
 * Idempotent: a submission already exists for the document
 * → it is returned and NO second external call is made (the
 * unique business + document constraint is the backstop).
 * Otherwise the document is built, signed and submitted;
 * the UUIDs and the status are recorded and audited. A
 * retryable gateway failure (a 429, a 5xx, a timeout) leaves
 * the submission `submitted` with its attempt count raised
 * (the retry command picks it up); a validation rejection
 * (a 4xx with the ETA error codes) marks it `rejected`.
 *
 * Production is refused when the signer is null (an
 * unsigned document is never sent to ETA Production).
 * The submission posts NO journal.
 */
final class SubmitEinvoiceAction extends Action
{
    protected function handle(mixed ...$args): EinvoiceSubmission
    {
        /** @var Business $business */
        /** @var SalesInvoice|SalesReturn $document */
        /** @var User $actor */
        [$business, $document, $actor] = $args;

        $documentType = $document instanceof SalesReturn
            ? EinvoiceSubmission::DOCUMENT_SALES_RETURN
            : EinvoiceSubmission::DOCUMENT_SALES_INVOICE;

        $existing = EinvoiceSubmission::query()
            ->where('business_id', $business->getKey())
            ->where('document_type', $documentType)
            ->where('document_id', $document->getKey())
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $resolver = app(EinvoiceGatewayResolver::class);
        $connection = $resolver->connectionFor($business);
        $signer = app(DocumentSigner::class);

        if ($connection !== null && $connection->isProduction() && $signer->isNull()) {
            throw ValidationException::withMessages([
                'einvoice' => trans('einvoice.production_needs_signer'),
            ]);
        }

        // The sandbox mode has no connection row — the builder
        // and the (fake) gateway get a transient connection
        // carrying the sandbox placeholders.
        $effectiveConnection = $connection ?? $this->sandboxConnection($business);

        $built = app(BuildEinvoiceDocumentAction::class)->build($business, $effectiveConnection, $document);
        $signed = $signer->sign($built['payload']);

        $businessId = (int) $business->getKey();
        $now = CarbonImmutable::now();

        $submission = DB::transaction(function () use ($businessId, $built, $signed, $document): EinvoiceSubmission {
            return EinvoiceSubmission::create([
                'business_id' => $businessId,
                'document_type' => $built['document_type'],
                'document_id' => $built['document_id'],
                'channel' => $built['channel'],
                // A sales invoice carries its own idempotency
                // key; a return gets a fresh one.
                'idempotency_key' => $document instanceof SalesInvoice && $document->idempotency_key !== null
                    ? $document->idempotency_key
                    : (string) Str::uuid(),
                'status' => EinvoiceSubmission::STATUS_BUILT,
                'payload' => $signed,
                'attempts' => 0,
            ]);
        });

        $gateway = $resolver->for($business);

        try {
            $result = $gateway->submit($effectiveConnection, $signed);
        } catch (EinvoiceRetryableException $exception) {
            $submission->update([
                'status' => EinvoiceSubmission::STATUS_SUBMITTED,
                'attempts' => 1,
                'last_error' => $exception->getMessage(),
                'submitted_at' => $now->toDateTimeString(),
            ]);

            AuditLogger::record('tax.einvoice_submit_retryable', $submission, [
                'document_type' => $documentType,
                'document_id' => $document->getKey(),
                'error' => $exception->getMessage(),
            ], $actor, $businessId);

            return $submission;
        } catch (EinvoiceRejectedException $exception) {
            $submission->update([
                'status' => EinvoiceSubmission::STATUS_REJECTED,
                'attempts' => 1,
                'last_error' => $exception->getMessage().($exception->errorCodes !== [] ? ' ('.implode(', ', $exception->errorCodes).')' : ''),
                'submitted_at' => $now->toDateTimeString(),
            ]);

            AuditLogger::record('tax.einvoice_rejected', $submission, [
                'document_type' => $documentType,
                'document_id' => $document->getKey(),
                'error_codes' => $exception->errorCodes,
            ], $actor, $businessId);

            return $submission;
        }

        $submission->update([
            'status' => EinvoiceSubmission::STATUS_SUBMITTED,
            'submission_uuid' => $result['submission_uuid'],
            'document_uuid' => $result['document_uuid'],
            'attempts' => 1,
            'submitted_at' => $now->toDateTimeString(),
        ]);

        AuditLogger::record('tax.einvoice_submitted', $submission, [
            'document_type' => $documentType,
            'document_id' => $document->getKey(),
            'submission_uuid' => $result['submission_uuid'],
            'channel' => $built['channel'],
        ], $actor, $businessId);

        return $submission;
    }

    /**
     * The sandbox mode has no connection row — the builder
     * needs a seller TIN and a branch id, so a transient
     * (never persisted) connection carries the placeholders.
     */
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

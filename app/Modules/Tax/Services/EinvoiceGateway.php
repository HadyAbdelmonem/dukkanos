<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Tax\Models\EinvoiceConnection;

/**
 * The ETA e-invoicing gateway (F13.4, the adapter pattern).
 * The real implementation talks to the ETA API; the fake
 * implementation (in-memory, deterministic) runs in tests
 * and in the sandbox mode until the shop's own credentials
 * are configured.
 *
 * A submission returns the ETA identifiers and the status
 * the ETA assigned. A retryable failure (a 429, a 5xx, a
 * timeout) throws `EinvoiceRetryableException` — the caller
 * records the attempt and the retry command picks it up. A
 * validation rejection (a 4xx with the ETA error codes)
 * throws `EinvoiceRejectedException` with the codes — that
 * is terminal, never retried.
 */
interface EinvoiceGateway
{
    /**
     * @param  array<string, mixed>  $document  the ETA v1.0 JSON document
     * @return array{submission_uuid: string, document_uuid: string, status: string}
     */
    public function submit(EinvoiceConnection $connection, array $document): array;

    /**
     * @return array{status: string, document_uuid?: string, qr_code?: string, error_codes?: list<string>}
     */
    public function poll(EinvoiceConnection $connection, string $submissionUuid): array;

    /** @return array{status: string} */
    public function cancel(EinvoiceConnection $connection, string $submissionUuid): array;
}

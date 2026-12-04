<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Tax\Models\EinvoiceConnection;

/**
 * The in-memory ETA gateway (F13.4): deterministic, records
 * every call, and is what runs in tests and in the sandbox
 * mode until the shop's own ETA credentials are configured.
 * The tests drive its behaviour through `failNextWithTimeout`
 * and `rejectNext` — a timeout proves the retry resubmits
 * the same payload, a rejection proves the error codes are
 * recorded.
 */
final class FakeEinvoiceGateway implements EinvoiceGateway
{
    /** @var list<array<string, mixed>> */
    public array $submissions = [];

    /** @var list<string> */
    public array $polls = [];

    /** @var list<string> */
    public array $cancels = [];

    /** @var array<string, string> submission uuid => status */
    public array $statuses = [];

    /** @var array<string, array{submission_uuid: string, document_uuid: string}> payload hash => the UUIDs of its first submission */
    public array $byPayloadHash = [];

    public bool $failNextWithTimeout = false;

    /** @var list<string> */
    public array $rejectNextWithCodes = [];

    public string $nextStatus = 'cleared';

    // The dedup switch exists for the deliberate-failure
    // proof: with it off, a retry gets a NEW submission UUID
    // and the retry action must refuse to record it.
    public bool $deduplicate = true;

    /** Clears the recorded calls between tests. */
    public function reset(): void
    {
        $this->submissions = [];
        $this->polls = [];
        $this->cancels = [];
        $this->statuses = [];
        $this->byPayloadHash = [];
        $this->failNextWithTimeout = false;
        $this->rejectNextWithCodes = [];
        $this->nextStatus = 'cleared';
        $this->deduplicate = true;
    }

    public function submit(EinvoiceConnection $connection, array $document): array
    {
        // The ETA deduplicates by the document itself: an
        // identical payload resubmitted (a retry after a
        // timeout) returns the ORIGINAL submission UUIDs —
        // never a second submission.
        $hash = md5((string) json_encode($document));

        if ($this->deduplicate && isset($this->byPayloadHash[$hash])) {
            return [
                'submission_uuid' => $this->byPayloadHash[$hash]['submission_uuid'],
                'document_uuid' => $this->byPayloadHash[$hash]['document_uuid'],
                'status' => 'submitted',
            ];
        }

        if ($this->failNextWithTimeout) {
            $this->failNextWithTimeout = false;

            throw new EinvoiceRetryableException('The ETA did not answer in time (simulated timeout).');
        }

        if ($this->rejectNextWithCodes !== []) {
            $codes = $this->rejectNextWithCodes;
            $this->rejectNextWithCodes = [];

            throw new EinvoiceRejectedException('The ETA rejected the document.', $codes);
        }

        // Only a successful submission is recorded: a timeout
        // or a rejection creates no external submission. With
        // dedup off (the deliberate-failure proof) the map is
        // not written either — a refused retry must not
        // overwrite the original UUIDs.
        $this->submissions[] = $document;

        $submissionUuid = 'sub-'.str_pad((string) count($this->submissions), 4, '0', STR_PAD_LEFT).'-fake';
        $documentUuid = 'doc-'.str_pad((string) count($this->submissions), 4, '0', STR_PAD_LEFT).'-fake';

        $this->statuses[$submissionUuid] = 'submitted';

        if ($this->deduplicate) {
            $this->byPayloadHash[$hash] = [
                'submission_uuid' => $submissionUuid,
                'document_uuid' => $documentUuid,
            ];
        }

        return [
            'submission_uuid' => $submissionUuid,
            'document_uuid' => $documentUuid,
            'status' => 'submitted',
        ];
    }

    public function poll(EinvoiceConnection $connection, string $submissionUuid): array
    {
        $this->polls[] = $submissionUuid;

        $status = $this->statuses[$submissionUuid] ?? 'submitted';

        if ($status === 'submitted') {
            $status = $this->nextStatus;
            $this->statuses[$submissionUuid] = $status;
        }

        return [
            'status' => $status,
            'document_uuid' => 'doc-for-'.$submissionUuid,
            'qr_code' => $status === 'cleared' ? 'eta-qr-'.$submissionUuid : null,
        ];
    }

    public function cancel(EinvoiceConnection $connection, string $submissionUuid): array
    {
        $this->cancels[] = $submissionUuid;
        $this->statuses[$submissionUuid] = 'cancelled';

        return ['status' => 'cancelled'];
    }
}

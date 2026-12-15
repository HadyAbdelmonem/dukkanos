<?php

declare(strict_types=1);

namespace App\Modules\Tax\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tax\Models\EinvoiceConnection;
use App\Modules\Tax\Models\EinvoiceSubmission;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The ETA webhook (F13.4): the ETA calls it when a
 * submission's status changes. It carries NO session
 * authentication — the HMAC-SHA256 signature header,
 * computed over the raw body with the connection's
 * webhook secret, IS the authentication. The HMAC scheme
 * is DukkanOS's own: the ETA's official webhook format
 * must be confirmed when the shop's integration is
 * configured (the ETA portal was not checked). An invalid
 * signature is refused (401) and logged; an unknown
 * submission UUID is refused (422) and logged; an unknown
 * status is logged and ignored (200, no change); a
 * duplicate (the same UUID + the same status) is a no-op.
 * Cleared and rejected are terminal: a later webhook naming the
 * other status never flips a final submission (logged, 200 no-op
 * so the ETA does not retry a state that will not move).
 */
final class EinvoiceWebhookController extends Controller
{
    public function handle(Request $request, int $business): JsonResponse
    {
        $connection = EinvoiceConnection::query()
            ->where('business_id', $business)
            ->first();

        if ($connection === null || $connection->webhook_secret === null) {
            Log::warning('einvoice.webhook_no_connection', ['business_id' => $business]);

            return response()->json(['message' => 'No e-invoice connection.'], 404);
        }

        $signature = $request->header('X-ETA-Signature');

        if (! is_string($signature) || $signature === '' || ! hash_equals(
            hash_hmac('sha256', (string) $request->getContent(), $connection->webhook_secret),
            $signature,
        )) {
            Log::warning('einvoice.webhook_bad_signature', ['business_id' => $business]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $body = $request->json()->all();

        $submissionUuid = $body['submissionUUID'] ?? null;
        $externalStatus = $body['status'] ?? null;

        if (! is_string($submissionUuid) || $submissionUuid === '') {
            return response()->json(['message' => 'Missing submissionUUID.'], 422);
        }

        $submission = EinvoiceSubmission::query()
            ->where('business_id', $business)
            ->where('submission_uuid', $submissionUuid)
            ->first();

        if ($submission === null) {
            Log::warning('einvoice.webhook_unknown_submission', [
                'business_id' => $business,
                'submission_uuid' => $submissionUuid,
            ]);

            return response()->json(['message' => 'Unknown submission.'], 422);
        }

        if (! is_string($externalStatus) || $externalStatus === '') {
            return response()->json(['message' => 'Missing status.'], 422);
        }

        $external = strtolower($externalStatus);

        $targetStatus = match ($external) {
            'cleared', 'valid' => EinvoiceSubmission::STATUS_CLEARED,
            'rejected', 'invalid' => EinvoiceSubmission::STATUS_REJECTED,
            default => null,
        };

        if ($targetStatus !== null
            && $submission->status !== $targetStatus
            && in_array($submission->status, [EinvoiceSubmission::STATUS_CLEARED, EinvoiceSubmission::STATUS_REJECTED], true)) {
            Log::warning('einvoice.webhook_terminal_transition', [
                'business_id' => $business,
                'submission_uuid' => $submissionUuid,
                'current_status' => $submission->status,
                'external_status' => $external,
            ]);

            return response()->json(['message' => 'Already final.']);
        }

        if ($external === 'cleared' || $external === 'valid') {
            if ($submission->status === EinvoiceSubmission::STATUS_CLEARED) {
                return response()->json(['message' => 'Already cleared.']);
            }

            $submission->update([
                'status' => EinvoiceSubmission::STATUS_CLEARED,
                'qr_code' => isset($body['qrCode']) && is_string($body['qrCode']) ? $body['qrCode'] : $submission->qr_code,
                'cleared_at' => now(),
            ]);

            AuditLogger::record('tax.einvoice_cleared', $submission, [
                'submission_uuid' => $submissionUuid,
                'via' => 'webhook',
            ], null, $business);

            return response()->json(['message' => 'Cleared.']);
        }

        if ($external === 'rejected' || $external === 'invalid') {
            if ($submission->status === EinvoiceSubmission::STATUS_REJECTED) {
                return response()->json(['message' => 'Already rejected.']);
            }

            $submission->update([
                'status' => EinvoiceSubmission::STATUS_REJECTED,
                'last_error' => 'The ETA rejected the document (via webhook).',
            ]);

            AuditLogger::record('tax.einvoice_rejected', $submission, [
                'submission_uuid' => $submissionUuid,
                'via' => 'webhook',
            ], null, $business);

            return response()->json(['message' => 'Rejected.']);
        }

        // An unknown external status is logged and ignored —
        // the local status does not move on a status the
        // system does not understand.
        Log::warning('einvoice.webhook_unknown_status', [
            'business_id' => $business,
            'submission_uuid' => $submissionUuid,
            'external_status' => $external,
        ]);

        return response()->json(['message' => 'Unknown status ignored.']);
    }
}

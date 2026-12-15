<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Tax\Models\EinvoiceConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The real ETA e-invoicing gateway (F13.4): the ETA REST API
 * over Laravel's HTTP client — no vendor SDK. OAuth2
 * `client_credentials` against the ETA identity provider
 * (scope `InvoicingAPI`); the short-lived token is cached
 * for its TTL and refreshed once on a 401. Documents are
 * POSTed as JSON to the preprod or production base URL.
 *
 * The ETA validates asynchronously: a 202 means the document
 * was accepted for validation (status `submitted` — the
 * caller polls for cleared/rejected). A 4xx is a validation
 * rejection (terminal, with the ETA error codes). A 429, a
 * 5xx or a timeout is retryable.
 *
 * The e-receipt channel is refused here until its base URL
 * is verified from the official docs (config `ereceipt_api_base`
 * is null) — no URL is guessed.
 */
final class EtaEinvoiceGateway implements EinvoiceGateway
{
    public function submit(EinvoiceConnection $connection, array $document): array
    {
        $channel = $document['channel'] ?? 'b2b';

        if ($channel === 'b2c' && config('einvoice.ereceipt_api_base') === null) {
            throw new \RuntimeException('The ETA e-receipt endpoint is not configured yet (config einvoice.ereceipt_api_base).');
        }

        $response = $this->request($connection, function (string $token) use ($connection, $document): Response {
            return Http::withToken($token)
                ->asJson()
                ->timeout(30)
                ->post($this->baseUrl($connection).'/api/v1.0/documents', [$document]);
        });

        $status = $response->status();

        if ($status === 202 || $status === 200) {
            $submissionUuid = $response->json('submissionUUID');
            $documentUuid = $response->json('documentUUID');

            if (! is_string($submissionUuid) || $submissionUuid === '' || ! is_string($documentUuid) || $documentUuid === '') {
                throw new \RuntimeException('The ETA accepted the document but returned no UUIDs.');
            }

            return [
                'submission_uuid' => $submissionUuid,
                'document_uuid' => $documentUuid,
                'status' => 'submitted',
            ];
        }

        if ($status >= 400 && $status < 500) {
            throw new EinvoiceRejectedException(
                'The ETA rejected the document.',
                $this->errorCodes($response),
            );
        }

        throw new EinvoiceRetryableException("The ETA answered with HTTP {$status} — the submission will be retried.");
    }

    public function poll(EinvoiceConnection $connection, string $submissionUuid): array
    {
        $response = $this->request($connection, function (string $token) use ($connection, $submissionUuid): Response {
            return Http::withToken($token)
                ->timeout(30)
                ->get($this->baseUrl($connection)."/api/v1.0/documents/{$submissionUuid}");
        });

        $status = $response->status();

        if ($status === 404) {
            return ['status' => 'unknown'];
        }

        if ($status >= 500 || $status === 429) {
            throw new EinvoiceRetryableException("The ETA answered with HTTP {$status} while polling.");
        }

        if ($status >= 400) {
            throw new EinvoiceRejectedException('The ETA rejected the poll request.', $this->errorCodes($response));
        }

        $etaStatus = $response->json('status');

        return [
            'status' => is_string($etaStatus) ? strtolower($etaStatus) : 'unknown',
            'document_uuid' => $response->json('documentUUID'),
            'qr_code' => $response->json('qrCode'),
            'error_codes' => $this->errorCodes($response),
        ];
    }

    public function cancel(EinvoiceConnection $connection, string $submissionUuid): array
    {
        $response = $this->request($connection, function (string $token) use ($connection, $submissionUuid): Response {
            return Http::withToken($token)
                ->asJson()
                ->timeout(30)
                ->post($this->baseUrl($connection)."/api/v1.0/documents/{$submissionUuid}/cancel");
        });

        $status = $response->status();

        if ($status >= 500 || $status === 429) {
            throw new EinvoiceRetryableException("The ETA answered with HTTP {$status} while cancelling.");
        }

        if ($status >= 400) {
            throw new EinvoiceRejectedException('The ETA refused to cancel the document.', $this->errorCodes($response));
        }

        return ['status' => 'cancelled'];
    }

    public function testConnection(EinvoiceConnection $connection): bool
    {
        try {
            $this->accessToken($connection, true);

            return true;
        } catch (ConnectionException) {
            return false;
        } catch (\RuntimeException) {
            return false;
        }
    }

    private function baseUrl(EinvoiceConnection $connection): string
    {
        return $connection->isProduction()
            ? (string) config('einvoice.api_base_production')
            : (string) config('einvoice.api_base_sandbox');
    }

    /**
     * Runs the call with the cached token; on a 401 the token
     * is fetched once more and the call retried. A connection
     * failure (no answer at all) is retryable.
     *
     * @param  callable(string): Response  $call
     */
    private function request(EinvoiceConnection $connection, callable $call): Response
    {
        try {
            $response = $call($this->accessToken($connection));
        } catch (ConnectionException $exception) {
            throw new EinvoiceRetryableException('The ETA did not answer in time.', 0, $exception);
        }

        if ($response->status() === 401) {
            $response = $call($this->accessToken($connection, true));
        }

        return $response;
    }

    private function accessToken(EinvoiceConnection $connection, bool $forceRefresh = false): string
    {
        $key = 'einvoice-token-'.$connection->getKey();

        if (! $forceRefresh) {
            $cached = Cache::get($key);

            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $response = Http::asForm()
            ->timeout(30)
            ->post((string) config('einvoice.identity_url'), [
                'grant_type' => 'client_credentials',
                'client_id' => $connection->client_id,
                'client_secret' => $connection->client_secret,
                'scope' => 'InvoicingAPI',
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('The ETA identity provider refused the credentials.');
        }

        $token = $response->json('access_token');
        $expiresIn = $response->json('expires_in');

        if (! is_string($token) || $token === '') {
            throw new \RuntimeException('The ETA identity provider returned no access token.');
        }

        // Cache for the token's TTL minus a minute of slack.
        $ttl = is_numeric($expiresIn) ? max(60, (int) $expiresIn - 60) : 900;
        Cache::put($key, $token, $ttl);

        return $token;
    }

    /** @return list<string> */
    private function errorCodes(Response $response): array
    {
        $body = $response->json();

        if (! is_array($body)) {
            return [];
        }

        $codes = $body['errorCodes'] ?? $body['errors'] ?? [];

        if (! is_array($codes)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (mixed $code): ?string => is_string($code) ? $code : (is_array($code) && isset($code['code']) && is_string($code['code']) ? $code['code'] : null),
            $codes,
        )));
    }
}

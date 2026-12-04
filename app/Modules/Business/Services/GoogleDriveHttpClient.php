<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\DriveConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The real Google Drive client (F12.12): Drive REST API v3 over
 * Laravel's HTTP client — no Google SDK dependency. The access
 * token comes from the business's connection; a 401 refreshes the
 * token once and retries. Single-shot multipart upload only — a
 * large backup needs the resumable upload protocol (a later phase).
 */
final class GoogleDriveHttpClient implements DriveClient
{
    private const API_BASE = 'https://www.googleapis.com/drive/v3';

    private const UPLOAD_BASE = 'https://www.googleapis.com/upload/drive/v3';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function __construct(
        private readonly DriveConnection $connection,
    ) {}

    public function upload(string $folderId, string $name, string $contents): string
    {
        $response = $this->request(function () use ($folderId, $name, $contents): Response {
            $boundary = 'dukkanos-'.bin2hex(random_bytes(8));
            $body = "--{$boundary}\r\n"
                ."Content-Type: application/json; charset=UTF-8\r\n\r\n"
                .(string) json_encode(['name' => $name, 'parents' => [$folderId]], JSON_UNESCAPED_UNICODE)
                ."\r\n--{$boundary}\r\n"
                ."Content-Type: application/octet-stream\r\n\r\n"
                .$contents
                ."\r\n--{$boundary}--";

            return Http::withToken($this->connection->access_token)
                ->withHeaders(['Content-Type' => "multipart/related; boundary={$boundary}"])
                ->withBody($body, "multipart/related; boundary={$boundary}")
                ->post(self::UPLOAD_BASE.'/files?uploadType=multipart');
        });

        $id = $response->json('id');

        if (! is_string($id) || $id === '') {
            throw new \RuntimeException('Google Drive upload did not return a file id.');
        }

        return $id;
    }

    public function get(string $fileId): string
    {
        $response = $this->request(fn (): Response => Http::withToken($this->connection->access_token)
            ->get(self::API_BASE."/files/{$fileId}", ['alt' => 'media']));

        return $response->body();
    }

    public function exists(string $fileId): bool
    {
        $response = $this->request(fn (): Response => Http::withToken($this->connection->access_token)
            ->get(self::API_BASE."/files/{$fileId}", ['fields' => 'id']), true);

        return $response->status() !== 404;
    }

    public function delete(string $fileId): void
    {
        $this->request(fn (): Response => Http::withToken($this->connection->access_token)
            ->delete(self::API_BASE."/files/{$fileId}"));
    }

    public function size(string $fileId): int
    {
        $response = $this->request(fn (): Response => Http::withToken($this->connection->access_token)
            ->get(self::API_BASE."/files/{$fileId}", ['fields' => 'size']));

        $size = $response->json('size');

        if (! is_numeric($size)) {
            throw new \RuntimeException('Google Drive did not return a file size.');
        }

        return (int) $size;
    }

    public function createFolder(string $name, ?string $parentId = null): string
    {
        $metadata = [
            'name' => $name,
            'mimeType' => 'application/vnd.google-apps.folder',
        ];

        if ($parentId !== null) {
            $metadata['parents'] = [$parentId];
        }

        $response = $this->request(fn (): Response => Http::withToken($this->connection->access_token)
            ->asJson()
            ->post(self::API_BASE.'/files', $metadata));

        $id = $response->json('id');

        if (! is_string($id) || $id === '') {
            throw new \RuntimeException('Google Drive did not return a folder id.');
        }

        return $id;
    }

    public function findByName(string $folderId, string $name): ?string
    {
        $response = $this->request(fn (): Response => Http::withToken($this->connection->access_token)
            ->get(self::API_BASE.'/files', [
                'q' => "'{$folderId}' in parents and name = '{$name}' and trashed = false",
                'fields' => 'files(id,name)',
                'pageSize' => 1,
            ]));

        $files = $response->json('files');

        if (! is_array($files) || $files === []) {
            return null;
        }

        $first = $files[0];

        return is_array($first) && isset($first['id']) && is_string($first['id'])
            ? $first['id']
            : null;
    }

    /** @return array{limit: int|null, used: int} */
    public function quota(): array
    {
        $response = $this->request(fn (): Response => Http::withToken($this->connection->access_token)
            ->get(self::API_BASE.'/about', ['fields' => 'storageQuota']));

        $quota = $response->json('storageQuota');

        if (! is_array($quota)) {
            throw new \RuntimeException('Google Drive did not return a storage quota.');
        }

        return [
            'limit' => isset($quota['limit']) && is_numeric($quota['limit']) ? (int) $quota['limit'] : null,
            'used' => isset($quota['usage']) && is_numeric($quota['usage']) ? (int) $quota['usage'] : 0,
        ];
    }

    /**
     * Runs the call; on a 401 with a refresh token, refreshes the
     * access token once and retries. Any non-successful response
     * after that throws — the caller decides what a Drive failure
     * means (the backup copy never fails the local point). A 404 is
     * returned, not thrown, when $allowNotFound is set (exists()).
     */
    private function request(callable $call, bool $allowNotFound = false): Response
    {
        $response = $call();

        if ($response->status() === 401 && $this->connection->refresh_token !== null) {
            $this->refreshAccessToken();
            $response = $call();
        }

        if ($allowNotFound && $response->status() === 404) {
            return $response;
        }

        if (! $response->successful()) {
            throw new \RuntimeException("Google Drive request failed with status {$response->status()}.");
        }

        return $response;
    }

    private function refreshAccessToken(): void
    {
        $clientId = (string) config('backup.drive_client_id');
        $clientSecret = (string) config('backup.drive_client_secret');

        $response = Http::asForm()->post(self::TOKEN_URL, [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'refresh_token' => $this->connection->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if (! $response->successful()) {
            $this->connection->update([
                'status' => DriveConnection::STATUS_ERROR,
                'last_error' => 'Google token refresh failed.',
            ]);

            throw new \RuntimeException('Google token refresh failed.');
        }

        $accessToken = $response->json('access_token');
        $expiresIn = $response->json('expires_in');

        if (! is_string($accessToken) || $accessToken === '') {
            throw new \RuntimeException('Google token refresh did not return an access token.');
        }

        $this->connection->update([
            'access_token' => $accessToken,
            'token_expires_at' => CarbonImmutable::now()->addSeconds(is_numeric($expiresIn) ? (int) $expiresIn : 3600),
            'status' => DriveConnection::STATUS_CONNECTED,
            'last_error' => null,
        ]);
    }
}

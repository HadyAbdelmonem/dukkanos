<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\DriveConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

/**
 * The Google Drive OAuth flow (F12.12): the authorization URL, the
 * code exchange, the disconnect/revoke, and the connection test.
 * Narrowest scope (`drive.file` — only files the app created),
 * `access_type=offline` + `prompt=consent` so a refresh token is
 * issued. No token ever leaves the server: the tokens live in the
 * `drive_connections` row, encrypted.
 */
final class GoogleDriveOAuthService
{
    /** The narrowest scope: only files this app created. */
    public const SCOPE = 'https://www.googleapis.com/auth/drive.file';

    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    /** The test file the owner can upload to prove the connection works. */
    public const TEST_FILE_NAME = 'dukkanos-connection-test.txt';

    public function authorizationUrl(Business $business, string $state): string
    {
        $clientId = (string) config('backup.drive_client_id');

        if ($clientId === '') {
            throw new \RuntimeException('Google Drive is not configured: the OAuth client id is missing.');
        }

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => route('businesses.backups.drive.callback', $business),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
            'include_granted_scopes' => 'true',
        ]);

        return self::AUTH_URL.'?'.$query;
    }

    /**
     * Exchanges the authorization code for tokens, stores the
     * connection, and creates the business's folder
     * (`DukkanOS Backups/<Business Name>/`).
     */
    public function exchangeCode(Business $business, string $code): DriveConnection
    {
        $clientId = (string) config('backup.drive_client_id');
        $clientSecret = (string) config('backup.drive_client_secret');

        if ($clientId === '' || $clientSecret === '') {
            throw new \RuntimeException('Google Drive is not configured: the OAuth client credentials are missing.');
        }

        $response = Http::asForm()->post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => route('businesses.backups.drive.callback', $business),
            'grant_type' => 'authorization_code',
        ]);

        if (! $response->successful()) {
            throw new \RuntimeException('Google token exchange failed.');
        }

        $accessToken = $response->json('access_token');
        $refreshToken = $response->json('refresh_token');
        $expiresIn = $response->json('expires_in');

        if (! is_string($accessToken) || $accessToken === '') {
            throw new \RuntimeException('Google token exchange did not return an access token.');
        }

        $connection = DriveConnection::query()->updateOrCreate(
            ['business_id' => $business->getKey()],
            [
                'access_token' => $accessToken,
                'refresh_token' => is_string($refreshToken) ? $refreshToken : null,
                'token_expires_at' => CarbonImmutable::now()->addSeconds(is_numeric($expiresIn) ? (int) $expiresIn : 3600),
                'status' => DriveConnection::STATUS_CONNECTED,
                'last_error' => null,
            ],
        );

        $folderName = "DukkanOS Backups/{$business->name}";
        $folderId = $this->clientFor($connection)->createFolder($folderName);

        $connection->update([
            'drive_folder_id' => $folderId,
            'drive_folder_name' => $folderName,
        ]);

        return $connection->fresh();
    }

    /**
     * Revokes the token at Google and deletes the stored tokens.
     * The Drive files are left alone — they are the customer's
     * files, and disconnecting must never delete them. A failed
     * revoke does not block deleting the stored tokens.
     */
    public function disconnect(Business $business): void
    {
        $connection = DriveConnection::query()
            ->where('business_id', $business->getKey())
            ->first();

        if ($connection === null) {
            return;
        }

        try {
            Http::asForm()->post(self::REVOKE_URL, ['token' => $connection->access_token]);
        } catch (\Throwable) {
            // The tokens are deleted below regardless.
        }

        $connection->delete();
    }

    /**
     * Uploads a tiny test file to the business folder, reads it
     * back, compares it, and deletes it. Returns true only when the
     * round-trip matched. Throws when Drive cannot be reached.
     */
    public function testUpload(Business $business): bool
    {
        $connection = DriveConnection::query()
            ->where('business_id', $business->getKey())
            ->firstOrFail();

        if ($connection->drive_folder_id === null) {
            throw new \RuntimeException('The Drive folder is not set for this business.');
        }

        $client = $this->clientFor($connection);
        $contents = 'dukkanos-connection-test '.CarbonImmutable::now()->toIso8601String();
        $fileId = $client->upload($connection->drive_folder_id, self::TEST_FILE_NAME, $contents);
        $readBack = $client->get($fileId);
        $client->delete($fileId);

        $ok = $readBack === $contents;

        $connection->update([
            'last_health_at' => CarbonImmutable::now(),
            'status' => $ok ? DriveConnection::STATUS_CONNECTED : DriveConnection::STATUS_ERROR,
            'last_error' => $ok ? null : 'The Drive test upload did not read back the same contents.',
        ]);

        return $ok;
    }

    public function clientFor(DriveConnection $connection): DriveClient
    {
        /** @var DriveClient $client */
        $client = app(DriveClient::class, ['connection' => $connection]);

        return $client;
    }
}

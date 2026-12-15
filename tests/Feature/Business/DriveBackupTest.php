<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\DriveConnection;
use App\Modules\Business\Services\BackupRunner;
use App\Modules\Business\Services\GoogleDriveBackupDestination;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
    DrvFakeDrive::reset();
    DrvFakeDrive::fake();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * An in-memory Google Drive (F12.12 tests): the fake answers the
 * token endpoint, the multipart upload, the file metadata/download/
 * delete calls, the folder creation, the name lookup and the quota —
 * and it stores the uploaded bytes, so a download returns exactly
 * what was uploaded. Nothing here ever touches the real Google.
 */
final class DrvFakeDrive
{
    /** @var array<string, array{name: string, folder: string, contents: string}> */
    public static array $files = [];

    /** @var list<array{method: string, url: string}> */
    public static array $requests = [];

    public static int $uploadCount = 0;

    public static bool $failUploads = false;

    public static function reset(): void
    {
        self::$files = [];
        self::$requests = [];
        self::$uploadCount = 0;
        self::$failUploads = false;
    }

    public static function fake(): void
    {
        Http::fake(function (HttpRequest $request) {
            $url = $request->url();
            $path = strtok($url, '?');
            $method = $request->method();

            self::$requests[] = ['method' => $method, 'url' => $url];

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                $data = $request->data();

                if (($data['grant_type'] ?? '') === 'refresh_token') {
                    return Http::response([
                        'access_token' => 'drv-access-refreshed',
                        'expires_in' => 3600,
                        'token_type' => 'Bearer',
                    ], 200);
                }

                return Http::response([
                    'access_token' => 'drv-access-1',
                    'refresh_token' => 'drv-refresh-1',
                    'expires_in' => 3600,
                    'token_type' => 'Bearer',
                ], 200);
            }

            if (str_contains($url, 'oauth2.googleapis.com/revoke')) {
                return Http::response('', 200);
            }

            if (str_contains($url, '/upload/drive/v3/files')) {
                if (self::$failUploads) {
                    return Http::response(['error' => ['code' => 500]], 500);
                }

                // PSR-7 getHeader() returns the values as an array.
                $authHeaders = $request->header('Authorization');
                $auth = $authHeaders[0] ?? '';

                if ($auth === 'Bearer drv-access-expired') {
                    return Http::response(['error' => ['code' => 401, 'message' => 'Invalid Credentials']], 401);
                }

                $body = (string) $request->toPsrRequest()->getBody();
                [$name, $parents, $contents] = self::parseMultipart($body);

                self::$uploadCount++;
                $id = 'drv-file-'.self::$uploadCount;
                self::$files[$id] = [
                    'name' => $name,
                    'folder' => $parents[0] ?? '',
                    'contents' => $contents,
                ];

                return Http::response(['id' => $id, 'name' => $name], 200);
            }

            if (str_contains($url, '/drive/v3/about')) {
                return Http::response(['storageQuota' => ['limit' => '16106127360', 'usage' => '123456']], 200);
            }

            if ($method === 'POST' && str_ends_with((string) $path, '/drive/v3/files')) {
                $data = $request->data();

                return Http::response([
                    'id' => 'drv-folder-1',
                    'name' => $data['name'] ?? 'folder',
                ], 200);
            }

            if (preg_match('#/drive/v3/files/([^/?]+)#', $url, $m) === 1) {
                $id = $m[1];

                if ($method === 'GET' && str_contains($url, 'alt=media')) {
                    return isset(self::$files[$id])
                        ? Http::response(self::$files[$id]['contents'], 200)
                        : Http::response(['error' => ['code' => 404]], 404);
                }

                if ($method === 'GET') {
                    return isset(self::$files[$id])
                        ? Http::response(['id' => $id, 'size' => (string) strlen(self::$files[$id]['contents'])], 200)
                        : Http::response(['error' => ['code' => 404]], 404);
                }

                if ($method === 'DELETE') {
                    unset(self::$files[$id]);

                    return Http::response('', 204);
                }
            }

            if ($method === 'GET' && str_ends_with((string) $path, '/drive/v3/files')) {
                $decoded = urldecode($url);
                preg_match("/name = '([^']+)'/", $decoded, $nm);
                $name = $nm[1] ?? '';
                $found = [];

                foreach (self::$files as $id => $file) {
                    if ($file['name'] === $name) {
                        $found[] = ['id' => $id, 'name' => $name, 'size' => (string) strlen($file['contents'])];
                    }
                }

                return Http::response(['files' => $found], 200);
            }

            return Http::response(['error' => ['code' => 404]], 404);
        });
    }

    /** @return array{0: string, 1: list<string>, 2: string} */
    private static function parseMultipart(string $body): array
    {
        preg_match('/^--([^\r\n]+)/', $body, $bm);
        $boundary = $bm[1] ?? 'boundary';

        $firstSep = strpos($body, "\r\n\r\n");
        $jsonStart = $firstSep === false ? 0 : $firstSep + 4;
        $secondBoundary = strpos($body, "\r\n--", $jsonStart);
        $json = $secondBoundary === false ? '{}' : substr($body, $jsonStart, $secondBoundary - $jsonStart);
        $decoded = json_decode($json);
        $meta = $decoded instanceof stdClass ? (array) $decoded : [];

        $name = isset($meta['name']) && is_string($meta['name']) ? $meta['name'] : '';
        $parents = isset($meta['parents']) && is_array($meta['parents'])
            ? array_values(array_filter($meta['parents'], 'is_string'))
            : [];

        $secondSep = $secondBoundary === false ? false : strpos($body, "\r\n\r\n", $secondBoundary);
        $contentsStart = $secondSep === false ? strlen($body) : $secondSep + 4;
        $endMarker = "\r\n--{$boundary}--";
        $contentsEnd = strrpos($body, $endMarker);
        $contents = $contentsEnd === false ? '' : substr($body, $contentsStart, $contentsEnd - $contentsStart);

        return [$name, $parents, $contents];
    }
}

/** @return array{0: Business, 1: User} */
function drvBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    return [$business, $owner];
}

function drvOpenGate(Business $business): void
{
    config([
        'backup.drive_enabled' => true,
        'backup.drive_client_id' => 'drv-test-client',
        'backup.drive_client_secret' => 'drv-test-secret',
    ]);

    $business->settings()->firstOrFail()->update([
        'drive_approval_ref' => 'Google approval ref #2026-001',
        'drive_approval_recorded_at' => CarbonImmutable::now(),
    ]);
}

/** Connects the business's Drive account through the real OAuth flow (faked Google). */
function drvConnect(Business $business): DriveConnection
{
    drvOpenGate($business);

    $state = 'drv-state-'.bin2hex(random_bytes(8));
    Cache::put("drive-oauth-state:{$business->getKey()}", $state, 600);

    get("/businesses/{$business->getKey()}/backups/drive/callback?state={$state}&code=drv-code-1")
        ->assertRedirect("/businesses/{$business->getKey()}/backups");

    return DriveConnection::query()->where('business_id', $business->getKey())->firstOrFail();
}

it('gate closed by default: the backup runs locally and Drive is never touched', function () {
    [$business] = drvBusiness();

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());

    expect($point->status)->toBe(BackupPoint::STATUS_SUCCEEDED)
        ->and($point->drive_file_id)->toBeNull()
        ->and(DrvFakeDrive::$uploadCount)->toBe(0);

    get("/businesses/{$business->getKey()}/backups")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('drive.configEnabled', false)
            ->where('drive.approvalRecorded', false)
            ->where('drive.connected', false)
            ->where('drive.gateReason', 'backups.drive_gate_config'));
});

it('one lock is not enough: config alone or approval alone still refuses', function () {
    [$business, $owner] = drvBusiness();

    // Config ON (with credentials) but no approval ref.
    config([
        'backup.drive_enabled' => true,
        'backup.drive_client_id' => 'drv-test-client',
        'backup.drive_client_secret' => 'drv-test-secret',
    ]);
    actingAs($owner);

    get("/businesses/{$business->getKey()}/backups/drive/connect")->assertForbidden();

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());
    expect($point->drive_file_id)->toBeNull()
        ->and(DrvFakeDrive::$uploadCount)->toBe(0);

    // Approval recorded, config OFF.
    config(['backup.drive_enabled' => false]);
    $business->settings()->firstOrFail()->update([
        'drive_approval_ref' => 'Google approval ref #2026-001',
        'drive_approval_recorded_at' => CarbonImmutable::now(),
    ]);

    get("/businesses/{$business->getKey()}/backups/drive/connect")->assertForbidden();
});

it('gate open: connect stores encrypted tokens, creates the folder, and the backup copies to Drive', function () {
    [$business] = drvBusiness();

    $connection = drvConnect($business);

    expect($connection->isConnected())->toBeTrue()
        ->and($connection->drive_folder_id)->toBe('drv-folder-1')
        ->and($connection->drive_folder_name)->toBe("DukkanOS Backups/{$business->name}")
        // The stored value is ciphertext, never the plaintext token.
        ->and($connection->getRawOriginal('access_token'))->not->toBe('drv-access-1')
        ->and($connection->getRawOriginal('refresh_token'))->not->toBe('drv-refresh-1')
        // …but the model decrypts it back for use.
        ->and($connection->access_token)->toBe('drv-access-1');

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());
    $point = $point->fresh();

    expect($point->status)->toBe(BackupPoint::STATUS_SUCCEEDED)
        ->and($point->drive_file_id)->not->toBeNull()
        ->and($point->drive_copied_at)->not->toBeNull()
        ->and(DrvFakeDrive::$uploadCount)->toBe(1);

    // The copy lands in the business folder with the point's file name…
    $uploaded = DrvFakeDrive::$files[(string) $point->drive_file_id];
    expect($uploaded['folder'])->toBe('drv-folder-1')
        ->and($uploaded['name'])->toBe(basename((string) $point->storage_path));

    // …and the Drive copy verifies: downloading it hashes to the point's checksum.
    $downloaded = app(GoogleDriveBackupDestination::class)->get((string) $point->storage_path);
    expect(hash('sha256', $downloaded))->toBe($point->checksum);

    // The center shows the connection + quota, and no token anywhere on the page.
    get("/businesses/{$business->getKey()}/backups")
        ->assertOk()
        ->assertDontSee('drv-access-1')
        ->assertDontSee('drv-refresh-1')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('drive.connected', true)
            ->where('drive.folderName', "DukkanOS Backups/{$business->name}")
            ->where('drive.quota.used', 123456)
            ->where('drive.quota.limit', 16106127360));
});

it('an expired access token is refreshed and the copy still lands', function () {
    [$business] = drvBusiness();
    $connection = drvConnect($business);

    $connection->update([
        'access_token' => 'drv-access-expired',
        'token_expires_at' => CarbonImmutable::now()->subHour(),
    ]);

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());

    expect($point->status)->toBe(BackupPoint::STATUS_SUCCEEDED)
        ->and($point->fresh()->drive_file_id)->not->toBeNull()
        ->and($connection->fresh()->access_token)->toBe('drv-access-refreshed');
});

it('disconnect revokes, deletes the stored tokens, and leaves the Drive files alone', function () {
    [$business] = drvBusiness();
    drvConnect($business);

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());
    $driveFileId = (string) $point->fresh()->drive_file_id;
    expect($driveFileId)->not->toBe('');

    post("/businesses/{$business->getKey()}/backups/drive/disconnect")->assertRedirect();

    expect(DriveConnection::query()->where('business_id', $business->getKey())->exists())->toBeFalse()
        // The backup file is still on Drive — disconnect never deletes customer files.
        ->and(DrvFakeDrive::$files)->toHaveKey($driveFileId)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'backups.drive_disconnected')->exists())->toBeTrue();

    // And the revoke call went to Google.
    $revoked = collect(DrvFakeDrive::$requests)->contains(
        fn (array $request): bool => $request['method'] === 'POST' && str_contains($request['url'], 'oauth2.googleapis.com/revoke'),
    );
    expect($revoked)->toBeTrue();

    // After disconnect the business falls back to local-only.
    $next = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now()->addHour());
    expect($next->fresh()->drive_file_id)->toBeNull();
});

it('a Drive copy failure does not fail the local point', function () {
    [$business] = drvBusiness();
    drvConnect($business);

    DrvFakeDrive::$failUploads = true;

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());

    expect($point->status)->toBe(BackupPoint::STATUS_SUCCEEDED)
        ->and($point->fresh()->drive_file_id)->toBeNull()
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'backups.drive_copy_failed')->exists())->toBeTrue();
});

it('the test upload round-trips a tiny file and deletes it', function () {
    [$business] = drvBusiness();
    drvConnect($business);

    post("/businesses/{$business->getKey()}/backups/drive/test")->assertRedirect();

    // The test file was uploaded, read back, and deleted — it is gone now.
    $testFileStillThere = collect(DrvFakeDrive::$files)->contains(
        fn (array $file): bool => $file['name'] === 'dukkanos-connection-test.txt',
    );
    expect($testFileStillThere)->toBeFalse();

    $deleted = collect(DrvFakeDrive::$requests)->contains(
        fn (array $request): bool => $request['method'] === 'DELETE',
    );
    expect($deleted)->toBeTrue()
        ->and(DriveConnection::query()->where('business_id', $business->getKey())->firstOrFail()->last_health_at)->not->toBeNull();
});

it('the manager holds backup.manage but Drive is owner-only', function () {
    [$business] = drvBusiness();

    $manager = createUser();
    addMemberWithRole($manager, $business, 'manager');
    actingAs($manager);

    post("/businesses/{$business->getKey()}/backups/drive/approval", ['approval_ref' => 'ref'])->assertForbidden();
    get("/businesses/{$business->getKey()}/backups/drive/connect")->assertForbidden();
    post("/businesses/{$business->getKey()}/backups/drive/disconnect")->assertForbidden();
    post("/businesses/{$business->getKey()}/backups/drive/test")->assertForbidden();
});

it('tenant isolation: another business cannot touch this business Drive connection', function () {
    [$business] = drvBusiness();
    drvConnect($business);

    [$otherBusiness, $otherOwner] = drvBusiness();
    actingAs($otherOwner);

    get("/businesses/{$business->getKey()}/backups/drive/connect")->assertNotFound();
    post("/businesses/{$business->getKey()}/backups/drive/disconnect")->assertNotFound();
    post("/businesses/{$business->getKey()}/backups/drive/test")->assertNotFound();
});

it('closing the gate after connecting stops the copy', function () {
    [$business] = drvBusiness();
    drvConnect($business);

    $first = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());
    expect($first->fresh()->drive_file_id)->not->toBeNull()
        ->and(DrvFakeDrive::$uploadCount)->toBe(1);

    // The deploy switch is turned off — the connection still
    // exists, but no further copy may happen.
    config(['backup.drive_enabled' => false]);

    $second = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now()->addHour());

    expect($second->status)->toBe(BackupPoint::STATUS_SUCCEEDED)
        ->and($second->fresh()->drive_file_id)->toBeNull()
        ->and(DrvFakeDrive::$uploadCount)->toBe(1);
});

it('the callback refuses a mismatched OAuth state', function () {
    [$business] = drvBusiness();
    drvOpenGate($business);

    Cache::put("drive-oauth-state:{$business->getKey()}", 'drv-real-state', 600);

    get("/businesses/{$business->getKey()}/backups/drive/callback?state=drv-wrong-state&code=drv-code-1")
        ->assertForbidden();

    expect(DriveConnection::query()->where('business_id', $business->getKey())->exists())->toBeFalse();
});

it('recording the approval is audited and opens the gate', function () {
    [$business] = drvBusiness();
    config(['backup.drive_enabled' => true]);

    post("/businesses/{$business->getKey()}/backups/drive/approval", ['approval_ref' => 'Google approval ref #2026-001'])
        ->assertRedirect();

    expect($business->settings()->firstOrFail()->drive_approval_ref)->toBe('Google approval ref #2026-001')
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'backups.drive_approval_recorded')->exists())->toBeTrue();

    post("/businesses/{$business->getKey()}/backups/drive/approval", ['approval_ref' => ''])->assertSessionHasErrors('approval_ref');
});

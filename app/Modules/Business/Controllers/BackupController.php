<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\BackupRestore;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\DriveConnection;
use App\Modules\Business\Requests\RecordDriveApprovalRequest;
use App\Modules\Business\Services\BackupDestination;
use App\Modules\Business\Services\BackupRestoreService;
use App\Modules\Business\Services\BackupRunner;
use App\Modules\Business\Services\DriveDestinationGate;
use App\Modules\Business\Services\GoogleDriveOAuthService;
use App\Modules\Business\Services\PermissionService;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The backup management center (F12.11): history, "Backup now",
 * pause/resume, manual download, and the restore workflow
 * (request → preview → confirm). Restore is owner-only on top of
 * `backup.manage`.
 */
final class BackupController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly BackupDestination $destination,
        private readonly DriveDestinationGate $driveGate,
        private readonly GoogleDriveOAuthService $driveOAuth,
    ) {}

    public function index(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $points = BackupPoint::query()
            ->where('business_id', $businessModel->getKey())
            ->orderBy('intended_at', 'desc')
            ->limit(50)
            ->get();

        $latest = BackupPoint::query()
            ->where('business_id', $businessModel->getKey())
            ->where('status', BackupPoint::STATUS_SUCCEEDED)
            ->orderBy('intended_at', 'desc')
            ->first();

        $consecutiveFailures = BackupPoint::query()
            ->where('business_id', $businessModel->getKey())
            ->orderBy('intended_at', 'desc')
            ->limit(10)
            ->get(['status'])
            ->takeWhile(fn ($point): bool => in_array($point->status, [BackupPoint::STATUS_FAILED, BackupPoint::STATUS_MISSED], true))
            ->count();

        $settings = $businessModel->settings;

        // F12.12: the Drive card. The quota is fetched live only
        // when connected, and a Drive failure must never break the
        // center render — it degrades to null.
        $driveConnection = DriveConnection::query()
            ->where('business_id', $businessModel->getKey())
            ->first();

        $driveQuota = null;

        if ($driveConnection !== null && $driveConnection->isConnected()) {
            try {
                $driveQuota = $this->driveOAuth->clientFor($driveConnection)->quota();
            } catch (\Throwable) {
                $driveQuota = null;
            }
        }

        $lastCopied = BackupPoint::query()
            ->where('business_id', $businessModel->getKey())
            ->whereNotNull('drive_file_id')
            ->orderBy('drive_copied_at', 'desc')
            ->first();

        return Inertia::render('Business/Backups/Index', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'destination' => $this->destination->label(),
            'enabled' => $settings === null ? true : (bool) $settings->backups_enabled,
            'pausedAt' => $settings?->backups_paused_at?->toIso8601String(),
            'retention' => [
                'hourly' => (int) ($settings->backup_retention_hourly ?? 24),
                'daily' => (int) ($settings->backup_retention_daily ?? 30),
                'monthly' => (int) ($settings->backup_retention_monthly ?? 12),
            ],
            'drive' => [
                'configEnabled' => $this->driveGate->configEnabled(),
                'approvalRecorded' => $this->driveGate->approvalRecorded($businessModel),
                'approvalRef' => $settings?->drive_approval_ref,
                'connected' => $driveConnection !== null && $driveConnection->isConnected(),
                'folderName' => $driveConnection?->drive_folder_name,
                'quota' => $driveQuota,
                'lastCopiedAt' => $lastCopied?->drive_copied_at?->toIso8601String(),
                'gateReason' => $this->driveGate->reason($businessModel),
                'canConnect' => $this->driveGate->canConnect($businessModel),
                'isOwner' => $this->permissions->isOwnerOf($this->user(), $businessModel),
            ],
            'latestAt' => $latest?->intended_at?->toIso8601String(),
            'gapMinutes' => $latest === null ? null : max(0, (int) $latest->intended_at->diffInMinutes(CarbonImmutable::now())),
            'consecutiveFailures' => $consecutiveFailures,
            'locked' => $businessModel->restore_lock_at !== null,
            'canManage' => $this->permissions->userCan($this->user(), $businessModel, 'backup.manage'),
            'points' => $points->map(fn (BackupPoint $point): array => [
                'id' => $point->getKey(),
                'intended_at' => $point->intended_at->toIso8601String(),
                'finished_at' => $point->finished_at?->toIso8601String(),
                'status' => $point->status,
                'retention_class' => $point->retention_class,
                'size_bytes' => $point->size_bytes,
                'checksum' => $point->checksum,
                'drive_file_id' => $point->drive_file_id,
                'drive_copied_at' => $point->drive_copied_at?->toIso8601String(),
                'failure_reason' => $point->failure_reason,
            ])->all(),
            'restores' => BackupRestore::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('created_at', 'desc')
                ->limit(10)
                ->get(['id', 'backup_point_id', 'status', 'failure_reason', 'created_at'])
                ->map(fn (BackupRestore $restore): array => [
                    'id' => $restore->getKey(),
                    'backup_point_id' => $restore->backup_point_id,
                    'status' => $restore->status,
                    'failure_reason' => $restore->failure_reason,
                    'created_at' => $restore->created_at?->toIso8601String(),
                ])->all(),
        ]);
    }

    public function store(int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $point = app(BackupRunner::class)->runForHour($businessModel, CarbonImmutable::now());

        AuditLogger::record('backups.manual_run', $point, [
            'backup_point_id' => (int) $point->getKey(),
            'status' => $point->status,
        ], $this->user(), (int) $businessModel->getKey());

        return redirect()
            ->route('businesses.backups.index', $businessModel)
            ->with('success', __('backups.backup_started'));
    }

    public function pause(int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $businessModel->settings()->firstOrFail()->update([
            'backups_enabled' => false,
            'backups_paused_at' => CarbonImmutable::now(),
        ]);

        AuditLogger::record('backups.paused', $businessModel, [], $this->user(), (int) $businessModel->getKey());

        return redirect()
            ->route('businesses.backups.index', $businessModel)
            ->with('success', __('backups.paused'));
    }

    public function resume(int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $businessModel->settings()->firstOrFail()->update([
            'backups_enabled' => true,
            'backups_paused_at' => null,
        ]);

        AuditLogger::record('backups.resumed', $businessModel, [], $this->user(), (int) $businessModel->getKey());

        return redirect()
            ->route('businesses.backups.index', $businessModel)
            ->with('success', __('backups.resumed'));
    }

    public function download(int $business, int $point): StreamedResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $pointModel = BackupPoint::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($point);

        if ($pointModel->storage_path === null || ! $this->destination->exists($pointModel->storage_path)) {
            abort(404);
        }

        $filename = "dukkanos-backup-{$businessModel->getKey()}-{$pointModel->intended_at->format('Y-m-d-H')}.bin";

        return response()->streamDownload(
            fn () => print $this->destination->get($pointModel->storage_path),
            $filename,
            ['Content-Type' => 'application/octet-stream'],
        );
    }

    public function restorePreview(int $business, int $point): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);
        $this->authorizeOwner($businessModel);

        $pointModel = BackupPoint::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($point);

        if (! $pointModel->isSucceeded()) {
            abort(422, trans('backups.point_not_restorable'));
        }

        $preview = app(BackupRestoreService::class)->preview($businessModel, $pointModel);

        return Inertia::render('Business/Backups/RestorePreview', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'point' => [
                'id' => $pointModel->getKey(),
                'intended_at' => $pointModel->intended_at->toIso8601String(),
                'size_bytes' => $pointModel->size_bytes,
                'checksum' => $pointModel->checksum,
            ],
            'preview' => $preview,
        ]);
    }

    public function restoreConfirm(int $business, int $point): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);
        $this->authorizeOwner($businessModel);

        $pointModel = BackupPoint::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($point);

        if (! $pointModel->isSucceeded()) {
            abort(422, trans('backups.point_not_restorable'));
        }

        $restore = app(BackupRestoreService::class)->restore($businessModel, $pointModel, $this->user());

        $message = $restore->status === BackupRestore::STATUS_SUCCEEDED
            ? __('backups.restored')
            : __('backups.restore_failed', ['reason' => (string) $restore->failure_reason]);

        return redirect()
            ->route('businesses.backups.index', $businessModel)
            ->with('success', $message);
    }

    /**
     * Records the Drive release-gate approval reference (F12.12).
     * Owner-only on top of `backup.manage`: the reference is the
     * claim that Google's written approval exists, and only the
     * owner may make that claim.
     */
    public function driveApproval(RecordDriveApprovalRequest $request, int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);
        $this->authorizeOwner($businessModel);

        $businessModel->settings()->firstOrFail()->update([
            'drive_approval_ref' => $request->validated('approval_ref'),
            'drive_approval_recorded_at' => CarbonImmutable::now(),
        ]);

        AuditLogger::record('backups.drive_approval_recorded', $businessModel, [], $this->user(), (int) $businessModel->getKey());

        return redirect()
            ->route('businesses.backups.index', $businessModel)
            ->with('success', __('backups.drive_approval_recorded'));
    }

    /**
     * Starts the Drive connect flow: stores a one-time OAuth state
     * and redirects to Google. Refuses while the gate is closed or
     * the OAuth credentials are not configured.
     */
    public function driveConnect(int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);
        $this->authorizeOwner($businessModel);

        if (! $this->driveGate->canConnect($businessModel)) {
            abort(403, trans('backups.drive_gate_closed'));
        }

        $state = Str::random(40);
        Cache::put("drive-oauth-state:{$businessModel->getKey()}", $state, 600);

        return redirect()->away($this->driveOAuth->authorizationUrl($businessModel, $state));
    }

    /**
     * Google's OAuth callback: verifies the one-time state, then
     * exchanges the code for tokens and creates the folder.
     */
    public function driveCallback(Request $request, int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);
        $this->authorizeOwner($businessModel);

        if (! $this->driveGate->canConnect($businessModel)) {
            abort(403, trans('backups.drive_gate_closed'));
        }

        $expected = Cache::pull("drive-oauth-state:{$businessModel->getKey()}");
        $state = $request->query('state');
        $code = $request->query('code');

        if (! is_string($expected)
            || ! is_string($state)
            || ! hash_equals($expected, $state)
            || ! is_string($code)
            || $code === ''
        ) {
            abort(403, trans('backups.drive_state_mismatch'));
        }

        $this->driveOAuth->exchangeCode($businessModel, $code);

        AuditLogger::record('backups.drive_connected', $businessModel, [], $this->user(), (int) $businessModel->getKey());

        return redirect()
            ->route('businesses.backups.index', $businessModel)
            ->with('success', __('backups.drive_connected'));
    }

    /**
     * Disconnects Drive: revokes the token at Google and deletes
     * the stored tokens. The Drive files are left alone.
     */
    public function driveDisconnect(int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);
        $this->authorizeOwner($businessModel);

        $this->driveOAuth->disconnect($businessModel);

        AuditLogger::record('backups.drive_disconnected', $businessModel, [], $this->user(), (int) $businessModel->getKey());

        return redirect()
            ->route('businesses.backups.index', $businessModel)
            ->with('success', __('backups.drive_disconnected'));
    }

    /** Runs the test upload (a tiny file, round-tripped and deleted). */
    public function driveTest(int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);
        $this->authorizeOwner($businessModel);

        if (! $this->driveGate->isOpen($businessModel)) {
            abort(403, trans('backups.drive_gate_closed'));
        }

        try {
            $ok = $this->driveOAuth->testUpload($businessModel);
        } catch (\Throwable $e) {
            return redirect()
                ->route('businesses.backups.index', $businessModel)
                ->with('error', __('backups.drive_test_failed', ['reason' => $e->getMessage()]));
        }

        if (! $ok) {
            return redirect()
                ->route('businesses.backups.index', $businessModel)
                ->with('error', __('backups.drive_test_failed', ['reason' => trans('backups.drive_test_mismatch')]));
        }

        return redirect()
            ->route('businesses.backups.index', $businessModel)
            ->with('success', __('backups.drive_test_ok'));
    }

    private function authorizeView(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'backup.view'),
            403,
        );
    }

    private function authorizeManage(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'backup.manage'),
            403,
        );
    }

    private function authorizeOwner(Business $business): void
    {
        abort_unless(
            $this->permissions->isOwnerOf($this->user(), $business),
            403,
        );
    }
}

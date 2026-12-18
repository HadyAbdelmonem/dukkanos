<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\SupportReport;
use App\Modules\Business\Requests\AttestPilotItemRequest;
use App\Modules\Business\Requests\StoreSupportReportRequest;
use App\Modules\Business\Requests\UpdateSupportContactsRequest;
use App\Modules\Business\Requests\UpdateSupportReportRequest;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Services\PilotChecklistService;
use App\Modules\Business\Services\SupportReportService;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The support center (F12.14): the in-app bug report, the
 * reports queue, the pilot checklist and the runbook. Any member
 * can file a report; the queue, the status changes and the
 * attestations are owner/manager only; the contact fields are
 * owner only.
 */
final class SupportController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly SupportReportService $reports,
        private readonly PilotChecklistService $checklist,
    ) {}

    public function index(int $business, Request $request): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeReport($businessModel);

        $canManage = $this->permissions->userCan($this->user(), $businessModel, 'support.manage');
        $isOwner = $this->permissions->isOwnerOf($this->user(), $businessModel);
        $settings = $businessModel->settings()->first();

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $status = is_string($request->query('status')) ? $request->query('status') : '';
        $status = in_array($status, SupportReport::STATUSES, true) ? $status : '';

        return Inertia::render('Business/Support/Index', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'canManage' => $canManage,
            'isOwner' => $isOwner,
            'reports' => $canManage
                ? $this->reportsPayload($businessModel, $search, $status)
                : ['data' => [], 'links' => []],
            'filters' => ['search' => $search, 'status' => $status],
            'statuses' => SupportReport::STATUSES,
            'checklist' => $this->checklist->forBusiness($businessModel),
            'contacts' => [
                'support_contact_name' => $settings?->support_contact_name,
                'support_contact_phone' => $settings?->support_contact_phone,
                'accountant_reviewer' => $settings?->accountant_reviewer,
            ],
        ]);
    }

    public function storeReport(int $business, StoreSupportReportRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeReport($businessModel);

        $data = $request->validated();

        $requestId = $request->attributes->get('request_id');

        $this->reports->create(
            $businessModel,
            $this->user(),
            [
                'title' => (string) $data['title'],
                'description' => (string) $data['description'],
                'page' => isset($data['page']) && is_string($data['page']) ? $data['page'] : null,
                'severity' => (string) $data['severity'],
            ],
            is_string($requestId) ? $requestId : null,
            $request->userAgent(),
        );

        return redirect()
            ->route('businesses.support.index', ['business' => $businessModel->getKey()])
            ->with('success', trans('support.report_created'));
    }

    public function updateReport(int $business, int $report, UpdateSupportReportRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $reportModel = SupportReport::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($report);

        $this->reports->changeStatus($reportModel, (string) $request->validated('status'), $this->user());

        return redirect()
            ->route('businesses.support.index', ['business' => $businessModel->getKey()])
            ->with('success', trans('support.report_updated'));
    }

    public function updateContacts(int $business, UpdateSupportContactsRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeOwner($businessModel);

        $settings = $businessModel->settings()->firstOrFail();
        $settings->update($request->validated());

        AuditLogger::record('support.contacts_updated', $businessModel, [], $this->user(), (int) $businessModel->getKey());

        return redirect()
            ->route('businesses.support.index', ['business' => $businessModel->getKey()])
            ->with('success', trans('support.contacts_updated'));
    }

    public function attest(int $business, AttestPilotItemRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);
        $this->authorizeOwner($businessModel);

        $this->checklist->toggleAttestation($businessModel, (string) $request->validated('item'), $this->user());

        return redirect()
            ->route('businesses.support.index', ['business' => $businessModel->getKey()])
            ->with('success', trans('support.checklist_updated'));
    }

    /** @return array<string, mixed> */
    private function reportsPayload(Business $business, string $search, string $status): array
    {
        return SupportReport::query()
            ->where('business_id', $business->getKey())
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('page', 'like', "%{$search}%")
                ->orWhereHas('reporter', fn ($reporter) => $reporter->where('name', 'like', "%{$search}%"))))
            ->with('reporter')
            ->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (SupportReport $report): array => [
                'id' => $report->getKey(),
                'title' => $report->title,
                'description' => $report->description,
                'page' => $report->page,
                'request_id' => $report->request_id,
                'severity' => $report->severity,
                'status' => $report->status,
                'reporter' => $report->reporter?->name,
                'created_at' => $report->created_at?->toIso8601String(),
                'resolved_at' => $report->resolved_at?->toIso8601String(),
                'answer' => $report->answer,
                'answered_at' => $report->answered_at,
            ])
            ->toArray();
    }

    private function authorizeReport(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'support.report'),
            403,
        );
    }

    private function authorizeManage(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'support.manage'),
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

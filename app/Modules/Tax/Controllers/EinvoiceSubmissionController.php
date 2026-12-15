<?php

declare(strict_types=1);

namespace App\Modules\Tax\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Tax\Actions\CancelEinvoiceAction;
use App\Modules\Tax\Actions\PollEinvoiceStatusAction;
use App\Modules\Tax\Actions\RetryEinvoiceSubmissionsAction;
use App\Modules\Tax\Actions\SubmitEinvoiceAction;
use App\Modules\Tax\Models\EinvoiceConnection;
use App\Modules\Tax\Models\EinvoiceSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * E-invoice / e-receipt submissions (F13.4): the ETA
 * documents for posted sales invoices and sales returns —
 * submit, poll, cancel, retry. Everything here is
 * `tax.manage` (owner/manager/accountant — the F3.9
 * permission). A submission posts NO journal.
 */
final class EinvoiceSubmissionController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function index(int $business, Request $request): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $submissions = EinvoiceSubmission::query()
            ->where('business_id', $businessModel->getKey())
            ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($search): void {
                $inner->where('submission_uuid', 'like', '%'.$search.'%')
                    ->orWhere('document_uuid', 'like', '%'.$search.'%');
                if (ctype_digit($search)) {
                    $inner->orWhere('document_id', (int) $search);
                }
            }))
            ->when(in_array($status, EinvoiceSubmission::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $submissions->through(fn (EinvoiceSubmission $submission): array => $this->submissionPayload($businessModel, $submission));

        $connection = EinvoiceConnection::query()
            ->where('business_id', $businessModel->getKey())
            ->first();

        return Inertia::render('Business/Tax/Einvoice/Index', [
            'business' => $businessModel->only(['id', 'name']),
            'submissions' => $submissions,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'status' => in_array($status, EinvoiceSubmission::STATUSES, true) ? $status : null,
            ],
            'statuses' => EinvoiceSubmission::STATUSES,
            'connection' => $connection !== null ? [
                'environment' => $connection->environment,
                'seller_tin' => $connection->seller_tin,
                'branch_id' => $connection->branch_id,
                'status' => $connection->status,
                'last_error' => $connection->last_error,
            ] : null,
            'counts' => [
                'submitted' => EinvoiceSubmission::query()->where('business_id', $businessModel->getKey())->where('status', EinvoiceSubmission::STATUS_SUBMITTED)->count(),
                'cleared' => EinvoiceSubmission::query()->where('business_id', $businessModel->getKey())->where('status', EinvoiceSubmission::STATUS_CLEARED)->count(),
                'rejected' => EinvoiceSubmission::query()->where('business_id', $businessModel->getKey())->where('status', EinvoiceSubmission::STATUS_REJECTED)->count(),
            ],
        ]);
    }

    public function show(int $business, int $submission): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $model = EinvoiceSubmission::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($submission);

        return Inertia::render('Business/Tax/Einvoice/Show', [
            'business' => $businessModel->only(['id', 'name']),
            'submission' => $this->submissionPayload($businessModel, $model),
        ]);
    }

    public function submit(int $business, string $documentType, int $documentId): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $document = $documentType === EinvoiceSubmission::DOCUMENT_SALES_RETURN
            ? SalesReturn::query()->where('business_id', $businessModel->getKey())->findOrFail($documentId)
            : SalesInvoice::query()->where('business_id', $businessModel->getKey())->findOrFail($documentId);

        $postedStatus = $document instanceof SalesReturn
            ? SalesReturn::STATUS_POSTED
            : SalesInvoice::STATUS_POSTED;

        if ($document->status !== $postedStatus) {
            return redirect()->back()->withErrors([
                'einvoice' => trans('einvoice.document_not_posted'),
            ]);
        }

        $submission = app(SubmitEinvoiceAction::class)(
            $businessModel,
            $document,
            $this->user(),
        );

        return redirect()
            ->route('businesses.einvoice-submissions.show', [$businessModel->getKey(), $submission->getKey()])
            ->with('success', trans('einvoice.submitted'));
    }

    public function poll(int $business, int $submission): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $model = EinvoiceSubmission::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($submission);

        app(PollEinvoiceStatusAction::class)(
            $businessModel,
            $model,
            $this->user(),
        );

        return redirect()->back()->with('success', trans('einvoice.polled'));
    }

    public function cancel(int $business, int $submission): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $model = EinvoiceSubmission::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($submission);

        app(CancelEinvoiceAction::class)(
            $businessModel,
            $model,
            $this->user(),
        );

        return redirect()->back()->with('success', trans('einvoice.cancelled'));
    }

    public function retry(int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $result = app(RetryEinvoiceSubmissionsAction::class)($businessModel);

        return redirect()->back()->with('success', trans('einvoice.retried', [
            'retried' => (string) $result['retried'],
            'rejected' => (string) $result['rejected'],
            'refused' => (string) $result['refused'],
        ]));
    }

    /** @return array<string, mixed> */
    private function submissionPayload(Business $businessModel, EinvoiceSubmission $submission): array
    {
        return [
            'id' => $submission->getKey(),
            'document_type' => $submission->document_type,
            'document_id' => $submission->document_id,
            'document_url' => '/businesses/'.$businessModel->getKey()
                .($submission->document_type === EinvoiceSubmission::DOCUMENT_SALES_RETURN
                    ? '/sales/returns/'
                    : '/sales/invoices/')
                .$submission->document_id,
            'channel' => $submission->channel,
            'status' => $submission->status,
            'submission_uuid' => $submission->submission_uuid,
            'document_uuid' => $submission->document_uuid,
            'qr_code' => $submission->qr_code,
            'payload' => $submission->payload,
            'attempts' => $submission->attempts,
            'last_error' => $submission->last_error,
            'submitted_at' => $submission->submitted_at?->toIso8601String(),
            'cleared_at' => $submission->cleared_at?->toIso8601String(),
        ];
    }

    private function authorizeTax(Business $businessModel): void
    {
        /** @var User $user */
        $user = $this->user();

        abort_unless($this->permissions->userCan($user, $businessModel, 'tax.manage'), 403);
    }
}

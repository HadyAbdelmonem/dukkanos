<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\ReportExport;
use App\Modules\Business\Requests\StoreReportExportRequest;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Services\ReportExportService;
use App\Modules\Business\Support\ReportRegistry;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report exports (F10.4, E10.9): request a CSV/XLSX/PDF of a
 * runner report, poll its status, download it. Authorization
 * happens twice — at request time (D3) and at download time
 * (D5) — and the download is only ever for the requesting user.
 * No money logic lives here; generation is ReportExportService.
 */
final class ReportExportController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly ReportExportService $exports,
    ) {}

    public function store(int $business, string $report, StoreReportExportRequest $request): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);

        $definition = ReportRegistry::find($report);
        abort_if($definition === null || $definition['kind'] !== 'runner', 404);

        // Tax reports (F13.5) are gated on `tax.manage`,
        // never on `reports.view` (the cashier has
        // reports.view but must never export tax filings).
        // Installment aging (F15.1) is gated on
        // `installments.manage` the same way.
        $permission = ($definition['tax'] ?? false) === true
            ? 'tax.manage'
            : ((($definition['installments'] ?? false) === true) ? 'installments.manage' : 'reports.view');
        abort_unless($this->permissions->userCan($this->user(), $businessModel, $permission), 403);

        if (($definition['profit'] ?? false) === true) {
            abort_unless($this->permissions->userCan($this->user(), $businessModel, 'sales.view_profit'), 403);
        }

        $tz = $businessModel->timezone ?: 'Africa/Cairo';
        $today = CarbonImmutable::now($tz)->toDateString();
        $monthStart = CarbonImmutable::now($tz)->startOfMonth()->toDateString();

        /** @var array{format: string, from?: string|null, to?: string|null, branch_id?: int|null, account_id?: int|null} $validated */
        $validated = $request->validated();

        $from = $validated['from'] ?? $monthStart;
        $to = $validated['to'] ?? $today;
        $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $accountId = isset($validated['account_id']) ? (int) $validated['account_id'] : null;

        if ($from > $to || $to > $today) {
            throw ValidationException::withMessages([
                'to' => trans('reports.invalid_period'),
            ]);
        }

        if ($branchId !== null) {
            $exists = Branch::query()
                ->where('business_id', $businessModel->getKey())
                ->where('id', $branchId)
                ->exists();

            abort_unless($exists, 422);
        }

        if ($accountId !== null) {
            $exists = ChartOfAccount::query()
                ->where('business_id', $businessModel->getKey())
                ->where('id', $accountId)
                ->exists();

            abort_unless($exists, 422);
        }

        $export = $this->exports->request(
            $businessModel,
            $report,
            $validated['format'],
            $from,
            $to,
            $branchId,
            $this->user(),
            $accountId,
        );

        AuditLogger::record(
            'report.export.requested',
            $export,
            ['report_id' => $report, 'format' => $validated['format']],
            $this->user(),
            (int) $businessModel->getKey(),
        );

        $status = $export->status === ReportExport::STATUS_READY ? 200 : 202;

        return response()->json(['export' => $this->exports->present($export)], $status);
    }

    public function show(int $business, int $export): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $exportModel = $this->exportInBusiness((int) $businessModel->getKey(), $export);

        abort_unless(
            (int) $exportModel->requested_by === (int) $this->user()->getKey()
                && $this->permissions->userCan($this->user(), $businessModel, $this->permissionFor($exportModel->report_id)),
            403,
        );

        return response()->json(['export' => $this->exports->present($exportModel)]);
    }

    public function download(int $business, int $export): StreamedResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $exportModel = $this->exportInBusiness((int) $businessModel->getKey(), $export);

        abort_unless(
            (int) $exportModel->requested_by === (int) $this->user()->getKey()
                && $this->permissions->userCan($this->user(), $businessModel, $this->permissionFor($exportModel->report_id)),
            403,
        );

        abort_if(! $exportModel->isReady(), 410);
        abort_if($exportModel->stored_path === null || ! Storage::disk('local')->exists($exportModel->stored_path), 410);

        AuditLogger::record(
            'report.export.downloaded',
            $exportModel,
            ['report_id' => $exportModel->report_id, 'format' => $exportModel->format],
            $this->user(),
            (int) $businessModel->getKey(),
        );

        return Storage::disk('local')->download($exportModel->stored_path, $this->exports->filename($exportModel));
    }

    /**
     * The permission that gates one report's export: tax
     * reports need `tax.manage`, installment aging needs
     * `installments.manage`, everything else needs
     * `reports.view` (F13.5, F15.1).
     */
    private function permissionFor(string $reportId): string
    {
        $definition = ReportRegistry::find($reportId);

        if (($definition['tax'] ?? false) === true) {
            return 'tax.manage';
        }

        if (($definition['installments'] ?? false) === true) {
            return 'installments.manage';
        }

        if (($definition['consignment'] ?? false) === true) {
            return 'consignment.manage';
        }

        return 'reports.view';
    }

    private function exportInBusiness(int $businessId, int $exportId): ReportExport
    {
        return ReportExport::query()
            ->where('business_id', $businessId)
            ->where('id', $exportId)
            ->firstOrFail();
    }
}

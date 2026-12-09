<?php

declare(strict_types=1);

namespace App\Modules\Tax\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\ReportExport;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\ReportRegistry;
use App\Modules\Tax\Models\VatReturn;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The tax reports page (F13.5): the VAT return, the Form 41
 * withholding filing data and the stamp-duty remittance —
 * the three tax runners in the report library, plus the
 * filed VAT returns and the tax export history. Everything
 * here is `tax.manage` (the library page itself requires
 * `reports.view`, which the accountant may not have — the
 * tax reports live here instead). The export request goes
 * through the F10.4 export flow, which gates tax reports
 * on `tax.manage` too.
 */
final class TaxReportController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function index(int $business, Request $request): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'tax.manage'), 403);

        $allReports = array_values(array_filter(
            ReportRegistry::definitions(),
            fn (array $definition): bool => ($definition['tax'] ?? false) === true,
        ));

        $group = (string) $request->query('group', '');
        $basis = (string) $request->query('basis', '');
        $kind = (string) $request->query('kind', '');

        $reports = array_values(array_filter(
            $allReports,
            fn (array $definition): bool => ($group === '' || $definition['group'] === $group)
                && ($basis === '' || $definition['basis'] === $basis)
                && ($kind === '' || $definition['kind'] === $kind),
        ));

        $filedReturns = VatReturn::query()
            ->where('business_id', $businessModel->getKey())
            ->where('status', VatReturn::STATUS_FILED)
            ->orderBy('period_start', 'desc')
            ->paginate(25, ['*'], 'filed_page')
            ->withQueryString();

        $filedReturns->through(fn (VatReturn $return): array => [
            'id' => $return->getKey(),
            'period_start' => $return->period_start->format('Y-m-d'),
            'period_end' => $return->period_end->format('Y-m-d'),
            'net_payable' => (string) $return->net_payable,
            'filed_at' => $return->filed_at?->toIso8601String(),
        ]);

        $exports = ReportExport::query()
            ->where('business_id', $businessModel->getKey())
            ->whereIn('report_id', ['tax_vat_return', 'tax_form_41', 'tax_stamp_duty'])
            ->orderBy('created_at', 'desc')
            ->paginate(25, ['*'], 'exports_page')
            ->withQueryString();

        $exports->through(fn (ReportExport $export): array => [
            'id' => $export->getKey(),
            'report_id' => $export->report_id,
            'format' => $export->format,
            'status' => $export->status,
            'created_at' => $export->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Business/Tax/Reports/Index', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'reports' => $reports,
            'filters' => [
                'group' => $group !== '' ? $group : null,
                'basis' => $basis !== '' ? $basis : null,
                'kind' => $kind !== '' ? $kind : null,
            ],
            'filterOptions' => [
                'groups' => array_values(array_unique(array_column($allReports, 'group'))),
                'bases' => array_values(array_unique(array_column($allReports, 'basis'))),
                'kinds' => array_values(array_unique(array_column($allReports, 'kind'))),
            ],
            'branches' => Branch::query()
                ->where('business_id', $businessModel->getKey())
                ->where('status', Branch::STATUS_ACTIVE)
                ->orderBy('id')
                ->get(['id', 'name_ar', 'name_en'])
                ->map(fn (Branch $branch): array => [
                    'id' => $branch->getKey(),
                    'name' => $branch->name_ar,
                ])
                ->all(),
            // The on-screen runner page is gated on
            // reports.view, which the accountant may not
            // hold — only offer the preview link then.
            'canPreview' => $this->permissions->userCan($this->user(), $businessModel, 'reports.view'),
            'filedReturns' => $filedReturns,
            'exports' => $exports,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Tax\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Tax\Actions\AssessStampDutyAction;
use App\Modules\Tax\Actions\RemitStampDutyAction;
use App\Modules\Tax\Models\StampDutyAssessment;
use App\Modules\Tax\Models\StampDutyRemittance;
use App\Modules\Tax\Models\StampDutyRule;
use App\Modules\Tax\Requests\RemitStampDutyRequest;
use App\Modules\Tax\Requests\StoreStampDutyAssessmentRequest;
use App\Modules\Tax\Services\StampDutyCalculator;
use App\Modules\Tax\Services\StampDutyService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stamp duty assessments (F13.3): the duty assessed on
 * documents — automatically on a sales invoice at posting,
 * manually for a receipt or a contract — and the monthly
 * remittance to the ETA. Everything here is `tax.manage`
 * (owner/manager/accountant — the F3.9 permission).
 */
final class StampDutyAssessmentController extends Controller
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
        $documentType = (string) $request->query('document_type', '');
        $periodStart = (string) $request->query('period_start', '');
        $statuses = [
            StampDutyAssessment::STATUS_PENDING,
            StampDutyAssessment::STATUS_REMITTED,
            StampDutyAssessment::STATUS_REVERSED,
        ];
        $validPeriod = preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodStart) === 1;

        $assessments = StampDutyAssessment::query()
            ->where('business_id', $businessModel->getKey())
            ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($search): void {
                $inner->where('reference', 'like', '%'.$search.'%');
                if (ctype_digit($search)) {
                    $inner->orWhere('document_id', (int) $search);
                }
            }))
            ->when(in_array($status, $statuses, true), fn ($query) => $query->where('status', $status))
            ->when(in_array($documentType, StampDutyRule::DOCUMENT_TYPES, true), fn ($query) => $query->where('document_type', $documentType))
            ->when($validPeriod, fn ($query) => $query->whereDate('period_start', $periodStart))
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'assessments_page')
            ->withQueryString();

        $assessments->through(fn (StampDutyAssessment $assessment): array => $this->assessmentPayload($businessModel, $assessment));

        $remittances = StampDutyRemittance::query()
            ->where('business_id', $businessModel->getKey())
            ->when($validPeriod, fn ($query) => $query->whereDate('period_start', $periodStart))
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'remittances_page')
            ->withQueryString();

        $remittances->through(fn (StampDutyRemittance $remittance): array => [
            'id' => $remittance->getKey(),
            'period_start' => $remittance->period_start->format('Y-m-d'),
            'total_amount' => (string) $remittance->total_amount,
            'remitted_at' => $remittance->remitted_at->toIso8601String(),
        ]);

        $cashAccounts = $businessModel->cashAccounts()
            ->where('status', 'active')
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'name_en', 'type', 'currency'])
            ->map(fn (CashAccount $account): array => [
                'id' => $account->getKey(),
                'name' => $account->name_ar.' / '.$account->name_en,
                'type' => $account->type,
                'currency' => $account->currency,
            ])
            ->all();

        return Inertia::render('Business/Tax/StampDuty/Index', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'summary' => app(StampDutyService::class)->summary($businessModel),
            'assessments' => $assessments,
            'remittances' => $remittances,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'status' => in_array($status, $statuses, true) ? $status : null,
                'document_type' => in_array($documentType, StampDutyRule::DOCUMENT_TYPES, true) ? $documentType : null,
                'period_start' => $validPeriod ? $periodStart : null,
            ],
            'statuses' => $statuses,
            'cashAccounts' => $cashAccounts,
            'currentMonth' => app(StampDutyCalculator::class)->monthStart(CarbonImmutable::now())->format('Y-m-d'),
            'documentTypes' => StampDutyRule::DOCUMENT_TYPES,
            'manualRules' => StampDutyRule::query()
                ->where('business_id', $businessModel->getKey())
                ->where('is_active', true)
                ->whereIn('document_type', [StampDutyRule::DOCUMENT_RECEIPT, StampDutyRule::DOCUMENT_CONTRACT])
                ->orderByDesc('effective_from')
                ->get(['id', 'document_type', 'calculation', 'amount', 'rate'])
                ->map(fn (StampDutyRule $rule): array => [
                    'id' => $rule->getKey(),
                    'document_type' => $rule->document_type,
                    'calculation' => $rule->calculation,
                    'amount' => $rule->amount !== null ? (string) $rule->amount : null,
                    'rate' => $rule->rate !== null ? (string) $rule->rate : null,
                ])
                ->all(),
        ]);
    }

    public function show(int $business, int $assessment): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $assessmentModel = StampDutyAssessment::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($assessment);

        return Inertia::render('Business/Tax/StampDuty/Show', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'assessment' => $this->assessmentPayload($businessModel, $assessmentModel, withRule: true),
        ]);
    }

    public function store(int $business, StoreStampDutyAssessmentRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $validated = $request->validated();

        $rule = StampDutyRule::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail((int) $validated['rule_id']);

        if ($rule->document_type !== $validated['document_type']) {
            throw ValidationException::withMessages([
                'rule_id' => trans('stamp_duty.rule_document_mismatch'),
            ]);
        }

        // The named rule must be active and in force today —
        // a future or deactivated rule cannot be assessed.
        $today = CarbonImmutable::now()->format('Y-m-d');

        if (! $rule->is_active
            || $rule->effective_from->format('Y-m-d') > $today
            || ($rule->effective_to !== null && $rule->effective_to->format('Y-m-d') < $today)
        ) {
            throw ValidationException::withMessages([
                'rule_id' => trans('stamp_duty.rule_not_in_force'),
            ]);
        }

        $assessment = app(AssessStampDutyAction::class)(
            $businessModel,
            $validated['document_type'],
            null,
            BigDecimal::of((string) $validated['base_amount']),
            CarbonImmutable::now(),
            $this->user(),
            null,
            isset($validated['reference']) ? (string) $validated['reference'] : null,
            $rule,
        );

        if ($assessment === null) {
            throw ValidationException::withMessages([
                'base_amount' => trans('stamp_duty.no_duty'),
            ]);
        }

        return redirect()->route('businesses.stamp-duty-assessments.show', [$businessModel, $assessment])
            ->with('success', trans('stamp_duty.assessment_created'));
    }

    public function remit(int $business, RemitStampDutyRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $validated = $request->validated();
        $cashAccount = $businessModel->cashAccounts()->findOrFail((int) $validated['cash_account_id']);

        app(RemitStampDutyAction::class)(
            $businessModel,
            CarbonImmutable::parse($validated['period_start'])->firstOfMonth()->startOfDay(),
            $cashAccount,
            $this->user(),
        );

        return redirect()->route('businesses.stamp-duty-assessments.index', $businessModel)
            ->with('success', trans('stamp_duty.remitted'));
    }

    /** @return array<string, mixed> */
    private function assessmentPayload(Business $businessModel, StampDutyAssessment $assessment, bool $withRule = false): array
    {
        $rule = null;

        if ($withRule && $assessment->rule_id !== null) {
            $ruleModel = StampDutyRule::query()
                ->where('business_id', $businessModel->getKey())
                ->find($assessment->rule_id);

            if ($ruleModel !== null) {
                $rule = [
                    'id' => $ruleModel->getKey(),
                    'document_type' => $ruleModel->document_type,
                    'calculation' => $ruleModel->calculation,
                    'amount' => $ruleModel->amount !== null ? (string) $ruleModel->amount : null,
                    'rate' => $ruleModel->rate !== null ? (string) $ruleModel->rate : null,
                    'effective_from' => $ruleModel->effective_from->format('Y-m-d'),
                    'effective_to' => $ruleModel->effective_to?->format('Y-m-d'),
                    'is_active' => $ruleModel->is_active,
                ];
            }
        }

        return [
            'id' => $assessment->getKey(),
            'document_type' => $assessment->document_type,
            'document_id' => $assessment->document_id,
            // Only the sales invoice has a document page;
            // receipts/contracts are manual references.
            'document_url' => $assessment->document_type === StampDutyRule::DOCUMENT_SALES_INVOICE && $assessment->document_id !== null
                ? '/businesses/'.$businessModel->getKey().'/sales/invoices/'.$assessment->document_id
                : null,
            'reference' => $assessment->reference,
            'rule_id' => $assessment->rule_id,
            'rule' => $rule,
            'base_amount' => (string) $assessment->base_amount,
            'duty_amount' => (string) $assessment->duty_amount,
            'status' => $assessment->status,
            'period_start' => $assessment->period_start->format('Y-m-d'),
            'remitted_at' => $assessment->remitted_at?->toIso8601String(),
            'created_at' => $assessment->created_at->toIso8601String(),
        ];
    }

    private function authorizeTax(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'tax.manage'),
            403,
        );
    }
}

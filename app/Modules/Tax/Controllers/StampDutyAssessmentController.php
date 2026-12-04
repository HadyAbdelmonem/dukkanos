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

    public function index(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $assessments = StampDutyAssessment::query()
            ->where('business_id', $businessModel->getKey())
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (StampDutyAssessment $assessment): array => $this->assessmentPayload($assessment))
            ->all();

        $remittances = StampDutyRemittance::query()
            ->where('business_id', $businessModel->getKey())
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(fn (StampDutyRemittance $remittance): array => [
                'id' => $remittance->getKey(),
                'period_start' => $remittance->period_start->format('Y-m-d'),
                'total_amount' => (string) $remittance->total_amount,
                'remitted_at' => $remittance->remitted_at->toIso8601String(),
            ])
            ->all();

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
            'assessment' => $this->assessmentPayload($assessmentModel),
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
    private function assessmentPayload(StampDutyAssessment $assessment): array
    {
        return [
            'id' => $assessment->getKey(),
            'document_type' => $assessment->document_type,
            'document_id' => $assessment->document_id,
            'reference' => $assessment->reference,
            'rule_id' => $assessment->rule_id,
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

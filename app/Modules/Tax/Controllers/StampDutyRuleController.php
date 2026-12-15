<?php

declare(strict_types=1);

namespace App\Modules\Tax\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Tax\Models\StampDutyRule;
use App\Modules\Tax\Requests\StoreStampDutyRuleRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stamp duty rules (F13.3): the duty for one document type,
 * in force over an effective date range. Creating a rule
 * auto-closes the previous open-ended rule of the same
 * document type (its effective_to becomes the day before the
 * new rule's effective_from) — a rate change never rewrites
 * history. The rule and the effective_from are immutable once
 * created. Everything here is `tax.manage`
 * (owner/manager/accountant — the F3.9 permission).
 */
final class StampDutyRuleController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function index(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $rules = StampDutyRule::query()
            ->where('business_id', $businessModel->getKey())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->map(fn (StampDutyRule $rule): array => [
                'id' => $rule->getKey(),
                'document_type' => $rule->document_type,
                'calculation' => $rule->calculation,
                'amount' => $rule->amount !== null ? (string) $rule->amount : null,
                'rate' => $rule->rate !== null ? (string) $rule->rate : null,
                'effective_from' => $rule->effective_from->format('Y-m-d'),
                'effective_to' => $rule->effective_to?->format('Y-m-d'),
                'minimum_amount' => (string) $rule->minimum_amount,
                'maximum_amount' => $rule->maximum_amount !== null ? (string) $rule->maximum_amount : null,
                'is_active' => $rule->is_active,
            ])
            ->all();

        return Inertia::render('Business/Tax/StampDuty/Rules/Index', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'rules' => $rules,
            'documentTypes' => StampDutyRule::DOCUMENT_TYPES,
            'calculations' => StampDutyRule::CALCULATIONS,
        ]);
    }

    public function store(int $business, StoreStampDutyRuleRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $validated = $request->validated();
        $from = CarbonImmutable::parse($validated['effective_from']);

        // Close the previous open-ended rule of the same
        // document type the day before the new one takes effect.
        StampDutyRule::query()
            ->where('business_id', $businessModel->getKey())
            ->where('document_type', $validated['document_type'])
            ->where('is_active', true)
            ->whereNull('effective_to')
            ->update(['effective_to' => $from->subDay()->format('Y-m-d')]);

        StampDutyRule::create([
            'business_id' => $businessModel->getKey(),
            'document_type' => $validated['document_type'],
            'calculation' => $validated['calculation'],
            'amount' => $validated['calculation'] === StampDutyRule::CALCULATION_FIXED ? (string) $validated['amount'] : null,
            'rate' => $validated['calculation'] === StampDutyRule::CALCULATION_PERCENTAGE ? (string) $validated['rate'] : null,
            'effective_from' => $from->format('Y-m-d'),
            'effective_to' => isset($validated['effective_to']) ? CarbonImmutable::parse($validated['effective_to'])->format('Y-m-d') : null,
            'minimum_amount' => isset($validated['minimum_amount']) ? (string) $validated['minimum_amount'] : '0.0000',
            'maximum_amount' => isset($validated['maximum_amount']) ? (string) $validated['maximum_amount'] : null,
        ]);

        return redirect()->route('businesses.stamp-duty-rules.index', $businessModel)
            ->with('success', trans('stamp_duty.rule_created'));
    }

    public function deactivate(int $business, int $rule): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $ruleModel = StampDutyRule::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($rule);
        $ruleModel->update(['is_active' => false]);

        return redirect()->route('businesses.stamp-duty-rules.index', $businessModel)
            ->with('success', trans('stamp_duty.rule_deactivated'));
    }

    private function authorizeTax(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'tax.manage'),
            403,
        );
    }
}

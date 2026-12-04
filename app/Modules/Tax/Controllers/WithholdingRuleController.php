<?php

declare(strict_types=1);

namespace App\Modules\Tax\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Tax\Models\WithholdingRule;
use App\Modules\Tax\Requests\StoreWithholdingRuleRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Withholding rules (F13.2): the rate for one category of
 * payment, in force over an effective date range. Creating a
 * rule auto-closes the previous open-ended rule of the same
 * category (its effective_to becomes the day before the new
 * rule's effective_from) — a rate change never rewrites
 * history. The rate and the effective_from are immutable
 * once created. Everything here is `tax.manage`
 * (owner/manager/accountant — the F3.9 permission).
 */
final class WithholdingRuleController extends Controller
{
    use ResolvesBusiness;

    /**
     * The reference rates from Minister of Finance Decree
     * 405/2018, shown in the form as suggestions — the engine
     * never reads them, and the business may set any rate.
     */
    public const REFERENCE_RATES = [
        WithholdingRule::CATEGORY_SUPPLIES => '1.00',
        WithholdingRule::CATEGORY_CONTRACTING => '1.00',
        WithholdingRule::CATEGORY_SERVICES => '3.00',
        WithholdingRule::CATEGORY_COMMISSIONS => '5.00',
        WithholdingRule::CATEGORY_PROFESSIONAL => '5.00',
    ];

    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function index(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $rules = WithholdingRule::query()
            ->where('business_id', $businessModel->getKey())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->map(fn (WithholdingRule $rule): array => [
                'id' => $rule->getKey(),
                'category' => $rule->category,
                'rate' => (string) $rule->rate,
                'effective_from' => $rule->effective_from->format('Y-m-d'),
                'effective_to' => $rule->effective_to?->format('Y-m-d'),
                'minimum_amount' => (string) $rule->minimum_amount,
                'is_active' => $rule->is_active,
            ])
            ->all();

        return Inertia::render('Business/Tax/Withholding/Rules/Index', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'rules' => $rules,
            'categories' => WithholdingRule::CATEGORIES,
            'referenceRates' => self::REFERENCE_RATES,
        ]);
    }

    public function store(int $business, StoreWithholdingRuleRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $validated = $request->validated();
        $from = CarbonImmutable::parse($validated['effective_from']);

        // Close the previous open-ended rule of the same
        // category the day before the new one takes effect.
        WithholdingRule::query()
            ->where('business_id', $businessModel->getKey())
            ->where('category', $validated['category'])
            ->where('is_active', true)
            ->whereNull('effective_to')
            ->update(['effective_to' => $from->subDay()->format('Y-m-d')]);

        WithholdingRule::create([
            'business_id' => $businessModel->getKey(),
            'category' => $validated['category'],
            'rate' => (string) $validated['rate'],
            'effective_from' => $from->format('Y-m-d'),
            'effective_to' => isset($validated['effective_to']) ? CarbonImmutable::parse($validated['effective_to'])->format('Y-m-d') : null,
            'minimum_amount' => isset($validated['minimum_amount']) ? (string) $validated['minimum_amount'] : '300.0000',
        ]);

        return redirect()->route('businesses.withholding-rules.index', $businessModel)
            ->with('success', trans('withholding.rule_created'));
    }

    public function deactivate(int $business, int $rule): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $ruleModel = WithholdingRule::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($rule);
        $ruleModel->update(['is_active' => false]);

        return redirect()->route('businesses.withholding-rules.index', $businessModel)
            ->with('success', trans('withholding.rule_deactivated'));
    }

    private function authorizeTax(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'tax.manage'),
            403,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Actions\UpdateApprovalRuleAction;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Requests\UpdateApprovalRuleRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Approval rules (F2.9, E2.7). Rules are business settings in
 * effect: viewing needs `business.settings.view`, changing one
 * needs `business.settings.update`, and every change is audited
 * (approval_rules.updated, before/after).
 */
final class ApprovalRuleController
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [ApprovalRule::class, $business]);

        $stored = ApprovalRule::query()
            ->where('business_id', $business->getKey())
            ->get()
            ->keyBy('action');

        $rules = array_map(fn (string $action) => [
            'action' => $action,
            'threshold_amount' => $stored->has($action) ? $stored->get($action)->threshold_amount : null,
            'maker_checker' => $stored->has($action) ? (bool) $stored->get($action)->maker_checker : true,
            'enabled' => $stored->has($action) ? (bool) $stored->get($action)->enabled : true,
        ], ApprovalRule::ACTIONS);

        return Inertia::render('Business/ApprovalRules/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'rules' => $rules,
        ]);
    }

    public function update(int $business, UpdateApprovalRuleRequest $request, UpdateApprovalRuleAction $action): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('manage', [ApprovalRule::class, $business]);

        $action($business, $request->validated(), $request->user());

        return redirect()
            ->route('businesses.approval-rules.index', $business)
            ->with('success', __('approval.rules_updated'));
    }
}

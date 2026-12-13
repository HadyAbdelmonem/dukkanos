<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\ArchiveBusinessAction;
use App\Modules\Business\Actions\CreateBusinessAction;
use App\Modules\Business\Actions\SeedDemoDataAction;
use App\Modules\Business\Actions\UnarchiveBusinessAction;
use App\Modules\Business\Actions\UpdateBusinessAction;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\BranchSettings;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Requests\CreateBusinessRequest;
use App\Modules\Business\Requests\UpdateBusinessRequest;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Services\SetupChecklistService;
use App\Modules\Business\Support\BranchSettingDefinitions;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Support\ShopAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Business screens (F2.3, memberships in F2.4). Thin controller:
 * resolve the record through the user's active memberships (a
 * foreign id 404s — it never reaches the policy), authorise through
 * the policy, call one Action, redirect with a flash message.
 */
final class BusinessController extends Controller
{
    use ResolvesBusiness;

    public function index(): Response
    {
        $businesses = Business::query()
            ->whereHas('members', fn ($query) => $query
                ->where('user_id', $this->user()->getKey())
                ->where('status', BusinessMember::STATUS_ACTIVE))
            ->orderBy('name')
            ->get()
            ->map(fn (Business $business): array => $this->businessData($business));

        return Inertia::render('Business/Index', [
            'businesses' => $businesses,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Business/Create', [
            'activityPresets' => Business::ACTIVITY_PRESETS,
        ]);
    }

    public function store(
        CreateBusinessRequest $request,
        CreateBusinessAction $action,
    ): RedirectResponse {
        $business = $action($this->user(), $request->validated());

        return redirect()->route('businesses.show', $business)
            ->with('success', trans('business.created'));
    }

    public function show(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('view', $business);

        $business->load(['settings', 'branches.settings']);

        return Inertia::render('Business/Show', [
            'business' => $this->businessData($business, true),
            'settings' => $business->settings !== null ? $this->settingsData($business->settings) : null,
            'branches' => $business->branches->map(fn (Branch $branch) => [
                'id' => $branch->id,
                'name_ar' => $branch->name_ar,
                'name_en' => $branch->name_en,
                'status' => $branch->status,
                'effective_timezone' => $branch->effectiveTimezone(),
                'settings' => $branch->settings->map(fn (BranchSettings $setting) => [
                    'setting_key' => $setting->setting_key,
                    'label' => BranchSettingDefinitions::labelFor($setting->setting_key),
                    'setting_value' => $setting->setting_value,
                ])->values(),
            ])->values(),
        ]);
    }

    public function edit(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('update', $business);

        return Inertia::render('Business/Edit', [
            'business' => $this->businessData($business),
            'activityPresets' => Business::ACTIVITY_PRESETS,
        ]);
    }

    public function setup(int $business, SetupChecklistService $checklist): Response
    {
        $businessModel = $this->accessibleBusiness($business);

        Gate::authorize('view', $businessModel);

        $steps = $checklist->steps($businessModel);

        return Inertia::render('Business/SetupChecklist', [
            'business' => $this->businessData($businessModel),
            'steps' => $steps,
            'doneCount' => count(array_filter($steps, fn (array $step): bool => $step['done'])),
            'totalCount' => count($steps),
        ]);
    }

    public function seedDemoData(int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);

        // Demo data is owner-only: it writes the chart, the periods,
        // and posted documents.
        if (! app(PermissionService::class)->isOwnerOf($this->user(), $businessModel)) {
            abort(403);
        }

        app(SeedDemoDataAction::class)($businessModel, $this->user());

        return redirect()->route('businesses.show', $businessModel)
            ->with('success', trans('onboarding.demo_seeded'));
    }

    /**
     * The privacy notice (F12.10, PDPL): what personal data the shop
     * collects, why, the data-subject rights, and the retention
     * period. The notice TEXT is pending legal review (E12.8) — the
     * page says so until counsel has reviewed it.
     */
    public function privacy(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);

        Gate::authorize('view', $businessModel);

        $settings = $businessModel->settings;

        return Inertia::render('Business/PrivacyNotice', [
            'business' => $this->businessData($businessModel),
            'retentionYears' => (int) ($settings->data_retention_years ?? 5),
            // The real recorded support contact (F12.14 settings),
            // shown only when the owner actually recorded one.
            'supportContact' => [
                'name' => $settings?->support_contact_name,
                'phone' => $settings?->support_contact_phone,
            ],
        ]);
    }

    public function update(
        int $business,
        UpdateBusinessRequest $request,
        UpdateBusinessAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('update', $business);

        $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.show', $business)
            ->with('success', trans('business.updated'));
    }

    public function archive(
        int $business,
        ArchiveBusinessAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('archive', $business);

        $action($business, $this->user());

        return redirect()->route('businesses.index')
            ->with('success', trans('business.archived'));
    }

    public function unarchive(
        int $business,
        UnarchiveBusinessAction $action,
    ): RedirectResponse {
        // Resolution is by active MEMBERSHIP, not business status
        // (ResolvesBusiness + tenant middleware), so the owner of
        // an archived business can still reach this route.
        $business = $this->accessibleBusiness($business);

        Gate::authorize('unarchive', $business);

        $action($business, $this->user());

        return redirect()->route('businesses.show', $business)
            ->with('success', trans('business.unarchived'));
    }

    /** @return array<string, mixed> */
    private function businessData(Business $business, bool $withSettings = false): array
    {
        $data = [
            'id' => $business->id,
            'name' => $business->name,
            'activity_preset' => $business->activity_preset,
            'base_currency' => $business->base_currency,
            'timezone' => $business->timezone,
            'status' => $business->status,
            'is_sandbox' => (bool) $business->is_sandbox,
            // Phase 18 (F18.5): the chooser lists each shop with
            // its address /s/<slug>.
            'subdomain' => $business->subdomain,
            'shop_address' => ShopAddress::pathFor($business),
        ];

        if ($withSettings && $business->settings !== null) {
            $data['settings'] = $this->settingsData($business->settings);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function settingsData(BusinessSettings $settings): array
    {
        return [
            'currency' => $settings->currency,
            'timezone' => $settings->timezone,
            'fiscal_year_start' => $settings->fiscal_year_start,
            'negative_stock_allowed' => $settings->negative_stock_allowed,
            'return_policy' => $settings->return_policy,
            'shortage_policy' => $settings->shortage_policy,
            'rounding_mode' => $settings->rounding_mode,
            'approval_threshold_amount' => $settings->approval_threshold_amount,
        ];
    }
}

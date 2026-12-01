<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\ArchiveBusinessAction;
use App\Modules\Business\Actions\CreateBusinessAction;
use App\Modules\Business\Actions\UpdateBusinessAction;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\BranchSettings;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Requests\CreateBusinessRequest;
use App\Modules\Business\Requests\UpdateBusinessRequest;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Business screens (F2.3). Thin controller: resolve the record scoped
 * to the owner's businesses (a foreign id 404s — it never reaches the
 * policy), authorise through the policy, call one Action, redirect
 * with a flash message.
 */
final class BusinessController extends Controller
{
    public function index(): Response
    {
        $businesses = Business::where('owner_user_id', $this->user()->getKey())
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
        $business = $this->ownedBusiness($business);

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
                    'setting_value' => $setting->setting_value,
                ])->values(),
            ])->values(),
        ]);
    }

    public function edit(int $business): Response
    {
        $business = $this->ownedBusiness($business);

        Gate::authorize('update', $business);

        return Inertia::render('Business/Edit', [
            'business' => $this->businessData($business),
            'activityPresets' => Business::ACTIVITY_PRESETS,
        ]);
    }

    public function update(
        int $business,
        UpdateBusinessRequest $request,
        UpdateBusinessAction $action,
    ): RedirectResponse {
        $business = $this->ownedBusiness($business);

        Gate::authorize('update', $business);

        $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.show', $business)
            ->with('success', trans('business.updated'));
    }

    public function archive(
        int $business,
        ArchiveBusinessAction $action,
    ): RedirectResponse {
        $business = $this->ownedBusiness($business);

        Gate::authorize('archive', $business);

        $action($business, $this->user());

        return redirect()->route('businesses.index')
            ->with('success', trans('business.archived'));
    }

    /**
     * Resolve a business owned by the acting user. A foreign or
     * nonexistent id 404s — nothing leaks about whether it exists.
     */
    private function ownedBusiness(int $id): Business
    {
        /** @var Business $business */
        $business = Business::where('owner_user_id', $this->user()->getKey())
            ->findOrFail($id);

        return $business;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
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

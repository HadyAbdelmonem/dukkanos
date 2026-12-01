<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\UpdateBusinessSettingsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Requests\UpdateBusinessSettingsRequest;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Business settings screens (F2.3). */
final class BusinessSettingsController extends Controller
{
    public function edit(int $business): Response
    {
        $business = $this->ownedBusiness($business);

        /** @var BusinessSettings $settings */
        $settings = $business->settings()->firstOrFail();

        Gate::authorize('update', $settings);

        return Inertia::render('Business/Settings/Edit', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
            ],
            'settings' => [
                'currency' => $settings->currency,
                'timezone' => $settings->timezone,
                'fiscal_year_start' => $settings->fiscal_year_start,
                'negative_stock_allowed' => $settings->negative_stock_allowed,
                'return_policy' => $settings->return_policy,
                'shortage_policy' => $settings->shortage_policy,
                'rounding_mode' => $settings->rounding_mode,
                'approval_threshold_amount' => $settings->approval_threshold_amount,
            ],
            'returnPolicies' => BusinessSettings::RETURN_POLICIES,
            'shortagePolicies' => BusinessSettings::SHORTAGE_POLICIES,
            'roundingModes' => BusinessSettings::ROUNDING_MODES,
        ]);
    }

    public function update(
        int $business,
        UpdateBusinessSettingsRequest $request,
        UpdateBusinessSettingsAction $action,
    ): RedirectResponse {
        $business = $this->ownedBusiness($business);

        /** @var BusinessSettings $settings */
        $settings = $business->settings()->firstOrFail();

        Gate::authorize('update', $settings);

        $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.show', $business)
            ->with('success', trans('business.settings_updated'));
    }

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
}

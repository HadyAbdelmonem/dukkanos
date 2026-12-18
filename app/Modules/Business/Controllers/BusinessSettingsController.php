<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\UpdateBusinessSettingsAction;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Requests\UpdateBusinessSettingsRequest;
use App\Modules\Fx\Support\Currencies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Business settings screens (F2.3). */
final class BusinessSettingsController extends Controller
{
    use ResolvesBusiness;

    public function edit(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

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
                'sales_return_policy' => $settings->sales_return_policy,
                'shortage_policy' => $settings->shortage_policy,
                'cash_session_blind_close' => $settings->cash_session_blind_close,
                'rounding_mode' => $settings->rounding_mode,
                'approval_threshold_amount' => $settings->approval_threshold_amount,
                'below_cost_policy' => $settings->below_cost_policy,
                'discount_limits' => $settings->discount_limits ?? BusinessSettings::DEFAULT_DISCOUNT_LIMITS,
                'credit_policy' => $settings->credit_policy,
                'overdue_block_threshold' => $settings->overdue_block_threshold,
                'default_customer_credit_limit' => $settings->default_customer_credit_limit,
                'deposit_policy' => $settings->deposit_policy,
                'deposit_fee_percent' => $settings->deposit_fee_percent,
                'default_payment_terms_days' => $settings->default_payment_terms_days,
                'fraud_high_discount_percent' => $settings->fraud_high_discount_percent,
                'fraud_cash_variance_amount' => $settings->fraud_cash_variance_amount,
                'fraud_after_hours_start' => $settings->fraud_after_hours_start,
                'fraud_after_hours_end' => $settings->fraud_after_hours_end,
                'print_footer_text' => $settings->print_footer_text,
                'address' => $settings->address,
                'commercial_register' => $settings->commercial_register,
                'print_logo_url' => $settings->print_logo_path !== null
                    ? Storage::url($settings->print_logo_path)
                    : null,
                'data_retention_years' => $settings->data_retention_years,
            ],
            'currencies' => Currencies::all(),
            'creditPolicies' => BusinessSettings::CREDIT_POLICIES,
            'depositPolicies' => BusinessSettings::DEPOSIT_POLICIES,
            'belowCostPolicies' => BusinessSettings::BELOW_COST_POLICIES,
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
        $business = $this->accessibleBusiness($business);

        /** @var BusinessSettings $settings */
        $settings = $business->settings()->firstOrFail();

        Gate::authorize('update', $settings);

        $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.show', $business)
            ->with('success', trans('business.settings_updated'));
    }
}

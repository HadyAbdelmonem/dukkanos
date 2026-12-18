<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Fx\Support\Currencies;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Business settings input (F2.3). */
final class UpdateBusinessSettingsRequest extends FormRequest
{
    /** @return array<string, string> */
    public function messages(): array
    {
        return ['timezone.timezone' => trans('business.invalid_timezone')];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Pilot is EGP-only per the Phase 0 gate; other codes are
            // accepted as data, FX workflows stay Phase 14.
            'currency' => ['sometimes', 'string', 'size:3', Rule::in(Currencies::codes())],
            'timezone' => ['sometimes', 'string', 'timezone'],
            'fiscal_year_start' => ['sometimes', 'string', 'regex:/^\d{2}-\d{2}$/', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value)) {
                    $fail(trans('business.invalid_fiscal_year_start'));

                    return;
                }

                $parts = explode('-', $value);

                if (count($parts) !== 2) {
                    $fail(trans('business.invalid_fiscal_year_start'));

                    return;
                }

                [$month, $day] = $parts;

                if (! checkdate((int) $month, (int) $day, 2000)) {
                    $fail(trans('business.invalid_fiscal_year_start'));
                }
            }],
            'negative_stock_allowed' => ['sometimes', 'boolean'],
            'return_policy' => ['sometimes', 'string', Rule::in(BusinessSettings::RETURN_POLICIES)],
            'sales_return_policy' => ['sometimes', 'string', Rule::in(BusinessSettings::RETURN_POLICIES)],
            'below_cost_policy' => ['sometimes', 'string', Rule::in(BusinessSettings::BELOW_COST_POLICIES)],
            'credit_policy' => ['sometimes', 'string', Rule::in(BusinessSettings::CREDIT_POLICIES)],
            'overdue_block_threshold' => ['sometimes', 'numeric', 'max:99999999999999', 'min:0'],
            'default_customer_credit_limit' => ['sometimes', 'numeric', 'max:99999999999999', 'min:0'],
            'deposit_policy' => ['sometimes', 'string', Rule::in(BusinessSettings::DEPOSIT_POLICIES)],
            'deposit_fee_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'discount_limits' => ['sometimes', 'array'],
            'discount_limits.cashier' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'discount_limits.manager' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'shortage_policy' => ['sometimes', 'string', Rule::in(BusinessSettings::SHORTAGE_POLICIES)],
            'cash_session_blind_close' => ['sometimes', 'boolean'],
            'default_payment_terms_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'fraud_high_discount_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'fraud_cash_variance_amount' => ['sometimes', 'numeric', 'max:99999999999999', 'min:0'],
            'fraud_after_hours_start' => ['sometimes', 'string', 'date_format:H:i'],
            'fraud_after_hours_end' => ['sometimes', 'string', 'date_format:H:i'],
            'print_footer_text' => ['sometimes', 'nullable', 'string', 'max:500'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'commercial_register' => ['sometimes', 'nullable', 'string', 'max:50'],
            'data_retention_years' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'print_logo' => ['sometimes', 'nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'rounding_mode' => ['sometimes', 'string', Rule::in(BusinessSettings::ROUNDING_MODES)],
            'approval_threshold_amount' => ['sometimes', 'nullable', 'numeric', 'max:99999999999999', 'min:0'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\BusinessSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Business settings input (F2.3). */
final class UpdateBusinessSettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Pilot is EGP-only per the Phase 0 gate; other codes are
            // accepted as data, FX workflows stay Phase 14.
            'currency' => ['sometimes', 'string', 'size:3', Rule::in(['EGP', 'USD', 'EUR', 'SAR'])],
            'timezone' => ['sometimes', 'string', 'timezone'],
            'fiscal_year_start' => ['sometimes', 'string', 'regex:/^\d{2}-\d{2}$/', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value)) {
                    $fail(trans('business.invalid_fiscal_year_start'));

                    return;
                }

                [$month, $day] = explode('-', $value);

                if (! checkdate((int) $month, (int) $day, 2000)) {
                    $fail(trans('business.invalid_fiscal_year_start'));
                }
            }],
            'negative_stock_allowed' => ['sometimes', 'boolean'],
            'return_policy' => ['sometimes', 'string', Rule::in(BusinessSettings::RETURN_POLICIES)],
            'shortage_policy' => ['sometimes', 'string', Rule::in(BusinessSettings::SHORTAGE_POLICIES)],
            'rounding_mode' => ['sometimes', 'string', Rule::in(BusinessSettings::ROUNDING_MODES)],
            'approval_threshold_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ];
    }
}

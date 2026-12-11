<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Fx\Support\Currencies;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Wizard step 2 (F2.8): currency, timezone, fiscal year. Same
 * rules as UpdateBusinessSettingsRequest (F2.3) for these three
 * fields — the wizard must not accept anything the settings
 * page would refuse.
 */
final class SetupSettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Pilot is EGP-only per the Phase 0 gate; other codes are
            // accepted as data, FX workflows stay Phase 14.
            'currency' => ['required', 'string', 'size:3', Rule::in(Currencies::codes())],
            'timezone' => ['required', 'string', 'timezone'],
            'fiscal_year_start' => ['required', 'string', 'regex:/^\d{2}-\d{2}$/', function (string $attribute, mixed $value, Closure $fail): void {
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
        ];
    }
}

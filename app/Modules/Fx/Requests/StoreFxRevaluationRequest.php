<?php

declare(strict_types=1);

namespace App\Modules\Fx\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Runs a period-end FX revaluation (F14.3). The permission check
 * lives in the controller (fx.manage); this request only validates
 * the revaluation date. The date must not be in the future — a
 * revaluation prices open balances at the rate in force on that
 * date, and future rates do not exist yet.
 */
final class StoreFxRevaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'revalued_at' => ['required', 'date', 'before_or_equal:today'],
        ];
    }
}

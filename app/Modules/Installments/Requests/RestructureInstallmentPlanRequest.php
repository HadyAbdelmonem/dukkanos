<?php

declare(strict_types=1);

namespace App\Modules\Installments\Requests;

use App\Modules\Installments\Models\InstallmentPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Restructures an installment plan (F15.1, D7): a new count
 * of at least 2, an optional new interval, and an optional
 * new start date. The permission check lives in the
 * controller (`installments.manage`).
 */
final class RestructureInstallmentPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'installment_count' => ['required', 'integer', 'min:2', 'max:120'],
            'interval' => ['nullable', 'string', Rule::in(InstallmentPlan::INTERVALS)],
            'start_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

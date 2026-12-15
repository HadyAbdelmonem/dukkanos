<?php

declare(strict_types=1);

namespace App\Modules\Tax\Requests;

use App\Modules\Tax\Models\StampDutyRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creates a stamp duty rule (F13.3). The permission check
 * lives in the controller (tax.manage); this request only
 * validates the rule. A fixed rule needs an amount, a
 * percentage rule needs a rate. The rule and the
 * effective_from are immutable once created (like TaxRate) —
 * a change is a NEW rule, and creating one auto-closes the
 * previous open-ended rule of the same document type.
 */
final class StoreStampDutyRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'document_type' => ['required', 'string', 'in:'.implode(',', StampDutyRule::DOCUMENT_TYPES)],
            'calculation' => ['required', 'string', 'in:'.implode(',', StampDutyRule::CALCULATIONS)],
            'amount' => ['required_if:calculation,fixed', 'nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'rate' => ['required_if:calculation,percentage', 'nullable', 'numeric', 'min:0', 'max:100'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'minimum_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'maximum_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
        ];
    }
}

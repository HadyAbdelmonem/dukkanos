<?php

declare(strict_types=1);

namespace App\Modules\Tax\Requests;

use App\Modules\Tax\Models\WithholdingRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creates a withholding rule (F13.2). The permission check
 * lives in the controller (tax.manage); this request only
 * validates the rule. The rate and the effective_from are
 * immutable once created (like TaxRate) — a change is a NEW
 * rule, and creating one auto-closes the previous open-ended
 * rule of the same category.
 */
final class StoreWithholdingRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => ['required', 'string', 'in:'.implode(',', WithholdingRule::CATEGORIES)],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'minimum_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
        ];
    }
}

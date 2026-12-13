<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\ApprovalRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Approval-rule input (F2.9, E2.7). The action must be one of the
 * known actions; the threshold is a non-negative amount or null
 * (null = approval always required).
 */
final class UpdateApprovalRuleRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(ApprovalRule::ACTIONS)],
            'threshold_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'maker_checker' => ['sometimes', 'boolean'],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }
}

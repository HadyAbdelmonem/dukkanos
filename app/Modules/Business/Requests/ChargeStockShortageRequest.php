<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Charging a stock shortage asks for the employee, the applied
 * count line, the amount, the reason, and the approver's
 * credentials (a second member holding `custody.manage`,
 * never the maker). The action enforces the employee
 * policy, the one-charge-per-line rule and the loss-value cap.
 */
final class ChargeStockShortageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'exists:users,id'],
            'stock_count_line_id' => ['required', 'integer', 'exists:stock_count_lines,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'reason' => ['required', 'string', 'max:1000'],
            'approval' => ['required', 'array'],
            'approval.approver_email' => ['required', 'email'],
            'approval.approver_password' => ['required', 'string'],
            'approval.reason' => ['required', 'string', 'max:1000'],
        ];
    }
}

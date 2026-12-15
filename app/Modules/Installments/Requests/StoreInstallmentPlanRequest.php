<?php

declare(strict_types=1);

namespace App\Modules\Installments\Requests;

use App\Modules\Installments\Models\InstallmentPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creates an installment plan (F15.1). The permission check
 * lives in the controller (`installments.manage`); this request
 * only validates the shape: a posted sales invoice, a
 * non-negative down payment (with its payment method + cash
 * account when positive), a count of at least 2, a valid
 * interval, and optional guarantor details.
 */
final class StoreInstallmentPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sales_invoice_id' => ['required', 'integer', 'exists:sales_invoices,id'],
            'down_payment_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'cash_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'installment_count' => ['required', 'integer', 'min:2', 'max:120'],
            'interval' => ['nullable', 'string', Rule::in(InstallmentPlan::INTERVALS)],
            'start_date' => ['nullable', 'date'],
            'guarantor_name' => ['nullable', 'string', 'max:255'],
            'guarantor_phone' => ['nullable', 'string', 'max:30'],
            'guarantor_national_id' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

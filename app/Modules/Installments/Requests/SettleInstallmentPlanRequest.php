<?php

declare(strict_types=1);

namespace App\Modules\Installments\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Settles an installment plan early (F15.1, D6) or records
 * the down payment's destination: one payment method + one
 * cash account. The permission check lives in the controller
 * (`installments.manage`).
 */
final class SettleInstallmentPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
        ];
    }
}

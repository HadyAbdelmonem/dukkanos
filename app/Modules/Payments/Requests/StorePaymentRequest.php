<?php

declare(strict_types=1);

namespace App\Modules\Payments\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the payment shape (F5.6). The
 * business rules — split sums, allocation
 * bounds, method/account scoping, idempotency —
 * live in RecordPaymentAction.
 */
final class StorePaymentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'payment_type' => ['required', 'string', 'in:receipt,payment'],
            'party_type' => ['nullable', 'string', 'in:customer,supplier'],
            'party_id' => ['nullable', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1', 'exists:branches,id'],
            // Batch D: the receipt/payment date. Nullable =
            // today (the engine refuses a future date in the
            // business timezone).
            'payment_date' => ['nullable', 'date_format:Y-m-d'],
            'total_amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'refunds_payment_id' => ['nullable', 'integer', 'min:1', 'exists:payments,id'],
            'idempotency_key' => ['required', 'string', 'max:128'],
            'splits' => ['present', 'array'],
            'splits.*.payment_method_id' => ['required', 'integer', 'min:1', 'exists:payment_methods,id'],
            'splits.*.cash_account_id' => ['required', 'integer', 'min:1', 'exists:cash_accounts,id'],
            'splits.*.amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'splits.*.external_reference' => ['nullable', 'string', 'max:128'],
            'allocations' => ['present', 'array'],
            'allocations.*.allocatable_type' => ['required', 'string', 'max:64'],
            'allocations.*.allocatable_id' => ['required'],
            'allocations.*.allocated_amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            // F13.2: the optional withholding block — the rule to
            // apply and an optional base override (the base
            // defaults to the allocations-derived net, excluding
            // VAT). Validated here; the action refuses unsupported
            // combinations (a foreign currency, several splits, a
            // wrong direction, a rule out of force).
            'withholding' => ['nullable', 'array'],
            'withholding.rule_id' => ['nullable', 'integer', 'min:1', 'exists:withholding_rules,id'],
            'withholding.base_amount' => ['nullable', 'numeric', 'max:99999999999999', 'gt:0'],
        ];
    }
}

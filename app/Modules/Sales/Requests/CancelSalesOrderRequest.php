<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cancelling an order needs a reason
 * (audited) and, when the deposit policy
 * refunds any of the remainder, the
 * explicit refund account + method. The
 * action enforces the account requirement
 * only when a refund is actually due.
 */
final class CancelSalesOrderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
            'refund_cash_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'refund_payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
        ];
    }
}

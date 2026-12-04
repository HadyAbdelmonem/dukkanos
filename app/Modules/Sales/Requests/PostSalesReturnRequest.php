<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Posting a return settles it: credit
 * (the default — nothing more moves),
 * refund (cash out from an explicit
 * account + method) or offset (the credit
 * applies to another posted invoice of
 * the same customer). The action enforces
 * which settlements each return may use
 * (walk-in, no-invoice) and the refund
 * cap.
 */
final class PostSalesReturnRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'settlement' => ['nullable', 'string', 'in:credit,refund,offset'],
            'cash_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'applied_to_invoice_id' => ['nullable', 'integer', 'exists:sales_invoices,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

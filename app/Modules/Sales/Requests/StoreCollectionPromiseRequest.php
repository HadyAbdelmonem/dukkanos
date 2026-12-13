<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A promise to pay (F9.6, E9.9): the amount, the date, the
 * customer, and optionally the invoice it settles. The action
 * checks the amount against the customer's outstanding and the
 * date against today.
 */
final class StoreCollectionPromiseRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'sales_invoice_id' => ['nullable', 'integer', 'exists:sales_invoices,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'promised_date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

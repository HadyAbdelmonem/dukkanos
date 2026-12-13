<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A cheque asks for the direction, the party, the bank, the
 * number, the amount and the due date — never a computed leg
 * or a journal. Allocations link it to the party's POSTED
 * invoices (sales for received, purchase for issued); the
 * action caps each allocation at the invoice outstanding and
 * the total at the cheque amount. Business scoping (the party
 * and the invoices belong to this business) is checked in the
 * action, like the customer/warehouse checks in the sales
 * requests.
 */
final class StoreChequeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'direction' => ['required', 'string', 'in:received,issued'],
            'customer_id' => ['required_if:direction,received', 'nullable', 'integer', 'exists:customers,id'],
            'supplier_id' => ['required_if:direction,issued', 'nullable', 'integer', 'exists:suppliers,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'bank_name' => ['required', 'string', 'max:128'],
            'cheque_number' => ['required', 'string', 'max:64'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'received_at' => ['required_if:direction,received', 'nullable', 'date'],
            'issued_at' => ['required_if:direction,issued', 'nullable', 'date'],
            'due_date' => ['required', 'date'],
            'issued_from_account_id' => ['required_if:direction,issued', 'nullable', 'integer', 'exists:cash_accounts,id'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.invoice_id' => ['required_with:allocations', 'integer'],
            'allocations.*.amount' => ['required_with:allocations', 'numeric', 'max:99999999999999', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

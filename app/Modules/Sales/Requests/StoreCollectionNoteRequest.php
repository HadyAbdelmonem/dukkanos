<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A collection note / call-log entry (F9.6, E9.9): the contact
 * type, the note itself, and its outcome. The action checks the
 * type and outcome against the enums on the model.
 */
final class StoreCollectionNoteRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'sales_invoice_id' => ['nullable', 'integer', 'exists:sales_invoices,id'],
            'type' => ['required', 'string', 'in:call,visit,message,other'],
            'note' => ['required', 'string', 'max:2000'],
            'outcome' => ['required', 'string', 'in:promised,paid,no_answer,refused,other'],
        ];
    }
}

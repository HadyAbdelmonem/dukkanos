<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PostSalesInvoiceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // The client generates one UUID per
            // posting attempt (E8.5); a retry
            // re-sends the same key.
            'idempotency_key' => ['required', 'string', 'max:128'],
            // F8.5: the inline manager approval
            // (approver login + reason). Present
            // only when a price violation needs
            // one; the action verifies it.
            'approval' => ['nullable', 'array'],
            'approval.approver_email' => ['required_with:approval', 'string', 'email', 'max:255'],
            'approval.approver_password' => ['required_with:approval', 'string', 'max:255'],
            'approval.reason' => ['required_with:approval', 'string', 'max:500'],
        ];
    }
}

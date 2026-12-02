<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PostPurchaseInvoiceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // The client generates one UUID per
            // posting attempt (E7.9); a retry
            // re-sends the same key.
            'idempotency_key' => ['required', 'string', 'max:128'],
        ];
    }
}

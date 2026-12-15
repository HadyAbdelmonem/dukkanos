<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cancelling (or copying & cancelling) a
 * posted sales invoice (F8.10). The reason
 * is required — an unexplained reversal is
 * an audit hole.
 */
final class CancelSalesInvoiceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cancel_reason' => ['required', 'string', 'max:500'],
        ];
    }
}

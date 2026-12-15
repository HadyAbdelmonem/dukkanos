<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cancelling a posted sales return by reversal. The reason is
 * required: an unexplained reversal is an audit hole.
 */
final class CancelSalesReturnRequest extends FormRequest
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

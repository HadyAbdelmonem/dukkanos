<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\DigestRecipient;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Updating one digest recipient (F10.7): the user never
 * changes (one row per (business, user)); only the
 * schedule and the enabled toggle move.
 */
final class UpdateDigestRecipientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'frequency' => ['sometimes', 'string', 'in:'.implode(',', DigestRecipient::FREQUENCIES)],
            'weekday' => ['nullable', 'integer', 'min:0', 'max:6'],
            'time' => ['sometimes', 'string', 'date_format:H:i'],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }
}

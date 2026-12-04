<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A claim status change asks for the new status and optional notes. */
final class ChangeWarrantyClaimStatusRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:filed,in_review,approved,rejected,resolved,closed'],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Services\PilotChecklistService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Toggles one pilot-checklist attestation (F12.14). Only the
 * attestation items can be toggled — a live item is computed,
 * never attested. Owner only (the controller enforces it).
 */
final class AttestPilotItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item' => ['required', 'string', Rule::in(PilotChecklistService::ATTESTATION_ITEMS)],
        ];
    }
}

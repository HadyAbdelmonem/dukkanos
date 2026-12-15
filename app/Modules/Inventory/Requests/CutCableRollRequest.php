<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A length in meters for a cable-roll
 * cut / damage / scrap / return
 * (F6.12). The business rules (length
 * vs remainder, status) live in the
 * actions, not here.
 */
final class CutCableRollRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'length_m' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
        ];
    }
}

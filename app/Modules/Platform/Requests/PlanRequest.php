<?php

declare(strict_types=1);

namespace App\Modules\Platform\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Create or edit a plan from the platform console (18 Dec 2026).
 *
 * Every limit is optional: an empty branches or employees field means
 * "no limit", and an empty price means the owner has not set one yet.
 * Nothing here is invented by the app — the console stores exactly what
 * the platform owner typed.
 */
final class PlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:100'],
            'max_employees' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'monthly_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }
}

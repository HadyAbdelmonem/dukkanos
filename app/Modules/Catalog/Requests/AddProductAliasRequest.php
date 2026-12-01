<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Product alias input (F3.1). Normalisation + the business-wide
 * uniqueness check live in the Action.
 */
final class AddProductAliasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'alias' => ['required', 'string', 'max:255'],
        ];
    }
}

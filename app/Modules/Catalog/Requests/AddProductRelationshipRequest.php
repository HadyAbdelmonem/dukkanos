<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use App\Modules\Catalog\Models\ProductRelationship;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AddProductRelationshipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'related_product_id' => ['required', 'integer', 'exists:products,id'],
            'type' => ['required', 'string', Rule::in(ProductRelationship::TYPES)],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use App\Modules\Catalog\Models\ProductAttribute;
use App\Modules\Catalog\Support\AttributeValueValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Product attribute input (F3.1). Shape rules live here; the
 * per-type value check lives in `AttributeValueValidator` and is
 * applied in `withValidator` so the error lands on
 * `attribute_value` with one message.
 */
final class SetProductAttributeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'attribute_name' => ['required', 'string', 'max:255'],
            'attribute_type' => ['required', 'string', Rule::in(ProductAttribute::TYPES)],
            'attribute_value' => ['required', 'string', 'max:1000'],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $data = $validator->validated();
            $type = $data['attribute_type'];
            $options = $data['options'] ?? null;

            if ($type === ProductAttribute::TYPE_SELECT && ($options === null || $options === [])) {
                $validator->errors()->add('options', trans('catalog.attribute_options_required'));
            }

            if ($type !== ProductAttribute::TYPE_SELECT && $options !== null) {
                $validator->errors()->add('options', trans('catalog.attribute_options_forbidden'));
            }

            if (! AttributeValueValidator::isValid($type, $data['attribute_value'], $options)) {
                $validator->errors()->add('attribute_value', trans('catalog.attribute_value_invalid'));
            }
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAttribute;
use App\Modules\Catalog\Support\AttributeValueValidator;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Set (create or replace) one attribute of a product (F3.1).
 * The value is validated against its type; booleans are stored
 * in canonical form (`true`/`false`); `select` requires options
 * and a value inside them. The product's search text is rebuilt.
 *
 * @param  array{attribute_name: string, attribute_type: string, attribute_value: string, options?: array<int, string>|null}  $data
 */
final class SetProductAttributeAction extends Action
{
    protected function handle(mixed ...$args): ProductAttribute
    {
        /** @var Product $product */
        /** @var User $actor */
        [$product, $data, $actor] = $args;

        $type = $data['attribute_type'];
        $options = $data['options'] ?? null;

        if ($type === ProductAttribute::TYPE_SELECT && ($options === null || $options === [])) {
            throw ValidationException::withMessages([
                'options' => trans('catalog.attribute_options_required'),
            ]);
        }

        if ($type !== ProductAttribute::TYPE_SELECT && $options !== null) {
            throw ValidationException::withMessages([
                'options' => trans('catalog.attribute_options_forbidden'),
            ]);
        }

        if (! AttributeValueValidator::isValid($type, $data['attribute_value'], $options)) {
            throw ValidationException::withMessages([
                'attribute_value' => trans('catalog.attribute_value_invalid'),
            ]);
        }

        $value = $data['attribute_value'];
        if ($type === ProductAttribute::TYPE_BOOLEAN) {
            $value = AttributeValueValidator::normaliseBoolean($value) ?? $value;
        }

        $existing = $product->attributes()->where('attribute_name', $data['attribute_name'])->first();
        $oldValue = $existing?->attribute_value;

        $attribute = ProductAttribute::updateOrCreate(
            ['product_id' => $product->getKey(), 'attribute_name' => $data['attribute_name']],
            [
                'attribute_type' => $type,
                'attribute_value' => $value,
                'options' => $options,
            ],
        );

        app(ProductSearchTextService::class)->rebuild($product->fresh());

        AuditLogger::record(
            $existing === null ? 'attributes.created' : 'attributes.updated',
            $attribute,
            $existing === null ? [] : ['attribute_value' => ['old' => $oldValue, 'new' => $value]],
            $actor,
            $product->business_id,
        );

        return $attribute;
    }
}

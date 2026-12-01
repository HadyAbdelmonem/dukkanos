<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\ProductAttribute;

/**
 * Validates a flexible-attribute value against its type (F3.1,
 * plan §0.7). Pure and static so the Form Requests and the tests
 * share exactly one implementation. Values are stored as strings;
 * this validator only answers whether a value is acceptable and,
 * for booleans, what its canonical stored form is.
 */
final class AttributeValueValidator
{
    /**
     * @param  array<int, string>|null  $options  Allowed values for `select`.
     */
    public static function isValid(string $type, string $value, ?array $options = null): bool
    {
        return match ($type) {
            ProductAttribute::TYPE_TEXT => $value !== '',
            ProductAttribute::TYPE_NUMBER => is_numeric($value),
            ProductAttribute::TYPE_BOOLEAN => self::normaliseBoolean($value) !== null,
            ProductAttribute::TYPE_SELECT => $options !== null
                && $options !== []
                && in_array($value, $options, true),
            ProductAttribute::TYPE_DATE => self::isDate($value),
            default => false,
        };
    }

    /**
     * The canonical stored form of a boolean value, or null when the
     * value is not a recognised boolean word. Accepts English and
     * Arabic words (`نعم`/`لا`).
     */
    public static function normaliseBoolean(string $value): ?string
    {
        $v = mb_strtolower(trim($value));

        return match ($v) {
            'true', '1', 'yes', 'نعم' => 'true',
            'false', '0', 'no', 'لا' => 'false',
            default => null,
        };
    }

    private static function isDate(string $value): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        [$y, $m, $d] = array_map(intval(...), explode('-', $value));

        return checkdate($m, $d, $y);
    }
}

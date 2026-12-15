<?php

declare(strict_types=1);

namespace App\Modules\Parties\Support;

/**
 * Egyptian mobile normalization (F5.1): `01…`
 * (11 digits) and `0020…` both become `+20…`;
 * `+20…` stays. Arabic-Indic digits are
 * normalized first (the F3.10 lesson).
 */
final class EgyptianPhone
{
    public static function normalize(string $raw): string
    {
        $digits = strtr(trim($raw), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        $digits = preg_replace('/[\s\-()]/', '', $digits) ?? $digits;

        if (str_starts_with($digits, '0020')) {
            return '+20'.substr($digits, 4);
        }

        if (str_starts_with($digits, '01') && strlen($digits) === 11) {
            return '+20'.substr($digits, 1);
        }

        return $digits;
    }

    public static function isValidMobile(string $raw): bool
    {
        return (bool) preg_match('/^\+201[0-9]{9}$/', self::normalize($raw));
    }
}

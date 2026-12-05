<?php

declare(strict_types=1);

namespace App\Modules\Fx\Support;

/**
 * The currency list (F14.1): the ISO 4217 codes a
 * business may enter rates for, with Arabic/English names
 * and symbols for the entry form. The base currency itself
 * (BusinessSettings.currency, EGP by default) never needs
 * a rate — it is 1 by definition — and is refused by the
 * record action.
 */
final class Currencies
{
    /**
     * @var array<string, array{name_ar: string, name_en: string, symbol: string}>
     */
    public const LIST = [
        'EGP' => ['name_ar' => 'جنيه مصري', 'name_en' => 'Egyptian Pound', 'symbol' => 'ج.م'],
        'USD' => ['name_ar' => 'دولار أمريكي', 'name_en' => 'US Dollar', 'symbol' => '$'],
        'EUR' => ['name_ar' => 'يورو', 'name_en' => 'Euro', 'symbol' => '€'],
        'SAR' => ['name_ar' => 'ريال سعودي', 'name_en' => 'Saudi Riyal', 'symbol' => 'ر.س'],
        'AED' => ['name_ar' => 'درهم إماراتي', 'name_en' => 'UAE Dirham', 'symbol' => 'د.إ'],
        'GBP' => ['name_ar' => 'جنيه إسترليني', 'name_en' => 'Pound Sterling', 'symbol' => '£'],
        'CNY' => ['name_ar' => 'يوان صيني', 'name_en' => 'Chinese Yuan', 'symbol' => '¥'],
        'JPY' => ['name_ar' => 'ين ياباني', 'name_en' => 'Japanese Yen', 'symbol' => '¥'],
        'KWD' => ['name_ar' => 'دينار كويتي', 'name_en' => 'Kuwaiti Dinar', 'symbol' => 'د.ك'],
        'QAR' => ['name_ar' => 'ريال قطري', 'name_en' => 'Qatari Riyal', 'symbol' => 'ر.ق'],
        'BHD' => ['name_ar' => 'دينار بحريني', 'name_en' => 'Bahraini Dinar', 'symbol' => 'د.ب'],
        'OMR' => ['name_ar' => 'ريال عماني', 'name_en' => 'Omani Rial', 'symbol' => 'ر.ع'],
        'JOD' => ['name_ar' => 'دينار أردني', 'name_en' => 'Jordanian Dinar', 'symbol' => 'د.أ'],
        'TRY' => ['name_ar' => 'ليرة تركية', 'name_en' => 'Turkish Lira', 'symbol' => '₺'],
        'CHF' => ['name_ar' => 'فرنك سويسري', 'name_en' => 'Swiss Franc', 'symbol' => 'CHF'],
        'CAD' => ['name_ar' => 'دولار كندي', 'name_en' => 'Canadian Dollar', 'symbol' => 'C$'],
        'AUD' => ['name_ar' => 'دولار أسترالي', 'name_en' => 'Australian Dollar', 'symbol' => 'A$'],
    ];

    public static function isSupported(string $currency): bool
    {
        return array_key_exists(strtoupper($currency), self::LIST);
    }

    /**
     * The full list for a currency selector: each entry carries its
     * code, Arabic/English names and symbol (F14.2).
     *
     * @return list<array{code: string, name_ar: string, name_en: string, symbol: string}>
     */
    public static function all(): array
    {
        $rows = [];

        foreach (self::LIST as $code => $meta) {
            $rows[] = [
                'code' => $code,
                'name_ar' => $meta['name_ar'],
                'name_en' => $meta['name_en'],
                'symbol' => $meta['symbol'],
            ];
        }

        return $rows;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::LIST);
    }
}

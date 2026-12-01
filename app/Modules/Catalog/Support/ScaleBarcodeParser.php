<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Scale barcode parsing (F3.10, E3.13): a pure tested
 * function the POS (F8.2) will call. A scale barcode is
 * `PP IIIII VVVVV C` (EAN-13): a 2-digit prefix, the
 * item code, a 5-digit value, the EAN-13 check digit.
 * A weight barcode sets the quantity (kg); a price
 * barcode locks the line total to the exact encoded
 * price and computes the rounded quantity
 * (`quantityForPrice`).
 */
final class ScaleBarcodeParser
{
    public function __construct(
        private readonly BarcodeService $barcodes,
    ) {}

    /**
     * @throws ScaleBarcodeException with a translation
     *                               key for the failure (invalid prefix, unknown
     *                               product, bad check digit, malformed length).
     */
    public function parse(Business $business, string $raw): ScaleBarcodeResult
    {
        $code = $this->normaliseDigits($raw);
        $config = ScaleBarcodeConfig::fromArray(
            $business->settings?->scale_barcode_config,
        );

        if (! preg_match('/^\d+$/', $code)) {
            throw new ScaleBarcodeException('scale.malformed');
        }

        if (mb_strlen($code) !== $config->expectedLength()) {
            throw new ScaleBarcodeException('scale.malformed_length');
        }

        $prefix = substr($code, 0, ScaleBarcodeConfig::PREFIX_LENGTH);
        if (! in_array($prefix, $config->prefixes, true)) {
            throw new ScaleBarcodeException('scale.invalid_prefix');
        }

        // The EAN-13 check digit is only defined for a
        // 13-digit code; for any other configured length
        // the setting is ignored (the last digit has no
        // EAN-13 meaning there).
        if ($config->checkDigit && mb_strlen($code) === 13) {
            $body = substr($code, 0, -1);
            $check = (int) substr($code, -1);
            if ($this->barcodes->ean13CheckDigit($body) !== $check) {
                throw new ScaleBarcodeException('scale.bad_check_digit');
            }
        }

        $itemCode = substr(
            $code,
            $config->itemCodePosition,
            $config->itemCodeLength,
        );
        $valueStart = $config->itemCodePosition + $config->itemCodeLength;
        $valueDigits = substr($code, $valueStart, ScaleBarcodeConfig::VALUE_LENGTH);
        $value = BigDecimal::of($valueDigits)
            ->dividedBy(BigDecimal::of(10)->power($config->valueDecimals), 4, RoundingMode::HalfUp);

        $product = Product::query()
            ->where('business_id', $business->getKey())
            ->where('status', Product::STATUS_ACTIVE)
            ->where('scale_item_code', $itemCode)
            ->first();

        if ($product === null) {
            throw new ScaleBarcodeException('scale.unknown_product');
        }

        return new ScaleBarcodeResult(
            product: $product,
            itemCode: $itemCode,
            valueField: $config->valueField,
            value: (string) $value->toScale($config->valueDecimals, RoundingMode::HalfUp),
            quantity: $config->valueField === 'weight'
                ? (string) $value->toScale(3, RoundingMode::HalfUp)
                : null,
            lineTotal: $config->valueField === 'price'
                ? (string) $value->toScale(2, RoundingMode::HalfUp)
                : null,
        );
    }

    /**
     * The price-lock (Section 2): the quantity for a
     * price barcode, rounded to 3 decimals half-up. The
     * caller MUST keep the original encoded line total —
     * never recompute `quantity × unit price` — so the
     * scanned price never changes by ±0.01.
     *
     * @throws ScaleBarcodeException when the unit price
     *                               is zero (a division by zero has no answer).
     */
    public function quantityForPrice(string $lineTotal, string $unitPrice): string
    {
        $price = BigDecimal::of($unitPrice);
        if ($price->isZero() || $price->isNegative()) {
            throw new ScaleBarcodeException('scale.invalid_unit_price');
        }

        return (string) BigDecimal::of($lineTotal)
            ->dividedBy($price, 3, RoundingMode::HalfUp)
            ->toScale(3, RoundingMode::HalfUp);
    }

    /**
     * Arabic-Indic (٠–٩) and Eastern Arabic (۰–۹) digits
     * become Western digits; anything else is untouched.
     */
    public function normaliseDigits(string $raw): string
    {
        $arabicIndic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $easternArabic = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $western = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace(
            array_merge($arabicIndic, $easternArabic),
            array_merge($western, $western),
            trim($raw),
        );
    }
}

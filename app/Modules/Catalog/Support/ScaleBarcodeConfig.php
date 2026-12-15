<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

/**
 * Scale barcode settings (F3.10): the layout of a
 * 13-digit scale barcode — `PP IIIII VVVVV C` — and
 * which value the last five digits carry. The only
 * place the JSON shape is known; everything else reads
 * through this object.
 */
final class ScaleBarcodeConfig
{
    public const PREFIX_LENGTH = 2;

    public const VALUE_LENGTH = 5;

    /** @var list<string> */
    public readonly array $prefixes;

    public readonly int $itemCodeLength;

    public readonly int $itemCodePosition;

    public readonly string $valueField;

    public readonly int $valueDecimals;

    public readonly bool $checkDigit;

    /**
     * @param  list<string>  $prefixes
     */
    public function __construct(
        array $prefixes = ['20', '21', '22', '23', '24', '25', '26', '27', '28', '29'],
        int $itemCodeLength = 5,
        int $itemCodePosition = 2,
        string $valueField = 'weight',
        int $valueDecimals = 3,
        bool $checkDigit = true,
    ) {
        $this->prefixes = $prefixes;
        $this->itemCodeLength = $itemCodeLength;
        $this->itemCodePosition = $itemCodePosition;
        $this->valueField = $valueField;
        $this->valueDecimals = $valueDecimals;
        $this->checkDigit = $checkDigit;
    }

    /** @param  array<string, mixed>|null  $data */
    public static function fromArray(?array $data): self
    {
        if ($data === null) {
            return new self;
        }

        return new self(
            prefixes: array_values(array_filter(
                array_map('strval', (array) ($data['prefixes'] ?? ['20', '21', '22', '23', '24', '25', '26', '27', '28', '29'])),
                fn (string $prefix): bool => preg_match('/^\d{2}$/', $prefix) === 1,
            )) ?: ['20'],
            itemCodeLength: max(1, (int) ($data['item_code_length'] ?? 5)),
            itemCodePosition: max(0, (int) ($data['item_code_position'] ?? 2)),
            valueField: in_array($data['value_field'] ?? 'weight', ['weight', 'price'], true)
                ? (string) $data['value_field']
                : 'weight',
            valueDecimals: min(4, max(0, (int) ($data['value_decimals'] ?? 3))),
            checkDigit: (bool) ($data['check_digit'] ?? true),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'prefixes' => $this->prefixes,
            'item_code_length' => $this->itemCodeLength,
            'item_code_position' => $this->itemCodePosition,
            'value_field' => $this->valueField,
            'value_decimals' => $this->valueDecimals,
            'check_digit' => $this->checkDigit,
        ];
    }

    public function expectedLength(): int
    {
        // The prefix (2 digits) and the value (5 digits)
        // are layout constants; only the item-code length
        // is configurable.
        return self::PREFIX_LENGTH + $this->itemCodeLength + self::VALUE_LENGTH + 1;
    }
}

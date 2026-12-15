<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

/**
 * Barcode rendering (F3.8): Code128-B and EAN-13 as inline
 * SVG, hand-written in pure PHP — no library, because the
 * VM cannot download one (the GitHub path stalls; see
 * docs/phase3/08-f3.8-plan.md §0.1).
 *
 * The tables below are the published standard tables.
 * Their correctness is pinned by hand-computed vectors
 * in tests/Unit/Catalog/BarcodeServiceTest.php (EAN-13
 * 5901234123457, Code128-B "Hi") plus a structural
 * check (all 107 Code128 patterns distinct, each
 * summing to 11 modules, stop to 13) and a decode-back
 * test. The owner must still scan one printed label
 * with a phone camera before relying on the labels.
 */
final class BarcodeService
{
    public const TYPE_EAN13 = 'ean13';

    public const TYPE_CODE128 = 'code128';

    /**
     * Code128 patterns: value 0–106 → bar/space widths.
     * Each pattern starts with a bar; widths alternate
     * bar, space, bar, space, bar, space (6 runs, 11
     * modules) — except Stop (7 runs, 13 modules).
     *
     * @var array<int, string>
     */
    private const CODE128_PATTERNS = [
        '212222', '222122', '222221', '121223', '121322',
        '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231',
        '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222',
        '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123',
        '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131',
        '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123',
        '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422',
        '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211',
        '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112',
        '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141',
        '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214',
        '211232', '2331112',
    ];

    private const CODE128_START_B = 104;

    private const CODE128_STOP = 106;

    /**
     * EAN-13 left-odd (L), left-even (G) and right (R)
     * encodings, digit 0–9.
     *
     * @var array<string, array<int, string>>
     */
    private const EAN13_PATTERNS = [
        'L' => [
            '0001101', '0011001', '0010011', '0111101', '0100011',
            '0110001', '0101111', '0111011', '0110111', '0001011',
        ],
        'G' => [
            '0100111', '0110011', '0011011', '0100001', '0011101',
            '0111001', '0000101', '0010001', '0001001', '0010111',
        ],
        'R' => [
            '1110010', '1100110', '1101100', '1000010', '1011100',
            '1001110', '1010000', '1000100', '1001000', '1110100',
        ],
    ];

    /**
     * First-digit parity: which of the next six digits use
     * the L pattern and which use G.
     *
     * @var array<int, string>
     */
    private const EAN13_PARITIES = [
        'LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG',
        'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL',
    ];

    /**
     * Decide the barcode type and the value to render.
     *
     * @return array{type: string, value: string}
     */
    public function decide(string $value): array
    {
        if (preg_match('/^\d{12}$/', $value) === 1) {
            return [
                'type' => self::TYPE_EAN13,
                'value' => $value.$this->ean13CheckDigit($value),
            ];
        }

        if (preg_match('/^\d{13}$/', $value) === 1
            && $this->ean13CheckDigit(substr($value, 0, 12)) === (int) $value[12]
        ) {
            return ['type' => self::TYPE_EAN13, 'value' => $value];
        }

        return ['type' => self::TYPE_CODE128, 'value' => $value];
    }

    /**
     * Render a barcode value as inline SVG. Returns the
     * type, the rendered value and the SVG.
     *
     * @return array{type: string, value: string, svg: string}
     */
    public function render(string $value, int $moduleWidth = 2, int $height = 60): array
    {
        $decided = $this->decide($value);

        $bits = $decided['type'] === self::TYPE_EAN13
            ? $this->ean13Bits($decided['value'])
            : $this->code128Bits($decided['value']);

        return [
            'type' => $decided['type'],
            'value' => $decided['value'],
            'svg' => $this->bitsToSvg($bits, $moduleWidth, $height),
        ];
    }

    public function ean13CheckDigit(string $twelve): int
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $digit = (int) $twelve[$i];
            $sum += $i % 2 === 0 ? $digit : $digit * 3;
        }

        return (10 - ($sum % 10)) % 10;
    }

    /**
     * The 95-module bit string for a 13-digit EAN-13
     * value (without quiet zones).
     */
    public function ean13Bits(string $thirteen): string
    {
        $first = (int) $thirteen[0];
        $parity = self::EAN13_PARITIES[$first];

        $bits = '101';
        for ($i = 1; $i <= 6; $i++) {
            $digit = (int) $thirteen[$i];
            $bits .= self::EAN13_PATTERNS[$parity[$i - 1]][$digit];
        }
        $bits .= '01010';
        for ($i = 7; $i <= 12; $i++) {
            $digit = (int) $thirteen[$i];
            $bits .= self::EAN13_PATTERNS['R'][$digit];
        }
        $bits .= '101';

        return $bits;
    }

    /**
     * The bar/space width sequence for a Code128-B value:
     * Start B, one pattern per character, the mod-103
     * checksum, Stop. Each pattern is a 6-digit width
     * string (Stop: 7 digits).
     *
     * @return array<int, string>
     */
    public function code128Patterns(string $value): array
    {
        $codes = [self::CODE128_START_B];
        $checksum = self::CODE128_START_B;

        $chars = mb_str_split($value);
        foreach ($chars as $index => $char) {
            $code = mb_ord($char) - 32;
            if ($code < 0 || $code > 95) {
                throw new \InvalidArgumentException('Code128-B cannot encode: '.$char);
            }
            $codes[] = $code;
            $checksum += $code * ($index + 1);
        }

        $codes[] = $checksum % 103;
        $codes[] = self::CODE128_STOP;

        return array_map(fn (int $code) => self::CODE128_PATTERNS[$code], $codes);
    }

    private function code128Bits(string $value): string
    {
        $bits = '';
        foreach ($this->code128Patterns($value) as $pattern) {
            $bar = true;
            foreach (str_split($pattern) as $width) {
                $bits .= str_repeat($bar ? '1' : '0', (int) $width);
                $bar = ! $bar;
            }
        }

        return $bits;
    }

    /**
     * Turn a bit string into an SVG: one <rect> per bar
     * run, with a 10-module quiet zone on each side.
     */
    private function bitsToSvg(string $bits, int $moduleWidth, int $height): string
    {
        $quiet = str_repeat('0', 10);
        $bits = $quiet.$bits.$quiet;

        $totalWidth = mb_strlen($bits) * $moduleWidth;
        $rects = '';
        $x = 0;
        $length = mb_strlen($bits);
        for ($i = 0; $i < $length;) {
            if ($bits[$i] === '1') {
                $run = 0;
                while ($i + $run < $length && $bits[$i + $run] === '1') {
                    $run++;
                }
                $rects .= sprintf(
                    '<rect x="%d" y="0" width="%d" height="%d" fill="#000"/>',
                    $x * $moduleWidth,
                    $run * $moduleWidth,
                    $height,
                );
                $i += $run;
                $x += $run;
            } else {
                $i++;
                $x++;
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" preserveAspectRatio="none">%s</svg>',
            $totalWidth,
            $height,
            $totalWidth,
            $height,
            $rects,
        );
    }
}

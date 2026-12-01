<?php

declare(strict_types=1);

namespace App\Shared\Arabic;

/**
 * Arabic search normalizer (F1.6, Appendix B + E1.6).
 *
 * Produces a SEPARATE normalized string used for indexing and searching.
 * It never alters the displayed/original name — the search layer (F3.4)
 * stores `search_text` next to the display name, and the display name is
 * always shown as entered.
 *
 * Character-level rules, applied in order:
 *
 * 1. Strip combining marks: tashkeel (U+064B–U+0652), maddah / hamza
 *    above / hamza below (U+0653–U+0655), superscript alef (U+0670) and
 *    tatweel/kashida (U+0640). Stripping happens FIRST so decomposed
 *    input (alef + combining hamza) normalizes the same as precomposed
 *    alef-with-hamza.
 * 2. Letter unification: alef forms أ إ آ ٱ → ا; teh marbuta ة → ه;
 *    alef maksura ى and yeh-with-hamza ئ → ي; waw-with-hamza ؤ → و.
 *    Standalone hamza ء is KEPT — dropping it would merge distinct
 *    words (e.g. `قراءة` vs `قراه`).
 * 3. Digits: Arabic-Indic ٠–٩ (U+0660–U+0669) and Extended Arabic-Indic
 *    ۰–۹ (U+06F0–U+06F9) → Western 0–9. Arabic decimal separator ٫
 *    (U+066B) → `.`; Arabic thousands separator ٬ (U+066C) is removed.
 * 4. Separators: `×` (multiplication sign, e.g. cable `3×2.5`) and
 *    `-`, `_`, `/` become spaces, so `3×2.5` tokenizes as `3` + `2.5`.
 *    Dots are kept — `2.5` must stay one token.
 * 5. Latin letters are lowercased (`mb_strtolower`) so `Schneider` and
 *    `schneider` match.
 * 6. Whitespace: any run of whitespace collapses to one space; the
 *    result is trimmed. Empty input returns `''`.
 *
 * Deliberately NOT done here: stemming, stop-word removal, punctuation
 * stripping beyond the separators above, and accent folding. Those are
 * word-level search decisions for F3.4, not character normalization.
 */
final class ArabicNormalizer
{
    /**
     * Map of single characters to their normalized form. Applied with
     * `strtr()` after combining marks are stripped.
     *
     * @var array<string, string>
     */
    private const REPLACEMENTS = [
        // Alef forms → bare alef
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        // Teh marbuta → heh
        'ة' => 'ه',
        // Yeh forms → yeh
        'ى' => 'ي', 'ئ' => 'ي',
        // Waw with hamza → waw
        'ؤ' => 'و',
        // Digits: Arabic-Indic → Western
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        // Digits: Extended Arabic-Indic → Western
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        // Arabic decimal separator → dot; thousands separator removed
        '٫' => '.', '٬' => '',
        // Separators → space
        '×' => ' ', '-' => ' ', '_' => ' ', '/' => ' ',
    ];

    public static function normalize(string $text): string
    {
        if (! function_exists('mb_strtolower')) {
            throw new \RuntimeException('ArabicNormalizer requires the mbstring extension (mb_strtolower).');
        }

        // 1. Strip combining marks (tashkeel, maddah, hamza above/below,
        // superscript alef) and tatweel.
        $text = (string) preg_replace('/[\x{064B}-\x{0652}\x{0653}-\x{0655}\x{0670}\x{0640}]/u', '', $text);

        // 2–4. Letter unification, digits, separators.
        $text = strtr($text, self::REPLACEMENTS);

        // 5. Latin lowercasing.
        $text = mb_strtolower($text, 'UTF-8');

        // 6. Collapse whitespace and trim.
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    /**
     * Tokens of the normalized text, for the search layer (F3.4).
     *
     * @return array<int, string>
     */
    public static function tokens(string $text): array
    {
        $normalized = self::normalize($text);

        if ($normalized === '') {
            return [];
        }

        return explode(' ', $normalized);
    }
}

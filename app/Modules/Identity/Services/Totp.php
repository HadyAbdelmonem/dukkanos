<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use InvalidArgumentException;

/**
 * Time-based one-time passwords, RFC 6238 (HMAC-SHA1, 30 s step,
 * 6 digits) — in-house implementation (F2.2 option B). Framework-free
 * on purpose: the whole TOTP core fits on one screen and can be
 * reviewed line by line, with no external dependency.
 *
 * - Secret: 20 random bytes (160-bit), Base32-encoded (RFC 4648)
 *   for display and for the otpauth:// URL.
 * - Counter: floor(unix time / 30), packed as an 8-byte big-endian
 *   integer.
 * - Code: dynamic truncation of HMAC-SHA1(secret, counter), mod 10^6.
 * - Verify: accept counters T-1, T, T+1 (window = 1 step, ±30 s for
 *   clock skew) AND strictly greater than the last accepted counter
 *   (replay guard). Comparison uses hash_equals.
 *
 * Test vectors: RFC 6238 Appendix B, SHA1, secret ASCII
 * "12345678901234567890" — verified 2026-12-01 against the RFC text
 * at rfc-editor.org (see TotpTest).
 */
final class Totp
{
    public const STEP_SECONDS = 30;

    public const DIGITS = 6;

    public const WINDOW = 1;

    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** A fresh 160-bit secret, Base32-encoded for display / QR. */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function otpauthUrl(string $issuer, string $account, string $base32Secret): string
    {
        $label = rawurlencode($issuer).':'.rawurlencode($account);

        return "otpauth://totp/{$label}?secret={$base32Secret}&issuer=".rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }

    /** The code for one counter. `$digits = 8` exists for the RFC vectors. */
    public static function codeForCounter(string $secret, int $counter, int $digits = self::DIGITS): string
    {
        $key = self::base32Decode($secret);

        // 8-byte big-endian counter (RFC 4226 §5.1): high word first.
        $counterBytes = pack('N', $counter >> 32).pack('N', $counter & 0xFFFFFFFF);

        $hash = hash_hmac('sha1', $counterBytes, $key, true);

        // Dynamic truncation (RFC 4226 §5.3).
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $modulus = $digits === 8 ? 100_000_000 : 1_000_000;

        return str_pad((string) ($binary % $modulus), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Verify a code against the current time.
     *
     * Returns the accepted counter, or null. A counter is accepted
     * only inside the ±1-step window AND strictly greater than
     * `$lastAcceptedCounter` — a code cannot be replayed within its
     * 30-second window, even by presenting it twice.
     */
    public static function verify(
        string $secret,
        string $code,
        ?int $lastAcceptedCounter = null,
        ?int $now = null,
    ): ?int {
        $now ??= time();
        $current = (int) floor($now / self::STEP_SECONDS);

        for ($counter = $current - self::WINDOW; $counter <= $current + self::WINDOW; $counter++) {
            if ($lastAcceptedCounter !== null && $counter <= $lastAcceptedCounter) {
                continue;
            }

            if (hash_equals(self::codeForCounter($secret, $counter), $code)) {
                return $counter;
            }
        }

        return null;
    }

    /** RFC 4648 Base32 encode (uppercase, padded to a multiple of 8). */
    public static function base32Encode(string $bytes): string
    {
        if ($bytes === '') {
            return '';
        }

        $bits = '';

        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';

        foreach (str_split($bits, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $encoded .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        return str_pad($encoded, (int) ceil(strlen($encoded) / 8) * 8, '=');
    }

    /**
     * RFC 4648 Base32 decode. Rejects invalid characters and bad
     * padding: the unpadded length must be one of 0, 2, 4, 5, 7 mod 8.
     *
     * @throws InvalidArgumentException
     */
    public static function base32Decode(string $encoded): string
    {
        $stripped = rtrim(strtoupper($encoded), '=');

        if ($stripped === '') {
            return '';
        }

        if (preg_match('/[^A-Z2-7]/', $stripped) === 1) {
            throw new InvalidArgumentException('Invalid Base32 secret.');
        }

        if (in_array(strlen($stripped) % 8, [1, 3, 6], true)) {
            throw new InvalidArgumentException('Invalid Base32 secret length.');
        }

        $bits = '';

        foreach (str_split($stripped) as $char) {
            $value = strpos(self::BASE32_ALPHABET, $char);

            if ($value === false) {
                throw new InvalidArgumentException('Invalid Base32 secret.');
            }

            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';

        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) < 8) {
                break; // Leftover pad bits, not a byte.
            }

            $bytes .= chr(bindec($chunk));
        }

        return $bytes;
    }
}

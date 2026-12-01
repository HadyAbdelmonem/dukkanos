<?php

declare(strict_types=1);

use App\Modules\Identity\Services\Totp;

// In-house TOTP (F2.2 option B). The RFC vectors are asserted directly
// against the official RFC 6238 Appendix B table (secret ASCII
// "12345678901234567890", time step 30 s, T0 = 0), verified 2026-12-01
// from the RFC text at rfc-editor.org — not trusted from the plan file.

test('rfc 6238 appendix b sha1 vectors', function (int $time, string $expected): void {
    $secret = Totp::base32Encode('12345678901234567890');
    $counter = (int) floor($time / Totp::STEP_SECONDS);

    expect(Totp::codeForCounter($secret, $counter, 8))->toBe($expected);
})->with([
    [59, '94287082'],
    [1111111109, '07081804'],
    [1111111111, '14050471'],
    [1234567890, '89005924'],
    [2000000000, '69279037'],
    [20000000000, '65353130'],
]);

test('production 6-digit code is the vector value mod 10^6', function (): void {
    $secret = Totp::base32Encode('12345678901234567890');

    // T = 59 → 94287082 (8 digits); the 6-digit code is its last 6 digits.
    expect(Totp::codeForCounter($secret, 1))->toBe('287082');
});

test('window accepts adjacent steps and rejects two steps away', function (): void {
    $secret = Totp::generateSecret();
    $now = 1_700_000_000;
    $code = Totp::codeForCounter($secret, (int) floor($now / Totp::STEP_SECONDS));

    expect(Totp::verify($secret, $code, null, $now))->not->toBeNull()
        ->and(Totp::verify($secret, $code, null, $now - 30))->not->toBeNull()
        ->and(Totp::verify($secret, $code, null, $now + 30))->not->toBeNull()
        ->and(Totp::verify($secret, $code, null, $now - 60))->toBeNull()
        ->and(Totp::verify($secret, $code, null, $now + 60))->toBeNull();
});

test('the same code cannot be accepted twice (replay guard)', function (): void {
    $secret = Totp::generateSecret();
    $now = 1_700_000_000;
    $code = Totp::codeForCounter($secret, (int) floor($now / Totp::STEP_SECONDS));

    $accepted = Totp::verify($secret, $code, null, $now);

    expect($accepted)->not->toBeNull()
        ->and(Totp::verify($secret, $code, $accepted, $now))->toBeNull();
});

test('wrong and expired codes are rejected', function (): void {
    $secret = Totp::generateSecret();
    $now = 1_700_000_000;
    $code = Totp::codeForCounter($secret, (int) floor($now / Totp::STEP_SECONDS));

    $wrong = $code === '000000' ? '000001' : '000000';

    expect(Totp::verify($secret, $wrong, null, $now))->toBeNull()
        ->and(Totp::verify($secret, $code, null, $now - 120))->toBeNull();
});

test('base32 encode/decode round-trips the generated secret', function (): void {
    $secret = Totp::generateSecret();

    expect(strlen($secret))->toBe(32) // 20 bytes -> 32 chars, no padding.
        ->and(Totp::base32Encode(Totp::base32Decode($secret)))->toBe($secret);
});

test('base32 decode rejects invalid characters and bad padding', function (): void {
    expect(fn () => Totp::base32Decode('!!!'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Totp::base32Decode('A'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Totp::base32Decode('MY======'))->not->toThrow(InvalidArgumentException::class);
});

test('otpauth url carries the secret and the totp parameters', function (): void {
    $url = Totp::otpauthUrl('DukkanOS', 'owner@example.com', 'JBSWY3DPEHPK3PXP');

    expect($url)->toBe(
        'otpauth://totp/DukkanOS:owner%40example.com?secret=JBSWY3DPEHPK3PXP&issuer=DukkanOS&algorithm=SHA1&digits=6&period=30',
    );
});

<?php

declare(strict_types=1);

use App\Modules\Identity\Support\UserAgentParser;

// Phase 21 (F21.2): coarse device/browser/OS codes for the team
// sessions screen. Order matters (Edge/Samsung contain "Chrome",
// Chrome contains "Safari").

it('parses desktop Chrome on Windows', function (): void {
    expect(UserAgentParser::parse(
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
    ))->toBe(['device_type' => 'desktop', 'browser' => 'chrome', 'os' => 'windows']);
});

it('parses Edge before Chrome and Samsung before Chrome', function (): void {
    expect(UserAgentParser::parse(
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/140.0.0.0 Safari/537.36 Edg/140.0.0.0',
    )['browser'])->toBe('edge')
        ->and(UserAgentParser::parse(
            'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 SamsungBrowser/25.0 Chrome/121.0.0.0 Mobile Safari/537.36',
        ))->toBe(['device_type' => 'mobile', 'browser' => 'samsung', 'os' => 'android']);
});

it('parses iPhone Safari and Android tablet', function (): void {
    expect(UserAgentParser::parse(
        'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1',
    ))->toBe(['device_type' => 'mobile', 'browser' => 'safari', 'os' => 'ios'])
        ->and(UserAgentParser::parse(
            'Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 Chrome/140.0.0.0 Safari/537.36',
        )['device_type'])->toBe('tablet');
});

it('falls back to unknown for empty or unrecognized agents', function (): void {
    expect(UserAgentParser::parse(null))
        ->toBe(['device_type' => 'unknown', 'browser' => 'unknown', 'os' => 'unknown'])
        ->and(UserAgentParser::parse('curl/8.0')['browser'])->toBe('unknown');
});

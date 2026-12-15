<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

/**
 * Minimal user-agent parsing for the team sessions screen
 * (Phase 21, F21.2): device type, browser and OS as stable codes
 * the UI translates. Deliberately dependency-free and coarse —
 * the owner needs "phone / Chrome / Android", not a fingerprint.
 * Order matters: Edge and Samsung Internet UAs also contain
 * "Chrome", Chrome's contains "Safari", iOS browsers are WebKit
 * shells with their own tokens.
 */
final class UserAgentParser
{
    /**
     * @return array{device_type: string, browser: string, os: string}
     *                                                                 device_type: desktop|mobile|tablet|unknown
     *                                                                 browser/os: stable lowercase codes, 'unknown' fallback
     */
    public static function parse(?string $userAgent): array
    {
        $ua = (string) $userAgent;

        if ($ua === '') {
            return ['device_type' => 'unknown', 'browser' => 'unknown', 'os' => 'unknown'];
        }

        return [
            'device_type' => self::deviceType($ua),
            'browser' => self::browser($ua),
            'os' => self::os($ua),
        ];
    }

    private static function deviceType(string $ua): string
    {
        if (preg_match('/iPad|Tablet|PlayBook|Silk/i', $ua) === 1
            || (str_contains($ua, 'Android') && ! str_contains($ua, 'Mobile'))) {
            return 'tablet';
        }

        if (preg_match('/Mobile|iPhone|iPod|Android|webOS|BlackBerry|IEMobile|Opera Mini/i', $ua) === 1) {
            return 'mobile';
        }

        return 'desktop';
    }

    private static function browser(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Edg/') || str_contains($ua, 'EdgiOS') || str_contains($ua, 'EdgA') => 'edge',
            str_contains($ua, 'SamsungBrowser') => 'samsung',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'opera',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'firefox',
            str_contains($ua, 'CriOS') || str_contains($ua, 'Chrome/') || str_contains($ua, 'Chromium') => 'chrome',
            str_contains($ua, 'Safari/') => 'safari',
            default => 'unknown',
        };
    }

    private static function os(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Windows') => 'windows',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') || str_contains($ua, 'iPod') => 'ios',
            str_contains($ua, 'Android') => 'android',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS') => 'macos',
            str_contains($ua, 'CrOS') => 'chromeos',
            str_contains($ua, 'Linux') => 'linux',
            default => 'unknown',
        };
    }
}

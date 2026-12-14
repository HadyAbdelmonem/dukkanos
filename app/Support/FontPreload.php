<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * The two fonts the first screen actually paints with, preloaded.
 *
 * Vite fingerprints every font file, so the URLs are read from
 * `public/build/manifest.json` (which lists each font with its
 * hashed file) instead of being guessed. The preload tells the
 * browser to fetch the heading and body faces in parallel with the
 * stylesheet; without it the request only starts after app.css is
 * parsed, which pushed the first-contentful paint back.
 *
 * Only the active language's subset is preloaded — an Arabic screen
 * never paints Latin body text first, and vice versa.
 */
final class FontPreload
{
    /** Body weight and heading weight, the two above the fold. */
    private const WEIGHTS = [400, 700];

    /**
     * @return list<string> public paths, e.g. /build/assets/x.woff2
     */
    public static function forLocale(string $locale): array
    {
        // Arabic text uses the Arabic face; an English session paints
        // with the Latin face. Both families also ship the other
        // subset, so the family has to be named, not just the subset.
        [$family, $subset] = $locale === 'en'
            ? ['ibm-plex-sans', 'latin']
            : ['ibm-plex-sans-arabic', 'arabic'];

        return Cache::remember(
            'font-preload:'.$family.'-'.$subset.':'.self::manifestStamp(),
            3600,
            static function () use ($family, $subset): array {
                $manifest = self::manifest();
                $paths = [];

                foreach ($manifest as $source => $entry) {
                    if (! is_array($entry) || ! isset($entry['file'])) {
                        continue;
                    }

                    $file = (string) $entry['file'];

                    if (! str_ends_with($file, '.woff2')) {
                        continue;
                    }

                    $name = basename($file);

                    foreach (self::WEIGHTS as $weight) {
                        if (str_starts_with($name, $family.'-'.$subset.'-'.$weight.'-normal')) {
                            $paths[] = '/build/'.$file;
                        }
                    }
                }

                return array_values(array_unique($paths));
            },
        );
    }

    /** @return array<string, mixed> */
    private static function manifest(): array
    {
        $path = public_path('build/manifest.json');

        if (! is_file($path)) {
            return [];
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** Cache key component: a new build must not reuse the old URLs. */
    private static function manifestStamp(): string
    {
        $path = public_path('build/manifest.json');

        return is_file($path) ? (string) filemtime($path) : 'none';
    }
}

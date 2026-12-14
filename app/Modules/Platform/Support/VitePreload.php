<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use Illuminate\Support\Facades\Cache;

/**
 * One hashed build file, read from Vite's manifest so the layout can
 * be named in a <link rel="modulepreload"> without the entry having to
 * import it.
 *
 * The app shell (the layout with its sidebar and icons) is a chunk of
 * its own: every page imports it, so the browser only discovers it
 * after the page chunk arrives. Naming it in the head lets the
 * download start beside app.js instead of behind it. Nothing about the
 * page changes — the same chunk, the same moment it is used, only
 * earlier on the wire.
 */
final class VitePreload
{
    /**
     * The hashed path of the manifest entry whose name starts with
     * $prefix (e.g. "_AppLayout-"), relative to the public directory,
     * or null when the build has no such entry.
     */
    public static function file(string $prefix, ?string $manifestPath = null): ?string
    {
        $manifestPath ??= public_path('build/manifest.json');

        if (! is_file($manifestPath)) {
            return null;
        }

        // The manifest is ~150 KB of JSON: parse it once per build, not
        // once per request. The key carries the file's mtime, so a new
        // deploy lands on a fresh key instead of a stale path.
        $key = 'vite-preload:'.$prefix.':'.(string) filemtime($manifestPath);

        return Cache::rememberForever($key, static function () use ($manifestPath, $prefix): ?string {
            $entries = json_decode((string) file_get_contents($manifestPath), true);

            if (! is_array($entries)) {
                return null;
            }

            foreach ($entries as $name => $entry) {
                if (is_string($name) && str_starts_with($name, $prefix) && is_array($entry) && isset($entry['file'])) {
                    return 'build/'.$entry['file'];
                }
            }

            return null;
        });
    }
}

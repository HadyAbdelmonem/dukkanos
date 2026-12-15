<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Serves the PWA's static text files (F12.5).
 *
 * In production a real web server serves `public/manifest.webmanifest`
 * and `public/sw.js` directly, but the test suite (and any setup that
 * forwards every request to PHP) reaches the router instead — these
 * routes return the same files with the right content types, so the
 * manifest and the worker are reachable everywhere.
 */
final class PwaFilesController extends Controller
{
    public function manifest(): Response
    {
        return new Response(
            (string) file_get_contents(public_path('manifest.webmanifest')),
            200,
            ['Content-Type' => 'application/manifest+json'],
        );
    }

    public function serviceWorker(): Response
    {
        return new Response(
            (string) file_get_contents(public_path('sw.js')),
            200,
            ['Content-Type' => 'application/javascript', 'Service-Worker-Allowed' => '/'],
        );
    }
}

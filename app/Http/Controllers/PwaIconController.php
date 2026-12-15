<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Renders the PWA icons on demand (F12.5).
 *
 * The icons are NOT committed PNGs: the GitHub snapshot transport is
 * UTF-8 text only, so binaries cannot travel in it. GD draws a navy
 * square with a cyan bolt (no text — GD has no Arabic shaping), the bytes
 * are cached on the public disk after the first render, and later hits
 * serve the cached file. Only 192 and 512 exist — anything else is a 404.
 */
final class PwaIconController extends Controller
{
    public const SIZES = [192, 512];

    public function icon(int $size): Response
    {
        if (! in_array($size, self::SIZES, true)) {
            abort(404);
        }

        $disk = Storage::disk('public');
        $path = "pwa-icons/icon-{$size}.png";

        if (! $disk->exists($path)) {
            $disk->put($path, $this->render($size));
        }

        return new Response($disk->get($path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /** Draw the navy square + cyan bolt at $size × $size. */
    private function render(int $size): string
    {
        $image = imagecreatetruecolor($size, $size);

        if ($image === false) {
            abort(500);
        }

        $navy = imagecolorallocate($image, 16, 24, 32);
        $cyan = imagecolorallocate($image, 0, 184, 217);

        imagefill($image, 0, 0, $navy);

        // A bolt, drawn as a polygon in a 512 grid and scaled to $size.
        $scale = $size / 512;
        $points = [
            [300, 40], [170, 300], [250, 300], [210, 472], [350, 210], [265, 210],
        ];

        $flat = [];

        foreach ($points as [$x, $y]) {
            $flat[] = (int) round($x * $scale);
            $flat[] = (int) round($y * $scale);
        }

        imagefilledpolygon($image, $flat, $cyan);

        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}

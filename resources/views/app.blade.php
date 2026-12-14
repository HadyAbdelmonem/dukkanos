<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="theme-color" content="#f2f5f9" />
        <link rel="manifest" href="/manifest.webmanifest" />
        <link rel="apple-touch-icon" href="/pwa/icon-192.png" />
        <title inertia>{{ config('app.name', 'Dukkan') }}</title>
        <script>
            // Night mode before the first paint (visual redesign, Dec 2026).
            // The user's choice lives in the dukkanos_theme cookie; without
            // one we follow the device setting. Doing this in <head> means
            // the dark theme is already on <html> when the CSS lands, so a
            // night-time visit never flashes a white screen.
            (function () {
                try {
                    var match = document.cookie.match(/(?:^|; )dukkanos_theme=(light|dark)/);
                    var theme =
                        match && match[1]
                            ? match[1]
                            : window.matchMedia &&
                                window.matchMedia("(prefers-color-scheme: dark)").matches
                              ? "dark"
                              : "light";
                    var root = document.documentElement;
                    root.classList.toggle("dark", theme === "dark");
                    root.setAttribute("data-theme", theme);
                    var meta = document.querySelector('meta[name="theme-color"]');
                    if (meta) {
                        meta.setAttribute("content", theme === "dark" ? "#0a1119" : "#f2f5f9");
                    }
                } catch (e) {
                    /* no theme is better than a broken page */
                }
            })();
        </script>
        @vite('resources/js/app.ts')
        <x-inertia::head />
        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => {
                    navigator.serviceWorker.register('/sw.js');
                });
            }
        </script>
    </head>
    <body>
        {{-- The sign-in screen is the front door: paint it from the
             server so the first frame does not wait for the app bundle.
             Vue mounts into #app and replaces the placeholder. --}}
        @if (($page['component'] ?? null) === 'Auth/Login')
            <script data-page="app" type="application/json">{!! json_encode($page, JSON_HEX_TAG) !!}</script>
            <div id="app">@include('partials.login-shell')</div>
        @else
            <x-inertia::app />
        @endif
    </body>
</html>

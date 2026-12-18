<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="theme-color" content="#f2f5f9" />
        <meta name="csrf-token" content="{{ csrf_token() }}" />
        <link rel="manifest" href="/manifest.webmanifest" />
        <link rel="apple-touch-icon" href="/pwa/icon-192.png" />
        <title inertia>{{ config('app.name', 'Dukkan') }}</title>
        @php
            // Preload the two faces the first paint needs (perf, 19 Dec 2026):
            // the Arabic body weight and its emphasis weight. The CSS asks
            // for them only after it loads, which delays the first text paint.
            $fontPreloads = [];
            foreach (glob(public_path("build/assets/ibm-plex-sans-arabic-arabic-{400,600}-*.woff2"), GLOB_BRACE) ?: [] as $fontFile) {
                $fontPreloads[] = "/build/assets/".basename($fontFile);
            }
        @endphp
        @foreach ($fontPreloads as $fontHref)
            <link rel="preload" href="{{ $fontHref }}" as="font" type="font/woff2" crossorigin />
        @endforeach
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
        {{-- The app shell (sidebar + icons) is its own chunk that every
             page imports, so it is only discovered after the page chunk.
             Naming it here starts the download beside app.js. A hint
             only: nothing waits for it and the page is unchanged. --}}
        @php
            // Only the screens that actually render the app shell: the
            // sign-in and setup screens have their own layout, and
            // preloading a chunk they never use would cost the front
            // door a wasted 47 KB on a phone.
            $component = (string) ($page['component'] ?? '');
            $usesAppLayout = $component !== ''
                && preg_match('#^(Auth|TwoFactor|Errors|Platform|Setup)/#', $component) !== 1;
            $layoutChunk = $usesAppLayout ? \App\Modules\Platform\Support\VitePreload::file('_AppLayout-') : null;
        @endphp
        @if ($layoutChunk !== null)
            <link rel="modulepreload" href="/{{ $layoutChunk }}" />
        @endif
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
        {{-- The screens people open most are painted from the server
             so the first frame does not wait for the app bundle: the
             sign-in screen, the shop list and the sales invoice list.
             Vue mounts into #app and replaces whatever the server drew. --}}
        @php
            // The dashboard is deliberately not painted: its real
            // largest block always lands bigger than the placeholder,
            // so the swap moved LCP from 2.4 s to 3.5 s on a phone.
            // It measured worse and was taken back out.
            $contentShell = [
                'Business/Index' => 'partials.shell.businesses',
                'Business/Sales/SalesInvoices' => 'partials.shell.sales-invoices',
                'Business/Members/Index' => 'partials.shell.members',
            ][$page['component'] ?? null] ?? null;
            $paintShell = $contentShell !== null || ($page['component'] ?? null) === 'Auth/Login';
        @endphp
        @if ($paintShell)
            <script data-page="app" type="application/json">{!! json_encode($page, JSON_HEX_TAG) !!}</script>
            <div id="app">
                @if ($contentShell !== null)
                    @include('partials.app-frame', ['shell' => $contentShell])
                @else
                    @include('partials.login-shell')
                @endif
            </div>
        @else
            <x-inertia::app />
        @endif
    </body>
</html>

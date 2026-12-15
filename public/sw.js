/**
 * DukkanOS service worker (F12.5, owner PWA read-only).
 *
 * Installability only — this worker NEVER serves application data from
 * cache. It caches first only the immutable Vite build assets and the two
 * PWA icons; every navigation and every other request goes to the network,
 * so an authenticated page is never served stale to the wrong user.
 */

const CACHE_NAME = "dukkanos-assets-v1";

self.addEventListener("install", () => {
    self.skipWaiting();
});

self.addEventListener("activate", (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

function isCacheable(url) {
    return (
        url.pathname.startsWith("/build/assets/") ||
        /^\/pwa\/icon-(192|512)\.png$/.test(url.pathname)
    );
}

self.addEventListener("fetch", (event) => {
    if (event.request.method !== "GET") {
        return;
    }

    const url = new URL(event.request.url);

    if (url.origin !== self.location.origin || !isCacheable(url)) {
        return;
    }

    event.respondWith(
        caches.open(CACHE_NAME).then((cache) =>
            cache.match(event.request).then(
                (cached) =>
                    cached ??
                    fetch(event.request).then((response) => {
                        if (response.ok) {
                            cache.put(event.request, response.clone());
                        }

                        return response;
                    }),
            ),
        ),
    );
});

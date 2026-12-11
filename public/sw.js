/*
 * Dekolife service worker — PWA install and static-asset cache (پیوست ۸ بندهای ۵ و ۶).
 *
 * What it caches: the manifest, the icons and the Vite bundle under /build/ — the files that make
 * the app open and look right offline. That is the whole allow-list.
 *
 * What it never caches: documents (navigations), API responses and anything under the money
 * routes. Prices are resolved per viewer and per level on the server (ADR-0011), so a cached
 * quote could show the wrong level's price or a stale one. Those requests go straight to the
 * network on every single load; if the network is down the page fails loudly instead of showing
 * a price the server never gave.
 */

const CACHE_NAME = 'dekolife-static-v1';

// Precache: identity files only. Deliberately no HTML document and no data endpoint.
const PRECACHE = [
    '/manifest.webmanifest',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/favicon.ico',
];

// The only path prefixes that may ever be stored. /build/ holds the hashed Vite output.
const CACHEABLE_PREFIXES = ['/build/', '/icons/'];

// Refused even if a future build puts static files under a different prefix: API and money paths.
const NEVER_CACHE = ['/api/', '/livewire', '/checkout', '/payment', '/price'];

const CACHEABLE_EXTENSION = /\.(css|js|mjs|woff2?|ttf|svg|png|ico|webmanifest)$/i;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            // One missing optional file must not fail the whole install.
            .then((cache) => Promise.all(PRECACHE.map((url) => cache.add(url).catch(() => undefined))))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

function isStaticAsset(request) {
    if (request.method !== 'GET') {
        return false;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return false;
    }

    if (NEVER_CACHE.some((prefix) => url.pathname.startsWith(prefix))) {
        return false;
    }

    if (!CACHEABLE_PREFIXES.some((prefix) => url.pathname.startsWith(prefix))) {
        return false;
    }

    return CACHEABLE_EXTENSION.test(url.pathname);
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    // A document, an XHR and every API call fall through to the network untouched. Returning
    // without respondWith() leaves the browser's default handling in place.
    if (request.mode === 'navigate' || !isStaticAsset(request)) {
        return;
    }

    event.respondWith(
        caches.match(request).then((cached) => {
            if (cached) {
                return cached;
            }

            return fetch(request).then((response) => {
                // Only a successful, same-origin, complete response is worth storing.
                if (response.ok && response.type === 'basic') {
                    const copy = response.clone();

                    caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
                }

                return response;
            });
        }),
    );
});

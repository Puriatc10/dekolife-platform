{{--
    PWA identity, included by the customer-facing layouts — the storefront, the account/store/
    supplier/marketer panels and every page extending `layouts.app` (پیوست ۸ بندهای ۵ و ۶).
    The admin panel is deliberately not installable.

    The manifest makes the site installable; the service worker caches static assets only.
    Both paths are served from `public/`, so they are independent of the Vite build hash and
    survive a deploy. Deferring registration to `load` keeps the worker off the critical path.
--}}
<meta name="theme-color" content="#2563eb">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
<link rel="apple-touch-icon" href="/icons/icon-192.png">
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js').catch(function () {
                // A failed registration costs the offline cache, never the page.
            });
        });
    }
</script>

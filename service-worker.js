const CACHE_NAME = 'rtp-static-v5';
const CORE_ASSETS = [
    '/static/css/base/base_private.css?v=25.0',
    '/static/css/base/base_public.css?v=2.1',
    '/static/css/components/accessibility.css?v=2.0',
    '/static/css/components/loading-overlay.css?v=1.0',
    '/static/css/components/module-topbar.css?v=1.5',
    '/static/js/components/theme.js?v=2.1',
    '/static/js/components/sidebar.js?v=2.1',
    '/static/js/components/service-worker-registration.js?v=1.0',
    '/static/img/logos/logo-rtp.png',
    '/static/img/logos/main_logo.png',
    '/static/img/logos/pwa-icon-192.png',
    '/static/img/logos/pwa-icon-512.png',
    '/static/img/fondos/admin/RTP-Admin-Dark.webp',
    '/static/img/fondos/admin/RTP-Admin.webp',
    '/static/img/fondos/consulta/RTP-Consulta-Dark.webp',
    '/static/img/fondos/consulta/RTP-Consulta.webp',
    '/static/img/fondos/editor/RTP-Editor-Dark.webp',
    '/static/img/fondos/editor/RTP-Editor.webp',
    '/static/img/fondos/public/RTP-Login-Dark.webp',
    '/static/img/fondos/public/RTP-Login.webp'
];
const STATIC_ASSET_PATTERN = /\.(?:css|js|png|jpe?g|webp|svg|ico|woff2?)$/i;
const MAX_CACHED_ASSETS = 150;

self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => cache.addAll(CORE_ASSETS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys()
            .then(keys => Promise.all(
                keys.filter(key => key.startsWith('rtp-static-') && key !== CACHE_NAME)
                    .map(key => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', event => {
    const requestUrl = new URL(event.request.url);
    if (
        event.request.method !== 'GET' ||
        requestUrl.origin !== self.location.origin ||
        !requestUrl.pathname.startsWith('/static/') ||
        !STATIC_ASSET_PATTERN.test(requestUrl.pathname)
    ) {
        return;
    }

    event.respondWith((async () => {
        const cache = await caches.open(CACHE_NAME);
        const cachedResponse = await cache.match(event.request);
        if (cachedResponse) return cachedResponse;

        const response = await fetch(event.request);
        const cacheControl = response.headers.get('Cache-Control') || '';
        if (response.ok && !/\bno-store\b/i.test(cacheControl)) {
            await cache.put(event.request, response.clone());
            const keys = await cache.keys();
            const staleKeys = keys.slice(0, Math.max(0, keys.length - MAX_CACHED_ASSETS));
            await Promise.all(staleKeys.map(key => cache.delete(key)));
        }
        return response;
    })());
});

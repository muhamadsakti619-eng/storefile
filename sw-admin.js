const CACHE_NAME = 'gss-admin-v2';

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    // Always fetch live network without HTTP cache for fresh updates
    event.respondWith(
        fetch(event.request, { cache: 'no-store' }).catch(() => fetch(event.request))
    );
});

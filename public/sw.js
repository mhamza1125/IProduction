// IProduction service worker (Y3): caches built assets and icons only.
// Pages, Livewire requests, files and any business data always go to the network.
const CACHE = 'iproduction-static-v1';
const STATIC = /^\/(build|icons)\//;

self.addEventListener('install', (event) => self.skipWaiting());
self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))));
});
self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== self.location.origin || ! STATIC.test(url.pathname)) {
        return; // not handled: the browser fetches it normally, nothing is stored
    }
    event.respondWith(caches.open(CACHE).then((cache) => cache.match(event.request).then((hit) => hit || fetch(event.request).then((response) => {
        if (response.ok) { cache.put(event.request, response.clone()); }
        return response;
    }))));
});

const CACHE_NAME = 'email-manager-v1';
const ASSETS = [
    '/inbox',
    '/search',
    '/sync',
    '/accounts',
    '/assets/css/app.css',
    '/assets/js/app.js',
    '/assets/js/inbox.js',
    '/assets/js/sync.js',
    '/assets/js/accounts.js',
    '/assets/js/backup.js'
];

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE_NAME).then(function (cache) {
            return cache.addAll(ASSETS);
        })
    );
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(
                keys.filter(function (key) { return key !== CACHE_NAME; }).map(function (key) { return caches.delete(key); })
            );
        })
    );
    self.clients.claim();
});

self.addEventListener('fetch', function (event) {
    if (event.request.method !== 'GET') return;
    const url = new URL(event.request.url);
    if (url.pathname.startsWith('/api/')) return;

    event.respondWith(
        fetch(event.request).catch(function () {
            return caches.match(event.request);
        })
    );
});

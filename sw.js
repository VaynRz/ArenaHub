var VERSION = 'arenahub-v2';
var STATIC_CACHE = VERSION + '-static';
var PRECACHE = [
    'offline.html',
    'assets/icons/icon-192.png',
    'assets/icons/icon-512.png',
    'style.css', 'header.css', 'ui.css', 'avatar.css', 'footer.css', 'snow.css', 'pwa.css'
];
var STATIC_EXT = /\.(?:css|js|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|webmanifest)$/i;

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(STATIC_CACHE).then(function (cache) {
            return Promise.all(PRECACHE.map(function (url) {
                return cache.add(url).catch(function () {  });
            }));
        }).then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(keys.filter(function (k) {
                return k.indexOf('arenahub-') === 0 && k !== STATIC_CACHE;
            }).map(function (k) { return caches.delete(k); }));
        }).then(function () { return self.clients.claim(); })
    );
});

function staleWhileRevalidate(request) {
    return caches.open(STATIC_CACHE).then(function (cache) {
        return cache.match(request).then(function (cached) {
            var network = fetch(request).then(function (res) {
                if (res && res.ok) { cache.put(request, res.clone()); }
                return res;
            }).catch(function () { return cached; });
            return cached || network;
        });
    });
}

self.addEventListener('fetch', function (event) {
    var request = event.request;
    if (request.method !== 'GET') { return; }

    var url = new URL(request.url);
    var sameOrigin = url.origin === self.location.origin;

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(function () {
                return caches.match('offline.html');
            })
        );
        return;
    }

    if (sameOrigin) {

        if (/\.php$/i.test(url.pathname)) { return; }
        if (STATIC_EXT.test(url.pathname)) {
            event.respondWith(staleWhileRevalidate(request));
        }
        return;
    }

});

self.addEventListener('message', function (event) {
    if (event.data === 'SKIP_WAITING') { self.skipWaiting(); }
});

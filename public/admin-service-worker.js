const CACHE_NAME = 'sahabat-admin-static-v2';
const OFFLINE_URL = '/admin/offline.html';
const STATIC_URLS = [
    OFFLINE_URL,
    '/admin/icons/icon-192.png',
    '/admin/icons/icon-512.png',
    '/admin/icons/icon-512-maskable.png',
    '/admin/icons/apple-touch-icon.png',
    '/images/sahabat-perjalanan.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(STATIC_URLS))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys
                    .filter((key) => key.startsWith('sahabat-admin-static-') && key !== CACHE_NAME)
                    .map((key) => caches.delete(key)),
            ))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    // Halaman/API/ekspor admin berisi data pribadi: selalu jaringan, tidak pernah cache.
    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate' && (url.pathname === '/admin' || url.pathname.startsWith('/admin/'))) {
        event.respondWith(
            fetch(request).catch(async () => (
                await caches.match(OFFLINE_URL)
                || Response.error()
            )),
        );

        return;
    }

    const isStaticAsset = url.pathname.startsWith('/build/')
        || STATIC_URLS.includes(url.pathname);

    if (!isStaticAsset) {
        return;
    }

    event.respondWith(
        caches.match(request).then(async (cachedResponse) => {
            if (cachedResponse) {
                return cachedResponse;
            }

            const response = await fetch(request);

            if (response.ok && response.type === 'basic') {
                const cache = await caches.open(CACHE_NAME);
                await cache.put(request, response.clone());
            }

            return response;
        }),
    );
});

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch (error) {
        console.error('Payload notifikasi push tidak dapat dibaca.', error);
        payload = {};
    }

    const title = typeof payload.title === 'string'
        ? payload.title
        : 'Sahabat Perjalanan Admin';
    let targetPath = '/admin/notifikasi';

    if (typeof payload.url === 'string') {
        try {
            const target = new URL(payload.url, self.location.origin);

            if (target.origin === self.location.origin && target.pathname.startsWith('/admin/')) {
                targetPath = `${target.pathname}${target.search}${target.hash}`;
            }
        } catch (error) {
            console.error('URL tujuan notifikasi push tidak valid.', error);
        }
    }

    const options = {
        body: typeof payload.body === 'string'
            ? payload.body
            : 'Ada pembaruan operasional.',
        icon: '/admin/icons/icon-192.png',
        badge: '/admin/icons/icon-192.png',
        data: {
            url: targetPath,
        },
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetUrl = new URL(event.notification.data?.url || '/admin/notifikasi', self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            const adminClient = clients.find((client) => new URL(client.url).origin === self.location.origin);

            if (adminClient) {
                return adminClient.navigate(targetUrl).then((client) => (client || adminClient).focus());
            }

            return self.clients.openWindow(targetUrl);
        }),
    );
});

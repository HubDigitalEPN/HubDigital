const OFFLINE_CACHE = 'hubdigital-public-offline-v1';
const OFFLINE_URL = '/offline.html';
importScripts('/pwa-cache.js?v=11');

function readPushPayload(data) {
    if (!data) return {};

    try {
        return data.json() ?? {};
    } catch {
        return { body: data.text() };
    }
}

self.addEventListener('install', (event) => event.waitUntil(
    Promise.all([
        caches.open(OFFLINE_CACHE).then((cache) => cache.add(OFFLINE_URL)),
        portalPwa.precacheLogos(),
    ])
        .then(() => self.skipWaiting()),
));
self.addEventListener('activate', (event) => event.waitUntil(
    caches.keys()
        .then((keys) => Promise.all(keys
            .filter((key) => key.startsWith('hubdigital-public-offline-') && key !== OFFLINE_CACHE)
            .map((key) => caches.delete(key))))
        .then(() => portalPwa.activate())
        .then(() => self.clients.claim()),
));

self.addEventListener('push', (event) => {
    const payload = readPushPayload(event.data);
    const notificationId = payload.notificationId ?? payload.data?.notificationId ?? payload.id ?? null;
    event.waitUntil((async () => {
        let nativa = false;
        try {
            await self.registration.showNotification(payload.title ?? 'HubDigital', {
                body: payload.body ?? 'Tienes una nueva notificación.',
                icon: payload.icon ?? '/images/hub-icon.png',
                badge: payload.badge ?? '/images/hub-icon.png',
                tag: notificationId ? String(notificationId) : (payload.tag ?? 'hubdigital'),
                renotify: false,
                actions: [],
                data: { notificationId, url: payload.data?.url ?? payload.url ?? '/dashboard' },
            });
            nativa = true;
        } finally {
            // Mostrar primero el aviso del sistema, incluso si el dispositivo no expone ventanas activas.
            const windows = await clients.matchAll({ type: 'window', includeUncontrolled: true }).catch(() => []);
            const clienteActivo = windows.find((client) => client.focused
                && client.visibilityState === 'visible'
                && new URL(client.url).origin === self.location.origin
                && /^\/(curador|prestamos|dashboard|depositos\/ingreso)(?:\/|$)/.test(new URL(client.url).pathname));
            clienteActivo?.postMessage({ type: 'hubdigital-push-pendiente', notificationId, nativa });
        }
    })());
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const destino = new URL(event.notification.data?.url ?? '/dashboard', self.location.origin);
    const url = destino.origin === self.location.origin
        ? destino.href
        : new URL('/dashboard', self.location.origin).href;
    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
        const existing = windows.find((client) => new URL(client.url).origin === destino.origin);
        if (!existing) return clients.openWindow(url);

        return existing.navigate(url).then((client) => client.focus());
    }));
});

self.addEventListener('fetch', (event) => {
    if (new URL(event.request.url).origin !== self.location.origin) return;
    // También observar las respuestas de sesión de peticiones Livewire/fetch.
    event.respondWith(portalPwa.serve(event));
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'portal-cache-home' && event.source?.url) {
        event.waitUntil(portalPwa.warmHome(event).catch(() => {}));
    }
});

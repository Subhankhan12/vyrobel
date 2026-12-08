/*
 * Vyrobel web push — the service worker (Release 2 · B).
 *
 * Registered by the Notification preferences page (/app/notification-preferences) with the scope /app/, only after the person
 * pressed "Turn on for this browser" and allowed notifications. It does two things and nothing else:
 *   · push               — shows the notification the server sent (title, line, link), encrypted end to end on the way
 *   · notificationclick  — opens (or focuses) that link, and ONLY on this site: a link to anywhere else opens the back office
 * It has no fetch handler: it never sees, caches or changes a page or a request.
 */
'use strict';

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

function sameSiteUrl(value) {
    const fallback = self.location.origin + '/app';
    if (typeof value !== 'string' || value === '') return fallback;
    try {
        const url = new URL(value, self.location.origin);
        return url.origin === self.location.origin ? url.href : fallback;
    } catch (e) {
        return fallback;
    }
}

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = {};
    }
    const title = typeof data.title === 'string' && data.title !== '' ? data.title : 'Vyrobel';
    const options = {
        body: typeof data.body === 'string' ? data.body : '',
        data: { url: sameSiteUrl(data.url) },
    };
    if (typeof data.tag === 'string' && data.tag !== '') options.tag = data.tag;
    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = sameSiteUrl(event.notification.data && event.notification.data.url);
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of windows) {
            if (client.url === url && 'focus' in client) return client.focus();
        }
        return self.clients.openWindow(url);
    })());
});

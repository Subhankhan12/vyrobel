/*
 * Vyrobel web push — the service worker (Release 2 · B).
 *
 * Registered by a Notification preferences page — the back office's with the scope /app/, the owner portal's (2026-12-12) with
 * /owner/ — only after the person pressed "Turn on for this browser" and allowed notifications. It does three things and nothing else:
 *   · push                    — shows the notification the server sent (title, line, link), encrypted end to end on the way
 *   · notificationclick       — opens (or focuses) that link, and ONLY on this site: a link anywhere else opens this scope's home
 *   · pushsubscriptionchange  — the browser renewed the subscription: subscribe again with the same key, so the next page of the
 *                               realm (x-push.sync) can tell the server the new address in place of the old one
 * It has no fetch handler: it never sees, caches or changes a page or a request.
 */
'use strict';

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

function sameSiteUrl(value) {
    // this registration's own home (/app/ or /owner/) — an owner's notification never opens the back office
    const fallback = self.registration && self.registration.scope ? self.registration.scope : self.location.origin + '/app';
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

self.addEventListener('pushsubscriptionchange', (event) => {
    // A worker cannot reach the server here (no session token), so it only makes sure a fresh subscription exists with the SAME
    // site key; the realm's next page compares it with the one it registered and tells the server (x-push.sync).
    const old = event.oldSubscription;
    const key = old && old.options ? old.options.applicationServerKey : null;
    if (event.newSubscription || !key) return;
    event.waitUntil(self.registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key }).catch(() => null));
});

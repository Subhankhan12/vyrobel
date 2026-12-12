@props(['realm'])
{{-- 2026-12-12 (D-PUSH-OWNER) — keeps THIS browser's push alive on every page of a realm (the back office, the owner portal).
     A browser renews its push subscription on its own (the service worker sees `pushsubscriptionchange` and subscribes again), and
     a new site key makes the old subscription useless; either way the server is left with an address that no longer works. So each
     page compares the subscription this browser holds with the one it last told the server (localStorage `vy-push:<scope>`, the
     sha256 of its address) and, if they differ, registers the new one in place of the old.
     ⚠️ It NEVER subscribes a browser whose person did not press "Turn on" here: with no remembered address it does nothing, and it
     never asks for permission. The server refuses a replacement whose old device is gone (removed on a password change or "sign
     out everywhere else" stays removed). --}}
@php($pushSync = auth()->user() instanceof \App\Models\User ? \App\Support\Push\PushBoot::sync(auth()->user(), $realm) : null)
@if ($pushSync !== null)
    <script type="application/json" id="vy-push-sync">@json($pushSync)</script>
    <script @nonce>
        (function () {
            if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return;
            if (Notification.permission !== 'granted') return;
            var cfg = JSON.parse(document.getElementById('vy-push-sync').textContent);
            var memoKey = 'vy-push:' + cfg.scope, memo = null;
            try { memo = localStorage.getItem(memoKey); } catch (e) { return; }
            if (!memo) return;
            var keyBytes = function (b64) {
                var pad = '='.repeat((4 - (b64.length % 4)) % 4);
                var raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
                return Uint8Array.from(raw, function (c) { return c.charCodeAt(0); });
            };
            var sameKey = function (buffer, bytes) {
                if (!buffer) return true;
                var a = new Uint8Array(buffer);
                return a.length === bytes.length && a.every(function (v, i) { return v === bytes[i]; });
            };
            var sha256 = function (text) {
                return crypto.subtle.digest('SHA-256', new TextEncoder().encode(text)).then(function (d) {
                    return Array.from(new Uint8Array(d), function (b) { return b.toString(16).padStart(2, '0'); }).join('');
                });
            };
            var key = keyBytes(cfg.key);
            navigator.serviceWorker.getRegistration(cfg.scope).then(function (reg) {
                if (!reg) return null;
                return reg.pushManager.getSubscription().then(function (sub) {
                    if (sub && !sameKey(sub.options && sub.options.applicationServerKey, key)) {
                        return sub.unsubscribe().then(function () { return null; });
                    }
                    return sub;
                }).then(function (sub) {
                    return sub || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
                });
            }).then(function (sub) {
                if (!sub) return null;
                return sha256(sub.endpoint).then(function (hash) {
                    if (hash === memo) return null;   // nothing changed — the usual case
                    var json = sub.toJSON();
                    var encodings = PushManager.supportedContentEncodings || ['aesgcm'];
                    return fetch(cfg.store, {
                        method: 'POST', credentials: 'same-origin',
                        body: JSON.stringify({ endpoint: json.endpoint, keys: json.keys, contentEncoding: encodings.indexOf('aes128gcm') >= 0 ? 'aes128gcm' : 'aesgcm', replaces: memo }),
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': cfg.csrf },
                    }).then(function (res) {
                        try {
                            if (res.ok) { localStorage.setItem(memoKey, hash); }
                            else if (res.status === 410) { localStorage.removeItem(memoKey); sub.unsubscribe(); }
                        } catch (e) { /* private mode */ }
                    });
                });
            }).catch(function () { /* the next page tries again */ });
        })();
    </script>
@endif

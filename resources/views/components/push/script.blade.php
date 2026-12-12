@props(['boot'])
{{-- The "Turn on for this browser" card's script — ONE copy for the back office and the owner portal (2026-12-12, D-PUSH-OWNER;
     moved here from the back office's preferences page). `$boot` comes from App\Support\Push\PushBoot::for(); the card's markup
     is each page's own and wears x-data="vyPush".
     ⚠️ CSP: everything the card's attributes call is a plain property or a method of this component — no inline program — so it
     runs under Alpine's CSP build. The work happens HERE, in a nonce'd script, never in an attribute.
     It also remembers, per scope, the sha256 of the address this browser registered (localStorage `vy-push:<scope>`), so every
     later page of the realm can notice a renewed subscription or a new site key and register again (x-push.sync). --}}
<script type="application/json" id="vy-push-data">@json($boot)</script>
<script @nonce>
    document.addEventListener('alpine:init', () => {
        const boot = JSON.parse(document.getElementById('vy-push-data').textContent);
        const T = boot.t;
        const memo = 'vy-push:' + boot.scope;
        const remember = (hash) => { try { if (hash) { localStorage.setItem(memo, hash); } else { localStorage.removeItem(memo); } } catch (e) { /* private mode */ } };
        const supported = () => window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
        const keyBytes = (b64) => {
            const pad = '='.repeat((4 - (b64.length % 4)) % 4);
            const raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
            return Uint8Array.from(raw, (c) => c.charCodeAt(0));
        };
        const sameKey = (buffer, bytes) => {
            if (!buffer) return true;   // a browser that does not say which key it was made with: keep it
            const a = new Uint8Array(buffer);
            return a.length === bytes.length && a.every((v, i) => v === bytes[i]);
        };
        const sha256 = async (text) => {
            const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
            return Array.from(new Uint8Array(digest), (b) => b.toString(16).padStart(2, '0')).join('');
        };
        const send = async (method, url, body) => {
            const res = await fetch(url, {
                method, credentials: 'same-origin', body: JSON.stringify(body || {}),
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': boot.csrf },
            });
            let data = {};
            try { data = await res.json(); } catch (e) { data = {}; }
            if (!res.ok) throw new Error(data.message || ('HTTP ' + res.status));
            return data;
        };
        const registration = () => navigator.serviceWorker.getRegistration(boot.scope);
        const fail = (e) => T.failed.replace(':reason', e && e.message ? e.message : '');

        Alpine.data('vyPush', () => ({
            state: 'checking', busy: false, message: '', devices: boot.devices,
            async init() {
                if (!supported()) { this.state = 'unsupported'; return; }
                if (Notification.permission === 'denied') { this.state = 'blocked'; return; }
                try {
                    const reg = await registration();
                    const sub = reg ? await reg.pushManager.getSubscription() : null;
                    const hash = sub ? await sha256(sub.endpoint) : null;
                    this.state = sub && Notification.permission === 'granted' && boot.known.includes(hash) ? 'on' : 'off';
                    if (this.state === 'on') remember(hash);
                } catch (e) { this.state = 'off'; }
            },
            get isOn() { return this.state === 'on'; },
            get isOff() { return this.state === 'off'; },
            get hasDevices() { return this.devices > 0; },
            get pillClass() { return this.state === 'on' ? 'is-on' : ''; },
            line() {
                return { checking: T.checking, unsupported: T.unsupported, blocked: T.blocked, on: T.onHere, off: T.offHere }[this.state] || '';
            },
            pill() {
                return this.state === 'on' ? T.pillOn : (this.state === 'blocked' ? T.pillBlocked : (this.state === 'checking' ? '…' : T.pillOff));
            },
            countText() { return boot.counts[this.devices] || boot.counts[boot.counts.length - 1] || ''; },
            async turnOn() {
                this.busy = true; this.message = T.working;
                try {
                    const permission = await Notification.requestPermission();
                    if (permission !== 'granted') {
                        this.state = permission === 'denied' ? 'blocked' : 'off';
                        this.message = T.saidNo;
                        return;
                    }
                    await navigator.serviceWorker.register(boot.sw, { scope: boot.scope, updateViaCache: 'none' });
                    // the page is inside the scope it registered, so `ready` resolves to THAT registration once its worker is active
                    // (subscribing needs an active worker)
                    const reg = await navigator.serviceWorker.ready;
                    const key = keyBytes(boot.key);
                    let sub = await reg.pushManager.getSubscription();
                    if (sub && !sameKey(sub.options && sub.options.applicationServerKey, key)) { await sub.unsubscribe(); sub = null; }
                    if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
                    const json = sub.toJSON();
                    const encodings = PushManager.supportedContentEncodings || ['aesgcm'];
                    const data = await send('POST', boot.routes.store, {
                        endpoint: json.endpoint, keys: json.keys, contentEncoding: encodings.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
                    });
                    const hash = await sha256(json.endpoint);
                    boot.known.push(hash);
                    remember(hash);
                    this.devices = data.devices; this.state = 'on'; this.message = T.turnedOn;
                } catch (e) {
                    this.message = fail(e);
                } finally { this.busy = false; }
            },
            async turnOff() {
                this.busy = true; this.message = T.working;
                try {
                    const reg = await registration();
                    const sub = reg ? await reg.pushManager.getSubscription() : null;
                    if (sub) {
                        const data = await send('DELETE', boot.routes.destroy, { endpoint: sub.endpoint });
                        this.devices = data.devices;
                        await sub.unsubscribe();
                    }
                    remember(null);
                    this.state = 'off'; this.message = T.turnedOff;
                } catch (e) {
                    this.message = fail(e);
                } finally { this.busy = false; }
            },
            async test() {
                this.busy = true; this.message = T.working;
                try {
                    const data = await send('POST', boot.routes.test, {});
                    this.devices = data.devices;
                    const total = data.sent + data.failed + data.removed;
                    this.message = total === 0 ? T.testNone : T.testResult.replace(':sent', data.sent).replace(':total', total)
                        .replace(':failed', data.failed).replace(':removed', data.removed);
                } catch (e) {
                    this.message = fail(e);
                } finally { this.busy = false; }
            },
        }));
    });
</script>

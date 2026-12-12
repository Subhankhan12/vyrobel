{{-- 2026-12-12 (D-PUSH-OWNER) — a sign-out on an error page (a suspended or lapsed workspace, an owner portal switched off) turns
     THIS browser's push off too, as every other sign-out does. These pages sit outside both realms, so their push routes refuse
     the person; the browser therefore drops its own subscriptions (the back office's and the owner portal's) and forgets them,
     and the server removes the dead address the first time a push to it is refused (PushDevices::deliver, 404/410). It never
     holds the sign-out up for more than 2 seconds. --}}
@once
<script @nonce>
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-push-off') || form.__vyPushOff) return;
        if (!('serviceWorker' in navigator) || !window.isSecureContext) return;
        e.preventDefault();
        form.__vyPushOff = true;
        var work = Promise.all(['/app/', '/owner/'].map(function (scope) {
            try { localStorage.removeItem('vy-push:' + scope); } catch (err) { /* private mode */ }
            return navigator.serviceWorker.getRegistration(scope).then(function (reg) {
                return reg ? reg.pushManager.getSubscription() : null;
            }).then(function (sub) { return sub ? sub.unsubscribe() : null; }).catch(function () { return null; });
        }));
        Promise.race([work, new Promise(function (done) { setTimeout(done, 2000); })]).then(function () { form.submit(); });
    }, true);
</script>
@endonce

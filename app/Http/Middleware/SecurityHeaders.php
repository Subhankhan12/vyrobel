<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Ops\QueueDashboard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * The security response headers for every web response (audit 2026-08-07 · "no security headers of any kind").
 *
 * Before this, the application sent NONE — no CSP, no HSTS, no X-Frame-Options, no nosniff, no
 * Referrer-Policy — so the operator back office, owner portal and guest portal were all FRAMABLE, which
 * matters because those surfaces carry money actions (refunds, payout preferences, on-desk payments).
 *
 * ⚠️ THE POLICY BELOW IS BUILT FROM AN INVENTORY OF WHAT THE APP ACTUALLY LOADS, not from a template. A
 * copy-pasted "strict" CSP breaks this app in four specific ways, each verified against a real rendered page:
 *
 *   1. `style-src` MUST allow 'unsafe-inline'. The design system ships as inline <style> blocks in each shell
 *      plus ~97 inline `style="…"` attributes on a single operator page. Inline style ATTRIBUTES cannot carry
 *      a nonce or hash — there is no mechanism. Removing them is a design-system rewrite, not a header change.
 *   2. `script-src` — ⚠️⚠️ VY-28 (audit of 2026-11-24): NO 'unsafe-inline' ANY MORE. A per-request NONCE instead: every inline
 *      <script> carries it (`<script @nonce>`; Vite and Livewire add it to their own tags from Vite::cspNonce()), and the 72 inline
 *      event-handler attributes that made 'unsafe-inline' necessary are gone (data- attributes, read by ONE delegated script —
 *      components/vy-behaviours). An injected <script> or `onerror=` attribute now does not run. ✅ 2026-12-12 (D-VY28-UNSAFE-EVAL):
 *      NO 'unsafe-eval' either — Livewire runs Alpine's CSP build (config/livewire.php `csp_safe`), which reads x-/wire: expressions
 *      with its own parser; the 206 attributes it refused were rewritten (registered components in components/vy-alpine, small `$…`
 *      magics in components/vy-behaviours). `node ops/csp-expressions.cjs` measures every view and translated sentence against
 *      that parser; CspSafeAlpineContractTest guards the patterns; ViewsCarryNoInlineHandlerTest keeps the handlers out and the
 *      nonce on. Only Horizon's own page (local, Redis only) keeps the old rule.
 *   3. `frame-ancestors` MUST be 'self', NOT 'none'. The Email Previews page renders a SAME-ORIGIN iframe of
 *      `/app/email-previews/{key}` so the email's CSS cannot leak into /app. 'none' would make that framed
 *      response refuse to render and silently break the page. 'self' still blocks the actual threat —
 *      CROSS-origin framing, i.e. clickjacking. X-Frame-Options is SAMEORIGIN for the same reason.
 *   4. `img-src` MUST allow data: and blob:. The admin shell uses a data: SVG favicon, and the owner
 *      Add-Unit form previews uploads via `URL.createObjectURL` (a blob: URL).
 *
 * ⚠️ THE POLICY NOW PERMITS NO EXTERNAL ORIGIN AT ALL. Inter and Sora were self-hosted (audit F6-6), so
 * fonts.googleapis.com and fonts.gstatic.com were removed from style-src/font-src — they were the last two.
 * Every asset the app loads is same-origin, which is both the strongest posture and the simplest to reason
 * about: anything reaching for a third party is now a CSP violation by definition, not a judgement call.
 *
 * HSTS is sent ONLY over a genuinely secure connection: pinning HSTS against a plain-http host (a dev box on
 * localhost) would poison that hostname in the developer's browser for `max-age`, which is not undoable from
 * the server side.
 */
class SecurityHeaders
{
    /**
     * Content-Security-Policy, assembled from the inventory documented above.
     *
     * @return array<string, string>
     */
    private function policy(Request $request): array
    {
        // ⚠️ VY-28 — THE ONE EXCEPTION: Horizon's own dashboard inlines its whole script with no nonce, so it keeps the old rule. It exists only
        //    where the queue is Redis (QueueDashboard::wanted() — never on production, VY-33), behind the platform super-admin gate. A policy
        //    that carries a nonce makes browsers ignore 'unsafe-inline', so this page gets no nonce at all.
        $horizon = QueueDashboard::wanted() && $request->is(trim((string) config('horizon.path', 'horizon'), '/'), trim((string) config('horizon.path', 'horizon'), '/').'/*');

        return [
            'default-src' => "'self'",
            // See note 2 — this request's nonce for every inline script (VY-28). ⚠️ NO 'unsafe-eval' since 2026-12-12 (D-VY28-UNSAFE-EVAL):
            //    Livewire runs Alpine's CSP build (config/livewire.php `csp_safe`), which reads every expression with its own parser and
            //    never calls `new Function`; ops/csp-expressions.cjs measures every view against that parser (0 failing when shipped).
            'script-src' => $horizon ? "'self' 'unsafe-inline' 'unsafe-eval'" : "'self' 'nonce-".Vite::cspNonce()."'",
            // See note 1 — the inline design system + ~97 inline style attributes per page.
            'style-src' => "'self' 'unsafe-inline'",
            'font-src' => "'self' data:",
            // See note 4 — data: favicon, blob: upload previews.
            'img-src' => "'self' data: blob:",
            // Team chat (2026-10-06) — a voice note is played back from the browser's own recording (a blob: URL) before
            // it is sent; sent ones play from our own signed-in file route.
            'media-src' => "'self' blob:",
            'connect-src' => "'self'",
            // Release 2 · B — the push service worker (/push-sw.js), this site's own file and no other.
            'worker-src' => "'self'",
            // See note 3 — the same-origin email-preview iframe.
            'frame-src' => "'self'",
            'frame-ancestors' => "'self'",
            'form-action' => "'self'",
            'base-uri' => "'self'",
            'object-src' => "'none'",
        ];
    }

    public function handle(Request $request, Closure $next): Response
    {
        // VY-28 — one nonce per request, made BEFORE anything renders (Vite, Livewire and `@nonce` all read this one)
        Vite::useCspNonce();

        $response = $next($request);

        // Only decorate real web documents/redirects — never a file download, a PDF stream or a binary body,
        // where these headers are meaningless and a CSP could interfere with the viewer.
        $contentType = (string) $response->headers->get('Content-Type', '');
        $isDocument = $contentType === ''
            || str_contains($contentType, 'text/html')
            || str_contains($contentType, 'application/json');

        if (! $isDocument) {
            return $response;
        }

        $csp = collect($this->policy($request))
            ->map(fn (string $value, string $directive): string => $directive.' '.$value)
            ->implode('; ');

        $response->headers->set('Content-Security-Policy', $csp);
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Send the origin cross-site (useful for our own analytics/referrer logic) but never the path or
        // query — a booking or guest id in a Referer to a third party would be a real leak.
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Nothing in this app uses these, so deny them outright rather than leaving them at the UA default — except the
        // microphone on the two Messages pages, where a voice note is recorded (team chat, 2026-10-06): allowed for this
        // site only, `(self)`, and nowhere else.
        $microphone = $request->routeIs('app.inbox', 'app.inbox.team') ? 'microphone=(self)' : 'microphone=()';
        $response->headers->set('Permissions-Policy', 'camera=(), '.$microphone.', geolocation=(), payment=(), usb=(), interest-cohort=()');

        // ⚠️ HSTS only when the connection is genuinely secure — see the class docblock.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}

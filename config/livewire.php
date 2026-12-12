<?php

/*
| 2026-12-12 (D-VY28-UNSAFE-EVAL) — only what this app changes from Livewire's own defaults (vendor/livewire/livewire/config/livewire.php,
| merged underneath by Livewire's service provider).
|
| ⚠️ `csp_safe` — Livewire ships Alpine's CSP build, which evaluates every x-… / wire:… expression with its own parser instead of
| `new Function`, so the Content-Security-Policy carries no 'unsafe-eval' (App\Http\Middleware\SecurityHeaders). Its rules: one
| expression per attribute (no `;`, `if`, arrow functions, `?.`, `??`), no globals (Math, window, JSON …) and no property writes on a
| DOM element — page logic lives in registered components (components/vy-alpine) and the small `$…` magics (components/vy-behaviours).
| `node ops/csp-expressions.cjs` must say 0 failing before a view ships.
*/

return [
    'csp_safe' => true,
];

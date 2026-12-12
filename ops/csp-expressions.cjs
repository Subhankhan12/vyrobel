#!/usr/bin/env node
// ops/csp-expressions.cjs — 2026-12-12 (D-VY28-UNSAFE-EVAL): which Alpine / Livewire expressions in the views would FAIL under
// Livewire's CSP build (`config('livewire.csp_safe')`, the step that lets 'unsafe-eval' leave script-src).
//
//   node ops/csp-expressions.cjs            → a summary: files, expressions, failures by reason
//   node ops/csp-expressions.cjs --list     → every failure: file:line  attribute  reason  expression
//   node ops/csp-expressions.cjs --json     → the same as JSON (for a contract test)
//
// ⚠️ THE CHECK IS LIVEWIRE'S OWN PARSER, not a copy of its rules: the Token / Tokenizer / Parser classes are cut out of
//    vendor/livewire/livewire/dist/livewire.csp.js at run time (between `var Token = class` and `var Evaluator = class`), so a
//    Livewire update that teaches the parser more is measured as it is. On top of parsing, three things the CSP EVALUATOR refuses at
//    run time are found statically: a root name that is a browser/JS global (window, document, Math, JSON, setTimeout …), an
//    assignment to a property of $el / $refs / $event / $root (a DOM object), and Laravel's `@js()` of an array (it renders as
//    `JSON.parse(…)`).
// ⚠️ Blade inside an attribute is replaced before parsing: `{{ … }}` → a placeholder literal (inside quotes it stays a string),
//    `@js(…)` → a literal (flagged when it is not obviously a string), Blade directives inside a value → the attribute is flagged
//    for a person to read ("blade-control"), never guessed at.
'use strict';

const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '..');
const BUNDLE = path.join(ROOT, 'vendor/livewire/livewire/dist/livewire.csp.js');
const VIEWS = path.join(ROOT, 'resources/views');

// ── Livewire's own parser, cut out of the bundle ────────────────────────────────────────────────────────────────────────────────
function loadParser() {
    const src = fs.readFileSync(BUNDLE, 'utf8');
    const a = src.indexOf('var Token = class');
    const b = src.indexOf('var Evaluator = class');
    if (a < 0 || b < 0 || b < a) throw new Error('could not find the CSP parser in ' + BUNDLE + ' — the bundle changed shape; read it before trusting any number');
    // run in an isolated vm context (no require, no process, no file system) — the text is our own vendored Livewire, never input
    const sandbox = { out: null };
    require('vm').runInNewContext(src.slice(a, b) + '\nout = { Tokenizer, Parser };', sandbox, { timeout: 2000 });
    return sandbox.out;
}
const { Tokenizer, Parser } = loadParser();

function parse(expr) {
    const tokens = new Tokenizer(expr).tokenize();
    return new Parser(tokens).parse();
}

// globals the CSP evaluator refuses (it refuses EVERY value on globalThis; these are the names a view could plausibly use)
const GLOBALS = new Set(['window', 'document', 'Math', 'JSON', 'Date', 'Number', 'String', 'Boolean', 'Array', 'Object', 'Promise', 'Intl',
    'parseInt', 'parseFloat', 'isNaN', 'isFinite', 'setTimeout', 'setInterval', 'clearTimeout', 'clearInterval', 'requestAnimationFrame',
    'confirm', 'alert', 'prompt', 'navigator', 'history', 'localStorage', 'sessionStorage', 'console', 'fetch',
    'encodeURIComponent', 'decodeURIComponent', 'encodeURI', 'URL', 'URLSearchParams', 'getComputedStyle', 'matchMedia', 'Livewire', 'Alpine',
    'crypto', 'atob', 'btoa', 'structuredClone', 'globalThis']);
// ⚠️ NOT listed, on purpose: names a component's OWN data commonly uses (open, top, location, self, parent, print, screen …) — the
//    evaluator reads the component's data FIRST, so they only fail when no data defines them; the first run counted 94 `open`s as
//    globals, every one of them `x-data="{ open: … }"`. `window.location` / `location.href` are caught through `window` or by a person.
const DOM_ROOTS = new Set(['$el', '$refs', '$event', '$root']);

function rootName(node) {
    while (node && node.type === 'MemberExpression') node = node.object;
    return node && node.type === 'Identifier' ? node.name : null;
}

function* walk(node) {
    if (!node || typeof node !== 'object') return;
    yield node;
    for (const k of Object.keys(node)) {
        const v = node[k];
        if (Array.isArray(v)) { for (const c of v) yield* walk(c); } else if (v && typeof v === 'object' && v.type) { yield* walk(v); }
        else if (v && typeof v === 'object' && k === 'properties') { for (const c of v) yield* walk(c); }
    }
}

function runtimeProblems(ast) {
    const out = [];
    // a name AFTER a dot (m.history) or an object key ({ history: … }) is a property, never the global — only ROOT names count
    const props = new Set();
    for (const n of walk(ast)) {
        if (n.type === 'MemberExpression' && !n.computed && n.property) props.add(n.property);
        if (n.type === 'ObjectExpression') for (const p of n.properties || []) if (!p.computed && p.key) props.add(p.key);
    }
    for (const n of walk(ast)) {
        if (n.type === 'Identifier' && GLOBALS.has(n.name) && !props.has(n)) out.push('global:' + n.name);
        if ((n.type === 'AssignmentExpression' || n.type === 'UpdateExpression')) {
            const target = n.type === 'AssignmentExpression' ? n.left : n.argument;
            if (target && target.type === 'MemberExpression') {
                const r = rootName(target);
                if (r && DOM_ROOTS.has(r)) out.push('dom-write:' + r);
            }
        }
        if (n.type === 'Property' && n.value && n.value.type === 'FunctionExpression') out.push('method');
    }
    return [...new Set(out)];
}

// ── the views ───────────────────────────────────────────────────────────────────────────────────────────────────────────────────
function files(dir) {
    const out = [];
    for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
        const p = path.join(dir, e.name);
        if (e.isDirectory()) out.push(...files(p));
        else if (e.name.endsWith('.blade.php')) out.push(p);
    }
    return out;
}

// attributes whose VALUE Alpine or Livewire evaluates
const EVALUATED = /^(x-data|x-init|x-show|x-if|x-text|x-html|x-effect|x-model(?:\.[\w.-]+)?|x-modelable|x-bind:[\w.:-]+|:[\w][\w.:-]*|x-on:[\w.:-]+|@[a-z][\w.:-]*|x-for|wire:(?:click|submit|keydown|keyup|keypress|change|input|blur|focus|init|mouseenter|mouseleave|poll)(?:\.[\w.:-]+)?)$/;
// Blade's own `@` directives that can open an attribute-looking token in markup — never Alpine
const BLADE_DIRECTIVES = new Set(['if', 'elseif', 'else', 'endif', 'foreach', 'endforeach', 'for', 'endfor', 'forelse', 'empty', 'endforelse',
    'unless', 'endunless', 'isset', 'endisset', 'php', 'endphp', 'csrf', 'method', 'include', 'includeIf', 'each', 'yield', 'section',
    'endsection', 'extends', 'push', 'endpush', 'stack', 'props', 'aware', 'class', 'style', 'checked', 'selected', 'disabled', 'readonly',
    'required', 'can', 'endcan', 'cannot', 'endcannot', 'auth', 'endauth', 'guest', 'endguest', 'env', 'endenv', 'production', 'endproduction',
    'error', 'enderror', 'json', 'js', 'lang', 'choice', 'once', 'endonce', 'verbatim', 'endverbatim', 'nonce', 'livewire', 'livewireStyles',
    'livewireScripts', 'vite', 'switch', 'case', 'break', 'default', 'endswitch', 'while', 'endwhile', 'continue', 'ownercan', 'endownercan',
    'fragment', 'endfragment', 'teleport', 'endteleport', 'session', 'endsession', 'use', 'inject', 'dd', 'dump', 'hasSection', 'sectionMissing',
    'show', 'stop', 'append', 'overwrite', 'parent', 'prepend', 'endprepend', 'pushOnce', 'endPushOnce', 'script', 'endscript', 'assets', 'endassets']);

function blankComments(src) {
    return src.replace(/\{\{--[\s\S]*?--\}\}/g, (m) => m.replace(/[^\n]/g, ' '))
        .replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, (m) => m.replace(/[^\n]/g, ' '))
        .replace(/<style\b[^>]*>[\s\S]*?<\/style>/gi, (m) => m.replace(/[^\n]/g, ' '));
}

// one pass over the tags of a file: attribute name + raw value + line
function* attributes(src) {
    let i = 0;
    while ((i = src.indexOf('<', i)) !== -1) {
        if (!/[a-zA-Z]/.test(src[i + 1] || '')) { i++; continue; }
        let j = i + 1;
        while (j < src.length && /[\w:.-]/.test(src[j])) j++;
        const tag = src.slice(i + 1, j);
        // walk attributes until the tag's closing '>' (respecting quotes and Blade {{ }})
        for (;;) {
            while (j < src.length && /\s/.test(src[j])) j++;
            if (j >= src.length || src[j] === '>' || (src[j] === '/' && src[j + 1] === '>')) break;
            if (src.startsWith('{{', j)) { const e = src.indexOf('}}', j); j = e < 0 ? src.length : e + 2; continue; }
            if (src.startsWith('{!!', j)) { const e = src.indexOf('!!}', j); j = e < 0 ? src.length : e + 3; continue; }
            const nameStart = j;
            if (src[j] === '@' && src[j + 1] !== undefined) {
                // a Blade directive with (args) — skip it whole
                let k = j + 1;
                while (k < src.length && /\w/.test(src[k])) k++;
                const word = src.slice(j + 1, k);
                if (BLADE_DIRECTIVES.has(word)) {
                    j = k;
                    while (j < src.length && /[ \t]/.test(src[j])) j++;
                    if (src[j] === '(') { let depth = 0; for (; j < src.length; j++) { if (src[j] === '(') depth++; else if (src[j] === ')') { depth--; if (depth === 0) { j++; break; } } } }
                    continue;
                }
            }
            while (j < src.length && !/[\s=>]/.test(src[j]) && !(src[j] === '/' && src[j + 1] === '>')) j++;
            const name = src.slice(nameStart, j);
            if (src[j] !== '=') { if (name === '') j++; continue; }
            j++;
            const q = src[j];
            if (q !== '"' && q !== "'") { while (j < src.length && !/[\s>]/.test(src[j])) j++; continue; }
            const valStart = j + 1;
            let k = valStart;
            for (; k < src.length; k++) {
                if (src.startsWith('{{', k)) { const e = src.indexOf('}}', k); k = e < 0 ? src.length : e + 1; continue; }
                if (src[k] === q) break;
            }
            const value = src.slice(valStart, k);
            const line = src.slice(0, nameStart).split('\n').length;
            yield { name, value, line, tag };
            j = k + 1;
        }
        i = j;
    }
}

function decodeEntities(s) {
    return s.replace(/&quot;/g, '"').replace(/&#039;|&#39;|&apos;/g, "'").replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>');
}

// Blade inside an attribute value → what the browser would roughly receive
function deblade(value) {
    const flags = [];
    if (/@(if|foreach|for|unless|isset|forelse|else|endif|endforeach|endunless|php)\b/.test(value)) flags.push('blade-control');
    let v = value;
    // `@js()` writes a CSP-readable literal since 2026-12-12 (App\\Support\\View\\JsLiteral — the directive is overridden), so it is a
    // literal here; Laravel's OWN `Js::from()` called directly still writes `JSON.parse('…')` for an array — that is flagged
    if (/Illuminate\\+Support\\+Js::from/.test(v)) flags.push('Js::from');
    // @js(…) of any depth → a literal (matched by counting brackets, quotes respected)
    for (let at = v.indexOf('@js('); at !== -1; at = v.indexOf('@js(')) {
        let depth = 0, q = null, k = at + 3;
        for (; k < v.length; k++) {
            const c = v[k];
            if (q) { if (c === '\\') { k++; continue; } if (c === q) q = null; continue; }
            if (c === "'" || c === '"') { q = c; continue; }
            if (c === '(') depth++;
            else if (c === ')') { depth--; if (depth === 0) break; }
        }
        v = v.slice(0, at) + "'x'" + v.slice(k + 1);
    }
    v = v.replace(/@json\([\s\S]*?\)(?=[\s,;)\]}:]|$)/g, '{}');
    v = v.replace(/\{\{[\s\S]*?\}\}/g, '0').replace(/\{!![\s\S]*?!!\}/g, '0');
    // an attribute written inside a PHP string ('… x-text="a ? b : \\'\\'" …') reaches the browser with plain quotes
    // …and a value spliced in by PHP concatenation ('…\\''.e($x).'\\'…') reaches it as a plain value
    v = v.replace(/\\''\.\s*e\((?:[^()]|\([^()]*\))*\)\s*\.'\\'/g, "'x'");
    v = v.replace(/\\'/g, "'");
    return { expr: decodeEntities(v), flags };
}

function forExpression(v) {
    // x-for="item in items" / "(item, index) in items" — only the right side is an expression
    const m = v.match(/^\s*(?:\(([^)]*)\)|([\w$]+))\s+(?:in|of)\s+([\s\S]+)$/);
    return m ? m[3] : v;
}

function check(attr, value) {
    const { expr: raw, flags } = deblade(value);
    let expr = attr === 'x-for' ? forExpression(raw) : raw;
    if (/^(x-model|x-modelable)/.test(attr)) return flags.filter((f) => f !== 'js-array?');   // a property path, assigned by Alpine itself
    if (expr.trim() === '') return flags;
    const problems = [...flags];
    try {
        const ast = parse(expr);
        problems.push(...runtimeProblems(ast));
    } catch (e) {
        problems.push('parse: ' + String(e.message).slice(0, 60));
    }
    return problems;
}

// ── run ─────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────
const results = [];
let total = 0;
const fileList = files(VIEWS);
for (const file of fileList) {
    const src = blankComments(fs.readFileSync(file, 'utf8'));
    for (const { name, value, line, tag } of attributes(src)) {
        if (!EVALUATED.test(name)) continue;
        // ⚠️ on a Blade COMPONENT (<x-…>, <livewire:…>) a `:prop="…"` is PHP handed to the component, never Alpine — the first
        //    run read three `:subtitle="$a . ' · ' . $b"` as failing Alpine
        if (name.startsWith(':') && /^(x-|livewire:)/.test(tag)) continue;
        if (name.startsWith(':') && /^:(key|wire:key)$/.test(name)) { /* :key on a Blade component — PHP, not Alpine */ }
        // a Blade COMPONENT's `:prop="…"` is PHP, not Alpine — skip tags that are x-components
        total++;
        const problems = check(name, value);
        // the CSP build refuses these OUTRIGHT, whatever the expression (the 2026-12-12 crawl found both after a 0-failing scan)
        if (name === 'x-html') problems.push('x-html');
        if (tag.toLowerCase() === 'iframe') problems.push('on an iframe');
        if (problems.length) results.push({ file: path.relative(ROOT, file), line, attr: name, problems, expr: value.replace(/\s+/g, ' ').slice(0, 160) });
    }
}

// translated sentences that carry an Alpine attribute (lang/en) — the view scan cannot see inside them (two were refused at run time)
try {
    const php = "$o=[];$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator('lang/en'));foreach($it as $f){if(!str_ends_with((string)$f,'.php'))continue;$w=function($a,$p)use(&$w,&$o,$f){foreach($a as $k=>$v){if(is_array($v)){$w($v,$p.$k.'.');continue;}if(is_string($v)&&preg_match_all('/\\s(x-[\\w:.-]+|@[a-z][\\w.:-]*|:[a-z][\\w.-]*)=\"([^\"]*)\"/',$v,$m,PREG_SET_ORDER))foreach($m as $mm)$o[]=[(string)$f.' → '.$p.$k,$mm[1],$mm[2]];}};$w((array)include $f,'');}echo json_encode($o);";
    const list = JSON.parse(require('child_process').execFileSync('php', ['-r', php], { cwd: ROOT, encoding: 'utf8' }));
    for (const [where, attr, expr] of list) {
        total++;
        const problems = check(attr, expr.replace(/:[a-z_]+/g, 'x'));
        if (attr === 'x-html') problems.push('x-html');
        if (problems.length) results.push({ file: where, line: 0, attr, problems, expr });
    }
} catch (e) { console.error('could not read the translated sentences: ' + e.message); process.exitCode = 1; }

const args = process.argv.slice(2);
if (args.includes('--json')) { process.stdout.write(JSON.stringify({ total, failures: results }, null, 1)); process.exit(0); }
if (args.includes('--list')) {
    for (const r of results) console.log(`${r.file}:${r.line}  ${r.attr}  [${r.problems.join(' · ')}]  ${r.expr}`);
}
const byReason = {};
for (const r of results) for (const p of r.problems) { const k = p.replace(/:.*$/, (m) => (p.startsWith('global') || p.startsWith('dom-write') ? m : ': …')); byReason[k] = (byReason[k] || 0) + 1; }
const filesHit = new Set(results.map((r) => r.file));
console.log(`views: ${fileList.length} · evaluated attributes: ${total} · failing: ${results.length} in ${filesHit.size} files`);
for (const [k, n] of Object.entries(byReason).sort((a, b) => b[1] - a[1])) console.log(`  ${String(n).padStart(5)}  ${k}`);

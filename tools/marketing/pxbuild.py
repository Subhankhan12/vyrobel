"""Regenerate the three PRICE-BEARING marketing pages from the converter.

⚠️ THIS SCRIPT IS THE POINT, NOT A CONVENIENCE. `/pricing` had become un-regenerable: B12's card binding was
hand-edited into the generated file, so running the converter over it would have silently restored the
design's four hardcoded tiers. The binding now lives in <x-marketing.plan-cards />, the converter swaps the
design's cards section for that tag, and this script is what proves the page can be rebuilt from its source
without losing the fix.

Run: python3 pxbuild.py
"""
import sys, io, html, os, difflib

# ⚠️ PORTABILITY ONLY (2026-08-23). Was TWO absolute scratchpad paths — the second pointed at a `g7/`
# subdirectory holding `heads_px.py`, a REQUIRED module the preservation commit did not include, so this
# driver could not have run from the repo at all. Both now resolve to this directory.
_HERE = os.path.dirname(os.path.abspath(__file__))
_ROOT = os.path.dirname(os.path.dirname(_HERE))
sys.path.insert(0, _HERE)
import convert as C
from heads_px import HEADS

VIEWS = os.path.join(_ROOT, "resources", "views", "marketing", "%s.blade.php")

# ⚠️⚠️ D-MARKETING-CONVERTER (2026-11-25) — NEVER OVERWRITE A PAGE THAT DIFFERS FROM WHAT THIS GENERATES. The committed pages carry
# corrections made AFTER generation (VY-09, VY-25, VY-26, VY-30, VY-31 — in the pages, not in convert.py), so a regeneration would bring
# the old sentences back in silence. salesbuild.py and scbuild.py already refused this; these two wrote unconditionally. A difference
# is a FINDING to port into the converter first — VY_MARKETING_FORCE=1 overwrites anyway, and the run says so.
FORCE = os.environ.get("VY_MARKETING_FORCE") == "1"
DRIFT = []


def write_page(path, out, key):
    old = io.open(path, encoding="utf-8").read() if os.path.exists(path) else None
    if old is not None and old != out and not FORCE:
        DRIFT.append(key)
        print("⚠️  %-14s DIFFERS from the committed page — NOT WRITTEN (port its corrections into convert.py first)." % key)
        for line in list(difflib.unified_diff(old.split("\n"), out.split("\n"), "committed", "generated", lineterm="", n=1))[:20]:
            print("     " + line[:150])
        return False
    io.open(path, "w", encoding="utf-8").write(out)
    return True

for key in ("pricing", "home", "switching"):
    meta, page, left = C.convert(key)
    title = html.unescape(meta["title"]).replace('"', "&quot;")
    desc = html.unescape(meta["description"]).replace('"', "&quot;")
    out = (HEADS[key] + "\n@php\n    $testimonialQuotes = [];\n@endphp\n"
           + '<x-marketing.shell\n    title="' + title + '"\n    description="' + desc + '"\n'
           + '    canonical="' + meta["canonical"] + '">\n' + page + "\n</x-marketing.shell>\n")
    if write_page(VIEWS % key, out, key):
        print("%-12s %6d chars  (leftover handlebars=%d)" % (key, len(out), left))

# ⚠️⚠️ THE COHERENCE WARNING — DELIBERATELY NOT FATAL, AND THE REASON MATTERS.
#
# The zero-match guard below proves a needle MATCHED SOMETHING. It cannot know it matched the RIGHT SPAN,
# and it never reads the output — so `switching-body` cut a sentence in half ("…self-serve with a CSV") and
# published the remainder behind the replacement, with the guard reporting 0 unmatched throughout.
# `_truncation_risk` is the only instrument here that can see that class.
#
# ⚠️ IT PRINTS, IT DOES NOT EXIT. Across all 19 pages it flags 7 of 123 needles, and those 7 are UNVERIFIED
# — several look like labels and standfirsts that legitimately run on. Failing the build on them would red
# it for correct work, which this project's own rule forbids ("a red row for correct work means the row is
# wrong"). Promote it to fatal only after each flag has been read and either fixed or excluded.
if C._TRUNCATION_WARNINGS:
    print("\n⚠️ coherence warnings (a needle that may cut a sentence in half) — REVIEW, not a failure:")
    for k, tag in C._TRUNCATION_WARNINGS:
        print("  ⚠️ %s / %s" % (k, tag))

missed = [(k, tag) for k, tag, ok in C._NEEDLE_LOG if not ok]
print("\nhonesty needles: %d attempted, %d matched nothing" % (len(C._NEEDLE_LOG), len(missed)))
for k, tag in missed:
    print("  ⚠️ SILENT NO-OP: %s / %s" % (k, tag))
if missed:
    sys.exit(4)

if DRIFT:
    print("\n⚠️ %d page(s) differ from the committed ones and were NOT written: %s" % (len(DRIFT), ", ".join(DRIFT)))
    sys.exit(5)

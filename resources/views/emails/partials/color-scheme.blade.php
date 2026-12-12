{{-- 2026-12-12 (his report on the owner invitation: "render correctly across desktop and mobile devices in both light and dark
     modes") — ONE head block every email includes, so all of them behave the same way in an inbox set to dark.

     HOW EMAIL DARK MODE WORKS, and what this does about each kind of client:
       · Apple Mail / iOS Mail / Outlook for Mac honour `color-scheme` and `prefers-color-scheme`. The templates paint every colour
         INLINE (Outlook strips classes and custom properties), so a dark card behind inline dark text would be unreadable — the rules
         below therefore re-colour by the inline VALUE ([style*="…"]): every surface of the palette to its dark plate, every ink to its
         light counterpart. One palette, one map: a template keeps its literal hex and needs no class.
       · Gmail and the Outlook apps ignore these rules and apply their own forced dark mode (they darken the surfaces and lighten
         the text together) — readable, and nothing here fights it.
       · A client that supports neither shows the light design, as before.
     ` color:` is matched WITH its leading space or semicolon, so a `background-color:` value never takes a text colour.
     Measured (WCAG; EmailRenderingStandardsTest re-measures every pair): on the darkest-but-one plate #2B231E — ink #F3ECE6 13.18 ·
     #CFC4BB 9.01 · faint #BBAFA6 7.19 · accent #F2A47A 7.61; the lowest pair anywhere is faint on the #4A2A1A tile, 5.98. White on the
     #C2410C button is unchanged (5.18). Email-safe: literal hex, no custom property. --}}
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<style>
    :root { color-scheme: light dark; supported-color-schemes: light dark; }
    @media (prefers-color-scheme: dark) {
        body, [bgcolor="#F6EBE2"], [style*="background-color:#F6EBE2"], [style*="background:#F6EBE2"] { background-color: #17120F !important; }
        [style*="background-color:#FFFDFB"], [style*="background-color:#FFFFFF"], [style*="background:#FFFFFF"] { background-color: #221B17 !important; }
        [style*="background-color:#F8F1EA"], [style*="background-color:#F8F4EF"], [style*="background-color:#FCF7F2"], [style*="background-color:#FBF1E9"],
        [style*="background-color:#F2E8DF"], [style*="background-color:#F4ECE4"], [bgcolor="#F4ECE4"] { background-color: #2B231E !important; }
        [style*="background-color:#F3DFD2"] { background-color: #4A2A1A !important; }
        [style*="#EFE3D9"], [style*="#EDDFD3"], [style*="#EBE1D6"], [style*="#E3D6C9"], [style*="#EADFD4"] { border-color: #3A2F28 !important; }
        [style*=" color:#2B2320"], [style*=";color:#2B2320"], [style^="color:#2B2320"] { color: #F3ECE6 !important; }
        [style*=" color:#4A4038"], [style*=";color:#4A4038"], [style^="color:#4A4038"] { color: #E2D8CF !important; }
        [style*=" color:#5F5853"], [style*=";color:#5F5853"], [style^="color:#5F5853"],
        [style*=" color:#6B5F55"], [style*=";color:#6B5F55"], [style^="color:#6B5F55"], [style*=" color:#5C534C"], [style*=";color:#5C534C"], [style^="color:#5C534C"] { color: #CFC4BB !important; }
        [style*=" color:#6C645F"], [style*=";color:#6C645F"], [style^="color:#6C645F"] { color: #BBAFA6 !important; }
        [style*=" color:#B03808"], [style*=";color:#B03808"], [style^="color:#B03808"], [style*=" color:#C2410C"], [style*=";color:#C2410C"], [style^="color:#C2410C"] { color: #F2A47A !important; }
        [style*=" color:#1B6B48"], [style*=";color:#1B6B48"], [style^="color:#1B6B48"] { color: #86D3AC !important; }
        [style*=" color:#704204"], [style*=";color:#704204"], [style^="color:#704204"], [style*=" color:#8F5A06"], [style*=";color:#8F5A06"], [style^="color:#8F5A06"] { color: #E8BD6A !important; }
        [style*=" color:#8F3110"], [style*=";color:#8F3110"], [style^="color:#8F3110"], [style*=" color:#B4443A"], [style*=";color:#B4443A"], [style^="color:#B4443A"] { color: #F2A08E !important; }
    }
    @media (max-width: 520px) {
        .vye-pad { padding-left: 20px !important; padding-right: 20px !important; }
        .vye-outer { padding-left: 10px !important; padding-right: 10px !important; }
        .vye-h1 { font-size: 22px !important; }
    }
</style>

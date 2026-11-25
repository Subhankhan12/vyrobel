# Briefs with open work, saved word for word

Each file is the founder's brief **exactly as pasted into the session**, extracted from the session transcript by
MEMORY 01 (2026-09-27). Nothing is rewritten and no header is added; this README holds the provenance. **A brief is an
instruction as written on its date. Where it and `../STATE.md` disagree, the state is newer.** Briefs are written in the
founder's separate planning chat.

| File | Pasted (UTC) | sha256 (first 16) | Open work |
|---|---|---|---|
| `TONIGHT-01.md` | 2026-09-25 19:12 | `d3272d3cd9216006` | Part 2 (after `MAIL_PASSWORD`). Part 1 is done (R: `docs/DECISIONS.md`, 2026-09-25). |
| `MAIL-02.md` | 2026-09-25 16:58 | `6c5e23dec44fed5a` | Planned for Postmark, run on Hostinger SMTP. The switch-over waits on `MAIL_PASSWORD` (see `TONIGHT-01.md`). "Finish MAIL 02 exactly as you laid it out" in TONIGHT 01 means the session's Hostinger plan; its outcome is the MAIL 02 entry in `docs/DECISIONS.md`. |
| `DNS-01.md` | 2026-09-25 16:58 | `e9ff3098b5df9cb6` | **Done** (it found the Hostinger mail DNS already correct and changed nothing). Kept only because `MAIL-02.md` cites it. |
| `KEYBOARD-01.md` | 2026-09-26 18:35 | `5a0ba1f863a3b139` | Not run. The **later** of two pasted versions; the earlier one (2026-09-25) is superseded. Job 4 (Stripe) waits on ADMIN 06 being live. |
| `ADMIN-06.md` | 2026-09-26 20:06 | `d2a49b1777020838` | **Finished 2026-09-29** (review 2 and 3 fixed, every gate green, committed). Whether it is live: `../STATE.md`. The **later** version, with #3b. |
| `PW-SIGNUP-DELETE-1.md` | 2026-09-26 18:35 | `84ff7fadf442df94` | The before/after proof for the first real deletion. Not started: the probe is not suspended (V 2026-09-27). |
| `PW-SIGNUP-DELETE-2-follow-up.md` | 2026-09-26 19:00 | `660cc5d919b8c6e5` | The founder's follow-up: explain 17 vs ~230 (answered: 232), and search every table after the delete. It began "suspended." but the probe was **not** suspended (V). |
| `I18N-01.md` | 2026-10-27 01:32 | `f975af0baedf12db` | Every app screen in English + 27 languages, plus `lang:check` / `lang:todo`. Multi-day, gated G1–G4. **At ⛔ G1** (inventory + plan, `docs/i18n/`); work data outside the repo in `~/vyrobel-local/i18n/` (its `STATE.md` is the resume point). |
| `DECISIONS-2026-11-13.md` | 2026-11-13 ~19:30 (Baku) | `8dd4369365bdee40` | His rulings on DEC-1…DEC-8 (typed by voice, so spoken-style). **Done** — built and live on `rel_CO` (`../STATE.md`). Kept because two of its rulings need reading in context: DEC-2's "pick A … whatever you have selected" named no option (OPEN `D-DEC2-READING`), and DEC-1's two-mailbox wish is built but not switched on (OPEN `F13`). |
| `F14-2026-11-14.md` | 2026-11-14 ~06:30 (Baku) | `393e6c6963203f7d` | His ruling on F14, the public repository: it stays public for a while, "you can keep updating", private later. **Done** — recorded in `OPEN.md` F14 and `RULES.md` Part 1 (hard stop 1 waived while public); the 4 commits were pushed. Kept because the waiver depends on his exact words, and because the first sentences are the report he was answering (quoted back to me), not his own. |
| `BOOKING-TERMS-2026-11-14.md` | 2026-11-14 ~08:40 and ~09:01 (Baku) | `59f65fb0da9a30b8` | Two messages: his answer on the five founder decisions (booking terms: "we don't need lawyer"; dispute, money display, CDN agreed; internal trials: a proposal) and his approval of option B ("Ok B is fine, go ahead."). **Done** — built locally (`../STATE.md`); not deployed. Kept because the booking-terms scope rests on his exact words: no lawyer for the checkout's terms and the guest privacy notice, F6's other questions unchanged. |
| `NO-LAWYER-2026-11-14.md` | 2026-11-14 ~19:10 (Baku) | `f688d5d4bf92ab58` | His answer to my list of recommendations and the deploy request: take all of them, and decide the lawyer-dependent items himself ("I don't want to wait for lawyer for anything. So go for the best options."). **Done** — `rel_CP` and `rel_CR` are live (`../STATE.md`). Kept because the retention period (10 years) and the definite deletion wording rest on this sentence; it does NOT reach money movement, live Stripe or deleting an organisation (rules 3 and 4 stand). |
| `AUDIT-P1-FIXES-2026-11-24.md` | 2026-11-24 04:31 (Baku) | `6ec09795280c9faf` | Seven findings of the audit register (VY-02 … VY-08), "fix these, test, ship live". **Done** — `rel_CS` (`../HISTORY.md`). Row added 2026-11-25 (it was missing). |
| `AUDIT-SECOND-BATCH-2026-11-24.md` | 2026-11-24 11:53 (Baku) | `9e7475126d1561af` | VY-01, VY-09 … VY-18. **Done** except the founder's steps behind VY-10 and VY-12 (`../OPEN.md`) — `rel_CU`. Row added 2026-11-25 (it was missing). |
| `AUDIT-THIRD-BATCH-2026-11-25.md` | 2026-11-25 01:32 (Baku) | `866c42e15be786a5` | VY-23 … VY-35 (thirteen findings), fix, test on the live server with Playwright, ship, push, update the memory; his two answers (VY-25: correct the pages; the engine swap: yes) are at its end. **Done** — `rel_CV` (`../STATE.md`). |
| `VY10-VY12-2026-11-25.md` | 2026-11-25 06:54 (Baku) | `2c480f8d9f28d071` | VY-10 and VY-12, "make it done … make it live … update the artifact … memory and GitHub". **Code side done and live on `rel_CW`; both wait on HIS steps** (secrets and accounts — one command each; F15 first) — `../STATE.md`. |
| `SMALLER-ITEMS-2026-11-25.md` | 2026-11-25 10:00 (Baku) | `dfc0675962810f8a` | The register's "Code, small, waiting for your go" and "Housekeeping" lists (17 items), "fix all these … test everything via MCP playwright … deploy them live … update the entire memory and … the artifact". **Done** except D-VY28-UNSAFE-EVAL (a rewrite of every Alpine expression), D-VILLA-PRICES-END (a protected organisation's prices — his) and the old `.env` copies (his `ops/secrets.sh prune-env-backups`) — `../OPEN.md`. |

**Where a brief's premise is now out of date:**
- `ADMIN-06.md` #5 says the mailer was `log` "until the email pass switched mail on". Mail was **never** switched on: it
  is still `log` (V 2026-09-27).
- `ADMIN-06.md` and `KEYBOARD-01.md` speak of "test-mode Stripe" and "test keys". Production actually runs the **fake**
  Stripe client with no key at all (V).
- `TONIGHT-01.md` says Hostinger has "no aliases or catch-all". The `sales@` alias was created afterwards (R 2026-09-26).
- `ADMIN-06.md` #6 "three laptop-only check scripts" means two scripts plus one reference file (`../OPEN.md` D-OPS3).
- `ADMIN-06.md` #7 "no `.env*` files under the web root" means **no stray copies**. The one shared `.env` lives in
  `public_html/` by design: mode 600, and refused from the web.

**Missing:** none known. The done passes' briefs (ADMIN 01–05, SESSIONS 01, FINISH 01 and the rest) are not kept here
(DNS 01 is, only because MAIL 02 cites it); their outcomes are in `docs/DECISIONS.md` and `../HISTORY.md`. **Never rewrite a brief from memory:** if one
is needed and missing, ask the founder to attach it.

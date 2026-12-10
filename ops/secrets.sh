#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────────────────────────────────────
# ops/secrets.sh — VY-10 / VY-12 (2026-11-25): HIS STEPS, ONE COMMAND EACH. Run by HIM, in his own Terminal.
#
#   ops/secrets.sh mail                 F1 + switch mail on: after he changed the contact@ password in hPanel
#   ops/secrets.sh backup-passphrase    VY-12: the backup passphrase, the first backup, the off-server copy
#   ops/secrets.sh heartbeat            F4 job 3: the Healthchecks ping address
#   ops/secrets.sh app-key              F2: APP_KEY onto the clipboard, for his password manager — never printed
#   ops/secrets.sh prune-env-backups    the old .env copies on the server (they hold old passwords) — once mail and backups work
#   ops/secrets.sh stripe-test          Release 2 · A10: the TEST keys, then the prices and webhook endpoints, then the preflight
#   ops/secrets.sh stripe-live          the same for the LIVE keys — refused until F5 (OPEN.md); the site keeps its switch
#   ops/secrets.sh stripe-mode test|live|off   which key set the site uses (only after that set's preflight passes); off = none
#   ops/secrets.sh push-keys            Release 2 · B: the web-push key pair, MADE on the server (nobody types or sees it), then push:check
#   ops/secrets.sh channex              Release 2 · C: which Channex (staging or production) and its API key, then channex:check
#
# ⚠️⚠️ HARD RULES 1 AND 2: HE TYPES EVERY SECRET. This script asks for it at a HIDDEN prompt (nothing echoed, nothing in the shell
#    history, nothing in a file on this Mac), sends it over SSH on STANDARD INPUT (never an argument — arguments show in `ps`), and
#    prints only the setting's NAME. It refuses to run without a terminal, so no session — and no pipe a session builds — can feed it.
# ⚠️ EVERY CHANGE GOES LIVE THE ONE WAY (rule 8): ops/host/env-set.php writes the .env (the old file kept, the write read back),
#    then `ops/release.sh recache` + `swap`, then the public checks — and a FAIL rolls back to the release that was live before.
# ⚠️ Only one deploy at a time: do not run this while a session is deploying.
# ─────────────────────────────────────────────────────────────────────────────────────────────────
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
eval "$(sed -n -e '/^HOST=/p' -e '/^ROOT=/p' "${REPO}/ops/release.sh")"   # HOST PORT KEY ROOT PHP — one definition
: "${HOST:?}" "${PORT:?}" "${KEY:?}" "${ROOT:?}" "${PHP:?}"

ssh_() { ssh -n -i "${KEY}" -p "${PORT}" -o ConnectTimeout=60 -o BatchMode=yes "${HOST}" "$@"; }   # -n: it never eats his keystrokes
ssh_in() { ssh -i "${KEY}" -p "${PORT}" -o ConnectTimeout=60 -o BatchMode=yes "${HOST}" "$@"; }   # the one that reads standard input
ssh_tty() { ssh -t -i "${KEY}" -p "${PORT}" -o ConnectTimeout=60 -o BatchMode=yes "${HOST}" "$@"; }   # a terminal there: a question HE answers
die() { echo "  ✗ $*" >&2; exit 1; }
say() { echo "  $*"; }
step() { echo; echo "── $* ──"; }

CMD="${1:-}"
case "${CMD}" in mail|backup-passphrase|heartbeat|app-key|prune-env-backups|stripe-test|stripe-live|stripe-mode|push-keys|channex) ;; *)
  sed -n '4,14p' "$0"; exit 2 ;;
esac

# ⚠️ A TERMINAL, OR NOTHING: the secret must come from his keyboard.
[ -t 0 ] && [ -t 1 ] || die "run this yourself, in Terminal — it asks for a secret at a hidden prompt (a session cannot run it)"

ENV_ARGS="--env=\$HOME/${ROOT}/public_html/.env --backups=\$HOME/${ROOT}/env-backups"
TOOL="\$HOME/${ROOT}/public_html/current/ops/host"
ssh_ "[ -f ${TOOL}/env-set.php ] && [ -f ${TOOL}/ops-check.php ]" \
  || die "the live release has no ops/host/env-set.php yet — the release that brings it must be deployed first"

# ask for a secret twice, hidden; it stays in this process's memory only
ask_secret() { # $1 prompt  $2 minimum length  → SECRET
  local again
  IFS= read -r -s -p "  $1 (hidden): " SECRET; echo   # IFS= : a space at either end is part of it, not trimmed
  [ -n "${SECRET}" ] || die "nothing typed — nothing changed"
  [ "${#SECRET}" -ge "$2" ] || { SECRET=; die "shorter than $2 characters — nothing changed"; }
  IFS= read -r -s -p "  Once more, to be sure (hidden): " again; echo
  [ "${SECRET}" = "${again}" ] || { SECRET=; again=; die "the two did not match — nothing changed"; }
  again=
}
# yes = y or yes; no = n, no, Enter alone or no more input; anything else (a y with an invisible character beside it) is asked again
confirm() {
  local a
  while :; do
    read -r -p "  $1 [y/N] " a || return 1
    case "${a}" in
      y|Y|yes|Yes|YES) return 0 ;;
      n|N|no|No|NO|"") return 1 ;;
    esac
    say "that was not a plain y or n — press one letter, y or n, then Enter"
  done
}

# like ask_secret, but Enter alone keeps the one already set (SECRET stays empty) — for running a step again
ask_secret_or_keep() { # $1 prompt  $2 minimum length  → SECRET (empty = keep)
  local again
  IFS= read -r -s -p "  $1 (hidden; Enter keeps the one set): " SECRET; echo
  [ -n "${SECRET}" ] || { say "kept the one already set"; return 0; }
  [ "${#SECRET}" -ge "$2" ] || { SECRET=; die "shorter than $2 characters — stopped here (what was written before stays; the site's Stripe switch is unchanged)"; }
  IFS= read -r -s -p "  Once more, to be sure (hidden): " again; echo
  [ "${SECRET}" = "${again}" ] || { SECRET=; again=; die "the two did not match — stopped here (what was written before stays; the site's Stripe switch is unchanged)"; }
  again=
}

# run artisan in the live release (its settings are the ones the last go_live built)
artisan_() { ssh_ "cd ~/${ROOT}/public_html/current && ${PHP} artisan $*"; }

# ⚠️ HARD RULE 3 — no live key until F5 (OPEN.md). stripe:preflight --mode=live also refuses without a confirmed test-mode transfer.
f5_or_die() {
  step "F5 (OPEN.md) — before ANY live Stripe key (hard rule 3)"
  confirm "Has a session shown you ONE test-mode transfer to an owner that Stripe confirmed (payout confirmation proven)?" \
    || die "F5 is not met — nothing changed"
  confirm "Is B20 settled (OPEN.md F5)?" || die "F5 is not met — nothing changed"
  confirm "Is Release 2 (with the card-page fix D-VY23-PI-AT-CREATION) live on vyrobel.com?" || die "F5 is not met — nothing changed"
}

# send the secret on STANDARD INPUT (printf is a shell builtin: the value never appears in a process list)
put_secret() { # $1 mode (secret|secret-file)  $2 KEY  [$3 path]
  printf '%s\n' "${SECRET}" | ssh_in "${PHP} ${TOOL}/env-set.php ${ENV_ARGS} $1 $2 ${3:-}"
}
put_plain() { ssh_ "${PHP} ${TOOL}/env-set.php ${ENV_ARGS} set $1 '$2'"; }

next_release() { # rel_CV → rel_CW (… rel_CZ → rel_DA), the first name not taken
  local name="$1" s i c carry out
  while :; do
    s="${name#rel_}"; carry=1; out=""
    for ((i=${#s}-1; i>=0; i--)); do
      c="${s:i:1}"
      if [ "${carry}" -eq 1 ]; then
        if [ "${c}" = "Z" ]; then c="A"; else c="$(printf "\\$(printf '%03o' $(( $(printf '%d' "'${c}") + 1 )))")"; carry=0; fi
      fi
      out="${c}${out}"
    done
    [ "${carry}" -eq 1 ] && out="A${out}"
    name="rel_${out}"
    ssh_ "[ -e ~/${ROOT}/releases/${name} ]" || { echo "${name}"; return; }
  done
}

# recache + swap + public checks; a FAIL rolls back first (rule 8)
go_live() {
  local live next
  live="$(ssh_ "readlink ~/${ROOT}/public_html/current" | sed 's#.*/##')"
  next="$(next_release "${live}")"
  step "making it live: ${live} → ${next} (the same code, the config rebuilt from the .env)"
  "${REPO}/ops/release.sh" recache "${next}"
  "${REPO}/ops/release.sh" swap "${next}"
  step "public checks (a few minutes)"
  set +e; "${REPO}/ops/public-checks.sh"; local rc=$?; set -e
  if [ "${rc}" -eq 1 ]; then
    step "a public check FAILED — rolling back to ${live} first (rule 8)"
    "${REPO}/ops/release.sh" rollback "${live}"
    die "rolled back to ${live}. The .env change is still in the file (and the old .env is kept in env-backups); tell the session."
  fi
  ROLLBACK_TO="${live}"; LIVE_NOW="${next}"
  if [ "${rc}" -eq 2 ]; then
    say "⚠️ live: ${next} — but some checks could NOT MEASURE (the CDN answered, not the site). Not a failure (DEC-t); tell the session."
  else
    say "live: ${next} (public checks passed; rollback target ${live})"
  fi
}

case "${CMD}" in
# ── VY-10 / F1 + F13 (first half): mail on ─────────────────────────────────────────────────────
mail)
  step "mail — checks first (RULES: never against an unverified domain, never with unreviewed mail waiting)"
  # ⚠️ Read 2026-11-25 from this Mac AND from the server: vyrobel.com had NO MX, SPF, DKIM or DMARC record at all (they existed on
  #    2026-09-25). hPanel's email set-up for the domain adds them; this refuses until all four answer.
  MX="$(dig +short MX vyrobel.com | grep -ci 'hostinger' || true)"
  SPF="$(dig +short TXT vyrobel.com | tr -d '"' | grep -c 'v=spf1.*hostinger' || true)"
  DKIM=0; for SEL in hostingermail-a hostingermail-b hostingermail-c hostingermail; do
    [ "$(dig +short TXT "${SEL}._domainkey.vyrobel.com" | tr -d '"' | grep -c 'p=[A-Za-z0-9]' || true)" -ge 1 ] && DKIM=1; done
  DMARC="$(dig +short TXT _dmarc.vyrobel.com | tr -d '"' | grep -c 'v=DMARC1' || true)"
  yn() { [ "$1" -ge 1 ] && echo yes || echo NO; }
  say "DNS: MX $(yn "${MX}") · SPF $(yn "${SPF}") · DKIM $(yn "${DKIM}") · DMARC $(yn "${DMARC}")"
  [ "${MX}" -ge 1 ] && [ "${SPF}" -ge 1 ] && [ "${DKIM}" -ge 1 ] && [ "${DMARC}" -ge 1 ] \
    || die "the domain's mail records are not all there (hPanel → Emails → vyrobel.com sets them up) — nothing changed"
  PRE="$(ssh_ "${PHP} ${TOOL}/ops-check.php mail-preflight")"; echo "${PRE}" | grep -v '^PREFLIGHT'
  PENDING="$(echo "${PRE}" | sed -n 's/^PREFLIGHT pending=\([0-9]*\).*/\1/p')"
  [ "${PENDING:-x}" = "0" ] || die "${PENDING:-?} mail job(s) are waiting in the queue — they would all go out at once. A session reviews them first; nothing changed."
  confirm "Have you ALREADY changed the contact@vyrobel.com password in hPanel (the old one was exposed — F1)?" \
    || die "change it in hPanel first (Emails → contact@vyrobel.com → Change password), then run this again — nothing changed"

  step "the NEW contact@vyrobel.com password"
  ask_secret "New contact@vyrobel.com password" 8
  put_secret secret MAIL_PASSWORD; SECRET=
  put_plain MAIL_MAILER smtp
  go_live

  step "one test message"
  read -r -p "  Send ONE test message to which address of yours? " TO
  if ssh_ "${PHP} ${TOOL}/ops-check.php mail-send '${TO//\'/}'"; then
    say "✓ mail is ON. Check that inbox (and spam). Tell the session: it records F1 and VY-10 as done and reads the health board."
  else
    step "the test failed — rolling back FIRST (mail off again), then the .env"
    "${REPO}/ops/release.sh" rollback "${ROLLBACK_TO}"
    put_plain MAIL_MAILER log || say "⚠️ could not set MAIL_MAILER back to log in the .env — tell the session before the next deploy"
    die "rolled back to ${ROLLBACK_TO} (mail off). Usually the password was mistyped: run 'ops/secrets.sh mail' again."
  fi
  ;;

# ── VY-12: the backup passphrase, the first backup, the off-server copy ──────────────────────────
backup-passphrase)
  step "the backup passphrase"
  say "Choose a LONG passphrase (20 characters or more). ⚠️ Without it NO backup can ever be opened —"
  say "put a second copy in your password manager now, before you go on."
  ask_secret "Backup passphrase" 20
  put_secret secret-file OPS_BACKUP_PASSPHRASE_FILE "\$HOME/.vyrobel-secrets/backup-passphrase"; SECRET=
  if confirm "Should THIS Mac keep the off-server copy (it pulls each backup over SSH — ops/backup-pull.sh)?"; then
    put_plain OPS_BACKUP_OFFSITE_PULL "founder laptop"; PULL=1
  else PULL=0; fi
  go_live

  step "the first backup, now (a minute or two)"
  ssh_ "cd ~/${ROOT}/public_html/current && ${PHP} artisan backup:run" || die "backup:run failed — read its last line above; tell the session"
  ssh_ "${PHP} ${TOOL}/ops-check.php backup-status"
  if [ "${PULL}" -eq 1 ]; then
    step "the off-server copy, onto this Mac"
    "${REPO}/ops/backup-pull.sh"
    if confirm "Prove it restores HERE now (asks for the passphrase again; a few minutes)?"; then "${REPO}/ops/backup-pull.sh" --drill; fi
    ssh_ "${PHP} ${TOOL}/ops-check.php backup-status"
  fi
  confirm "Is the second copy of the passphrase in your password manager?" || say "⚠️ do it now — the archives are useless without it."
  ;;

# ── F4 job 3: the heartbeat alarm ────────────────────────────────────────────────────────────────
heartbeat)
  step "the heartbeat address"
  say "In Healthchecks.io: a check with period 1 minute and grace 5 minutes (the scheduler pings every minute; a failed job"
  say "stops the ping on purpose). Alerts to YOUR email or phone — never through vyrobel.com's mail. Copy its ping URL."
  ask_secret "Ping URL (https://hc-ping.com/…)" 20
  put_secret secret OPS_HEARTBEAT_PING_URL; SECRET=
  go_live
  say "✓ within two minutes Healthchecks should show pings arriving. Use its 'Send test notification' to prove the alert reaches you."
  ;;

# ── D-ENV-BACKUPS-ACCUMULATE: the old .env copies, deleted by HIM once mail and backups work ────────────
prune-env-backups)
  step "the copies of .env kept on the server (names and dates only — never their contents)"
  LIST="$(ssh_ "cd ~/${ROOT}/env-backups 2>/dev/null && ls -1At .env* 2>/dev/null | while read -r f; do printf '%s  %s\\n' \"\$(date -r \"\$f\" +%Y-%m-%d)\" \"\$f\"; done" || true)"
  [ -n "${LIST}" ] || die "no .env copies on the server — nothing to do"
  echo "${LIST}" | sed 's/^/    /'
  N="$(echo "${LIST}" | wc -l | tr -d ' ')"
  [ "${N}" -gt 1 ] || die "only one copy (the newest) — it is kept as the last way back; nothing to delete"
  say "The NEWEST copy is kept (the last way back). The other $((N-1)) hold old passwords and are no longer needed once mail and backups work."
  confirm "Delete those $((N-1)) older copies now?" || die "nothing deleted"
  ssh_ "cd ~/${ROOT}/env-backups && ls -1At .env* | tail -n +2 | while read -r f; do rm -f -- \"\$f\"; done; echo \"  left: \$(ls -1A .env* 2>/dev/null | wc -l | tr -d ' ') copy\""
  say "✓ done. Tell the session, so the memory records it."
  ;;

# ── Release 2 · A10: a Stripe key set — keys, then prices + webhook endpoints, then its preflight ─────────────────────────
stripe-test|stripe-live)
  M="${CMD#stripe-}"; U="$(printf '%s' "${M}" | tr '[:lower:]' '[:upper:]')"
  if [ "${M}" = "live" ]; then f5_or_die; fi
  step "the ${M}-mode API keys — Stripe Dashboard → Developers → API keys (with the Dashboard in ${M} mode)"
  say "This does not switch the site to them: 'ops/secrets.sh stripe-mode ${M}' does, after the preflight at the end passes."
  ask_secret_or_keep "Secret key (sk_${M}_… or a restricted rk_${M}_…)" 20
  if [ -n "${SECRET}" ]; then
    case "${SECRET}" in "sk_${M}_"*|"rk_${M}_"*) ;; *) SECRET=; die "that is not a ${M}-mode secret key (sk_${M}_ or rk_${M}_) — nothing changed";; esac
    put_secret secret "STRIPE_${U}_SECRET"; SECRET=
  fi
  read -r -p "  Publishable key (pk_${M}_… — it is not secret; Enter keeps the one set): " PK
  if [ -n "${PK}" ]; then
    case "${PK}" in "pk_${M}_"*) ;; *) die "that is not a ${M}-mode publishable key (pk_${M}_) — stopped here (the secret key, if typed, is written)";; esac
    put_plain "STRIPE_${U}_PUBLISHABLE" "${PK}"
  fi
  go_live   # a release reads its settings once, when it is built: the keys reach artisan only now

  step "the prices and the two webhook endpoints, in your Stripe account (${M} mode) — nothing is charged"
  if [ "${M}" = "live" ]; then
    ssh_tty "cd ~/${ROOT}/public_html/current && ${PHP} artisan stripe:setup --mode=live" || die "stripe:setup did not finish — read its ✗ lines; tell the session"
  else
    artisan_ stripe:setup --mode=test || die "stripe:setup did not finish — read its ✗ lines; tell the session"
  fi

  step "the two webhook signing secrets — Dashboard → Developers → Webhooks → each endpoint → Signing secret → Reveal"
  ask_secret_or_keep "Signing secret of the …/webhooks/stripe endpoint (whsec_…)" 20
  if [ -n "${SECRET}" ]; then
    case "${SECRET}" in whsec_*) ;; *) SECRET=; die "that is not a webhook signing secret (whsec_) — stopped here";; esac
    put_secret secret "STRIPE_${U}_WEBHOOK_SECRET"; SECRET=
  fi
  ask_secret_or_keep "Signing secret of the …/webhooks/stripe/connect endpoint (whsec_…)" 20
  if [ -n "${SECRET}" ]; then
    case "${SECRET}" in whsec_*) ;; *) SECRET=; die "that is not a webhook signing secret (whsec_) — stopped here";; esac
    put_secret secret "STRIPE_${U}_CONNECT_WEBHOOK_SECRET"; SECRET=
  fi
  go_live

  step "preflight of the ${M} set (reads only)"
  if artisan_ stripe:preflight --mode="${M}"; then
    say "✓ the ${M} set is ready. To make the site use it: ops/secrets.sh stripe-mode ${M}"
  else
    say "⚠️ the preflight found problems (the ✗ lines) — tell the session. The site's Stripe switch was NOT changed."
  fi
  ;;

# ── Release 2 · A10: which Stripe key set the site uses ─────────────────────────────────────────────────────────────────
stripe-mode)
  M="${2:-}"
  case "${M}" in test|live|off) ;; *) die "usage: ops/secrets.sh stripe-mode test|live|off";; esac
  if [ "${M}" = "off" ]; then
    confirm "Switch Stripe OFF on vyrobel.com (no card page, subscription checkout or payout reaches Stripe)?" || die "nothing changed"
    put_plain STRIPE_FAKE true
    go_live
    say "✓ Stripe is off: the site uses no Stripe key. 'ops/secrets.sh stripe-mode test' switches it back on."
    exit 0
  fi
  if [ "${M}" = "live" ]; then f5_or_die; fi
  step "the ${M} set's preflight first (reads only) — the switch is refused unless it passes"
  artisan_ stripe:preflight --mode="${M}" || die "the ${M} set is not ready (the ✗ lines above) — nothing changed"
  if [ "${M}" = "live" ]; then
    confirm "Switch vyrobel.com to LIVE Stripe — real cards and real money, from the next request?" || die "nothing changed"
    put_plain STRIPE_LIVE_CONFIRMED true
  else
    put_plain STRIPE_LIVE_CONFIRMED false
  fi
  put_plain STRIPE_MODE "${M}"
  put_plain STRIPE_FAKE false
  go_live
  step "the preflight again, on the release now live"
  artisan_ stripe:preflight --mode="${M}" || say "⚠️ the preflight now finds a problem — 'ops/secrets.sh stripe-mode off' switches Stripe off; tell the session"
  say "✓ vyrobel.com uses Stripe in ${M} mode. To switch it off: ops/secrets.sh stripe-mode off"
  ;;

# ── Release 2 · B: the web-push key pair ─────────────────────────────────────────────────────────
push-keys)
  step "web push: the key pair, made ON THE SERVER"
  say "Nothing to type: the server makes the pair. The private key goes from the maker to the .env tool through a pipe there —"
  say "it never reaches this Mac, the screen or a file. A pair already set is never replaced (every device would stop receiving)."
  confirm "Make the web-push key pair on vyrobel.com now?" || die "nothing changed"
  # ⚠️ push:keys refuses a terminal and a pair already set (its refusal goes to stderr, so `read` gets nothing and nothing is
  #    written); the private key sits in a shell variable ON THE SERVER for one printf (a builtin — never in a process list)
  ssh_ "cd ~/${ROOT}/public_html/current && ${PHP} artisan push:keys --pipe | { IFS= read -r pub && IFS= read -r priv && printf '%s
' "\${priv}" | ${PHP} ${TOOL}/env-set.php ${ENV_ARGS} secret VAPID_PRIVATE_KEY && priv= && ${PHP} ${TOOL}/env-set.php ${ENV_ARGS} set VAPID_PUBLIC_KEY "\${pub}"; }" \
    || die "the pair was not written (the lines above say why) — nothing is live; tell the session"
  go_live
  step "push:check on the release now live (read only — it names the settings, never a key)"
  artisan_ push:check || die "push is not set up after all — tell the session"
  say "✓ web push is set up. Turn it on for your own browser at https://vyrobel.com/app/notification-preferences"
  ;;

# ── Release 2 · C: Channex ───────────────────────────────────────────────────────────────────────
channex)
  step "Channex — which one"
  say "staging    = Channex's practice copy (free; OTAs there are test listings — start here)"
  say "production = the real Channex: once a property is connected, its rooms and prices go to the OTAs you switch on"
  read -r -p "  staging or production? " WHICH
  case "${WHICH}" in
    staging) URL="https://staging.channex.io/api/v1" ;;
    production) URL="https://app.channex.io/api/v1"
      confirm "Production Channex: connecting a property there sends its real rooms and prices to every OTA switched on. Continue?" \
        || die "nothing changed" ;;
    *) die "type staging or production — nothing changed" ;;
  esac
  step "the API key — in Channex (${WHICH}): your name → Profile → API Keys → create one (the two Channexes have different keys)"
  ask_secret "Channex API key" 16
  put_secret secret CHANNEX_API_KEY; SECRET=
  put_plain CHANNEX_BASE_URL "${URL}"
  go_live
  step "channex:check on the release now live (read only — one call to Channex; it names the settings, never the key)"
  artisan_ channex:check || die "Channex did not accept the key (the ✗ lines above say why) — run 'ops/secrets.sh channex' again; tell the session"
  say "✓ Channex (${WHICH}) is set up. Connect a property at https://vyrobel.com/app/channels"
  ;;

# ── F2: APP_KEY into his password manager ────────────────────────────────────────────────────────
app-key)
  command -v pbcopy >/dev/null 2>&1 || die "pbcopy not found — this step is for his Mac"
  # ⚠️ straight from the server's .env into the clipboard: never printed, never in a variable that is echoed, never in a file —
  #    and the clipboard is emptied on ANY exit (Ctrl-C, a closed window), not only after the 60 seconds
  trap 'pbcopy < /dev/null' EXIT INT TERM HUP
  ssh_ "grep -E '^APP_KEY=' ~/${ROOT}/public_html/.env | tail -1 | cut -d= -f2- | tr -d \"\\\"'\\n\"" | pbcopy
  N="$(pbpaste | wc -c | tr -d ' ')"
  [ "${N}" -gt 20 ] || { pbcopy < /dev/null; die "APP_KEY did not arrive — nothing copied"; }
  say "APP_KEY is on your clipboard (${N} characters, starting base64:). Paste it into your password manager NOW."
  say "The clipboard is cleared in 60 seconds."
  sleep 60; pbcopy < /dev/null
  say "clipboard cleared."
  ;;
esac

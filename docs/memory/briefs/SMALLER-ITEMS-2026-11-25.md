# THE SMALLER ITEMS — the founder's words, 2026-11-25 (10:00 Baku)

Saved word for word. The list he pasted is the "Code, small, waiting for your go" and "Housekeeping" groups of the audit register (the private artifact, v7) as they stood that morning.

> Code, small, waiting for your go
> Guest message threads, reviews and the group booking page are limited by organisation only, not by the staff member's properties. D-VY05-NEIGHBOURS
> Guest sign-in picks the first claimed record with that email across all organisations; older duplicate guest records are not merged. D-VY17-SIGNIN
> The Settings hint beside Self check-in still says codes are sent 48 hours before arrival. D-SELFCHECKIN-48H-HINT
> The storefront's "Max price" filter works on the stay total, while each card leads with the nightly price. D-STOREFRONT-MAXPRICE-TOTAL
> The guest sign-in page is 6 px wider than a 375 px phone screen. D-GUEST-LOGIN-375
> A guest who unticks their wallet credit sees a deposit worked out on the reduced total, while the charge uses the real balance. D-VY23-DEPOSIT-WALLET
> With "inspection by a second person" on, check-in does not wait for "inspected". D-VY27-CHECKIN
> An automatic no-show is not sent to a channel (none can be connected yet). D-VY26-OTA-NOSHOW
> Owners' "add a unit" photos stay on the public disk, reachable by address. D-VY34-UNIT-REQUEST-PHOTOS
> Once a Healthchecks address is set, a failed ping would write that address into the server log. D-HEARTBEAT-URL-IN-LOG
> Deleting a unit, or switching one inactive, while bookings with no room depend on it has not been examined. D-VY03-NOT-EXAMINED
> The marketing corrections live in the pages, not in the page converter; regenerating from the design files would bring old sentences back (a test would then fail). D-MARKETING-CONVERTER
> The script policy still allows 'unsafe-eval', which Alpine needs. D-VY28-UNSAFE-EVAL
> Team chat files carry a harmless "public" word in their cache header. D-TEAMCHAT-FILE-PUBLIC-DIRECTIVE
> Housekeeping
> 13 old macOS metadata files sit in the server's releases. They are inert. D-HOST-APPLEDOUBLE
> Each settings change keeps a copy of the old .env on the server; delete them once mail and backups work. D-ENV-BACKUPS-ACCUMULATE
> The test villa has no prices published after early December, so nothing after that can be booked. This is an operator's step, not code. D-VILLA-PRICES-END
>
> fix all these and test everything via MCP playwright once all of them are done, and then deploy them live. Whatever you think is needed to be fixed, fix those and then deploy them live, and update the entire memory and update the artifact as well.

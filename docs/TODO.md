# TODO

- ~~What type of validation errors cannot be caught?~~ Answered — see
  "Known limitations" in README.md: any client-side-only validation failure
  (the submission never reaches the server, so `gform_validation` never
  fires), plus two intentional skips (`api-validate` context, entry-detail
  edit in wp-admin).
- ~~Investigate background processing.~~ Done (2026-10-24), in two phases:
  Phase 1 moved immediate- and rate-limit-mode webhook sends onto a WP-Cron
  event (`Throttle::WEBHOOK_SEND_HOOK`) instead of inline during
  `gform_validation`, so a slow/unreachable endpoint can't delay the
  visitor's response (email still sends inline in these modes; digest mode
  was already cron-driven). Phase 2 added retry with backoff for transient
  failures (5xx, network errors) and `Retry-After`-aware handling of `429`
  responses; other `4xx` (including `404`) is treated as permanent and not
  retried. See README "Known limitations" for the full behavior.
- ~~Add a "Send Test" button to settings.~~ Done (2026-10-24): "Send Test
  Email" and "Send Test Webhook" buttons on the plugin settings page test
  whatever value is currently in the corresponding field (saved or not) via
  a synthetic event, bypassing throttling/cron (runs synchronously, since
  it's an explicit admin action). Modeled on the real Gravity Forms Discord
  Labs add-on's `ajax_send_test()` pattern (plain `wp_ajax_` hook,
  `check_ajax_referer()`, `current_user_can_any()`). (Per-entry delivery
  status/resend tooling, by contrast, doesn't map onto this add-on: failed
  validations never create an entry to attach status to.)
- ~~Investigate which payment-processor add-on(s) do client-side card-field
  validation that blocks submission before Gravity Forms' server-side
  validation ever runs~~ Confirmed (manual testing, Chris, 2026-10-24): all
  three of Stripe, PayPal Checkout, and Square do this — missing or invalid
  required card information (e.g. cardholder name, card number, expiration
  date, security code, ZIP code) is caught client-side, the form never
  submits, and no validation alert fires. Added to README "Known
  limitations".

- Before this repo moves to the `gravityforms` GitHub org: change
  `composer.json`'s `authors` entry from `"Chris Hajer"` to `"Gravity Forms"`
  (homepage `https://gravityforms.com`) to match the org convention. The
  plugin header (`validationalerts.php`) already says `Author: Gravity
  Forms` / `Author URI: https://gravityforms.com` and needs no change.

- Bump `@gravityforms/gulp-tasks` from `9.1.2` to `9.1.4` (`package.json`
  and `package-lock.json` only) once the `.npmrc` `min-release-age=14` gate
  opens, around 2026-12-28 23:20 UTC. 9.1.4 (gravitypackages PRs #349 and
  #350) sends the Gravity Manager update payload as a JSON body; 9.1.3
  changed the components build. Neither affects this add-on today, since
  `bin/*.sh` never call npm or gulp, but the npm tooling stays for the
  eventual Gravity Forms Labs move and should track the current release.

- Wire up the Gravity API update server/license product record for this
  add-on (per the Labs handover checklist found in other add-ons' `LABS.md`
  scaffold files, e.g. `gravityformsbasecamp`: "Coordinate with Nick on
  Gravity API license verification and the update server product record").
  Until this exists, WordPress has no way to detect or deliver new versions,
  so the plugin falls back to the plain "Visit plugin site" link (from the
  static `Plugin URI:` header) instead of "View details", and the native
  "Enable auto-updates" toggle on the Plugins page is clickable but inert.
- Once the update server above exists, add a "View details" modal: every
  other Gravity Forms Labs add-on gets this link instead of "Visit plugin
  site" once wired to the update server, which supplies the `plugins_api`
  response (Description/Installation/FAQ/Changelog sections, likely built
  from a `readme.txt`-equivalent at release time, not shipped in the plugin
  zip itself).

See `docs/decisions.md` for design decisions that were considered and
rejected (with reasoning), so they aren't re-proposed from scratch.

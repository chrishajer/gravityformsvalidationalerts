# TODO

- ~~What type of validation errors cannot be caught?~~ Answered — see
  "Known limitations" in README.md: any client-side-only validation failure
  (the submission never reaches the server, so `gform_validation` never
  fires), plus two intentional skips (`api-validate` context, entry-detail
  edit in wp-admin).
- ~~Investigate background processing.~~ Phase 1 done (2026-10-24): immediate-
  and rate-limit-mode webhook sends are now dispatched via a WP-Cron event
  (`Throttle::WEBHOOK_SEND_HOOK`) instead of inline during `gform_validation`,
  so a slow/unreachable endpoint can't delay the visitor's response. Email
  still sends inline in these modes; digest mode was already cron-driven.
  Remaining, not yet done: retry on transient failure (5xx/network errors)
  and honoring rate-limit responses (e.g. 429/Retry-After) from the webhook
  endpoint — see `docs/decisions.md` if a design decision needs recording
  for that phase.
- ~~Investigate which payment-processor add-on(s) do client-side card-field
  validation that blocks submission before Gravity Forms' server-side
  validation ever runs~~ Confirmed (manual testing, Chris, 2026-10-24): all
  three of Stripe, PayPal Checkout, and Square do this — missing or invalid
  required card information (e.g. cardholder name, card number, expiration
  date, security code, ZIP code) is caught client-side, the form never
  submits, and no validation alert fires. Added to README "Known
  limitations".

See `docs/decisions.md` for design decisions that were considered and
rejected (with reasoning), so they aren't re-proposed from scratch.

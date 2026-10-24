# TODO

- ~~What type of validation errors cannot be caught?~~ Answered — see
  "Known limitations" in README.md: any client-side-only validation failure
  (the submission never reaches the server, so `gform_validation` never
  fires), plus two intentional skips (`api-validate` context, entry-detail
  edit in wp-admin).
- Investigate background processing.
- ~~Investigate which payment-processor add-on(s) do client-side card-field
  validation that blocks submission before Gravity Forms' server-side
  validation ever runs~~ Confirmed (manual testing, Chris, 2026-10-24): all
  three of Stripe, PayPal Checkout, and Square do this — e.g. leaving the
  cardholder name empty in the card field is caught client-side, the form
  never submits, and no validation alert fires. Added to README "Known
  limitations". Not yet confirmed: whether this is every field on each
  processor's card element or specifically the name field; whether it's
  consistent across their card-field UI versions.

See `docs/decisions.md` for design decisions that were considered and
rejected (with reasoning), so they aren't re-proposed from scratch.

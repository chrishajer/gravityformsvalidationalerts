# TODO

- ~~What type of validation errors cannot be caught?~~ Answered — see
  "Known limitations" in README.md: any client-side-only validation failure
  (the submission never reaches the server, so `gform_validation` never
  fires), plus two intentional skips (`api-validate` context, entry-detail
  edit in wp-admin).
- Investigate background processing.
- Investigate and document which payment-processor add-on(s) do client-side
  card-field validation that blocks submission before Gravity Forms'
  server-side validation ever runs (so no alert is possible for those
  failures). Candidates to check: Square, Stripe, PayPal Checkout — need to
  confirm which one(s) actually do this and how, then add to the README
  "Known limitations" client-side-validation note once confirmed.

See `docs/decisions.md` for design decisions that were considered and
rejected (with reasoning), so they aren't re-proposed from scratch.

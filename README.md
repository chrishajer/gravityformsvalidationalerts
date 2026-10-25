# Gravity Forms Validation Alerts Add-On

Sends an alert by email and/or webhook whenever a form submission — including a multi-page "Next" click — fails Gravity Forms validation.

**This is a Gravity Forms Labs project.** It is provided as-is and is not covered by official Gravity Forms support.

## Requirements

- WordPress 6.5+
- PHP 7.4+
- Gravity Forms 2.9+

## Installation

1. Upload the `gravityformsvalidationalerts` folder to `wp-content/plugins/`.
2. Activate **Gravity Forms Validation Alerts Add-On** on the Plugins page.
3. Configure destinations under **Forms → Settings → Validation Alerts**, and turn on at least one of Email Alerts / Webhook Alerts.
4. Use **Enable Validation Alerts by default** on that same page to control whether new/unconfigured forms have alerts on or off; override this per form under **Form Settings → Validation Alerts**.

## Configuration

### Plugin settings (global defaults)

- **Email Alerts / Default Email Recipient(s)** — required and validated once Email Alerts is on; defaults to the site admin email. Accepts a single email address or multiple addresses separated by commas. Saving with this field blank or containing an invalid address blocks the whole settings save with an error — no settings on the page are saved until it's fixed. Alert emails are sent using your site's outgoing mail settings for the From address and From name — WordPress's own default (`wordpress@{site domain}`, display name "WordPress"), or whatever an SMTP plugin overrides that to for all mail on the site — not a Validation-Alerts-specific sender. Use the `gform_validationalerts_email_from` / `gform_validationalerts_email_from_name` filters to override this for these alerts only.
- **Webhook Alerts / Default Webhook URL** — optional once Webhook Alerts is on; alerts are sent to this URL as a JSON POST request. Leave it blank if every form will set its own URL instead (see below); forms without their own URL then send no webhook alerts; if filled in, it must be a valid `https://` URL, and an invalid or `http://` URL blocks the whole settings save. A saved non-https URL is also refused at send time (logged as an error).
- **Email Alert Frequency** and **Webhook Alert Frequency** — each channel is throttled independently, so e.g. webhooks can fire on every failure while email is digested, or vice versa. Each has its own Frequency setting:
  - **Every failure** — one alert per failed submission event, with a hard cap of 30 alerts per channel per 10 minutes across all forms. Failures over the cap are counted and reported on that form's next alert.
  - **Rate limit** (default, 5-minute cooldown) — alert immediately, then suppress repeats per form for the configured cooldown (1 minute to 1 hour). The next alert reports how many were suppressed.
  - **Digest** — failures are queued and a per-form summary is sent on a WP-Cron schedule (every 15 minutes to daily). Submitted values are not stored in the queue or included in digests.
- **Enable Validation Alerts by default** — on by default; controls whether a form has alerts enabled when it hasn't been given its own setting on its Form Settings → Validation Alerts tab.
- **Send Test Email / Send Test Webhook** — sends a synthetic test alert using whatever value is currently in the Default Email Recipient(s) or Default Webhook URL field, saved or not, so a destination can be verified before relying on it for a real validation failure. Runs immediately (not throttled, queued, or retried) and reports success or failure inline.

### Form settings (per form)

- **Enable validation alerts for this form** — inherits the global **Enable Validation Alerts by default** setting until changed here; toggle it to explicitly turn alerts on or off for this form regardless of the global default.
- **Override default email recipient(s)** / **Override default webhook URL** — two independent toggles; turning one on requires and validates that channel's field the same way as the global settings (a single address or comma-separated addresses for email, a valid `https://` URL for webhook; same block-the-save-on-error behavior). Leaving a toggle off uses that channel's global default. If a channel has no global default configured (e.g. no Default Webhook URL), there's no override toggle for it here — the field is shown directly and is required, since the form is the only source for that channel.
- **Include submitted values for selected fields** — off by default. When enabled, a per-field checklist controls exactly which fields' submitted values are included in alerts. **Submitted values may contain PII** and are transmitted in plain text to the email recipients and webhook destination; only select fields you are certain are safe.

## Webhook payload

Single failure:

```json
{
  "event": "validation_failed",
  "site_url": "https://example.com",
  "form": { "id": 5, "title": "Contact" },
  "page": 2,
  "context": "form-submit",
  "timestamp": "2026-07-08T15:04:05+00:00",
  "suppressed_since_last_alert": 3,
  "failed_fields": [
    { "id": "3", "label": "Email", "message": "Please enter a valid email address." }
  ],
  "submitted_values": [
    { "id": "1", "label": "Name", "value": "…" }
  ]
}
```

`suppressed_since_last_alert` appears only when alerts were suppressed by rate-limit mode or the every-failure cap. `submitted_values` is always present; it's empty unless submitted values are enabled on the form settings, and then it lists only the opted-in fields that had a value.

Digest:

```json
{
  "event": "validation_digest",
  "site_url": "https://example.com",
  "form": { "id": 5, "title": "Contact" },
  "period_start": "2026-07-08T14:00:00+00:00",
  "period_end": "2026-07-08T15:00:00+00:00",
  "total_failures": 12,
  "overflow": 2,
  "fields": [
    { "id": "3", "label": "Email", "count": 9, "last_message": "Please enter a valid email address." }
  ]
}
```

`overflow` appears only when this form's failures were dropped because its digest queue was full. Digests never include submitted values.

Send Test:

```json
{
  "event": "validation_failed",
  "site_url": "https://example.com",
  "form": { "id": 0, "title": "Send Test" },
  "page": 1,
  "context": "form-submit",
  "timestamp": "2026-07-08T15:04:05+00:00",
  "failed_fields": [
    { "id": 0, "label": "Sample Field", "message": "This is a test alert sent from the Validation Alerts settings page; no real submission failed validation." }
  ],
  "test": true
}
```

The "Send Test Webhook" button on the settings page posts this synthetic payload, not a real validation failure: `form.id` is always `0`, and there's a `test: true` key not present on real alerts. Unlike a real single-failure payload, there's no `submitted_values` key at all (not even an empty array) and no `suppressed_since_last_alert`, since no throttling or submitted-values logic runs for a test send.

Discord, Slack, ntfy, Google Chat, and Microsoft Teams each expect their own format. See [Formatting webhooks for chat and notification services](docs/webhook-formatting.md) for minimal and complex examples of each.

## Behavior notes

- Alerts fire on normal, AJAX, and REST API submissions. The REST validation-only endpoint (`/validate`) never triggers alerts.
- Multi-page forms alert on every failed page submission by design; use rate-limit or digest mode to control volume on busy forms.
- Spam-check rejections (honeypot, submit-speed) do not trigger alerts — only genuine field validation failures.
- Immediate- and rate-limit-mode webhook alerts are dispatched via WP-Cron, not synchronously during submission (see "Known limitations" below for retry/timing details); digest mode was already off the request path entirely.
- The digest queue holds up to 100 events per form between sends, so one busy form can't crowd out others; further failures are counted per form and reported as `overflow` in that form's next digest (only when greater than 0).
- Alert activity is written to the Gravity Forms log (Forms → Settings → Logging → Validation Alerts).

### Enabling and disabling alerts

Three separate controls decide whether an alert actually gets sent, and they don't override each other the way the UI layout might suggest:

1. **Per-form "Enable validation alerts for this form"** (Form Settings → Validation Alerts tab) — once a form's toggle here has been explicitly saved (on *or* off), that saved value is used for that form from then on, regardless of what the global default below is set to.
2. **Global "Validation Alerts by Default"** (plugin settings page) — this is only a *default*, not an override. It's used only for forms that have **no** explicit saved value from #1 (including every new form, until its own toggle is saved for the first time). Changing this global default has no effect on any form that's already been explicitly configured either way.
3. **Global "Email Alerts" / "Webhook Alerts" channel toggles** (plugin settings page) — unlike #2, these genuinely override everything. `resolve_destinations()` resolves an empty destination for a channel whenever its global toggle is off, regardless of a form's own `enabled` setting or its own per-form email/webhook override — so turning both off silences every form's alerts on that channel, including forms explicitly turned on in #1. This is the lightest-weight way to stop all alerts site-wide without deactivating the plugin.

A form's own `enabled` setting (#1) and the channel toggles (#3) are independent: a form can be individually enabled while a channel is globally off (in which case nothing sends on that channel for any form), or a form can be individually disabled while channels are globally on (in which case that one form stays silent while others still alert normally).

## Developer hooks

All strings use the `gravityformsvalidationalerts` text domain; the GFAddOn framework loads it from `/languages` automatically.

Filters (each receives an `$alert` context array where noted — `type` is `single` or `digest`, plus the event data):

| Hook | Signature | Purpose |
|---|---|---|
| `gform_validationalerts_event` | `( $event, $form, $context )` | Modify the event record (add/remove fields, redact values) before throttling. |
| `gform_validationalerts_skip_alert` | `( false, $event, $form )` | Return `true` to suppress the alert entirely. |
| `gform_validationalerts_destinations` | `( $destinations, $form )` | Modify the resolved email recipients / webhook URL per form. |
| `gform_validationalerts_email_subject` | `( $subject, $alert )` | Customize the alert email subject. |
| `gform_validationalerts_email_body` | `( $body, $alert )` | Customize the alert email HTML body. |
| `gform_validationalerts_email_from` | `( '', $alert )` | Set the From email address for alert emails specifically. Unfiltered (empty string), alert emails carry no From header at all and use whatever `wp_mail()` defaults to — WordPress core's own default (`wordpress@{site domain}`) or whatever an SMTP plugin overrides that to for all mail on the site. |
| `gform_validationalerts_email_from_name` | `( '', $alert )` | Set the From display name for alert emails. Only takes effect when a From email address is also set, via the filter above. |
| `gform_validationalerts_webhook_payload` | `( $payload, $url, $alert )` | Customize the JSON payload, e.g. reshape it for Discord, Slack, Google Chat, or Teams ([examples](docs/webhook-formatting.md)). |
| `gform_validationalerts_webhook_args` | `( $args, $url, $payload )` | Customize `wp_remote_post()` args: auth headers, timeout, or a non-JSON body such as ntfy's ([examples](docs/webhook-formatting.md)). |
| `gform_validationalerts_email_rate_limit_cooldown_choices` | `( $choices )` | Add/override the Cooldown dropdown options on the Email Alert Frequency settings. Values are cooldown lengths in seconds. |
| `gform_validationalerts_webhook_rate_limit_cooldown_choices` | `( $choices )` | Add/override the Cooldown dropdown options on the Webhook Alert Frequency settings. Values are cooldown lengths in seconds. |
| `gform_validationalerts_email_digest_interval_choices` | `( $choices )` | Add/override the Digest Interval dropdown options on the Email Alert Frequency settings. Values must be a valid WP-Cron schedule name (a WP core schedule, the plugin's own `gfva_fifteen_minutes`, or one registered via your own `cron_schedules` filter). |
| `gform_validationalerts_webhook_digest_interval_choices` | `( $choices )` | Add/override the Digest Interval dropdown options on the Webhook Alert Frequency settings. Values must be a valid WP-Cron schedule name (a WP core schedule, the plugin's own `gfva_fifteen_minutes`, or one registered via your own `cron_schedules` filter). |
| `gform_validationalerts_is_valid_email_recipient` | `( $is_valid, $entry )` | Runs on each comma-separated entry of an email recipient setting (settings-page validation and destination resolution both use this). Return `true` to accept a custom format beyond a plain email address. |
| `gform_validationalerts_is_valid_webhook_url` | `( $is_valid, $value )` | Filters whether a webhook URL setting is considered valid, on top of the built-in `GFCommon::is_valid_url()` + `https` scheme check. Applies to both settings screens and is re-checked at send time, so returning `true` here is how to allow a plain `http://` endpoint (e.g. local testing). |
| `gform_validationalerts_show_labs_notice` | `( true )` | Return `false` to hide the "not covered by official support" Labs alert at the top of the plugin settings page. |

The Labs alert can't be dismissed, matching other Labs add-ons. To hide it, add this to your site (e.g. via the Code Snippets plugin):

```php
add_filter( 'gform_validationalerts_show_labs_notice', '__return_false' );
```

Action:

| Hook | Signature | Purpose |
|---|---|---|
| `gform_validationalerts_after_alert` | `( $alert, $destinations )` | Fires after each dispatch — chain to Slack, logging services, etc. For webhook destinations this fires from a WP-Cron callback, not during the original request (see below). |

## Known limitations

- **Client-side-only validation failures are invisible to this add-on.** It only runs on the server-side `gform_validation` filter; if a submission is blocked in the browser and never sent to the server, there's nothing for it to hook into. This includes HTML5 `required`/`pattern` attribute failures and Gravity Forms' own front-end validation. It also includes the Stripe, PayPal Checkout, and Square add-ons' card fields: missing or invalid required card information (e.g. cardholder name, card number, expiration date, security code, ZIP code) is caught client-side by the processor's own embedded card element, the form never submits, and no alert is possible — confirmed by manual testing for all three processors. Not every third-party field has this gap: reCAPTCHA v2 (checkbox), by contrast, fails validation server-side when left unchecked — the form does submit, `gform_validation` sees it, and an alert is sent as expected (confirmed by manual testing). reCAPTCHA v3 doesn't fit either case: it's score-based rather than pass/fail, so a low score isn't a validation error at all — there's no `is_valid: false` moment for this add-on to observe, so no alert is possible regardless of how suspicious the score is.
- Since email and webhook channels are throttled independently, `gform_validationalerts_after_alert` fires once per channel dispatch rather than once per event; `$destinations` on each call contains only the channel that was actually sent (`email_to` or `webhook_url`, not both).
- Immediate- and rate-limit-mode webhook alerts are posted from a WP-Cron event scheduled at the moment of the validation failure, not inline during `gform_validation`, so a slow or unreachable webhook endpoint can't delay the visitor's response. This means there's a brief (typically sub-minute, cron-schedule-dependent) delay between the failure and the webhook POST, and `gform_validationalerts_after_alert` for a webhook destination fires from that later cron request, not the original one. Email alerts in these two modes are still sent inline. Digest-mode alerts for both channels go through the same webhook dispatch path (and so get the same retry behavior below), but were already cron-driven for the POST itself.
- A webhook delivery that fails transiently (a `5xx` response, or a network/timeout error) is retried up to 3 more times (4 attempts total) with backoff (1, 5, then 15 minutes). A `429` response is retried using the endpoint's own `Retry-After` value when present, falling back to the same backoff otherwise. Any other `4xx` response (including `404`, meaning the webhook URL itself is gone) is treated as permanent and isn't retried. `gform_validationalerts_after_alert` fires once per webhook event overall — after success, after a permanent failure, or after retries are exhausted — never after an in-progress retry.
- If another plugin fails a submission via the `gform_validation` filter without flagging a specific field, the alert is sent with an empty field list.
- The listener runs on `gform_validation` at priority 999 and returns the result unchanged (read-only), so it cannot interfere with other plugins' validation. However, a filter hooked even later (e.g. `PHP_INT_MAX`) could change `is_valid` after the alert decision is made.
- Digest delivery depends on WP-Cron; on very low-traffic sites, digests can arrive late unless a real cron job triggers `wp-cron.php`.
- Two scenarios are skipped on purpose, not as a gap: `api-validate` context submissions (a validation-only probe, e.g. a REST `/validate` call — no visitor was actually blocked) and entry-detail-edit revalidation in wp-admin (an admin action, not a visitor hitting a wall).

# Gravity Forms Validation Alerts Add-On

Sends an alert by email and/or webhook whenever a form submission — including a multi-page "Next" click — fails Gravity Forms validation.

**This is a Gravity Forms Labs project.** It is provided as-is and is not covered by official Gravity Forms support.

## Requirements

- WordPress 6.5+
- PHP 7.4+
- Gravity Forms 2.9.24+

## Installation

1. Upload the `gravityformsvalidationalerts` folder to `wp-content/plugins/`.
2. Activate **Gravity Forms Validation Alerts Add-On** on the Plugins page.
3. Configure defaults under **Forms → Settings → Validation Alerts**.
4. Enable alerts per form under **Form Settings → Validation Alerts**.

## Configuration

### Plugin settings (global defaults)

- **Email Alerts / Default Email Recipient(s)** — comma-separated list; defaults to the site admin email.
- **Webhook Alerts / Default Webhook URL** — alerts are sent as a JSON POST request.
- **Alert Frequency** — one of:
  - **Alert on every failure** — one alert per failed submission event.
  - **Rate limit** — alert immediately, then suppress repeats per form for the configured cooldown (1 minute to 1 hour). The next alert reports how many were suppressed.
  - **Digest** — failures are queued and a per-form summary is sent on a WP-Cron schedule (every 15 minutes to daily).

### Form settings (per form)

- **Enable validation alerts for this form** — off by default.
- **Override default destinations** — optional per-form email recipients and webhook URL; blank values fall back to the global defaults.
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
    { "id": "3", "label": "Email", "message": "Please enter a valid email address.", "value": "…" }
  ]
}
```

`suppressed_since_last_alert` appears only in rate-limit mode; `value` appears only for fields opted in on the form settings.

Digest:

```json
{
  "event": "validation_digest",
  "site_url": "https://example.com",
  "form": { "id": 5, "title": "Contact" },
  "period_start": "2026-07-08T14:00:00+00:00",
  "period_end": "2026-07-08T15:00:00+00:00",
  "total_failures": 12,
  "overflow": 0,
  "fields": [
    { "id": "3", "label": "Email", "count": 9, "last_message": "Please enter a valid email address." }
  ]
}
```

## Behavior notes

- Alerts fire on normal, AJAX, and REST API submissions. The REST validation-only endpoint (`/validate`) never triggers alerts.
- Multi-page forms alert on every failed page submission by design; use rate-limit or digest mode to control volume on busy forms.
- Spam-check rejections (honeypot, submit-speed) do not trigger alerts — only genuine field validation failures.
- The webhook request runs synchronously during submission with a 3-second timeout. Digest mode moves it off the request path entirely.
- The digest queue holds up to 200 events between sends; further failures are counted and reported as overflow.
- Alert activity is written to the Gravity Forms log (Forms → Settings → Logging → Validation Alerts).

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
| `gform_validationalerts_webhook_payload` | `( $payload, $url, $alert )` | Customize the JSON payload. |
| `gform_validationalerts_webhook_args` | `( $args, $url, $payload )` | Customize `wp_remote_post()` args (auth headers, timeout). |

Action:

| Hook | Signature | Purpose |
|---|---|---|
| `gform_validationalerts_after_alert` | `( $alert, $destinations )` | Fires after each dispatch — chain to Slack, logging services, etc. |

## Known limitations

- If another plugin fails a submission via the `gform_validation` filter without flagging a specific field, the alert is sent with an empty field list.
- The listener runs on `gform_validation` at priority 999 and returns the result unchanged (read-only), so it cannot interfere with other plugins' validation. However, a filter hooked even later (e.g. `PHP_INT_MAX`) could change `is_valid` after the alert decision is made.
- Digest delivery depends on WP-Cron; on very low-traffic sites, digests can arrive late unless a real cron job triggers `wp-cron.php`.

# Gravity Forms Validation Alerts Add-On

Sends an alert by email or webhook whenever a form submission, including a multi-page "Next" click, fails Gravity Forms validation.

**This is a Gravity Forms Labs project.** It is provided as-is and is not covered by official Gravity Forms support.

## Labs listing

Sends an email or webhook alert whenever a Gravity Forms submission fails validation, so you can see what's tripping people up instead of silently losing the lead. Set a default destination for every form, override it per form, and choose how often alerts fire: every failure, rate-limited, or a periodic digest.

## Why use Validation Alerts

When a submission fails validation, Gravity Forms doesn't save an entry or notify anyone. Validation Alerts tells you when it happens, so you can fix the problem before it costs you signups, sales, or leads, or before an attack builds up. Here are some scenarios where it can help:

- **A payment gateway left in sandbox mode after launch.** You've done everything correctly, tested your payment form in sandbox mode before pushing it live, but then forgot to switch the gateway to live mode. A customer trying to make a purchase or sign up on your site uses a real credit card to complete the transaction. The card is rejected by the gateway with an error like "Your request was in test mode, but used a non test card," and the form fails validation. The customer leaves your site, and without an alert, you don't know that your form cannot accept submissions. Let Validation Alerts notify you as soon as a problem like that occurs.
- **The "No Duplicates" setting is preventing people from submitting your form.** Have you ever checked the "No Duplicates" box on a field, only to realize it meant that only one person could ever submit that value? This setting works well in many cases, but if you inadvertently set it on a Product field, you've just made it so that only one person can ever purchase that product. Validation Alerts will quickly let you know when the "No Duplicates" setting is preventing submissions.
- **Conditional logic making submission impossible.** A field that's shown or required only under certain conditions can block submissions unexpectedly. When a validation error is returned that your visitor cannot work around, Validation Alerts lets you know.
- **The form failed validation, but it's not clear which field failed validation.** Gravity Forms shows "There was a problem with your submission. Errors have been highlighted below", but nothing is highlighted. With Validation Alerts, you'll know about this before the customer emails you to say your contact form is broken!
- **A live event with a short window**, like a membership drive, a fundraiser, or a limited-time signup. If your visitors are experiencing a problem with the form, you need to know in minutes, not after checking analytics the next day, or when the first irate participant contacts you and tells you that your form is broken. Configure Validation Alerts to let you know about any problems as soon as they happen.
- **Card testing (carding) attacks.** Stolen card numbers are run through your payment form by bots, many small attempts in a short time, to find out which cards still work. Each declined card fails validation. With rate limiting enabled, Validation Alerts sends you one alert and then reports how many more failures came in, so a sudden spike of declines on your payment form stands out right away. You can then enable protection like reCAPTCHA, Turnstile, or your gateway's fraud tools before the attack builds up chargebacks and gateway fees, or gets your merchant account flagged.
- **Spam bots your form is already stopping.** Bots often send junk that fails your required fields, so no entry is ever saved and you'd never know they were there. Validation Alerts shows you the pattern, such as the same fake email address or link every time, which confirms your form is holding up. If those alerts become noise, set the alert frequency to Rate limit or Digest (a site-wide setting), turn that form's alerts off on its own Validation Alerts tab, or skip them with the `gform_validationalerts_skip_alert` filter.

Validation Alerts exists to fill the gap between "There was a problem with your submission" and finding out days later that one of your forms isn't working, or that it's under attack. If you've ever noticed a drop in submissions that your page analytics can't explain, or a sudden burst of failed payments, Validation Alerts can help you find out why.

## Requirements

- WordPress 6.5+
- PHP 7.4+
- Gravity Forms 2.9+

## Installation

1. Download the add-on zip file from [Gravity Forms Labs](https://labs.gravity.com/add-ons/).
2. In your WordPress dashboard, go to **Plugins → Add New Plugin**.
3. Click **Upload Plugin → Choose File**, select the zip file, and click **Install Now**.
4. Click **Activate Plugin**.
5. Configure destinations under **Forms → Settings → Validation Alerts**, and enable **Send email alerts**, **Send webhook alerts**, or both.
6. Use **Enable Validation Alerts by default** on that same page to control whether new/unconfigured forms have alerts on or off; override this per form under **Form Settings → Validation Alerts**.

## Configuration

### Plugin settings (global defaults)

| Setting | Behavior |
|---|---|
| **Privacy Mode** | Off by default. When enabled, every email and webhook alert, for every form, leaves out submitted values, the visitor IP address, every validation message (including custom messages; Gravity Forms' No Duplicates message, for example, repeats what the visitor entered), and the query string and fragment of the page URL. Alerts still name the form, the page, the fields that failed validation, and the likely cause. The per-form **Include submitted values** and **Include the visitor IP address** settings aren't shown while it's enabled; each form's saved choices are kept and apply again if Privacy Mode is disabled. Takes effect when the settings are saved. See [Privacy Mode](#privacy-mode). |
| **Send email alerts / Default Email Recipient(s)** | Required and validated once Email Alerts is on; defaults to the site admin email. Accepts a single email address or multiple addresses separated by commas. Saving with this field blank or containing an invalid address blocks the whole settings save with an error; no settings on the page are saved until it's fixed. Alert emails are sent using your site's outgoing mail settings for the From address and From name: WordPress's own default (`wordpress@{site domain}`, display name "WordPress"), or whatever an SMTP plugin overrides that to for all mail on the site, not a Validation-Alerts-specific sender. Use the `gform_validationalerts_email_from` / `gform_validationalerts_email_from_name` filters to override this for these alerts only. |
| **Send webhook alerts / Default Webhook URL** | Optional once Webhook Alerts is on; alerts are sent to this URL as a JSON POST request. Leave it blank if every form will set its own URL instead (see below); forms without their own URL then will not send webhook alerts. If filled in, it must be a valid `https://` URL, and an invalid or `http://` URL blocks the whole settings save. |
| **Email Alert Frequency** / **Webhook Alert Frequency** | Each channel is throttled independently, so e.g. webhooks can fire on every failure while email is digested, or vice versa. Each has its own Frequency setting: <ul><li>**Every failure**: one alert per failed submission event, with a hard cap of 30 alerts per channel per 10 minutes across all forms. Failures over the cap are counted and reported on that form's next alert.</li><li>**Rate limit** (default, 5-minute cooldown): alert immediately, then suppress repeats per form for the configured cooldown (1 minute to 1 hour). The next alert reports how many were suppressed.</li><li>**Digest**: failures are queued and a per-form summary is sent on a WP-Cron schedule (every 15 minutes to daily). Submitted values are not stored in the queue or included in digests.</li></ul> |
| **Enable Validation Alerts by default** | On by default; controls whether a form has alerts enabled when it hasn't been given its own setting on its Form Settings → Validation Alerts tab. |
| **Send Test Email / Send Test Webhook** | Sends a synthetic test alert using whatever value is currently in the Default Email Recipient(s) or Default Webhook URL field, saved or not, so a destination can be verified before relying on it for a real validation failure. Runs immediately (not throttled, queued, or retried) and reports success or failure inline. The test email says it's a test in its heading and has no link to the form's entries; email filters receive `$alert['test']` set to `true`. |

### Form settings (per form)

| Setting | Behavior |
|---|---|
| **Enable Validation Alerts for this form** | A 3-option radio button field: **Use the global default** (shows the default's current On/Off value inline, and tracks it if that default changes later), **Enabled for this form**, or **Disabled for this form**. The last two lock this form to that value regardless of later changes to the global default. |
| **Send email alerts for this form** / **Send webhook alerts for this form** | Enabled by default. Each is its own toggle, independent of the other channel; disable one to suppress just that channel for this form while leaving the other (and every other form) unaffected. When a channel is disabled globally, its toggle still appears here but is disabled, since a form can never enable a channel the global setting has disabled; a notice explains why and links to the global setting. |
| **Override default email recipient(s)** / **Override default webhook URL** | Two independent toggles, each shown only when its channel's toggle above is enabled; enabling one requires and validates that channel's field the same way as the global settings (a single address or comma-separated addresses for email, a valid `https://` URL for webhook; same block-the-save-on-error behavior). Leaving a toggle disabled uses that channel's global default. If a channel has no global default configured (e.g. no Default Webhook URL), there's no override toggle for it here; the field is shown directly and is optional, since the form is the only source for that channel. Leave it blank and this form sends no alerts on that channel. |
| **Include submitted values for selected fields** | Off by default. When enabled, a per-field list controls exactly which fields' submitted values are included in alerts. **Submitted values may contain PII** and are transmitted in plain text to the email recipients and webhook destination; only select fields you are certain are safe. **Password and Credit Card fields never appear in this list** and cannot be included. Not shown while Privacy Mode is enabled. |
| **Include the visitor IP address** | Off by default. When enabled, the visitor's IP address is included in alert emails and webhook payloads. **The IP address is transmitted** in plain text to the email recipients and webhook destination. By default this is `$_SERVER['REMOTE_ADDR']`. On a site behind a reverse proxy or load balancer, that's the proxy's address, not the visitor's; use the [`gform_validationalerts_event`](#gform_validationalerts_event) filter to override `$event['ip']` with one resolved from a trusted proxy header (e.g. `X-Forwarded-For`, `CF-Connecting-IP`). Not shown while Privacy Mode is enabled. |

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
  "source_url": "https://example.com/contact/",
  "ip": "203.0.113.42",
  "failed_fields": [
    { "id": "3", "label": "Email", "message": "Please enter a valid email address." }
  ],
  "submitted_values": [
    { "id": "1", "label": "Name", "value": "…" }
  ]
}
```

`suppressed_since_last_alert` appears only when alerts were suppressed by rate-limit mode or the every-failure cap. `submitted_values` is always present; it's empty unless submitted values are enabled on the form settings, and then it lists only the opted-in fields that had a value. `source_url` is the page the form was submitted from; it appears only for a `form-submit` failure on a page of this site, never for `api-submit`. `ip` appears only when "Include the visitor IP address" is enabled on the form settings.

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
  "last_source_url": "https://example.com/contact/",
  "last_ip": "203.0.113.42",
  "fields": [
    { "id": "3", "label": "Email", "count": 9, "last_message": "Please enter a valid email address." }
  ]
}
```

`fields` is sorted by `count`, highest first. `overflow` appears only when this form's failures were dropped because its digest queue was full. Digests never include submitted values. `last_source_url` is the page the most recent failure in the digest period was submitted from; like `source_url`, it is left out when that failure has no source page. `last_ip` appears only when "Include the visitor IP address" is enabled on the form settings; it is the IP address from the most recent failure in the digest period, not a list of every failure's IP.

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
    { "id": 0, "label": "Sample Field", "message": "Example message. No real submission failed validation." }
  ],
  "test": true
}
```

The "Send Test Webhook" button on the settings page posts this synthetic payload, not a real validation failure: `form.id` is always `0`, and there's a `test: true` key not present on real alerts. Unlike a real single-failure payload, there's no `submitted_values` key at all (not even an empty array) and no `suppressed_since_last_alert`, since no throttling or submitted-values logic runs for a test send.

With [Privacy Mode](#privacy-mode) enabled, every payload, Send Test included, carries `"privacy_mode": true`. Each `failed_fields` entry is only `{ "id", "label" }`, with no `message` key, and each digest `fields` entry has no `last_message`. A real single alert's `submitted_values` is an empty array; Send Test and digest payloads have no `submitted_values` key, as without Privacy Mode. `ip` and `last_ip` are never present, and `source_url` and `last_source_url` have no query string or fragment. A webhook scheduled or waiting to retry when Privacy Mode is enabled is stripped the same way when it's delivered.

Every webhook request, Send Test included, also carries an `Idempotency-Key` header holding a UUID. It stays the same on every retry of one alert, and each alert gets a new one. A request can time out after the endpoint already accepted it, and then the retry delivers the same alert again. An endpoint that stores the keys it has seen can drop those repeats. In Zapier, use the Catch Raw Hook trigger to see headers. In Make, enable **Get request headers** in the Custom webhook's advanced settings.

Discord, Slack, ntfy, Google Chat, and Microsoft Teams each expect their own format. See [Formatting webhooks for chat and notification services](docs/webhook-formatting.md) for minimal and complex examples of each.

## Behavior notes

- Alerts fire on regular form submissions, AJAX submissions, and REST API submissions.
- All **webhook** alerts, in every frequency mode, are dispatched via WP-Cron, never synchronously during submission (see [Troubleshooting](#troubleshooting) below for retry/timing details).
- Webhooks are sent with `wp_safe_remote_post()`, so WordPress refuses URLs that resolve to a loopback or private-network address (for example `127.0.0.1`, `10.x`, `192.168.x`), and ports other than 80, 443 and 8080. This stops a form's webhook setting from being pointed at internal services. A refused URL is logged and not retried. To send to your own internal endpoint, allow it with the WordPress core filters `http_request_host_is_external` (host) and `http_allowed_safe_ports` (port), for example `add_filter( 'http_request_host_is_external', fn( $ok, $host ) => $ok || 'n8n.internal' === $host, 10, 2 );`.

### Privacy Mode

Privacy Mode (Forms → Settings → Validation Alerts) is for healthcare, finance, and other sites that must keep personal or sensitive information out of email and third-party services. It's applied after the [`gform_validationalerts_event`](#gform_validationalerts_event) filter, so a filter can't add visitor data back, and before an alert is throttled or queued, so a digest queue never stores it. A digest sent after Privacy Mode is enabled also strips failures queued before it was. Each alert email says Privacy Mode is enabled and lists what was left out, so a recipient doesn't mistake the missing details for a fault.

What's kept: the form title and ID, the page, the time, failure counts, field labels, the "Likely cause" hints (worked out from the form's own settings, such as No Duplicates on a field), and the page URL's path. What's left out: submitted values, the IP address, every validation message, and the URL's query string and fragment.

### Enabling and disabling alerts

Four separate controls decide whether an alert actually gets sent:

1. **Per-form "Enable Validation Alerts for this form"** (Form Settings → Validation Alerts tab): a 3-option radio, either **Use the global default**, **Enabled for this form**, or **Disabled for this form**. The "Use the global default" choice is the only one of the three that tracks #2 below; the other two lock this form to that value regardless of later changes to the global default. A form that's never had this settings page saved behaves the same as "Use the global default."
2. **Global "Validation Alerts by Default"** (plugin settings page): resolves #1 for any form set to "Use the global default" (including every form that's never had its own setting saved). Has no effect on a form explicitly set to "Enabled" or "Disabled" in #1.
3. **Global "Send email alerts" / "Send webhook alerts" channel toggles** (plugin settings page): these genuinely override everything below. `resolve_destinations()` resolves an empty destination for a channel whenever its global toggle is disabled, regardless of a form's own `enabled` setting or its per-form channel/override settings (#1 and #4). Disabling it silences every form's alerts on that channel, including forms explicitly set to "Enabled for this form" in #1; "Enabled for this form" only locks the per-form radio choice, it doesn't bypass the channel toggles. This is the quickest way to stop all alerts site-wide without deactivating the plugin.
4. **Per-form "Send email alerts for this form" / "Send webhook alerts for this form"** (Form Settings → Validation Alerts tab): a per-form ceiling *below* #3, not an override of it; it can only disable a channel for this one form, never enable it. When its global toggle (#3) is disabled, this per-form toggle is shown disabled and unavailable (its saved value is kept) rather than hidden, since the form can never raise what the global setting has lowered.

A form's own `enabled` setting (#1) and the channel toggles (#3) are independent: a form can be individually enabled while a channel is globally off (in which case nothing sends on that channel for any form), or a form can be individually disabled while channels are globally on (in which case that one form stays silent while others still alert as expected). #4 sits "inside" #3: it only ever narrows what #3 already allows through.

## Developer hooks

All strings use the `gravityformsvalidationalerts` text domain; the GFAddOn framework loads it automatically from `/languages`.

These filters can be used in the `functions.php` file of the active theme/child theme, a custom functions plugin, a custom add-on, or with a code snippets plugin.

### `gform_validationalerts_event`

#### Description

Modifies the event record: you can add or remove fields, or redact submitted values, before throttling decides whether or when to send an alert.

#### Usage

```php
add_filter( 'gform_validationalerts_event', 'your_function_name', 10, 3 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$event** | array | The event record being filtered: `form_id`, `form_title`, `page`, `context`, `time`, `source_url`, `ip`, `failed_fields`, `submitted_values`, `hints`. `hints` lists likely causes for the alert email (`no_duplicates` and `payment` with the field `label`, or `no_field` when validation failed with no field flagged); it isn't sent in the webhook payload. `ip` is `''` unless "Include the visitor IP address" is enabled on the form settings. `source_url` is `''` for API submissions and for any URL that isn't on this site. |
| **$form** | array | The current form. |
| **$context** | string | The submission context: `form-submit` or `api-submit`. |

#### Example

Redact a sensitive field's value before it's ever queued, throttled, or sent:

```php
add_filter( 'gform_validationalerts_event', function ( $event, $form, $context ) {
	foreach ( $event['submitted_values'] as &$value ) {
		if ( 'Password' === $value['label'] ) {
			$value['value'] = '••••••••';
		}
	}
	return $event;
}, 10, 3 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `class-gf-validationalerts.php`.

### `gform_validationalerts_skip_alert`

#### Description

Return `true` to suppress a specific alert entirely, before it's throttled or dispatched to any channel.

#### Usage

```php
add_filter( 'gform_validationalerts_skip_alert', 'your_function_name', 10, 3 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$skip** | bool | Whether to skip this alert. Default `false`. |
| **$event** | array | The event record. |
| **$form** | array | The current form. |

#### Example

Silence a high-traffic form's alerts overnight:

```php
add_filter( 'gform_validationalerts_skip_alert', function ( $skip, $event, $form ) {
	if ( 42 === (int) $form['id'] ) {
		$hour = (int) current_time( 'G' );
		return ( $hour >= 0 && $hour < 6 ) ? true : $skip;
	}
	return $skip;
}, 10, 3 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `class-gf-validationalerts.php`.

### `gform_validationalerts_email_subject`

#### Description

Customizes the alert email's subject line.

#### Usage

```php
add_filter( 'gform_validationalerts_email_subject', 'your_function_name', 10, 2 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$subject** | string | The email subject. When the alert has a likely cause (No Duplicates, a payment field, no field flagged, or a field that failed every time), a short tag follows the usual subject after " - ", for example `[Site] Validation failure: Contact (form #5) - "No Duplicates" on Membership Level`. |
| **$alert** | array | The alert context: `type` (`single` or `digest`) plus the event data. |

#### Example

```php
add_filter( 'gform_validationalerts_email_subject', function ( $subject, $alert ) {
	return '[Example Site] ' . $subject;
}, 10, 2 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-alert-dispatcher.php`.

### `gform_validationalerts_email_body`

#### Description

Customizes the alert email's HTML body.

#### Usage

```php
add_filter( 'gform_validationalerts_email_body', 'your_function_name', 10, 2 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$body** | string | The HTML email body. |
| **$alert** | array | The alert context: `type` (`single` or `digest`) plus the event data. |

#### Example

```php
add_filter( 'gform_validationalerts_email_body', function ( $body, $alert ) {
	return $body . '<p style="font-size:12px;color:#666;">Sent by Validation Alerts.</p>';
}, 10, 2 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-alert-dispatcher.php`.

### `gform_validationalerts_email_from`

#### Description

Sets the From email address for alert emails specifically. Left unfiltered (the default, an empty string), alert emails carry no From header at all and use whatever `wp_mail()` defaults to: WordPress core's own default (`wordpress@{site domain}`) or whatever an SMTP plugin overrides that to for all mail on the site.

#### Usage

```php
add_filter( 'gform_validationalerts_email_from', 'your_function_name', 10, 2 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$from_email** | string | The From email address. Empty string by default. |
| **$alert** | array | The alert context: `type` (`single` or `digest`) plus the event data. |

#### Example

```php
add_filter( 'gform_validationalerts_email_from', function ( $from_email, $alert ) {
	return 'alerts@example.com';
}, 10, 2 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-alert-dispatcher.php`.

### `gform_validationalerts_email_from_name`

#### Description

Sets the From display name for alert emails. Only takes effect when a From email address is also set, via `gform_validationalerts_email_from` above.

#### Usage

```php
add_filter( 'gform_validationalerts_email_from_name', 'your_function_name', 10, 2 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$from_name** | string | The From display name. Empty string by default. |
| **$alert** | array | The alert context: `type` (`single` or `digest`) plus the event data. |

#### Example

```php
add_filter( 'gform_validationalerts_email_from_name', function ( $from_name, $alert ) {
	return 'Validation Alerts';
}, 10, 2 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-alert-dispatcher.php`.

### `gform_validationalerts_email_template_vars`

#### Description

Adjusts the data handed to the alert email template before it renders: the content-customization path for the bundled "Modern" template, or any custom template loaded via `gform_validationalerts_email_template_path`.

#### Usage

```php
add_filter( 'gform_validationalerts_email_template_vars', 'your_function_name', 10, 2 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$vars** | array | The data to be handed to the template: `heading`, `intro_html`/`intro_text`, `meta`, `failed_fields` or `fields`, `submitted_values`, `likely_causes`, `labels`, `colors`, `source_url`, `ip`, `context`, and more depending on `single` vs. `digest`. |
| **$alert** | array | The alert context: `type` (`single` or `digest`) plus the event data. |

#### Example

Add a custom prefix to the heading shown at the top of the email:

```php
add_filter( 'gform_validationalerts_email_template_vars', function ( $vars, $alert ) {
	$vars['heading'] = '[URGENT] ' . $vars['heading'];
	return $vars;
}, 10, 2 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-alert-dispatcher.php`.

### `gform_validationalerts_email_rendered_body`

#### Description

Overrides the fully rendered alert email HTML outright, after the template file has already run. Distinct from `gform_validationalerts_email_body` above, which fires later in `Alert_Dispatcher::send_email()` and can also affect the subject. This filter is scoped to the renderer's own output, before that.

#### Usage

```php
add_filter( 'gform_validationalerts_email_rendered_body', 'your_function_name', 10, 4 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$html** | string | The rendered HTML body. |
| **$template_name** | string | `single` or `digest`. |
| **$vars** | array | The data handed to the template. |
| **$alert** | array | The alert context: `type` (`single` or `digest`) plus the event data. |

#### Example

Replace the digest email body entirely with a minimal custom one:

```php
add_filter( 'gform_validationalerts_email_rendered_body', function ( $html, $template_name, $vars, $alert ) {
	if ( 'digest' !== $template_name ) {
		return $html;
	}
	return '<p>' . count( $alert['events'] ) . ' failures. See the Gravity Forms entries list for details.</p>';
}, 10, 4 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-email-renderer.php`.

### `gform_validationalerts_email_template_path`

#### Description

Returns an absolute path to a custom alert email template file, bypassing the active theme's override and the bundled "Modern" template entirely. The returned path is validated to resolve inside `wp-content` before use; an invalid path, or one outside `wp-content`, is ignored and resolution falls back to the theme/bundled chain instead of being included as-is.

#### Usage

```php
add_filter( 'gform_validationalerts_email_template_path', 'your_function_name', 10, 3 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$path** | string | Empty by default. |
| **$template_name** | string | `single` or `digest`. |
| **$vars** | array | The data that will be handed to the template. |

#### Example

Load a custom template from a plugin's own `templates/` directory instead of a theme override:

```php
add_filter( 'gform_validationalerts_email_template_path', function ( $path, $template_name, $vars ) {
	return WP_PLUGIN_DIR . '/my-plugin/gfva-templates/' . $template_name . '.php';
}, 10, 3 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-email-renderer.php`.

### `gform_validationalerts_email_colors`

#### Description

Overrides the color palette used by the bundled "Modern" email template. The defaults match Gravity Forms' own Orbital theme tokens. Returned values are sanitized to valid hex colors before use (they're echoed into inline `style=""` attributes); an invalid value for any key falls back to that key's default instead of being used as-is.

#### Usage

```php
add_filter( 'gform_validationalerts_email_colors', 'your_function_name', 10, 2 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$colors** | array | The color palette: `primary`, `primary_contrast`, `secondary`, `secondary_contrast`, `danger`, `danger_contrast`, `success`, `success_contrast`, `text`, `text_heading`, `border`, `background`. |
| **$alert** | array | The alert context: `type` (`single` or `digest`) plus the event data. |

#### Example

Match the email's accent color to a brand color instead of Gravity Forms' default blue:

```php
add_filter( 'gform_validationalerts_email_colors', function ( $colors, $alert ) {
	$colors['primary'] = '#1a7f37';
	return $colors;
}, 10, 2 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-alert-dispatcher.php`.

### `gform_validationalerts_email_text_body`

#### Description

Overrides the plain-text alternative part of the alert email (set as the PHPMailer `AltBody`), which exists so the message is sent as genuine `multipart/alternative` rather than HTML-only. The latter trips SpamAssassin's `MIME_HTML_ONLY` rule and leaves plain-text mail clients with nothing to render.

#### Usage

```php
add_filter( 'gform_validationalerts_email_text_body', 'your_function_name', 10, 4 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$text** | string | The plain-text body. |
| **$template_name** | string | `single` or `digest`. |
| **$vars** | array | The data used to build the text body. |
| **$alert** | array | The alert context: `type` (`single` or `digest`) plus the event data. |

#### Example

Append a plain-text footer line:

```php
add_filter( 'gform_validationalerts_email_text_body', function ( $text, $template_name, $vars, $alert ) {
	return $text . "\n\n--\nSent by Validation Alerts.";
}, 10, 4 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-email-renderer.php`.

### `gform_validationalerts_webhook_payload`

#### Description

Customizes the JSON payload before it's sent, e.g., reshaping it for Discord, Slack, Google Chat, or Microsoft Teams, which all reject the plugin's default payload shape. See [Formatting webhooks for chat and notification services](docs/webhook-formatting.md) for the full set of examples per service.

#### Usage

```php
add_filter( 'gform_validationalerts_webhook_payload', 'your_function_name', 10, 3 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$payload** | array | The alert payload (see [Webhook payload](#webhook-payload)). |
| **$url** | string | The webhook URL. |
| **$alert** | array | The alert context: `type` (`single` or `digest`) plus the event data. |

#### Example

Reshape the payload for a Discord webhook, which otherwise rejects it with a `400`:

```php
add_filter( 'gform_validationalerts_webhook_payload', function ( $payload, $url, $alert ) {
	if ( false === strpos( $url, 'discord.com/api/webhooks/' ) ) {
		return $payload;
	}

	$title = $payload['form']['title'] . ' (#' . $payload['form']['id'] . ')';

	if ( 'validation_digest' === $payload['event'] ) {
		return array( 'content' => sprintf( '**Validation digest: %s** — %d failures', $title, $payload['total_failures'] ) );
	}

	$lines = array( '**Validation failure: ' . $title . '**' );
	foreach ( $payload['failed_fields'] as $field ) {
		$lines[] = '- ' . $field['label'] . ': ' . $field['message'];
	}

	return array( 'content' => mb_substr( implode( "\n", $lines ), 0, 2000 ) ); // Discord's content limit.
}, 10, 3 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-alert-dispatcher.php`.

### `gform_validationalerts_webhook_args`

#### Description

Customizes the `wp_safe_remote_post()` arguments used to send the webhook: auth headers, timeout, or a non-JSON body such as ntfy's. See [Formatting webhooks for chat and notification services](docs/webhook-formatting.md) for the full set of examples per service.

#### Usage

```php
add_filter( 'gform_validationalerts_webhook_args', 'your_function_name', 10, 3 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$args** | array | The `wp_safe_remote_post()` arguments. |
| **$url** | string | The webhook URL. |
| **$payload** | array | The alert payload (already JSON-encoded into the body unless changed here). |

#### Example

Post to ntfy, which takes the message as a plain-text body with options in headers:

```php
add_filter( 'gform_validationalerts_webhook_args', function ( $args, $url, $payload ) {
	if ( false === strpos( $url, 'ntfy.sh/' ) ) {
		return $args;
	}

	if ( 'validation_digest' === $payload['event'] ) {
		$args['body'] = sprintf( '%s: %d failures', $payload['form']['title'], $payload['total_failures'] );
	} else {
		$args['body'] = $payload['form']['title'] . ': ' . implode( '; ', array_column( $payload['failed_fields'], 'label' ) );
	}

	$args['headers'] = array(
		'Content-Type' => 'text/plain',
		'Title'        => 'Validation alert',
	);

	return $args;
}, 10, 3 );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `includes/class-alert-dispatcher.php`.

### `gform_validationalerts_after_alert`

#### Description

Fires after each dispatch attempt: chain to Slack, logging services, etc. Since email and webhook channels are throttled independently, this fires once per channel dispatch rather than once per event; `$destinations` on each call contains only the channel that was actually sent. For webhook destinations, this fires from a WP-Cron callback, not during the original request: See [Troubleshooting](#troubleshooting) below.

#### Usage

```php
add_action( 'gform_validationalerts_after_alert', 'your_function_name', 10, 2 );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$alert** | array | The alert context: `type` (`single` or `digest`) plus the event data. |
| **$destinations** | array | The resolved alert destinations actually sent to this call: `email_to` or `webhook_url`, never both. |

#### Example

```php
add_action( 'gform_validationalerts_after_alert', function ( $alert, $destinations ) {
	if ( empty( $destinations['webhook_url'] ) ) {
		return;
	}
	gf_validationalerts()->log_debug( __FUNCTION__ . '(): webhook dispatched to ' . $destinations['webhook_url'] );
}, 10, 2 );
```

#### Since

This action was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This action is located in `includes/class-alert-dispatcher.php`.

### `gform_validationalerts_email_rate_limit_cooldown_choices`

#### Description

Adds or replaces the choices in the Cooldown dropdown on the global Email Alert Frequency settings (shown when **Throttle Mode** is set to **Rate Limit**).

#### Usage

```php
add_filter( 'gform_validationalerts_email_rate_limit_cooldown_choices', 'your_function_name' );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$choices** | array | Array of settings-field choices (`label`, `value`); `value` is a cooldown length in seconds. Defaults to 1/5/15/30 minutes and 1 hour. |

#### Example

Add a 2-hour cooldown option:

```php
add_filter( 'gform_validationalerts_email_rate_limit_cooldown_choices', function ( $choices ) {
	$choices[] = array(
		'label' => '2 hours',
		'value' => '7200',
	);
	return $choices;
} );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `class-gf-validationalerts.php`.

### `gform_validationalerts_email_digest_interval_choices`

#### Description

Adds or replaces the choices in the Digest Interval dropdown on the global Email Alert Frequency settings (shown when **Throttle Mode** is set to **Digest**).

#### Usage

```php
add_filter( 'gform_validationalerts_email_digest_interval_choices', 'your_function_name' );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$choices** | array | Array of settings-field choices (`label`, `value`); `value` must be a valid WP-Cron schedule name (a WP core schedule, this plugin's own `gfva_fifteen_minutes`, or one registered via a `cron_schedules` filter). Defaults to every 15 minutes, hourly, twice daily, and daily. |

#### Example

```php
add_filter( 'gform_validationalerts_email_digest_interval_choices', function ( $choices ) {
	$choices[] = array(
		'label' => 'Weekly',
		'value' => 'weekly',
	);
	return $choices;
} );
```

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `class-gf-validationalerts.php`.

### `gform_validationalerts_webhook_rate_limit_cooldown_choices`

#### Description

Same as `gform_validationalerts_email_rate_limit_cooldown_choices` above, but for the Cooldown dropdown on the global Webhook Alert Frequency settings.

#### Usage

```php
add_filter( 'gform_validationalerts_webhook_rate_limit_cooldown_choices', 'your_function_name' );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$choices** | array | Array of settings-field choices (`label`, `value`); `value` is a cooldown length in seconds. Defaults to 1/5/15/30 minutes and 1 hour. |

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `class-gf-validationalerts.php`.

### `gform_validationalerts_webhook_digest_interval_choices`

#### Description

Same as `gform_validationalerts_email_digest_interval_choices` above, but for the Digest Interval dropdown on the global Webhook Alert Frequency settings.

#### Usage

```php
add_filter( 'gform_validationalerts_webhook_digest_interval_choices', 'your_function_name' );
```

#### Parameters

| Parameter | Type | Description |
|---|---|---|
| **$choices** | array | Array of settings-field choices (`label`, `value`); `value` must be a valid WP-Cron schedule name (a WP core schedule, this plugin's own `gfva_fifteen_minutes`, or one registered via a `cron_schedules` filter). Defaults to every 15 minutes, hourly, twice daily, and daily. |

#### Since

This filter was added in Validation Alerts version 0.1.0-alpha.1.

#### Source Code

This filter is located in `class-gf-validationalerts.php`.

## Known limitations

- Since email and webhook channels are throttled independently, `gform_validationalerts_after_alert` fires once per channel dispatch rather than once per event; `$destinations` on each call contains only the channel that was actually sent (`email_to` or `webhook_url`, not both).
- The listener runs on `gform_validation` at priority 999 and returns the result unchanged (read-only), so it cannot interfere with other plugins' validation. However, a filter hooked even later (e.g., `PHP_INT_MAX`) could change `is_valid` after the alert decision is made.

## Troubleshooting

Alert activity, including the specific reason an alert was skipped, is written to the Gravity Forms log (**Forms → Settings → Logging → Validation Alerts**). Check there first for any of the symptoms below.

### No alerts are sent at all

Confirm, in order:

- This form's **Enable Validation Alerts for this form** radio (Form Settings → Validation Alerts) is set to "Enabled" or "Use the global default" while the global **Enable Validation Alerts by default** is on. See [Enabling and disabling alerts](#enabling-and-disabling-alerts) for exactly how these interact.
- **Send email alerts**, **Send webhook alerts**, or both are enabled globally (Forms → Settings → Validation Alerts). These channel toggles override everything else; if a channel is disabled globally, nothing sends on it for any form.
- This form's own **Send email alerts for this form** / **Send webhook alerts for this form** toggle (Form Settings → Validation Alerts) is on for the channel you expect.
- A destination is configured: either a global default (**Default Email Recipient(s)** / **Default Webhook URL**) or this form's override.
- The Gravity Forms log for Validation Alerts: `maybe_alert()` logs the specific reason an alert was skipped (e.g., no destinations configured, a webhook enabled but with no URL, etc.).

### A submission clearly failed, but no alert arrived

- **Client-side-only validation never reaches this add-on.** It only runs on the server-side `gform_validation` filter; if a submission is blocked in the browser and never sent to the server, there's nothing to hook into. This includes HTML5 `required`/`pattern` failures, Gravity Forms' own front-end validation, and the Stripe, PayPal Checkout, and Square add-ons' card fields (a missing or invalid card number, expiration date, security code, or ZIP is caught by the processor's embedded element before the form ever submits).
- The REST validation-only endpoint (`/gf/v2/forms/[FORM_ID]/submissions/validation`, or `/submissions?_validate_only=1`) never triggers alerts, since it never saves an entry.
- Two other cases are skipped on purpose, not bugs: an `api-validate` context submission (a validation-only probe that doesn't save an entry), and revalidating an entry while editing it in wp-admin.

### Spam was blocked, but no alert arrived

Spam-check rejections that mark an entry as spam **without failing validation** (Advanced Honeypot, Akismet, Submission Speed Check, Zero Spam) do not trigger alerts by design. Only a genuine field validation failure does. Anti-spam solutions that are configured to return a validation error will trigger an alert.

### Webhook alerts are delayed, or never arrive

- All webhook deliveries, in every frequency mode, go through WP-Cron, never synchronously during the original request. Immediate and rate-limit mode schedule a one-off cron event at the moment of failure (typically a sub-minute delay); digest mode was already cron-driven for its periodic send. If real cron isn't being triggered on your host (e.g., very low-traffic sites, or `DISABLE_WP_CRON` without a replacement cron job that hits `wp-cron.php`), delivery can be delayed well beyond that.
- A transient failure (a `5xx` response, or a network/timeout error) is retried up to 3 more times (4 attempts total), with backoff at 1, 5, then 15 minutes. A `429` response is retried using the endpoint's own `Retry-After` header when present, up to one hour. Any other `4xx` (including `404` "Not Found" for a missing endpoint) is treated as permanent and isn't retried.
- A retry after a timeout can deliver an alert the endpoint already received. Every attempt at one alert sends the same `Idempotency-Key` header (see [Webhook payload](#webhook-payload)), so the endpoint can drop the repeat.
- `gform_validationalerts_after_alert` for a webhook fires once overall: after success, after a permanent failure, or after retries are exhausted; never after an in-progress retry.

### A webhook POST fails, or the destination rejects it (e.g., Discord returns 400)

If the webhook URL matches a known chat/notification service (Discord, Slack, ntfy, Google Chat, Microsoft Teams), the settings page and the form's Validation Alerts tab already show a notice naming the filter needed to reshape the payload. See [Formatting webhooks for chat and notification services](docs/webhook-formatting.md). These services reject the plugin's default JSON payload shape outright unless `gform_validationalerts_webhook_payload` / `gform_validationalerts_webhook_args` reshapes it first. A failed **Send Test Webhook** also lists the reshaping filters in its error message, for any endpoint, since the log records only the endpoint's response, not the payload that was sent.

### Send Test succeeds, but a real alert doesn't send (or the reverse)

**Send Test ignores every enable/channel toggle.** It only checks your capability and the value currently typed into the field, not this form's `enabled` setting or the per-form or global channel toggles. A test can succeed while this form's real alerts are fully disabled. To test the real path, trigger an actual failed submission (or temporarily enable the relevant toggle again) instead of relying on Send Test alone.

### A digest alert is missing recent failures, arrives late, or never arrives

- Digest delivery depends on WP-Cron, same as above. On low-traffic sites without a real cron trigger, digests can arrive late.
- The digest queue holds up to 100 events per form between sends; further failures beyond that are counted and reported as `overflow` in that form's next digest (only shown when greater than 0) rather than silently dropped without a trace.

### An alert is missing the field that actually failed

If another plugin fails the submission via the `gform_validation` filter without flagging a specific field, the alert is sent with an empty `failed_fields` list. There's no field-level detail for Validation Alerts to report in that case.

### I get one alert per page on a multi-page form

This is by design: multi-page forms alert on every failed page submission, not just the final one. Use [Email Alert Frequency / Webhook Alert Frequency](#plugin-settings-global-defaults) (rate limit or digest mode) to control volume on busy forms.

## Documentation

This section is a short usage guide for enabling alerts and configuring where they go. Requirements, known limitations, and troubleshooting are covered above.

### Enable alerts

1. Install and activate the **Gravity Forms Validation Alerts Add-On**.
2. Open **Forms → Settings → Validation Alerts**.
3. Enable **Send email alerts**, **Send webhook alerts**, or both.
4. Leave **Enable Validation Alerts by default** enabled (the default) so every form alerts unless you disable it individually, or disable it here and enable alerts only on specific forms instead.

### Set up email alerts

1. On **Forms → Settings → Validation Alerts**, enable **Send email alerts**.
2. Enter one or more addresses in **Default Email Recipient(s)**, separated by commas. This defaults to the site admin email.
3. Alert emails use your site's outgoing mail settings for the From address and name, just like any other email WordPress sends.

### Set up webhook alerts

1. On **Forms → Settings → Validation Alerts**, enable **Send webhook alerts**.
2. Enter a **Default Webhook URL** beginning with `https://`. Leave it blank if you'd rather set a URL per form instead. Forms without their own URL will not send any webhook alerts.
3. Each alert posts a JSON payload describing the form, the page, and which fields failed (see [Webhook payload](#webhook-payload) above for the exact shape, and [docs/webhook-formatting.md](docs/webhook-formatting.md) for Discord, Slack, Google Chat, Teams, and ntfy examples).

### Override per form

1. Open a specific form's **Settings → Validation Alerts** tab.
2. Use **Enable Validation Alerts for this form** and choose **Enabled for this form** or **Disabled for this form** to lock this form to that value regardless of the global default, or leave it set to **Use the global default**.
3. Use **Send email alerts for this form** / **Send webhook alerts for this form** to suppress just one channel for this form while leaving the other (and every other form) unaffected. Each is enabled by default and only ever narrows what's allowed globally; it can't enable a channel that's disabled in the global settings.
4. Enable **Override default email recipient(s)** or **Override default webhook URL** to send this form's alerts somewhere different from the global destination.

### Choose how often alerts fire

1. On **Forms → Settings → Validation Alerts**, set **Email Alert Frequency** and **Webhook Alert Frequency** independently. For example, one channel can fire on every failure while the other is digested.
2. Frequency:
   - **Every failure** sends one alert per failed submission.
   - **Rate limit** (the default) sends one alert immediately, then suppresses repeats per form during a cooldown you choose.
   - **Digest** queues failures and sends a periodic per-form summary instead.

### Enable Privacy Mode (optional)

1. Go to **Forms → Settings → Validation Alerts** and enable **Enable Privacy Mode**.
2. Click **Save Settings**. Privacy Mode takes effect only after you save.
3. Alerts now leave out submitted values, IP addresses, validation messages, and URL query strings, for every form. They still name the form, the fields that failed, and the likely cause.

### Include submitted values (optional)

This setting isn't available while Privacy Mode is enabled.

1. Open a form's **Settings → Validation Alerts** tab and enable **Include submitted values for selected fields**.
2. Check which specific fields should be included when that form's validation fails.
3. **Submitted values may contain personal information.** They're sent in plain text to the email recipients and webhook destination. Select only fields you're sure are safe to send and store.

### Send a test alert

1. On either **Forms → Settings → Validation Alerts** (global) or a form's own **Settings → Validation Alerts** tab (per-form override), use the **Send Test Email** or **Send Test Webhook** button next to the destination you've entered.
2. The test runs immediately (not throttled, queued, or retried), and reports success or failure right on the page, with a link to the Validation Alerts log if something goes wrong.

### After a submission fails validation

1. A real visitor's failed submission triggers an alert using whatever destinations and frequency settings apply to that form.
2. The alert names the form, the page the failure occurred on, which fields failed and why, and any submitted values you opted into. With Privacy Mode enabled, it names the fields that failed but leaves out the validation messages, submitted values, and the IP address.
3. No entry or form data changes are made by this add-on; it only observes the failure and sends the alert.

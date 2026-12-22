# Labs site copy (draft)

Hand-authored content for the `labs.gravity.com` product page — not pulled from
`README.md`. The README's own `## Labs listing` and `## Documentation`
sections serve different, narrower purposes (the site card blurb and the
verbatim end-user usage guide, respectively); this file is the longer
marketing-style Overview / Key Benefits / How It Works trio that sits above
the Documentation section on the live page.

## Overview

Gravity Forms only records a submission once it passes validation — a visitor who gets stuck on a required field, a mismatched format, or a confusing instruction simply leaves, and Gravity Forms saves no entry and sends no notification. The Gravity Forms Validation Alerts Add-On closes that gap by sending you an email or webhook alert the moment a real submission fails validation, naming the form, the page, and exactly which fields failed and why.

Use it to catch the failures that cost you leads, signups, or applications without your knowing: a required field visitors keep skipping, a date or phone format they keep getting wrong, a multi-page form where people stall on the "Next" click and never return, or a third-party field (like reCAPTCHA) blocking submissions you'd otherwise never see. It can also warn you of a card testing (carding) attack, where stolen card numbers are run through your payment form by bots: each declined card fails validation, so a sudden spike of failures on a payment form stands out right away.

Alerts can go to email, a webhook endpoint (Discord, Slack, Zapier, or your own service), or both — set globally for every form or overridden per form — and you control how often they fire: every failure, rate-limited to avoid noise, or a periodic digest.

Since it only observes failures through Gravity Forms' own validation filter, it never changes what a visitor sees or how your forms behave — it simply tells you what Gravity Forms would otherwise keep silent.

## Key Benefits

* See validation failures that never become entries
* Get an alert by email, webhook, or both, the moment a real submission fails
* Know exactly which fields failed and why, not just that something went wrong
* Catch required fields visitors keep skipping and formats they keep getting wrong
* Spot multi-page forms where people stall on a "Next" click and never come back
* Surface third-party field failures (like reCAPTCHA) blocking submissions you'd otherwise never see
* Spot card testing (carding) attacks early from a spike of declined cards on a payment form
* Set a default destination for every form, or override email/webhook per form
* Choose how often alerts fire: every failure, rate-limited, or a periodic digest
* Reshape webhook alerts for Discord, Slack, Google Chat, Microsoft Teams, ntfy, or your own service
* Optionally include the values visitors already entered, field by field, with a clear PII warning
* Enable Privacy Mode to keep submitted values, IP addresses, and validation messages out of every alert
* Send a test alert before relying on a destination for a real failure
* Customize alert content and destinations per form with developer filters
* Never changes form behavior or what visitors see — it only observes and reports

## How It Works

Enable **Send email alerts**, **Send webhook alerts**, or both under **Forms → Settings → Validation Alerts**, and set a default recipient or URL. Every form uses these defaults unless you override them on that form's own Validation Alerts settings tab.

When a real visitor fails validation on a form — not a test, not an admin editing an entry — the add-on:

1. Checks whether alerts are enabled for that form and which destinations apply.
2. Builds an event describing the form, the page the failure happened on, and every field that failed along with its validation message.
3. Applies the frequency setting for each channel: sends immediately, suppresses repeats during a cooldown, or queues the failure for a periodic digest.
4. Sends the email inline, and schedules the webhook POST off the request thread so a slow endpoint never delays the visitor.
5. Retries a webhook delivery automatically on a temporary failure, with backoff, before giving up.
6. Records that the alert was sent, or why it wasn't, for troubleshooting.

Because alerts only fire on genuine server-side validation failures, a bot probing your form, a REST API validation check, or you editing an entry in wp-admin never triggers one — only a real visitor hitting a real wall does.

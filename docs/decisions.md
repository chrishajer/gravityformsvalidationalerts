# Design Decisions

Notable design calls and why, so they don't get re-proposed without the
reasoning behind rejecting (or revisiting) them.

## Rejected: multiple webhook URLs

Not adding support for multiple webhook URLs per form (like Gravity SMTP's
repeater UI on SMTP > Settings > Alerts: Add/Test/Delete/drag-to-reorder rows).

Reason: `post_webhook()` in `Alert_Dispatcher` is a single blocking
`wp_remote_post()` call (3s timeout), and GSMTP's multi-webhook dispatch
(`Alerts_Handler::send_slack_alerts()`) sends to each row sequentially in a
`foreach` loop. Applied here, each additional webhook URL would stack another
blocking timeout onto the same request that's rendering the visitor's
validation errors — turning the current worst case (~5s: 2s `GET_LOCK` +
3s webhook) into `5s + 3s` per extra URL, with no ceiling.

That stacking is the opposite of the intended mitigation for slow email/SMTP
delivery: routing alerts through a single bounded webhook call (e.g. to
Zapier, which then handles SMTP on its own infrastructure) specifically to
keep the visitor-facing delay capped. Multiple sequential webhook URLs
reopens that same unbounded-delay problem one webhook at a time.

If this is revisited: either restrict multi-destination fan-out to digest
mode only (already backgrounded via WP-Cron, so it doesn't touch the
visitor's request), or fire extra URLs with `'blocking' => false` and accept
losing per-destination delivery-status logging.

**Simpler alternative that avoids building this at all:** point the single
webhook URL at a "Catch Webhook" step in Zapier, Make, Pipedream, or n8n.
The plugin still makes exactly one bounded call (same 3s timeout); the
automation platform acknowledges receipt immediately and fans out to as many
downstream destinations as needed on its own infrastructure, off the
visitor's request entirely. Trade-off: the plugin's delivery logging only
reflects whether that one call was accepted, not whether each downstream
destination actually received it — that visibility has to come from the
automation platform's own task/run history instead.

## Accepted: alerts go out unlocked when the throttle lock fails

`Throttle::locked_update()` takes a MySQL `GET_LOCK` (2s timeout) around each
read-modify-write of throttle state. If the lock can't be taken, it logs an
error and proceeds without it, rather than suppressing the alert.

Reason: `GET_LOCK` is unsupported on some backends (SQLite, some managed or
proxied MySQL), where failing closed would mean no alerts at all. The lock is
held only for the option read and write, never for sending, so a timeout
under normal load is unlikely. The cost of proceeding is a race between
overlapping submissions: occasionally an extra alert past a cooldown or cap.
That is cheaper than a lost alert.

Raised by a CodeRabbit Deep Scan (CWE-362, low) on 2026-12-20 and dismissed
as accepted risk. If revisited: `GET_LOCK` returns `0` on timeout and `NULL`
on error, so suppressing only on `0` (contention) while proceeding on `NULL`
(unsupported) would keep alerts working on those backends.

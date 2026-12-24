# Review guide

What counts as a real problem in this add-on, in order of weight:

1. **A form submission is affected.** `maybe_alert` runs on `gform_validation` at priority 999 and must return the validation result unchanged. Any fatal, exception, slow network call, or change to `$validation_result` in that path is a bug.
2. **A secret leaks.** Webhook URLs, auth headers, API keys, and submitted field values must not reach `log_debug()`, error messages, or the alert itself beyond what the settings allow.
3. **Alerts are lost, duplicated, or flood.** Throttle caps, cooldowns, digest queues, the scheduled webhook job claim, and the Idempotency-Key must hold under concurrent cron runs and retries.
4. **Missing permission checks.** Every AJAX handler (`wp_ajax_gfva_send_test`) and settings save checks the capability and nonce.
5. **Output is not escaped** in the email templates under `includes/templates/` and in admin output.
6. **PHP 7.4 incompatibility** that `php -l` misses (functions or behavior added after 7.4), and Gravity Forms 2.9 compatibility.
7. **A runtime file is missing from `bin/dist-manifest.txt`**, so it would not ship.

Rules for findings:

- Cite the file and line for each finding, and say what input or state triggers it.
- Skip what CI already checks (`php -l` syntax errors) and pure formatting.
- Report at most five nits, after the real findings.

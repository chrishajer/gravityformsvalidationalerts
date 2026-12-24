# AGENTS.md - Gravity Forms Validation Alerts Add-On

## Project Overview

This is a **Gravity Forms General Add-On** that extends `GFAddOn`.

- **Slug:** `gravityformsvalidationalerts`
- **Text Domain:** `gravityformsvalidationalerts`
- **Minimum Gravity Forms Version:** `2.9`
- **Main Class:** `Gravity_Forms\Gravity_Forms_Validation_Alerts\GF_Validation_Alerts`
- **Helper Function:** `gf_validationalerts()`

## Architecture

- `validationalerts.php` is the WordPress plugin entry file.
- `class-gf-validationalerts.php` contains the namespaced main add-on class.
- The bootstrap class is global and registers the namespaced add-on with `GFAddOn`.
- The helper function is global and returns the singleton instance.
- `includes/class-alert-dispatcher.php` sends alerts by email and webhook.
- `includes/class-throttle.php` limits how often alerts are sent, per channel.
- `includes/class-email-renderer.php` renders the alert email from `includes/templates/modern/`, with theme and filter overrides.

## Coding Standards

- Use tabs for PHP indentation.
- Use WordPress escaping and i18n helpers.
- Use the `gravityformsvalidationalerts` text domain.
- Reference global Gravity Forms and WordPress classes with a leading slash unless imported.
- Do not add runtime Composer dependencies without explicit approval.
- Do not log secrets.

## Verification

One-time setup (fresh clone, or after `tmp/` is cleared):

```bash
composer install
composer install-tests
```

After every edit:

```bash
git ls-files '*.php' ':!tests/' | xargs -n1 php -l
composer phpunit
composer phpcs
```

PHPUnit uses Composer-installed Gravity Forms and SQLite from
`tmp/wordpress/wp-content/plugins/`, so local tests do not require a MySQL
database when using the default `composer install-tests` script.

## Deploying / packaging

`bin/dist-manifest.txt` is the single source of truth for what ships to a live
site or a distribution zip — every other file in the repo (composer/npm
configs, phpcs/phpstan/phpunit configs, `AGENTS.md`, `REVIEW.md`,
`docs/TODO.md`, internal `docs/` notes, `vendor/`, `node_modules/`, etc.)
is dev-only and must never
reach a site or a zip. Never rsync the repo root directly to a destination;
always go through these scripts, which both stage from the same manifest so
they can't drift apart:

```bash
bin/deploy.sh <local|ch|fairwind|gsmtp|rb|all>   # rsync to a site (or all)
bin/build-zip.sh                                  # build a distributable zip
```

Adding a new dev-only file to the repo is safe by default — it ships
nowhere until it's deliberately added to `bin/dist-manifest.txt`. Adding a new
file the plugin actually needs at runtime requires adding it to the
manifest, or it silently won't ship.

A Hal build (`build gravityformsvalidationalerts` in Slack) does not use
the manifest. `@gravityforms/gulp-tasks` zips every tracked file except
its own exclusion list (`src/defaults/config/gulp/package.js`), which
skips `bin/`, `docs/`, `tests/`, `README.md`, `AGENTS.md`, `CLAUDE.md`,
and the usual configs. Keep new dev-only notes and scripts under `docs/`
or `bin/`, not at the repo root, or a Hal zip will include them.

## Translations

`languages/gravityformsvalidationalerts.pot` is checked into the repo (the
rest of `/languages/` is gitignored). It is a snapshot, not auto-generated on
build, so it goes stale the moment a translatable string is added, changed,
or removed. Whenever a commit touches any `__()` / `_e()` / `esc_html__()` /
`esc_html_e()` / `_n()` call (or adds/removes one), regenerate and commit it
as part of that same commit:

```bash
composer makepot
```

Requires WP-CLI (`wp`) on `PATH`; the command only parses source files, it
does not need a WordPress install or database.

---

<!-- scaffold-metadata -->
- **Scaffold Type:** General
- **Generated With:** Gravity Forms Add-On Starter v0.1.0
- **Generated On:** 2026-07-08

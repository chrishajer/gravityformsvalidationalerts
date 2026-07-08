# AGENTS.md - Gravity Forms Validation Alerts Add-On

## Project Overview

This is a **Gravity Forms General Add-On** that extends `GFAddOn`.

- **Slug:** `gravityformsvalidationalerts`
- **Text Domain:** `gravityformsvalidationalerts`
- **Minimum Gravity Forms Version:** `2.9.24`
- **Main Class:** `Gravity_Forms\Gravity_Forms_Validation_Alerts\GF_Validation_Alerts`
- **Helper Function:** `gf_validationalerts()`

## Architecture

- `validationalerts.php` is the WordPress plugin entry file.
- `class-gf-validationalerts.php` contains the namespaced main add-on class.
- The bootstrap class is global and registers the namespaced add-on with `GFAddOn`.
- The helper function is global and returns the singleton instance.

## Coding Standards

- Use tabs for PHP indentation.
- Use WordPress escaping and i18n helpers.
- Use the `gravityformsvalidationalerts` text domain.
- Reference global Gravity Forms and WordPress classes with a leading slash unless imported.
- Do not add runtime Composer dependencies without explicit approval.
- Do not log secrets.

## Verification

Run syntax checks after edits:

```bash
php -l validationalerts.php
php -l class-gf-validationalerts.php
composer install
composer install-tests
composer phpunit
composer phpcs
```

PHPUnit uses Composer-installed Gravity Forms and SQLite from
`tmp/wordpress/wp-content/plugins/`, so local tests do not require a MySQL
database when using the default `composer install-tests` script.

---

<!-- scaffold-metadata -->
- **Scaffold Type:** General
- **Generated With:** Gravity Forms Add-On Starter v0.1.0
- **Generated On:** 2026-07-08

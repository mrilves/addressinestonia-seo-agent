# CONNECTOR_SETTINGS_AND_TEST_HOOKS_REPORT

## Summary

Added connector settings UI and read-only test hooks to the WordPress plugin scaffold.

## What Was Added

- connector manifest with internal adapters, read-only health checks, and external connectors
- per-connector settings storage and sanitization
- admin-post handlers for saving connector settings
- admin-post handlers for running connector tests
- read-only REST connector summary route
- connector sections in the wp-admin settings screen

## Scope

- no live API calls were executed
- no production secrets were added
- no WordPress content, pricing, or checkout changes were made
- no regulated wording was changed

## Connector Coverage

- local WordPress adapters: WooCommerce, WooCommerce PayPal Payments, MakeCommerce, WPForms Lite, Contact Form 7, Rank Math SEO, WPML, CookieYes, Trustindex.io, WP Mail SMTP Pro, Elementor, ElementsKit Lite
- read-only health checks: Chatway Live Chat, Speculative Loading, Autoptimize
- external connectors prepared for later live wiring: GA4, Search Console, Dataverse

## Compatibility

The code path is kept compatible with the plugin's PHP 7.4 baseline.


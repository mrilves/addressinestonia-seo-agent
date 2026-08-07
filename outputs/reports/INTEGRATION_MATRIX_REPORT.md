# INTEGRATION_MATRIX_REPORT

## Summary

Created a planning-only integration matrix for the current WordPress plugin stack.

## Main Result

The stack splits cleanly into:

- direct internal adapters: WooCommerce, WooCommerce PayPal Payments, MakeCommerce, WPForms Lite, Contact Form 7, Rank Math SEO, WPML, CookieYes, Trustindex.io, WP Mail SMTP Pro, Elementor, ElementsKit Lite
- read-only health checks: Chatway Live Chat, Speculative Loading, Autoptimize
- external connectors: GA4, Search Console, Dataverse

## Key Decision

WooCommerce should be treated as the local source of truth for orders and revenue reconciliation. PayPal should be used as a supporting payment signal through WooCommerce-backed metadata.

## Scope

- no APIs connected
- no code written for live integrations
- no WordPress content or checkout changes
- no regulated wording changes

## Next Use

Use this matrix to guide the adapter order:

1. local WordPress adapters
2. external read-only connectors
3. reconciliation and reporting

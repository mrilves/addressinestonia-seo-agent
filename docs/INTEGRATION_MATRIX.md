# Integration Matrix

## Purpose

Map the current WordPress plugin stack into three buckets:

- direct internal adapters
- external connectors
- read-only health checks

This is a planning artifact only. It does not connect any live services.

## Rules

- use direct WordPress/WooCommerce/plugin APIs first when data is already local
- use external connectors only when the data lives outside WordPress
- keep every live integration read-only until the owner explicitly approves write access
- keep business logic behind connector interfaces

## Matrix

| Plugin / System | Bucket | Data or Function | Recommended Approach | Phase | Notes |
| --- | --- | --- | --- | --- | --- |
| WooCommerce | Direct internal adapter | Orders, totals, currency, refunds, payment method, timestamps | Read directly through WooCommerce PHP objects and order APIs | Task -1 / Phase 0 | Best source for paid-order reconciliation inside WordPress |
| WooCommerce payment-method metadata | WooCommerce local evidence | Payment method, gateway status, and transaction metadata written into WooCommerce | Read order fields through the existing WooCommerce adapter | Task -1 / Phase 0 | PayPal is not a separate connector; WooCommerce remains the source of truth |
| MakeCommerce | Direct internal adapter | Checkout/payment metadata written to WooCommerce | Read through WooCommerce order data and gateway meta | Task -1 / Phase 0 | Useful if it is part of the live checkout path |
| WPForms Lite | Direct internal adapter | Form submissions, contact actions | Read form entries or hook submission events if available locally | Phase 0 | Useful for contact-action fallback metrics |
| Contact Form 7 | Direct internal adapter | Contact submissions, contact actions | Hook submission events and store only the minimum needed metadata | Phase 0 | Good fallback signal if purchase tracking is weak |
| Rank Math SEO | Direct internal adapter | Title, description, schema, canonical, indexability, page metadata | Read plugin settings and post meta locally | Phase 1+ | Useful for page analysis and future SEO scoring |
| WPML / WPML String Translation | Direct internal adapter | Language, translation mapping, locale | Read post translation relationships and language metadata locally | Phase 1+ | Useful for multilingual attribution and page grouping |
| CookieYes | Direct internal adapter | Consent state | Read consent status locally where available | Task -1 / Phase 0 | Helps explain missing analytics or reduced tracking confidence |
| Trustindex.io | Direct internal adapter | Review/trust widgets and display state | Read widget/config state locally | Phase 1+ | Relevant for trust layer planning |
| WP Mail SMTP Pro | Direct internal adapter | Notification plumbing | Read SMTP configuration status only | Phase 1+ | Useful for alerting/report delivery, not analytics |
| Elementor | Direct internal adapter | Page structure and template usage | Read post meta and template relationships locally | Phase 1+ | Useful for page mapping, not tracking by itself |
| ElementsKit Lite | Direct internal adapter | Header/footer/widgets/layout components | Read local widget/template state only | Phase 1+ | Same as Elementor: layout context only |
| Chatway Live Chat | Read-only health check | Support/chat presence | Detect installation and basic status only | Phase 1+ | Do not integrate chat data until there is a clear reporting need |
| Speculative Loading | Read-only health check | Performance optimization state | Detect enabled status only | Phase 0 | Useful for performance context, not revenue data |
| Autoptimize | Read-only health check | Front-end optimization state | Detect enabled settings only | Phase 0 | Useful for site performance diagnostics |
| Local analytics blueprint | Read-only health check | Koko-style pageviews, visitors, referrers, landing pages, scheduled rollups | Read from local content inventory and future local stats store only | Task -1 / Phase 0 | Structural import only; no live visitor collection is enabled yet |
| Local crawl audit | Read-only health check | Crawl-style content inventory, title coverage, thin-content risk, indexability hints | Read from local WordPress content and SEO metadata only | Task -1 / Phase 0 | CrawlSEO-style reporting scaffold without external crawling or publishing |
| GA4 | External connector | Sessions, events, purchases, source / medium, landing pages | OAuth-based read-only connector | Task -1 / Phase 0 | External source for purchase and journey verification |
| Google Search Console | External connector | Queries, clicks, impressions, landing pages | OAuth-based read-only connector | Phase 0 / Phase 1 | External source for search performance and landing-page context |
| Microsoft Clarity | External connector | Aggregate page-level engagement and UX-friction signals | API-token read-only Data Export connector; one URL-dimension request per refresh | Phase 1+ | UX prioritisation only; never revenue truth, attribution truth, or proof of a defect |
| Dataverse | External connector | Business intelligence storage | Service principal / app registration or approved identity flow | Phase 2+ | Keep it isolated behind the unified data layer |

## Phase Guidance

### Task -1

Focus on the minimum proof needed to validate revenue tracking:

- WooCommerce
- MakeCommerce
- WPForms Lite
- Contact Form 7
- CookieYes
- GA4

### Phase 0

Clean up analytics and confirm reliability:

- GA4
- Google Search Console
- WooCommerce
- payment gateway order metadata
- consent state

### Phase 1

Start recurring reporting:

- Rank Math SEO
- WPML
- Trustindex.io
- WP Mail SMTP Pro
- Elementor / ElementsKit Lite
- Microsoft Clarity aggregate UX evidence

### Later Phases

Only after tracking proof is accepted:

- Dataverse
- broader automation
- dashboard expansion
- optional write-back workflows

## Implementation Order

1. Build read-only adapters for local WordPress data first.
2. Build external read-only connectors for GA4 and Search Console.
3. Add reconciliation logic for WooCommerce paid orders and GA4 purchases; payment-method metadata remains local context only.
4. Add reporting shells.
5. Add bounded Clarity page-level UX evidence without duplicating GA4 traffic or WooCommerce revenue.
6. Add any write paths only after explicit approval.

## Changelog

- 2026-07-26: Added the plugin integration matrix based on the current installed stack.
- 2026-07-26: Added local analytics and crawl-audit rows to reflect the imported Koko/CrawlSEO-style structure.
- 2026-08-26: Added the read-only Microsoft Clarity aggregate connector and its UX-evidence boundary.

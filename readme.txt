=== Address in Estonia SEO Agent ===
Contributors: mrilves
Tags: seo, analytics, reporting, growth
Requires at least: 6.2
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 0.5.24
License: GPLv2 or later

Read-only SEO, analytics, revenue evidence, and owner-reviewed growth actions for Address in Estonia.

== Description ==

This plugin provides a modular SEO and growth system:

* owner-focused growth dashboard
* settings storage
* logging
* quota-aware automatic read-only updates
* REST endpoints for health and status

External analytics requests are read-only and run only after an administrator configures and enables the relevant connector. Publishing remains manual.

== Installation ==

1. Upload the plugin folder to `wp-content/plugins/`.
2. Activate the plugin in WordPress.
3. Visit the plugin menu in wp-admin.

== Changelog ==

= 0.5.24 =
* Added a 42-day observation lock for SEO/page actions and an 84-day lock for GEO, LLM, AI-visibility, and citation actions.
* Completing or monitoring an action now freezes a compact quantitative baseline, lets the owner choose SEO or GEO observation type, and shows a Day X of Y countdown in the Top 3 report.
* Routine daily evidence changes no longer reopen completed actions during the lock; reopening after the lock requires a material metric threshold.
* Added bounded material-change rules for position, CTR, clicks, impressions, Clarity friction score, and action priority score.
* Added compact long-term evidence checkpoints retaining the latest summary per source for 52 weeks and 24 months while keeping raw snapshots bounded at 20.
* Kept all content changes, approvals, and publishing manual.

= 0.5.23 =
* Rebuilt the owner dashboard with Phase 1 state, revenue metrics, Top 3 actions, source freshness, update cadence, and clear healthy/warning/attention cues.
* Simplified the main menu into outcome-based Overview, Growth Actions, Analytics, Tracking & Revenue, SEO Audit, Drafts, Connections, and System Health pages while preserving legacy detail URLs.
* Added quota-aware automatic read-only collection: WooCommerce hourly, GA4 and Clarity every six hours, Search Console daily, and same-origin crawl plus local report weekly.
* Added a background Refresh All flow and automatic-update control without enabling publishing or external configuration writes.
* Kept approved Task -1 and Phase 0 decisions as baselines while current evidence checks continue to pass, preventing routine snapshots from incorrectly re-blocking completed phases.
* Added a shared Clarity-inspired responsive admin design with status badges, metric cards, progressive disclosure, and clearer tables and forms.

= 0.5.22 =
* Added a read-only Microsoft Clarity Data Export connector with protected token handling, one-request URL snapshots, a three-hour quota guard, and an optional daily refresh that is disabled by default.
* Added privacy-minimised page evidence that removes query strings and redacts dynamic path identifiers instead of retaining raw API rows or visitor-level data.
* Added Clarity UX evidence to Analytics Report and Top 3 scoring while keeping WooCommerce as revenue truth and GA4 as attribution evidence.
* Added internal friction-score safeguards, manual verification requirements, and a dedicated UX review brief instead of treating behavioral signals as proven defects.

= 0.5.21 =
* Added an optional Microsoft Clarity head-tag setting with a validated project ID.
* Kept the tag disabled by default to prevent duplicate tracking on sites where Clarity is already installed.
* Added a front-end duplicate guard and preserved existing plugin settings during activation and upgrades.

= 0.5.20 =
* Removed all clickable outbound competitor links from the provider comparison and source list.
* Retained the dated public-price comparison, scope qualifications, and internal Address in Estonia conversion links.

= 0.5.19 =
* Updated the provider-switch page to show the owner-confirmed €25 Business Register amendment state fee consistently in visible content and matching FAQ schema.
* Keeps the €25 state fee separate from Address in Estonia service prices and old-provider contract costs.
* Restored a source-linked provider comparison using public prices checked on 21 August 2026, with VAT, billing-period, promotion, and bundle-scope qualifications.

= 0.5.18 =
* Added the manually placed provider-switch page shortcode `[aisea_switch_service_provider_page]`.
* Added a responsive, inherited-font template focused on legal-address switching cost, careful registry wording, internal links, answer-first content, and matching FAQ schema.
* Local content inventory now expands both plugin-owned page templates without executing arbitrary third-party shortcodes.

= 0.5.17 =
* Added a permanent Recorded Action History table to the Top 3 Growth Report.
* Saved action notes now remain visible when an action later leaves the current Top 3, with current-evidence state and latest saved keyword movement shown separately.

= 0.5.16 =
* Phase 0 now shows the recorded human COMPLETE decision as COMPLETE when it follows the latest saved GA4, WooCommerce, and Search Console evidence.
* A newer saved evidence snapshot now marks the Phase 0 decision stale and requests a human re-review instead of silently treating the older decision as current.

= 0.5.15 =
* Expanded Analytics Report with explicit funnel evidence, WooCommerce revenue truth, GA4 attribution context, currency state, and transaction reconciliation.
* Added CrawlSEO Lite: an administrator-triggered, read-only, same-origin crawl capped at 100 public URLs, with robots.txt and sitemap discovery safeguards.
* Added saved Search Console opportunity signals for low CTR, striking distance, content decay, and possible cannibalisation; these feed the draft-only Top 3 report.

= 0.5.14 =
* Added manual Top 3 action lifecycle records: in progress, completed, monitor, and dismissed.
* Completed actions now retain their recorded date, change summary, and validation note, and are reopened only when their saved evidence changes.
* Added buyer-intent Search Console keyword tracking by query/page pair with clicks, impressions, CTR, position, and comparable saved-window changes.

= 0.5.13 =
* Upgraded Analytics Blueprint into a Phase 1 read-only architecture and evidence review screen.
* Added recorded gate state, snapshot freshness, Top 1-3 actions, and a focused business-page audit queue.
* Excluded builder and utility post types from revenue-page and crawl scoring while retaining their inventory counts.

= 0.5.12 =
* Added read-only draft content suggestion briefs and shortcode-aware local content inventory.

= 0.5.11 =
* Added the manually placed company-formation page shortcode `[aisea_company_formation_page]`.

= 0.1.0 =
* Initial scaffold.

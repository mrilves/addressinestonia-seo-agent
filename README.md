# Address in Estonia SEO Agent

WordPress SEO, analytics, and revenue-growth agent for Address in Estonia.

The plugin is intentionally modular and keeps business decisions under owner control:

- outcome-based dashboard and admin pages
- settings storage
- logging
- quota-aware automatic read-only updates
- REST framework

WooCommerce remains revenue truth; GA4, Search Console, and Clarity supply supporting evidence. Publishing remains manual.

## Microsoft Clarity head tag

The Settings screen includes an optional, site-wide Microsoft Clarity head tag with a validated public project ID. It is disabled by default so an existing manual tag, CookieYes-installed tag, or Microsoft Clarity plugin is not duplicated. Remove the previous tag before enabling this option; CookieYes consent signaling may remain active. The front-end loader also checks for an existing Clarity queue or tag before loading.

This setting adds the browser tag only. It does not store a Clarity API token, pull Clarity reports, or enable the server/CDN log forwarding required for Bot Activity. Microsoft Clarity presents Citation evidence from Microsoft Copilot and participating partners; that evidence is separate from browser analytics and server-side Bot Activity.

## Microsoft Clarity read-only connector

The Settings screen also contains a separate Microsoft Clarity Data Export connector. Generate a project-admin token in Clarity under `Settings → Data Export`, then either store it in the protected connector field or define `AISEA_CLARITY_API_TOKEN` in `wp-config.php`. Sensitive token values are never returned in connector summaries, reports, REST responses, or logs.

Each refresh makes one aggregate request using the URL dimension and the selected 1–3 day lookback. A successful snapshot activates a three-hour cooldown to protect Clarity's documented project quota. When automatic updates are enabled, Clarity refreshes every six hours. Saved snapshots retain normalized page paths and aggregate UX metrics only; query strings, raw API rows, recordings, visitor identifiers, and form values are not retained. Long numeric and UUID-like path segments are redacted.

The Analytics Report displays page-level aggregate evidence such as dead-click, rage-click, quick-back, excessive-scroll, and script-error affected-session rates when Clarity returns those metrics. The plugin calculates a clearly labeled internal friction score to prioritise review. This score is not a Microsoft Clarity metric and cannot prove a defect, user intent, causation, conversion effect, or revenue impact.

Top 3 scoring may use reliable Clarity page evidence in two ways:

- apply a bounded priority boost when the same buyer-intent page also has a Search Console opportunity;
- create a separate UX review action for the strongest scorable page signal not already represented by that query action.

Every Clarity-derived action requires manual heatmap or recording-sample confirmation before a reversible fix is drafted. WooCommerce remains commerce truth, GA4 remains attribution and funnel evidence, and Search Console remains query/discovery evidence. The documented Data Export endpoint does not supply Citation or Bot Activity dashboard evidence.

It now also includes a read-only analytics blueprint and crawl audit scaffold that mirror the structure of Koko-style analytics and crawl-focused SEO reporting without enabling live visitor tracking.

The OpenGSC step sequence now includes a secret-safe local connector configuration summary panel and read-only REST endpoint. Task -1 now includes manual, read-only WooCommerce and GA4 snapshots, transaction-level reconciliation, explicit currency confirmation, and human decision capture. WooCommerce payment-method metadata is supporting context only; no separate PayPal API connection is used. A Phase 0 readiness gate evaluates that evidence and requires a fresh human GO; it never refreshes connectors or advances the project automatically.

GA4 evidence quality is also checked locally for required reports, funnel events, attribution dimensions, transaction IDs, and currency before Phase 0 review. The quality check is read-only and does not refresh GA4.

A Search Console read-only snapshot adapter supplies discovery analysis. After OAuth and connector settings are complete, it refreshes daily when automatic updates are enabled; it does not change Search Console or provide revenue truth.

## Google OAuth connection

The Connections page includes an administrator-initiated `Connect Google` flow for both GA4 and Search Console. It requests only these read-only scopes:

- `https://www.googleapis.com/auth/analytics.readonly`
- `https://www.googleapis.com/auth/webmasters.readonly`

Before starting the flow, enter the OAuth client ID and secret in either the GA4 or Search Console connector settings and register the displayed callback URL in Google Cloud. The callback stores the refresh token for both connectors. Enable and test each connector separately; the automatic schedule then refreshes GA4 every six hours and Search Console daily, while manual verification remains available.

The flow is not Google Sign-In for site visitors. It is an admin-only OAuth consent flow for the two read-only data connectors. Tokens are never returned by REST summaries or written to reports.

The Phase 0 analytics-cleanup report now checks the Task -1 gate, GA4 evidence quality, Search Console, WooCommerce/payment metadata, consent state, and local content/crawl health. It produces the top corrective actions and requires a human COMPLETE decision; it does not edit the site or auto-refresh connectors.

The draft-only Phase 1 Top 3 Revenue Growth Report is available in the admin menu and at `GET /wp-json/aisea/v1/top-3-growth-report`. It prioritises up to three actions using saved local snapshots and content/crawl evidence. When GA4 event coverage is incomplete, it remains explicitly provisional and cannot be used as final revenue scoring.

The Analytics Report now implements the blueprint's read-only analytics layer at `GET /wp-json/aisea/v1/analytics-report` and in the `Analytics Report` admin screen. It rolls up saved GA4 pageviews, sessions, referrers/source-medium rows, landing pages, explicit funnel observations, transaction reconciliation, WooCommerce revenue truth, and bounded snapshot retention. It does not collect visitor-level data or refresh a connector.

## CrawlSEO Lite audit

The `SEO Audit` screen provides a same-origin technical review. It discovers public URLs from `robots.txt` and public sitemap hints, respects `User-agent: *` disallow rules, is capped at 100 pages, follows no redirects, and sends no authentication. It runs manually or weekly when automatic updates are enabled. It reports HTTP status, title, description, H1, canonical, noindex, content-length, and internal-link review signals without editing pages or indexability.

## Search Console opportunity rules

Saved buyer-intent Search Console query/page pairs are classified as review signals for low CTR, striking distance, content decay, and possible cannibalisation. These are based only on stored snapshots and feed the draft-only Top 3 report. They do not promise rankings or generate/publish page changes.

The GA4 connector also includes a disabled-by-default, consent-aware front-end event tracker for the five revenue-funnel events required by the evidence gate. It delegates to an existing `gtag` implementation, captures no form values or identifiers, and must be enabled only after its paths and selectors are reviewed against the live site.

The tracker also supports common WooCommerce/theme fallbacks for package selection and checkout actions, queues non-identifying events briefly until the consent-aware `gtag` is available, and cache-busts the tracker asset on plugin updates. These safeguards improve reliability but do not replace the required live GA4 canary.

## Company formation page shortcode

The maintained company-formation page can be rendered with:

`[aisea_company_formation_page]`

Use the shortcode once on the target page, preferably in Elementor's Shortcode widget. The template preserves the site's inherited fonts, includes responsive CSS, and intentionally renders only once per request to prevent duplicate element IDs and page-specific schema.

The local content inventory expands only this plugin-owned static shortcode template for analysis, without executing arbitrary WordPress shortcodes. This prevents the page from being misclassified as thin content while keeping reports read-only.

## Switch service provider page shortcode

The maintained legal-address and contact-person provider-switch page can be rendered with:

`[aisea_switch_service_provider_page]`

Use the shortcode once on `https://addressinestonia.com/switch-service-provider-estonia/`, preferably in Elementor's Shortcode widget. The template inherits the site's fonts, is responsive, includes internal links and matching Service/FAQ structured data, and intentionally renders only once per request.

The page template does not change Rank Math metadata. Maintain this page's SEO title and meta description separately in Rank Math after human review. The template shows the owner-confirmed €25 Business Register amendment state fee as a separate charge and avoids a guaranteed processing time. It also contains a dated public provider comparison that distinguishes standalone address service from broader accounting and software bundles. Competitor names and checked prices remain visible, but no clickable competitor links are rendered; recheck their public source pages during quarterly review.

The local content inventory expands both plugin-owned static page shortcodes for read-only analysis without executing arbitrary WordPress shortcodes.

## Draft-only content suggestions

The `Content Drafts` admin screen and `GET /wp-json/aisea/v1/draft-content-suggestions` convert the current Top 3 actions into deterministic review briefs. They provide scope, evidence, review blocks, legal warnings, and approval status. They do not call an AI provider, create posts, edit Elementor, or publish content.

## Top 3 lifecycle and keyword tracking

The Top 3 Growth Report includes a human-reviewed lifecycle for each recommendation: `in progress`, `completed`, `monitor`, or `dismissed`. A lifecycle record stores the date, a short change summary, an optional validation note, a compact frozen metric baseline, and the applicable observation deadline. It never modifies the target page.

Completed SEO and page-performance actions receive a 42-day observation lock. GEO, LLM, AI-visibility, and citation actions receive an 84-day lock. The action form lets the owner choose the observation type, while known GEO/AI action labels select the longer period by default. Evidence continues refreshing during the lock, but routine daily changes do not reopen the action. After the lock, review reopens only when at least one bounded material threshold is crossed: average position 2.0, CTR 1.0 percentage point, clicks 20% plus 3, impressions 20% plus 10, Clarity internal friction score 10 points, or priority score 10 points. A reopened action requests human review; it does not authorize another page change.

The same screen also lists tracked buyer-intent Search Console query/page pairs. When two saved Search Console snapshots have the same rolling-window length, it reports clicks, impressions, CTR, average position, and changes from the previous saved window. This is discovery evidence only, not revenue truth.

The report also keeps a permanent local `Recorded action history` table. It retains saved lifecycle notes when a recommendation later drops out of the current Top 3 and labels whether current evidence is unchanged, changed, or no longer prioritised. Any shown keyword movement is the latest saved Search Console comparison only; it is not treated as proof that a recorded change caused a result.

Raw connector snapshots remain bounded at 20 per source. Separately, the plugin stores one compact, non-identifying checkpoint per source for each ISO week and calendar month, retaining 52 weeks and 24 months. These checkpoints contain only whitelisted aggregate metrics and never add raw API rows, query strings, visitor records, or customer data.

## Analytics Blueprint review screen

The Analytics Blueprint screen now reflects recorded Task -1 and Phase 0 decisions instead of the original parked scaffold state. It shows sanitized GA4, Search Console, WooCommerce, and local WordPress evidence status and freshness; limits recommendations to the Top 1-3 review actions; and exposes a focused business-page crawl queue. Builder libraries and utility post types remain visible in inventory counts but are excluded from revenue-page coverage and crawl scoring.

## Structure

- `addressinestonia-seo-agent.php` main plugin bootstrap
- `autoload.php` lightweight autoloader
- `src/` plugin classes
- `assets/` admin styles and scripts
- `migrations/` future schema updates
- `uninstall.php` cleanup routine

## Analytics scaffold

- Local content inventory
- Crawl-style audit heuristics
- Read-only analytics blueprint page
- REST endpoint for the blueprint

## Current State

Phase 1 read-only monitoring and draft-only growth reporting. WooCommerce reads local WordPress order data hourly; configured GA4 and Clarity sources refresh every six hours; Search Console refreshes daily; the capped same-origin crawl and local report refresh weekly. No payment API or publishing automation is connected. PayPal, when present, is represented only by WooCommerce payment-method metadata.

## Phase 0 gate

The read-only readiness report is available in System Health and at `GET /wp-json/aisea/v1/phase-0-readiness` for administrators. Phase 0 is allowed only when the WooCommerce, GA4, currency, freshness, and human-decision checks all pass. A recorded human GO remains the approved baseline while current evidence checks continue to pass. The standalone PayPal connector and its credentials are retired; WooCommerce remains the commerce source of truth.

Phase 0 cleanup is available at `GET /wp-json/aisea/v1/phase-0-cleanup`, with decision history at `GET /wp-json/aisea/v1/phase-0-decisions`. COMPLETE is blocked until every cleanup check passes.

Once recorded, a Phase 0 COMPLETE decision remains the approved baseline. New snapshots update monitoring and can surface an actual failed evidence check, but a newer timestamp alone no longer re-blocks the completed phase.

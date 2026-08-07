# Source Reuse Map

Date: 2026-07-26

This document maps reusable ideas and components from the three reference projects into the Address in Estonia SEO / LLM Growth Agent plugin.

This is a planning artifact only. It does not copy source code, connect live services, or change production behavior.

## Reuse priorities

| Source project | Keep | Adapt | Do not copy |
| --- | --- | --- | --- |
| OpenGSC | Authentication flow, Google connector structure, charts, data collection architecture, modern app layout | Business scoring, reporting labels, alerting rules, page grouping, workspace-specific permissions | Any OpenGSC-specific recommendations, product naming, or other business logic tied to the original app |
| OpenSEO | Modular workflow structure, keyword research stages, competitor analysis stages, site audit stages, AI-oriented orchestration patterns | Keywords, clustering rules, audit thresholds, task sequencing, review prompts, component boundaries | Any project-specific scoring model, branding, or outputs that are not needed for Address in Estonia |
| Koko Analytics | WordPress admin UI patterns, settings layout, dashboard structure, lean PHP organization, reporting page presentation | Local analytics inventory, revenue-page reporting, crawl-audit summaries, connector-style admin navigation | Cookieless visitor model, analytics logic that conflicts with revenue-focused tracking, any GPL-specific code reuse without licensing review |

## Detailed mapping

### OpenGSC

Use this as the primary reference for:

- Google authentication and connector lifecycle
- Search Console and GA4 integration patterns
- chart rendering and data presentation
- local data collection and sync structure

Replace or avoid:

- any AI recommendation logic that is not specific to Address in Estonia
- all scoring rules that are not revenue, trust, or conversion specific
- any assumptions about product categories, content models, or permissions outside this project

### OpenSEO

Use this as the secondary reference for:

- workflow decomposition
- keyword research steps
- competitor analysis steps
- site audit components
- AI-assisted planning and review flows

Replace or avoid:

- generic SEO automation that does not support revenue movement
- any clustering or analysis model that is not tailored to Estonian legal-address demand
- any workflow that pushes toward traffic volume instead of checkout movement and trust

### Koko Analytics

Use this as the WordPress UX and code-style reference for:

- admin screen layout
- settings forms
- dashboard composition
- lightweight plugin structure
- readable PHP service classes

Replace or avoid:

- Koko-specific visitor tracking logic
- any analytics model centered only on pageviews and visitors
- any dashboard dependency that distracts from tracking proof and revenue reporting

## Recommended implementation order

1. OpenGSC-style connector and data acquisition layer.
2. OpenSEO-style workflow modules.
3. Koko-style admin UI polish and reporting page structure.
4. Address in Estonia revenue and legal-safe scoring logic.

## Guardrails

- Keep all live integrations read-only until explicitly approved.
- Prefer local WordPress data first when the data already exists in the site.
- Do not optimize for traffic alone.
- Do not reuse copyrighted or license-sensitive code without review.
- Do not add dashboard complexity before tracking proof is validated.

## Decision summary

- OpenGSC: keep and adapt heavily.
- OpenSEO: keep selectively and adapt workflow ideas.
- Koko Analytics: keep UI/WordPress patterns only.

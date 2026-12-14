---
name: link-prospecting
description: "Find link-building and digital-PR opportunities via the OpenGSC MCP: mine competitor backlink mentions (Link Monitor), spot multi-linker domains, and check the site's own backlink health."
---

# OpenGSC Link Prospecting

## Goal

Produce a concrete outreach shortlist: which domains to contact, why they're likely to link, and what content to pitch — grounded in the fresh competitor backlinks the user's Link Monitor has already pulled from Ahrefs.

## Required inputs

- Optional: a specific watched brand to focus on, and the user's own site for the backlink-health check.

## OpenGSC MCP tools

- `get_link_mentions`: fresh quality backlinks earned by the watched competitor brands + `multiLinkerDomains` (domains linking to 2+ brands — the highest-probability outreach targets). This is the core tool.
- `get_backlinks` shows the site’s curated backlink inventory and liveness for reclamation.
- `list_sites`: resolve the user's site if backlink health is in scope.

## Review criteria

Use `get_link_mentions` for prospects. Favor domains linking to multiple competitors where there is evidence of a gap. Base each pitch on observed content, anchors and source titles. If mentions are missing, explain how to add brands and refresh Link Monitor. Complete any independent backlink check in scope using `get_backlinks` and flag `alive: false` rows.

## Output format

- Top 5 outreach targets: domain, DR (from data), which brands it linked, suggested pitch.
- Content/PR ideas the mention data supports (with example source titles as evidence).
- Reclamation list (dead backlinks), if any.

## Guardrails

- Do not fabricate DR values or mentions; every claim must trace to a returned row.
- Exclude paid links and private blog networks. Recommend legitimate outreach and content only.

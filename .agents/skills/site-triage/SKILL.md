---
name: site-triage
description: "Quick technical & indexing triage of a site via the OpenGSC MCP: health checks (SSL, Safe Browsing, Core Web Vitals), Google index coverage, and what to fix first."
---

# OpenGSC Site Triage

## Goal

Review security, indexing, mobile vitals and traffic for the requested site. Use the relevant checks for a narrower question.

## Required inputs

- The site (domain). Call `list_sites` if unknown.

## OpenGSC MCP tools

- `get_site_health`: SSL expiry/grade, Google Safe Browsing verdict, VirusTotal reputation, Core Web Vitals (mobile).
- `get_indexing_status`: sitemap URL counts by Google index status + recent URL Inspection results.
- `get_search_performance`: 28-day totals — a traffic collapse shows here first.
- `get_rank_tracker`: tracked keywords trending down are an early warning.

## Review criteria

Escalate invalid or expiring SSL, Safe Browsing threats and malicious VirusTotal flags immediately. Prioritize security, then deindexing, vitals and ranking drift. A full review includes indexed versus total counts, inspected exclusions with URLs, 28-day traffic, CTR and average position, and tracked declines when available.

## Output format

Traffic-light summary (🔴 critical / 🟡 attention / 🟢 fine) per area — security, indexing, vitals, rankings — then a numbered fix-first list with the evidence for each item.

## Guardrails

- "No health data" means the check hasn't been run in OpenGSC — say so, don't guess.
- Sitemap URLs never inspected are unknown, not deindexed.
- Core Web Vitals here are mobile lab/field data as fetched by the app; do not present them as a full CWV audit.

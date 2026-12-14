---
name: gsc-performance-review
description: "Review a site's Google Search Console performance via the OpenGSC MCP: find striking-distance wins, cannibalization conflicts, and weak pages, and produce a prioritized action plan."
---

# OpenGSC Performance Review

## Goal

Turn a site's synced GSC data into a short, prioritized list of actions: which queries to push onto page 1, which pages to consolidate, and where better titles/meta could unlock clicks.

## Required inputs

- Use the requested site. If unclear, use `list_sites` and ask only when the target remains ambiguous.
- Optional: lookback window in days (default 90 for opportunity analysis, 28 for the traffic overview).

## OpenGSC MCP tools

- `list_sites`: discover connected sites and their exact identifiers.
- `get_search_performance` provides totals and the query and page views.
- `get_striking_distance`: queries at positions 4–20 with real impressions — the fastest wins. The default band is right for most reviews; tighten to 4–10 for "almost there" pages only.
- `get_cannibalization`: queries where 2+ of the site's own URLs compete; high-impression conflicts with close positions are consolidation candidates.
- `get_rank_tracker`: tracked-keyword positions with direction (latest vs previous) — cross-reference against GSC average position when both exist.

## Review criteria

For a full review, cover 28-day query and page performance, 90-day striking-distance opportunities and meaningful cannibalization, unless another period is requested. Prioritize impressions and proximity to page one. Include tracked declines where available. For a narrower question, use the relevant views only. Tie each recommendation to a measured query and page.

## Output format

Start with the top 3 actions ("do this first"), each with the expected effect. Then:

| Priority | Action | Query | Page | Evidence |
| -------- | ------ | ----- | ---- | -------- |

Close with anything that needs the user's judgment (e.g. two cannibalizing pages that both serve intent).

## Guardrails

- Do not invent metrics or queries. If a tool returns no data, say so and suggest the user syncs the site in OpenGSC first.
- Positions are averages over the window — call them "avg position", not "rank".
- Do not recommend deleting pages; recommend merge/redirect/differentiate and let the user decide.

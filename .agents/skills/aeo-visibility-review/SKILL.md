---
name: aeo-visibility-review
description: "Use for an OpenGSC AEO Tracker review of citations, brand mentions and missed questions by engine."
---

# OpenGSC AEO Visibility Review

## Goal

Tell the user where they stand in AI search: which tracked questions cite/mention their site per engine, where they're invisible, and what content or authority signals would most plausibly change that.

## Required inputs

- The site (domain). Call `list_sites` if unknown.

## OpenGSC MCP tools

- `get_aeo_visibility`: tracked questions with the latest per-engine cited/not-cited state. Engines using live web search (ChatGPT, Perplexity) signal citation; Claude/Grok signal brand mention.
- `get_search_performance` (`dimension=query`): questions people already find the site with in Google — candidates to add to AEO tracking.
- `get_striking_distance`: pages close to page 1 often correlate with citability — sources AI search tends to pick up.

## Review criteria

Use `get_aeo_visibility` for the per-engine results. Distinguish citations, mentions and unchecked questions. When comparable query data exists, use it to identify opportunities. Treat causes as hypotheses and explain the evidence. Suggest 3–5 realistic questions worth tracking.

## Output format

- Scoreboard table: question × engine (✓ cited / ✗ not / — unchecked).
- Diagnosis per losing question (one line each).
- Prioritized fixes: content changes first, then authority plays.
- Suggested new questions to track.

## Guardrails

- An unchecked engine is "no data", not "not cited".
- Engine coverage differs (citation vs mention detection) — do not compare raw counts across engines as if equivalent.
- Do not promise citation outcomes; frame as probability-raising moves.

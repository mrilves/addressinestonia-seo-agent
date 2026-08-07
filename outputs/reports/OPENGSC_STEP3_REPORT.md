# OpenGSC Step 3 Report

Date: 2026-07-28

## What was added

- A GA4 request-shape adapter.
- A Search Console request-shape adapter.
- Adapter metadata is now exposed in the OpenGSC connector summary.
- The admin connector shell shows the adapter shapes.
- A REST endpoint returns both adapter definitions.

## What the adapters define

- GA4 report shapes for revenue funnel, source / medium, and landing pages.
- Search Console report shapes for query opportunity, landing pages, and country / device.
- Explicit guardrails that keep live API access disabled.

## What was not added

- No Google API requests.
- No OAuth exchange.
- No token storage.
- No live sync.
- No write-back.
- No publishing automation.

## Notes

- This is request-shape work only.
- The adapters make the future integration explicit without connecting anything external.

## Next step

If approved, Step 4 can add reconciliation summaries for GA4, Search Console, WooCommerce, and PayPal using local data only.

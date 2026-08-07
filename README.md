# Address in Estonia SEO Agent

WordPress plugin foundation for the future Address in Estonia Growth Agent.

This scaffold is intentionally modular and keeps the current build to plugin foundation work:

- admin menu and status pages
- settings storage
- logging
- scheduler hooks
- REST framework

The plugin is designed to grow into later tracking, reporting, and connector phases without tying business logic directly to live services.

It now also includes a read-only analytics blueprint and crawl audit scaffold that mirror the structure of Koko-style analytics and crawl-focused SEO reporting without enabling live visitor tracking.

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

Foundation only. No live integrations are connected yet.

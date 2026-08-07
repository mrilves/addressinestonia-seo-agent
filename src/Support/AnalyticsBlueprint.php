<?php

namespace AddressInEstoniaSEOAgent\Support;

final class AnalyticsBlueprint
{
    private Health $health;
    private ConnectorRegistry $connectors;
    private ContentInventory $inventory;
    private CrawlAudit $crawl_audit;

    public function __construct(Health $health, ConnectorRegistry $connectors, ContentInventory $inventory, CrawlAudit $crawl_audit)
    {
        $this->health = $health;
        $this->connectors = $connectors;
        $this->inventory = $inventory;
        $this->crawl_audit = $crawl_audit;
    }

    public function build(): array
    {
        $inventory = $this->inventory->build();
        $crawl = $this->crawl_audit->build();

        return [
            'title' => 'Analytics Blueprint',
            'status' => $this->health->status_label(),
            'summary' => 'This blueprint imports the structural ideas from Koko-style site analytics and crawl-focused SEO auditing, but keeps them read-only until Task -1 and Phase 0 are approved.',
            'gate' => 'No live collection, no external API calls, and no publishing automation are enabled here.',
            'capabilities' => $this->capabilities(),
            'connectors' => $this->connectors->as_array(),
            'inventory' => $inventory,
            'crawl_audit' => $crawl,
            'next_step' => 'Use the content inventory and crawl audit as the local evidence layer for Phase 0 planning.',
        ];
    }

    private function capabilities(): array
    {
        return [
            [
                'family' => 'Koko-inspired analytics',
                'signal' => 'Pageviews and visitors',
                'source' => 'Future local collector or GA4 import',
                'status' => 'planned',
                'note' => 'Structure imported; live collection remains blocked.',
            ],
            [
                'family' => 'Koko-inspired analytics',
                'signal' => 'Top posts and pages',
                'source' => 'WordPress content inventory plus future stats store',
                'status' => 'planned',
                'note' => 'Local content inventory is available now.',
            ],
            [
                'family' => 'Koko-inspired analytics',
                'signal' => 'Referrers and landing pages',
                'source' => 'Future stats store',
                'status' => 'planned',
                'note' => 'No live traffic ingestion is enabled yet.',
            ],
            [
                'family' => 'Koko-inspired analytics',
                'signal' => 'Retention cleanup',
                'source' => 'WP-Cron rollups',
                'status' => 'planned',
                'note' => 'Scheduled pruning can be added later without changing the reporting model.',
            ],
            [
                'family' => 'CrawlSEO-inspired auditing',
                'signal' => 'Revenue page coverage',
                'source' => 'Published WordPress content',
                'status' => 'ready',
                'note' => 'Pricing, checkout, contact, service, and trust pages can be inventoried locally.',
            ],
            [
                'family' => 'CrawlSEO-inspired auditing',
                'signal' => 'Duplicate title / thin content risk',
                'source' => 'Published WordPress content',
                'status' => 'ready',
                'note' => 'Heuristics are local and read-only.',
            ],
            [
                'family' => 'CrawlSEO-inspired auditing',
                'signal' => 'Indexability hints',
                'source' => 'SEO plugin post meta',
                'status' => 'ready',
                'note' => 'Signals are inferred from local metadata only.',
            ],
            [
                'family' => 'Growth report scaffold',
                'signal' => 'Revenue-critical signal mapping',
                'source' => 'Tracking proof checklist plus local inventory',
                'status' => 'ready',
                'note' => 'This is the bridge to Task -1 and Phase 0 reporting.',
            ],
        ];
    }
}

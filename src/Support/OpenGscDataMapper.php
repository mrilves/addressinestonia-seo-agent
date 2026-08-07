<?php

namespace AddressInEstoniaSEOAgent\Support;

final class OpenGscDataMapper
{
    private ContentInventory $inventory;
    private CrawlAudit $crawl_audit;
    private ConnectorSettingsRepository $settings;

    public function __construct(ContentInventory $inventory, CrawlAudit $crawl_audit, ConnectorSettingsRepository $settings)
    {
        $this->inventory = $inventory;
        $this->crawl_audit = $crawl_audit;
        $this->settings = $settings;
    }

    public function map(): array
    {
        $inventory = $this->inventory->build();
        $crawl = $this->crawl_audit->build();
        $connectors = $this->settings->public_summary();

        return [
            'source_system' => 'local-wordpress',
            'generated_at' => gmdate('c'),
            'status' => !empty($inventory['available']) ? 'ready' : 'degraded',
            'sources' => $this->sources($connectors),
            'metrics' => $this->metrics($inventory, $crawl),
            'dimensions' => $this->dimensions($inventory),
            'inventory' => $inventory,
            'crawl' => $crawl,
            'connector_count' => count($connectors),
        ];
    }

    public function map_snapshot(string $label): array
    {
        $mapped = $this->map();
        $mapped['label'] = $label;
        $mapped['snapshot_type'] = 'local-read-only';

        return $mapped;
    }

    private function sources(array $connectors): array
    {
        $sources = [];

        foreach ($connectors as $connector) {
            $sources[] = [
                'key' => $connector['key'] ?? '',
                'label' => $connector['label'] ?? '',
                'mode' => $connector['mode'] ?? '',
                'enabled' => !empty($connector['enabled']),
            ];
        }

        return $sources;
    }

    private function metrics(array $inventory, array $crawl): array
    {
        $revenue_pages = $inventory['revenue_pages'] ?? [];
        $issues = $crawl['issues'] ?? [];

        return [
            'content_types' => count($inventory['post_types'] ?? []),
            'recent_content_items' => count($inventory['recent_content'] ?? []),
            'revenue_page_signals' => [
                'pricing' => count($revenue_pages['pricing'] ?? []),
                'checkout' => count($revenue_pages['checkout'] ?? []),
                'contact' => count($revenue_pages['contact'] ?? []),
                'service' => count($revenue_pages['service'] ?? []),
                'trust' => count($revenue_pages['trust'] ?? []),
            ],
            'crawl_issues' => [
                'missing_title' => (int) ($issues['missing_title'] ?? 0),
                'thin_content' => (int) ($issues['thin_content'] ?? 0),
                'duplicate_title' => (int) ($issues['duplicate_title'] ?? 0),
                'noindex_signal' => (int) ($issues['noindex_signal'] ?? 0),
            ],
        ];
    }

    private function dimensions(array $inventory): array
    {
        $dimensions = [
            'country' => 'planned',
            'device' => 'planned',
            'source_medium' => 'planned',
            'landing_page' => 'planned',
            'query' => 'planned',
        ];

        foreach (($inventory['post_types'] ?? []) as $row) {
            $dimensions['content_type:' . ($row['key'] ?? 'unknown')] = $row['total'] ?? 0;
        }

        return $dimensions;
    }
}

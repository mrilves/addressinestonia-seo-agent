<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Quota-aware, read-only refresh coordinator.
 *
 * It never publishes, edits content, changes analytics configuration, or
 * writes WooCommerce orders. Each connector keeps its existing privacy and
 * authentication guardrails; this class only coordinates when they run.
 */
final class AutomaticDataRefresh
{
    public const LAST_RUN_OPTION = 'aisea_last_automatic_data_refresh';

    private ConnectorSettingsRepository $settings;
    private WooCommerceOrderAdapter $woocommerce;
    private Ga4ReadOnlyAdapter $ga4;
    private SearchConsoleReadOnlyAdapter $search_console;
    private ClarityReadOnlyAdapter $clarity;
    private CrawlLiteAudit $crawl;

    public function __construct(
        ?ConnectorSettingsRepository $settings = null,
        ?ConnectorSnapshotRepository $snapshots = null
    ) {
        $this->settings = $settings ?: new ConnectorSettingsRepository();
        $snapshots = $snapshots ?: new ConnectorSnapshotRepository();
        $this->woocommerce = new WooCommerceOrderAdapter($this->settings, $snapshots);
        $this->ga4 = new Ga4ReadOnlyAdapter($this->settings, $snapshots);
        $this->search_console = new SearchConsoleReadOnlyAdapter($this->settings, $snapshots);
        $this->clarity = new ClarityReadOnlyAdapter($this->settings, $snapshots);
        $this->crawl = new CrawlLiteAudit($snapshots);
    }

    public function run(array $sources, string $trigger = 'scheduled'): array
    {
        $plugin_settings = Options::get_settings();
        $started_at = gmdate('c');

        if (empty($plugin_settings['automatic_refresh_enabled']) && 'manual' !== $trigger) {
            return [
                'status' => 'paused',
                'trigger' => $trigger,
                'started_at' => $started_at,
                'completed_at' => gmdate('c'),
                'sources' => [],
            ];
        }

        $results = [];
        foreach (array_values(array_unique($sources)) as $source) {
            $results[$source] = $this->refresh_source((string) $source);
        }

        $statuses = array_column($results, 'status');
        $successful = array_filter($statuses, static function (string $status): bool {
            return in_array($status, ['available', 'cooldown', 'disabled'], true);
        });
        $run = [
            'status' => count($successful) === count($results) ? 'complete' : (empty($successful) ? 'attention' : 'partial'),
            'trigger' => sanitize_key($trigger),
            'started_at' => $started_at,
            'completed_at' => gmdate('c'),
            'sources' => $results,
        ];

        Options::update_option(self::LAST_RUN_OPTION, $run, false);

        return $run;
    }

    public function latest_run(): array
    {
        $run = Options::get_option(self::LAST_RUN_OPTION, []);

        return is_array($run) ? $run : [];
    }

    private function refresh_source(string $source): array
    {
        try {
            if ('woocommerce' === $source) {
                return $this->result($source, $this->woocommerce->refresh_snapshot());
            }
            if ('ga4' === $source) {
                return $this->result($source, $this->ga4->refresh_snapshot());
            }
            if ('search-console' === $source) {
                return $this->result($source, $this->search_console->refresh_snapshot());
            }
            if ('clarity' === $source) {
                return $this->result($source, $this->clarity->refresh_snapshot(true));
            }
            if ('crawl-lite' === $source) {
                return $this->result($source, $this->crawl->run());
            }
        } catch (\Throwable $exception) {
            return [
                'source' => $source,
                'status' => 'error',
                'captured_at' => gmdate('c'),
                'summary' => 'The read-only refresh stopped safely. Review the connector status and retry later.',
            ];
        }

        return [
            'source' => $source,
            'status' => 'unsupported',
            'captured_at' => gmdate('c'),
            'summary' => 'Unsupported automatic refresh source.',
        ];
    }

    private function result(string $source, array $snapshot): array
    {
        return [
            'source' => $source,
            'status' => (string) ($snapshot['status'] ?? 'unknown'),
            'captured_at' => (string) ($snapshot['captured_at'] ?? gmdate('c')),
            'summary' => (string) ($snapshot['summary'] ?? ''),
        ];
    }
}

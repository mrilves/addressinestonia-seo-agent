<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ReconciliationSummary
{
    private ConnectorSettingsRepository $settings;
    private ConnectorSnapshotRepository $snapshots;
    private ContentInventory $inventory;
    private CrawlAudit $crawl_audit;
    private WooCommerceOrderAdapter $woocommerce_orders;
    private Ga4ReadOnlyAdapter $ga4;
    private Ga4EvidenceQuality $ga4_quality;
    private SearchConsoleReadOnlyAdapter $search_console;
    private TaskMinusOneReconciliation $task_minus_one;
    private TaskMinusOneDecisionRepository $decisions;

    public function __construct(
        ConnectorSettingsRepository $settings,
        ConnectorSnapshotRepository $snapshots,
        ContentInventory $inventory,
        CrawlAudit $crawl_audit,
        ?WooCommerceOrderAdapter $woocommerce_orders = null,
        ?Ga4ReadOnlyAdapter $ga4 = null,
        ?SearchConsoleReadOnlyAdapter $search_console = null
    ) {
        $this->settings = $settings;
        $this->snapshots = $snapshots;
        $this->inventory = $inventory;
        $this->crawl_audit = $crawl_audit;
        $this->woocommerce_orders = $woocommerce_orders ?: new WooCommerceOrderAdapter($settings, $snapshots);
        $this->ga4 = $ga4 ?: new Ga4ReadOnlyAdapter($settings, $snapshots);
        $this->ga4_quality = new Ga4EvidenceQuality($snapshots);
        $this->search_console = $search_console ?: new SearchConsoleReadOnlyAdapter($settings, $snapshots);
        $this->task_minus_one = new TaskMinusOneReconciliation($snapshots, $settings);
        $this->decisions = new TaskMinusOneDecisionRepository();
    }

    public function build(): array
    {
        $connectors = $this->settings->all();
        $inventory = $this->inventory->build();
        $crawl = $this->crawl_audit->build();
        $opengsc = $this->snapshots->latest('opengsc');
        $woocommerce = $this->woocommerce_orders->summary();
        $ga4 = $this->ga4->summary();
        $ga4_quality = $this->ga4_quality->build();
        $search_console = $this->search_console->summary();
        $task_minus_one = $this->task_minus_one->build();
        $window_rule = ReportingWindow::label();

        return [
            'title' => 'Local Reconciliation Summary',
            'status' => $this->status($connectors, $opengsc),
            'summary' => 'This report combines local rule definitions with the latest optional WooCommerce and GA4 read-only snapshots. It does not write to external analytics or payment services.',
            'gate' => 'The summary is not a Task -1 decision until live evidence is collected and reviewed against the acceptance thresholds.',
            'window_rule' => $window_rule,
            'freshness_rule' => 'never compare partial-day data to full-day data without labeling the window',
            'source_pairs' => $this->source_pairs($connectors, $inventory, $crawl, $opengsc),
            'woocommerce' => $woocommerce,
            'ga4' => $ga4,
            'ga4_evidence_quality' => $ga4_quality,
            'search_console' => $search_console,
            'task_minus_one' => $task_minus_one,
            'recorded_task_minus_one_decision' => $this->decisions->latest(),
            'thresholds' => $this->thresholds(),
            'fallback_metrics' => $this->fallback_metrics(),
            'evidence_fields' => $this->evidence_fields(),
            'known_risks' => $this->known_risks(),
            'next_step' => 'Refresh the WooCommerce and GA4 read-only snapshots, confirm GA4 property currency, then make the Task -1 decision.',
        ];
    }

    private function status(array $connectors, array $opengsc): string
    {
        $required = [
            'woocommerce',
            'ga4',
            'search-console',
        ];

        $enabled = 0;
        foreach ($required as $key) {
            if (!empty($connectors[$key]['enabled'])) {
                $enabled++;
            }
        }

        if ($enabled >= 3 && !empty($opengsc)) {
            return 'ready-for-live-validation';
        }

        if ($enabled >= 2) {
            return 'partially-ready';
        }

        return 'planning-only';
    }

    private function source_pairs(array $connectors, array $inventory, array $crawl, array $opengsc): array
    {
        $has_ga4 = !empty($connectors['ga4']['enabled']);
        $has_search_console = !empty($connectors['search-console']['enabled']);
        $has_woocommerce = !empty($connectors['woocommerce']['enabled']);
        $revenue_pages = $inventory['revenue_pages'] ?? [];
        $crawl_issues = $crawl['issues'] ?? [];

        return [
            [
                'key' => 'ga4_vs_woocommerce',
                'label' => 'GA4 vs WooCommerce',
                'purpose' => 'Match purchase events to paid orders.',
                'status' => $this->lane_status($has_ga4, $has_woocommerce),
                'readiness' => $this->readiness_note($has_ga4, $has_woocommerce),
                'evidence_needed' => [
                    'GA4 purchase events',
                    'WooCommerce paid orders',
                    'currency alignment',
                    'date window alignment',
                ],
                'signals' => [
                    'ga4_enabled' => $has_ga4,
                    'woocommerce_enabled' => $has_woocommerce,
                    'rolling_window_days' => ReportingWindow::current()['days'],
                    'reporting_start_date' => ReportingWindow::current()['start_date'],
                    'opengsc_snapshots' => count($this->snapshots->get('opengsc')),
                ],
            ],
            [
                'key' => 'search_console_vs_landing_pages',
                'label' => 'Search Console vs landing pages',
                'purpose' => 'Align discovery data with the site’s buyer-intent landing pages.',
                'status' => $this->lane_status($has_search_console, !empty($inventory['available'])),
                'readiness' => $this->readiness_note($has_search_console, !empty($inventory['available'])),
                'evidence_needed' => [
                    'search queries',
                    'landing pages',
                    'country',
                    'device',
                ],
                'signals' => [
                    'search_console_enabled' => $has_search_console,
                    'local_inventory_available' => !empty($inventory['available']),
                    'pricing_pages' => count($revenue_pages['pricing'] ?? []),
                    'checkout_pages' => count($revenue_pages['checkout'] ?? []),
                ],
            ],
            [
                'key' => 'checkout_vs_funnel',
                'label' => 'Checkout vs funnel events',
                'purpose' => 'Keep checkout-start and purchase movement aligned with funnel reporting.',
                'status' => $this->lane_status($has_ga4, $has_woocommerce),
                'readiness' => $this->readiness_note($has_ga4, $has_woocommerce),
                'evidence_needed' => [
                    'pricing_page_view',
                    'package_select_click',
                    'checkout_started',
                    'purchase',
                ],
                'signals' => [
                    'ga4_enabled' => $has_ga4,
                    'woocommerce_enabled' => $has_woocommerce,
                    'crawl_thin_content_issues' => (int) ($crawl_issues['thin_content'] ?? 0),
                    'crawl_duplicate_title_issues' => (int) ($crawl_issues['duplicate_title'] ?? 0),
                ],
            ],
        ];
    }

    private function lane_status(bool $source_a, bool $source_b): string
    {
        if ($source_a && $source_b) {
            return 'ready-to-validate';
        }

        if ($source_a || $source_b) {
            return 'partial';
        }

        return 'blocked';
    }

    private function readiness_note(bool $source_a, bool $source_b): string
    {
        if ($source_a && $source_b) {
            return 'Both sources are present locally, so this lane can be validated later without changing the rule set.';
        }

        if ($source_a || $source_b) {
            return 'One source is present locally; the lane is defined but still incomplete.';
        }

        return 'No local source coverage yet for this lane.';
    }

    private function thresholds(): array
    {
        return [
            'ga4_purchase_match_pass' => '60-100% GA4 purchase coverage against WooCommerce paid orders',
            'ga4_purchase_match_warn' => '50-<60% GA4 purchase coverage against WooCommerce paid orders',
            'ga4_purchase_match_fail' => 'below 50% GA4 purchase coverage against WooCommerce paid orders',
            'woocommerce_revenue_truth' => 'WooCommerce paid orders and revenue are the commerce source of truth.',
            'fallback_condition' => 'Only use fallback metrics if pricing_page_view, package_select_click, checkout_started, and contact actions are reliable.',
        ];
    }

    private function fallback_metrics(): array
    {
        return [
            'pricing_page_view',
            'package_select_click',
            'checkout_started',
            'contact_click',
            'contact_form_submit',
        ];
    }

    private function evidence_fields(): array
    {
        return [
            'source system',
            'event name',
            'page or action',
            'timestamp',
            'order or session identifier',
            'currency',
            'window label',
            'notes on gaps',
        ];
    }

    private function known_risks(): array
    {
        return [
            'partial-day comparisons can distort reconciliation results',
            'GA4 purchases may not match WooCommerce orders 1:1 if tracking is incomplete',
            'payment-method metadata is read from WooCommerce and is not a second source of truth',
            'Search Console does not provide conversion data, only discovery context',
            'local inventory is a planning proxy, not a live traffic source',
        ];
    }
}

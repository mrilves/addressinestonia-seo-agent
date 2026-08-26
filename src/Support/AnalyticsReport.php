<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Read-only analytics rollup from saved GA4 and Clarity snapshots and local history.
 * No connector refresh or visitor-level collection is performed here.
 */
final class AnalyticsReport
{
    private ConnectorSnapshotRepository $snapshots;
    private ConnectorSettingsRepository $settings;
    private TaskMinusOneReconciliation $reconciliation;

    public function __construct(
        ?ConnectorSnapshotRepository $snapshots = null,
        ?ConnectorSettingsRepository $settings = null
    )
    {
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
        $this->settings = $settings ?: new ConnectorSettingsRepository();
        $this->reconciliation = new TaskMinusOneReconciliation($this->snapshots, $this->settings);
    }

    public function build(): array
    {
        $ga4 = $this->snapshots->latest('ga4');
        $clarity = $this->snapshots->latest('clarity');
        $reports = (array) ($ga4['reports'] ?? []);
        $event_funnel = (array) ($ga4['funnel'] ?? []);
        $excluded_referral_hosts = $this->excluded_referral_hosts();
        $source_medium = $this->aggregate_source_medium(
            (array) ($reports['source_medium']['rows'] ?? []),
            $excluded_referral_hosts
        );
        $landing_pages = $this->aggregate_landing_pages((array) ($reports['landing_pages']['rows'] ?? []));
        $available = 'available' === ($ga4['status'] ?? '') && !empty($reports);
        $clarity_available = 'available' === ($clarity['status'] ?? '');
        $woocommerce = $this->snapshots->latest('woocommerce-orders');
        $reconciliation = $this->reconciliation->build();

        return [
            'title' => 'Analytics Report',
            'status' => ($available || $clarity_available) ? 'AVAILABLE-FROM-SNAPSHOT' : 'LOCAL-ONLY',
            'mode' => 'read-only snapshot rollup',
            'source_status' => [
                'ga4' => $available ? 'available' : 'not-available',
                'clarity' => $clarity_available ? 'available' : 'not-available',
            ],
            'summary' => 'GA4 traffic and funnel evidence plus Clarity page-level UX aggregates are summarised from saved snapshots. No visitor-level records are stored or returned.',
            'window' => (array) ($ga4['window'] ?? ['rule' => 'waiting for a GA4 snapshot']),
            'pageviews' => [
                'page_view_events' => (int) ($event_funnel['page_view'] ?? 0),
                'pricing_page_views' => (int) ($event_funnel['pricing_page_view'] ?? 0),
                'sessions' => array_sum(array_map(static function (array $row): int {
                    return (int) ($row['sessions'] ?? 0);
                }, $source_medium)),
                'event_funnel' => $event_funnel,
            ],
            'funnel' => $this->funnel($event_funnel),
            'commerce' => $this->commerce($woocommerce, $ga4, $reconciliation),
            'clarity' => $this->clarity($clarity),
            'top_pages' => array_slice($landing_pages, 0, 10),
            'landing_pages' => array_slice($landing_pages, 0, 10),
            'referrers' => array_slice($source_medium, 0, 10),
            'excluded_referral_hosts' => $excluded_referral_hosts,
            'retention' => $this->retention(),
            'limitations' => [
                'GA4 snapshot freshness and consent affect completeness.',
                'Sessions are shown as sessions, not as a count of unique people.',
                'Search Console remains discovery context and is not included as revenue truth.',
                'Configured provider referral exclusions affect this local source-medium rollup only; the saved GA4 snapshot and GA4 property data are unchanged.',
                'The report never refreshes GA4 or changes analytics configuration.',
                'Clarity friction scores are internal prioritisation signals, not Microsoft metrics or proof of a defect.',
                'Clarity data is not counted as GA4 traffic, conversions, purchases, or revenue.',
            ],
            'next_step' => ($available || $clarity_available)
                ? 'Use the saved GA4 and Clarity evidence together in the Top 3 Growth Report; verify suspected UX problems manually before proposing a change.'
                : 'Run the explicit read-only GA4 and Clarity refreshes, then review this report without enabling visitor-level collection.',
        ];
    }

    private function clarity(array $snapshot): array
    {
        return [
            'status' => (string) ($snapshot['status'] ?? 'not-refreshed'),
            'captured_at' => (string) ($snapshot['captured_at'] ?? ''),
            'window' => (array) ($snapshot['window'] ?? []),
            'totals' => (array) ($snapshot['totals'] ?? []),
            'score_policy' => (array) ($snapshot['score_policy'] ?? []),
            'top_page_signals' => array_slice((array) ($snapshot['page_evidence'] ?? []), 0, 10),
            'evidence_role' => 'UX prioritisation only; never commerce truth or conversion attribution.',
        ];
    }

    /**
     * Keep funnel evidence explicit: counts are event observations, not a
     * deduplicated customer journey or a revenue claim.
     */
    private function funnel(array $events): array
    {
        $definitions = [
            'page_view' => 'Page view',
            'pricing_page_view' => 'Pricing page view',
            'package_select_click' => 'Package selection',
            'checkout_started' => 'Checkout started',
            'purchase' => 'Purchase',
        ];
        $rows = [];
        $previous_count = null;

        foreach ($definitions as $event => $label) {
            $count = (int) ($events[$event] ?? 0);
            $rows[] = [
                'event' => $event,
                'label' => $label,
                'count' => $count,
                'status' => $count > 0 ? 'observed' : 'not observed',
                'rate_from_previous' => null === $previous_count || $previous_count < 1
                    ? null
                    : round(($count / $previous_count) * 100, 2),
            ];
            $previous_count = $count;
        }

        return [
            'rows' => $rows,
            'note' => 'Rates compare event counts only. They are not user-level conversion rates and should not be used as revenue truth.',
        ];
    }

    private function commerce(array $woocommerce, array $ga4, array $reconciliation): array
    {
        $match = (array) ($reconciliation['match'] ?? []);
        $currency = (array) ($reconciliation['currency'] ?? []);

        return [
            'woocommerce_status' => (string) ($woocommerce['status'] ?? 'not-refreshed'),
            'woocommerce_captured_at' => (string) ($woocommerce['captured_at'] ?? ''),
            'woocommerce_paid_orders' => (int) ($woocommerce['aggregates']['paid_order_count'] ?? 0),
            'woocommerce_revenue_by_currency' => (array) ($woocommerce['aggregates']['revenue_by_currency'] ?? []),
            'ga4_status' => (string) ($ga4['status'] ?? 'not-refreshed'),
            'ga4_captured_at' => (string) ($ga4['captured_at'] ?? ''),
            'ga4_purchase_events' => (int) ($ga4['funnel']['purchase'] ?? 0),
            'ga4_purchase_revenue' => (float) ($ga4['revenue']['purchase_revenue'] ?? 0),
            'ga4_currency' => (string) ($ga4['revenue']['currency'] ?? 'not-confirmed'),
            'purchase_match_percentage' => $match['purchase_match_percentage'] ?? null,
            'matched_transaction_count' => (int) ($match['matched_transaction_count'] ?? 0),
            'match_method' => (string) ($match['match_method'] ?? 'awaiting snapshots'),
            'currency_status' => (string) ($currency['status'] ?? 'not-verified'),
            'revenue_truth' => 'WooCommerce paid-order snapshots are the commerce source of truth. GA4 revenue is attribution evidence only.',
        ];
    }

    private function aggregate_source_medium(array $rows, array $excluded_referral_hosts = []): array
    {
        $totals = [];
        foreach ($rows as $row) {
            $name = trim((string) ($row['sessionSourceMedium'] ?? ''));
            if ('' === $name) {
                $name = '(not set)';
            }

            if ($this->is_excluded_referral($name, $excluded_referral_hosts)) {
                continue;
            }

            if (!isset($totals[$name])) {
                $totals[$name] = [
                    'source_medium' => $name,
                    'sessions' => 0,
                    'engaged_sessions' => 0,
                    'event_count' => 0,
                    'conversions' => 0,
                ];
            }

            $totals[$name]['sessions'] += (int) ($row['sessions'] ?? 0);
            $totals[$name]['engaged_sessions'] += (int) ($row['engagedSessions'] ?? 0);
            $totals[$name]['event_count'] += (int) ($row['eventCount'] ?? 0);
            $totals[$name]['conversions'] += (int) ($row['conversions'] ?? 0);
        }

        $rows = array_values($totals);
        usort($rows, static function (array $left, array $right): int {
            return (int) ($right['sessions'] ?? 0) <=> (int) ($left['sessions'] ?? 0);
        });

        return $rows;
    }

    /**
     * Return normalized provider hosts configured for the local attribution
     * rollup. This deliberately does not alter the GA4 snapshot or property.
     */
    private function excluded_referral_hosts(): array
    {
        $ga4 = $this->settings->get('ga4');
        $raw = (string) ($ga4['excluded_referral_hosts'] ?? '');
        $hosts = [];

        foreach (preg_split('/[,\n]+/', $raw) ?: [] as $host) {
            $host = strtolower(trim((string) $host));
            if ('' === $host) {
                continue;
            }

            if (false === strpos($host, '://')) {
                $host = 'https://' . $host;
            }

            $parsed = wp_parse_url($host);
            $normalized = strtolower(trim((string) ($parsed['host'] ?? '')));
            $normalized = preg_replace('/^www\./', '', $normalized);
            if (is_string($normalized) && '' !== $normalized && !in_array($normalized, $hosts, true)) {
                $hosts[] = $normalized;
            }
        }

        return $hosts;
    }

    private function is_excluded_referral(string $source_medium, array $excluded_hosts): bool
    {
        if (empty($excluded_hosts) || false === strpos($source_medium, ' / ')) {
            return false;
        }

        [$source, $medium] = explode(' / ', $source_medium, 2);
        $medium = strtolower(trim($medium));
        if (false === strpos($medium, 'referral')) {
            return false;
        }

        $source = strtolower(trim($source));
        $source = preg_replace('/^www\./', '', $source);
        if (!is_string($source) || '' === $source) {
            return false;
        }

        foreach ($excluded_hosts as $host) {
            $suffix = '.' . $host;
            if ($source === $host || (strlen($source) > strlen($suffix) && substr($source, -strlen($suffix)) === $suffix)) {
                return true;
            }
        }

        return false;
    }

    private function aggregate_landing_pages(array $rows): array
    {
        $totals = [];
        foreach ($rows as $row) {
            $page = trim((string) ($row['landingPagePlusQueryString'] ?? ''));
            if ('' === $page) {
                $page = '/';
            }

            if (!isset($totals[$page])) {
                $totals[$page] = [
                    'landing_page' => $page,
                    'sessions' => 0,
                    'engaged_sessions' => 0,
                    'event_count' => 0,
                    'conversions' => 0,
                ];
            }

            $totals[$page]['sessions'] += (int) ($row['sessions'] ?? 0);
            $totals[$page]['engaged_sessions'] += (int) ($row['engagedSessions'] ?? 0);
            $totals[$page]['event_count'] += (int) ($row['eventCount'] ?? 0);
            $totals[$page]['conversions'] += (int) ($row['conversions'] ?? 0);
        }

        $rows = array_values($totals);
        usort($rows, static function (array $left, array $right): int {
            return (int) ($right['sessions'] ?? 0) <=> (int) ($left['sessions'] ?? 0);
        });

        return $rows;
    }

    private function retention(): array
    {
        $summary = [];
        foreach ($this->snapshots->summary() as $row) {
            $summary[(string) ($row['key'] ?? '')] = [
                'snapshot_count' => (int) ($row['count'] ?? 0),
                'policy' => 'maximum 20 snapshots per connector; older entries are dropped on save',
            ];
        }

        return [
            'status' => 'bounded-history',
            'connectors' => $summary,
            'cleanup_mode' => 'automatic bounded retention on snapshot save',
        ];
    }
}

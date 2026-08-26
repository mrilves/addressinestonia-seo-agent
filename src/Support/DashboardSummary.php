<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Small, decision-oriented dashboard model built only from saved evidence.
 * Opening the dashboard never refreshes a connector.
 */
final class DashboardSummary
{
    private ConnectorSnapshotRepository $snapshots;
    private ConnectorSettingsRepository $settings;

    public function __construct(
        ?ConnectorSnapshotRepository $snapshots = null,
        ?ConnectorSettingsRepository $settings = null
    ) {
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
        $this->settings = $settings ?: new ConnectorSettingsRepository();
    }

    public function build(): array
    {
        $plugin_settings = Options::get_settings();
        $analytics = (new AnalyticsReport($this->snapshots, $this->settings))->build();
        $growth = (new TopThreeRevenueGrowthReport($this->snapshots))->build();
        $task_decision = (new TaskMinusOneDecisionRepository())->latest();
        $phase_zero_decision = (new PhaseZeroDecisionRepository())->latest();
        $sources = $this->sources();
        $phase = $this->phase($task_decision, $phase_zero_decision);
        $overall = $this->overall_state($sources);
        $commerce = (array) ($analytics['commerce'] ?? []);
        $automatic = !empty($plugin_settings['automatic_refresh_enabled']);

        return [
            'title' => 'Growth overview',
            'phase' => $phase,
            'overall' => $overall,
            'automatic_refresh' => [
                'enabled' => $automatic,
                'label' => $automatic ? 'Automatic updates on' : 'Automatic updates paused',
                'state' => $automatic ? 'good' : 'warning',
                'detail' => $automatic ? 'Configured read-only sources refresh on their safe cadence.' : 'Saved evidence remains available; scheduled collection is paused.',
                'next_run_at' => $this->next_run_at(),
                'latest_run' => (new AutomaticDataRefresh($this->settings, $this->snapshots))->latest_run(),
                'cadence' => [
                    'WooCommerce' => 'hourly',
                    'GA4 and Clarity' => 'every 6 hours',
                    'Search Console' => 'daily',
                    'same-origin crawl and local report' => 'weekly',
                ],
            ],
            'metrics' => [
                [
                    'label' => 'Paid orders',
                    'value' => (string) ($commerce['woocommerce_paid_orders'] ?? 0),
                    'detail' => 'WooCommerce · reporting window',
                    'state' => 'neutral',
                ],
                [
                    'label' => 'Revenue',
                    'value' => $this->currency_totals((array) ($commerce['woocommerce_revenue_by_currency'] ?? [])),
                    'detail' => 'WooCommerce source of truth',
                    'state' => 'neutral',
                ],
                [
                    'label' => 'GA4 purchase coverage',
                    'value' => is_numeric($commerce['purchase_match_percentage'] ?? null)
                        ? number_format((float) $commerce['purchase_match_percentage'], 2) . '%'
                        : 'Waiting',
                    'detail' => 'Attribution evidence, not revenue truth',
                    'state' => $this->coverage_state($commerce['purchase_match_percentage'] ?? null),
                ],
                [
                    'label' => 'Sessions',
                    'value' => number_format((int) ($analytics['pageviews']['sessions'] ?? 0)),
                    'detail' => 'Saved GA4 reporting window',
                    'state' => 'neutral',
                ],
            ],
            'sources' => $sources,
            'top_actions' => array_slice((array) ($growth['top_actions'] ?? []), 0, 3),
            'completed_actions' => count((array) ($growth['completed_actions'] ?? [])),
            'guardrail' => 'All updates are read-only. Publishing, pricing, checkout, legal, KYC, tax, and payment changes remain manual and owner-approved.',
        ];
    }

    private function sources(): array
    {
        $definitions = [
            'woocommerce-orders' => ['label' => 'WooCommerce', 'connector' => 'woocommerce', 'fresh_for' => 2 * HOUR_IN_SECONDS, 'schedule' => 'hourly', 'page' => 'aisea-reconciliation-summary'],
            'ga4' => ['label' => 'Google Analytics 4', 'connector' => 'ga4', 'fresh_for' => 8 * HOUR_IN_SECONDS, 'schedule' => 'every 6 hours', 'page' => 'aisea-analytics-report'],
            'search-console' => ['label' => 'Search Console', 'connector' => 'search-console', 'fresh_for' => 30 * HOUR_IN_SECONDS, 'schedule' => 'daily', 'page' => 'aisea-top-3-report'],
            'clarity' => ['label' => 'Microsoft Clarity', 'connector' => 'clarity', 'fresh_for' => 8 * HOUR_IN_SECONDS, 'schedule' => 'every 6 hours', 'page' => 'aisea-analytics-report'],
            'crawl-lite' => ['label' => 'SEO crawl', 'connector' => '', 'fresh_for' => 8 * DAY_IN_SECONDS, 'schedule' => 'weekly', 'page' => 'aisea-crawl-audit'],
        ];
        $sources = [];

        foreach ($definitions as $snapshot_key => $definition) {
            $snapshot = $this->snapshots->latest($snapshot_key);
            $enabled = true;
            if ('' !== $definition['connector']) {
                $enabled = !empty($this->settings->get($definition['connector'])['enabled']);
            }
            $sources[] = $this->source_row($definition, $snapshot, $enabled);
        }

        return $sources;
    }

    private function source_row(array $definition, array $snapshot, bool $enabled): array
    {
        $status = (string) ($snapshot['status'] ?? ($enabled ? 'not-refreshed' : 'disabled'));
        $captured_at = (string) ($snapshot['captured_at'] ?? '');
        $captured = strtotime($captured_at) ?: 0;
        $age = $captured > 0 ? max(0, time() - $captured) : null;
        $state = 'good';
        $label = 'Current';

        if (!$enabled || 'disabled' === $status) {
            $state = 'neutral';
            $label = 'Paused';
        } elseif ('available' !== $status) {
            $state = in_array($status, ['not-refreshed', 'cooldown'], true) ? 'warning' : 'bad';
            $label = 'cooldown' === $status ? 'Current' : ucwords(str_replace('-', ' ', $status));
        } elseif (null === $age || $age > (int) $definition['fresh_for']) {
            $state = 'warning';
            $label = 'Stale';
        }

        return [
            'label' => (string) $definition['label'],
            'status' => $status,
            'state' => $state,
            'state_label' => $label,
            'captured_at' => $captured_at,
            'age_seconds' => $age,
            'schedule' => (string) $definition['schedule'],
            'page' => (string) $definition['page'],
        ];
    }

    private function phase(array $task_decision, array $phase_zero_decision): array
    {
        $task_go = 'GO' === strtoupper((string) ($task_decision['decision'] ?? ''))
            && 'passed' === (string) ($task_decision['guardrail_status'] ?? '');
        $phase_zero_complete = 'COMPLETE' === strtoupper((string) ($phase_zero_decision['decision'] ?? ''))
            && 'passed' === (string) ($phase_zero_decision['guardrail_status'] ?? '');

        if ($phase_zero_complete) {
            return [
                'label' => 'Phase 1 active',
                'detail' => 'Task -1 and Phase 0 are complete. The system is monitoring evidence and preparing draft-only growth actions.',
                'state' => 'good',
            ];
        }
        if ($task_go) {
            return [
                'label' => 'Phase 0 active',
                'detail' => 'Task -1 is approved. Complete analytics cleanup before relying on Phase 1 recommendations.',
                'state' => 'warning',
            ];
        }

        return [
            'label' => 'Task -1 evidence gate',
            'detail' => 'Revenue tracking still requires a recorded human GO before analytics cleanup.',
            'state' => 'bad',
        ];
    }

    private function overall_state(array $sources): array
    {
        $bad = count(array_filter($sources, static function (array $source): bool {
            return 'bad' === ($source['state'] ?? '');
        }));
        $warnings = count(array_filter($sources, static function (array $source): bool {
            return 'warning' === ($source['state'] ?? '');
        }));

        if ($bad > 0) {
            return ['label' => 'Needs attention', 'detail' => $bad . ' data source(s) require review.', 'state' => 'bad'];
        }
        if ($warnings > 0) {
            return ['label' => 'Monitoring', 'detail' => $warnings . ' data source(s) are waiting or outside their freshness target.', 'state' => 'warning'];
        }

        return ['label' => 'Healthy', 'detail' => 'Configured evidence sources are current.', 'state' => 'good'];
    }

    private function coverage_state($coverage): string
    {
        if (!is_numeric($coverage)) {
            return 'warning';
        }
        if ((float) $coverage >= 60) {
            return 'good';
        }
        if ((float) $coverage >= 50) {
            return 'warning';
        }

        return 'bad';
    }

    private function currency_totals(array $totals): string
    {
        if (empty($totals)) {
            return 'Waiting';
        }
        $parts = [];
        foreach ($totals as $currency => $amount) {
            $parts[] = number_format((float) $amount, 2) . ' ' . strtoupper((string) $currency);
        }

        return implode(', ', $parts);
    }

    private function next_run_at(): string
    {
        if (!function_exists('wp_next_scheduled')) {
            return '';
        }
        $times = [];
        foreach (['aisea_hourly_health_check', 'aisea_six_hour_data_refresh', 'aisea_daily_rollup_check', 'aisea_weekly_local_report'] as $hook) {
            $time = wp_next_scheduled($hook);
            if ($time) {
                $times[] = (int) $time;
            }
        }

        return empty($times) ? '' : gmdate('c', min($times));
    }
}

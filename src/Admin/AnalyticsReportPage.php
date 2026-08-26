<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\AnalyticsReport;

final class AnalyticsReportPage
{
    private Logger $logger;
    private AnalyticsReport $report;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->report = new AnalyticsReport();
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $this->logger->log('Analytics report screen viewed.');
        $report = $this->report->build();
        ?>
        <div class="wrap aisea-wrap">
            <div class="aisea-page-header"><div><p class="aisea-eyebrow">Performance evidence</p><h1><?php echo esc_html($report['title']); ?></h1><p class="aisea-lead">Traffic, buyer movement, revenue reconciliation, and UX evidence from saved read-only snapshots.</p></div><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aisea-dashboard')); ?>">← Overview</a></div>
            <?php $this->notice(); ?>
            <div class="aisea-card">
                <p><span class="aisea-badge aisea-badge-<?php echo 'AVAILABLE-FROM-SNAPSHOT' === ($report['status'] ?? '') ? 'good' : 'warning'; ?>"><?php echo esc_html($report['status']); ?></span> <span class="aisea-badge aisea-badge-neutral"><?php echo esc_html($report['mode']); ?></span></p>
                <p class="aisea-muted"><?php echo esc_html($report['summary']); ?></p>
                <p class="aisea-muted"><strong>Window:</strong> <?php echo esc_html((string) ($report['window']['rule'] ?? '')); ?></p>
                <p class="aisea-muted">Configured data sources refresh automatically. Manual refresh buttons remain available for verification.</p>
            </div>

            <div class="aisea-grid">
                <div class="aisea-card">
                    <h2>Pageviews and sessions</h2>
                    <p><strong>Page views:</strong> <?php echo esc_html((string) ($report['pageviews']['page_view_events'] ?? 0)); ?></p>
                    <p><strong>Pricing page views:</strong> <?php echo esc_html((string) ($report['pageviews']['pricing_page_views'] ?? 0)); ?></p>
                    <p><strong>Sessions:</strong> <?php echo esc_html((string) ($report['pageviews']['sessions'] ?? 0)); ?></p>
                </div>
                <div class="aisea-card">
                    <h2>Retention</h2>
                    <p><strong>Status:</strong> <?php echo esc_html((string) ($report['retention']['status'] ?? '')); ?></p>
                    <p class="aisea-muted"><?php echo esc_html((string) ($report['retention']['cleanup_mode'] ?? '')); ?></p>
                </div>
            </div>

            <div class="aisea-card">
                <h2>Revenue and reconciliation</h2>
                <?php $commerce = (array) ($report['commerce'] ?? []); ?>
                <table class="aisea-table">
                    <tbody>
                        <tr><th>WooCommerce paid orders</th><td><?php echo esc_html((string) ($commerce['woocommerce_paid_orders'] ?? 0)); ?></td><th>WooCommerce snapshot</th><td><?php echo esc_html((string) ($commerce['woocommerce_captured_at'] ?? '')); ?></td></tr>
                        <tr><th>WooCommerce revenue</th><td><?php echo esc_html($this->currency_totals((array) ($commerce['woocommerce_revenue_by_currency'] ?? []))); ?></td><th>GA4 purchase events</th><td><?php echo esc_html((string) ($commerce['ga4_purchase_events'] ?? 0)); ?></td></tr>
                        <tr><th>GA4 purchase revenue</th><td><?php echo esc_html(number_format_i18n((float) ($commerce['ga4_purchase_revenue'] ?? 0), 2) . ' ' . (string) ($commerce['ga4_currency'] ?? '')); ?></td><th>GA4 snapshot</th><td><?php echo esc_html((string) ($commerce['ga4_captured_at'] ?? '')); ?></td></tr>
                        <tr><th>Purchase match</th><td><?php echo esc_html($this->percentage($commerce['purchase_match_percentage'] ?? null)); ?></td><th>Currency</th><td><?php echo esc_html((string) ($commerce['currency_status'] ?? 'not-verified')); ?></td></tr>
                    </tbody>
                </table>
                <p class="aisea-muted"><?php echo esc_html((string) ($commerce['revenue_truth'] ?? '')); ?></p>
                <p class="aisea-muted"><strong>Match method:</strong> <?php echo esc_html((string) ($commerce['match_method'] ?? '')); ?></p>
            </div>

            <div class="aisea-card">
                <h2>Funnel evidence</h2>
                <?php $funnel = (array) ($report['funnel'] ?? []); ?>
                <table class="aisea-table">
                    <thead><tr><th>Step</th><th>Event</th><th>Count</th><th>Observed</th><th>Rate from previous event</th></tr></thead>
                    <tbody>
                    <?php foreach ((array) ($funnel['rows'] ?? []) as $row): ?>
                        <tr>
                            <td><?php echo esc_html((string) ($row['label'] ?? '')); ?></td>
                            <td><code><?php echo esc_html((string) ($row['event'] ?? '')); ?></code></td>
                            <td><?php echo esc_html((string) ($row['count'] ?? 0)); ?></td>
                            <td><?php echo esc_html((string) ($row['status'] ?? '')); ?></td>
                            <td><?php echo esc_html($this->percentage($row['rate_from_previous'] ?? null)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="aisea-muted"><?php echo esc_html((string) ($funnel['note'] ?? '')); ?></p>
            </div>

            <?php $clarity = (array) ($report['clarity'] ?? []); ?>
            <div class="aisea-card">
                <h2>Microsoft Clarity UX evidence</h2>
                <p><strong>Status:</strong> <?php echo esc_html((string) ($clarity['status'] ?? 'not-refreshed')); ?></p>
                <p class="aisea-muted">One read-only URL-dimension aggregate request. Raw API rows, query strings, recordings, and visitor identifiers are not retained.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('aisea_refresh_clarity_snapshot'); ?>
                    <input type="hidden" name="action" value="aisea_refresh_clarity_snapshot">
                    <button type="submit" class="button button-primary">Refresh Clarity read-only snapshot</button>
                </form>
                <?php if (!empty($clarity['captured_at'])): ?>
                    <p class="aisea-muted"><strong>Captured:</strong> <?php echo esc_html((string) $clarity['captured_at']); ?> &nbsp; <strong>Window:</strong> <?php echo esc_html((string) ($clarity['window']['rule'] ?? '')); ?></p>
                    <p><strong>Scorable pages:</strong> <?php echo esc_html((string) ($clarity['totals']['scorable_page_count'] ?? 0)); ?> &nbsp; <strong>Medium/high signals:</strong> <?php echo esc_html((string) ($clarity['totals']['medium_or_high_signal_pages'] ?? 0)); ?></p>
                <?php endif; ?>
                <p class="aisea-muted"><?php echo esc_html((string) ($clarity['evidence_role'] ?? '')); ?> The friction score is an internal weighted review signal, not a Microsoft Clarity metric.</p>
            </div>

            <?php $this->table('Clarity page-level UX signals', (array) ($clarity['top_page_signals'] ?? []), ['path', 'page_session_observations', 'friction_score', 'signal_level', 'dead_click_rate', 'rage_click_rate', 'quick_back_rate', 'script_error_rate']); ?>

            <?php $this->table('Top landing pages', $report['top_pages'] ?? [], ['landing_page', 'sessions', 'engaged_sessions', 'conversions']); ?>
            <?php $this->table('Referrers / source-medium', $report['referrers'] ?? [], ['source_medium', 'sessions', 'engaged_sessions', 'conversions']); ?>

            <?php if (!empty($report['excluded_referral_hosts'])): ?>
                <div class="aisea-card">
                    <h2>Excluded provider referrals</h2>
                    <p class="aisea-muted">These hosts are omitted from this local source-medium rollup only. GA4 raw snapshots and property data are not changed.</p>
                    <p><code><?php echo esc_html(implode(', ', (array) $report['excluded_referral_hosts'])); ?></code></p>
                </div>
            <?php endif; ?>

            <div class="aisea-card">
                <h2>Limitations and next step</h2>
                <ul>
                <?php foreach (($report['limitations'] ?? []) as $limitation): ?>
                    <li><?php echo esc_html((string) $limitation); ?></li>
                <?php endforeach; ?>
                </ul>
                <p class="aisea-muted"><strong>Next step:</strong> <?php echo esc_html($report['next_step']); ?></p>
            </div>
        </div>
        <?php
    }

    private function table(string $title, array $rows, array $columns): void
    {
        ?>
        <div class="aisea-card">
            <h2><?php echo esc_html($title); ?></h2>
            <?php if (empty($rows)): ?>
                <p class="aisea-muted">No saved rows are available.</p>
            <?php else: ?>
                <table class="aisea-table">
                    <thead><tr><?php foreach ($columns as $column): ?><th><?php echo esc_html(str_replace('_', ' ', $column)); ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr><?php foreach ($columns as $column): ?><td><?php echo esc_html((string) ($row[$column] ?? '')); ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    private function currency_totals(array $totals): string
    {
        if (empty($totals)) {
            return '—';
        }

        $parts = [];
        foreach ($totals as $currency => $amount) {
            $parts[] = number_format_i18n((float) $amount, 2) . ' ' . strtoupper((string) $currency);
        }

        return implode(', ', $parts);
    }

    private function percentage($value): string
    {
        if (!is_numeric($value)) {
            return '—';
        }

        return number_format_i18n((float) $value, 2) . '%';
    }

    private function notice(): void
    {
        $code = sanitize_key($_GET['aisea_notice'] ?? '');
        $messages = [
            'clarity_snapshot_available' => ['success', 'Microsoft Clarity aggregate snapshot refreshed.'],
            'clarity_snapshot_cooldown' => ['info', 'A successful Clarity snapshot already exists within the three-hour API quota guard window.'],
            'clarity_snapshot_disabled' => ['warning', 'Microsoft Clarity is disabled in connector settings.'],
            'clarity_snapshot_not-configured' => ['warning', 'Add a Clarity Data Export API token before refreshing.'],
            'clarity_snapshot_auth-failed' => ['error', 'Microsoft Clarity rejected the configured API token.'],
            'clarity_snapshot_access-denied' => ['error', 'The configured Clarity token is not authorized for this export.'],
            'clarity_snapshot_rate-limited' => ['warning', 'The Microsoft Clarity daily project quota has been reached.'],
            'clarity_snapshot_api-failed' => ['warning', 'Microsoft Clarity rejected the read-only export request.'],
            'clarity_snapshot_api-unavailable' => ['warning', 'Microsoft Clarity could not be reached.'],
            'clarity_snapshot_invalid-response' => ['warning', 'Microsoft Clarity returned an unexpected aggregate response.'],
        ];

        if (!isset($messages[$code])) {
            return;
        }

        [$type, $message] = $messages[$code];
        printf('<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr($type), esc_html($message));
    }
}

<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\ConnectorSnapshotRepository;
use AddressInEstoniaSEOAgent\Support\ContentInventory;
use AddressInEstoniaSEOAgent\Support\CrawlAudit;
use AddressInEstoniaSEOAgent\Support\Ga4RequestAdapter;
use AddressInEstoniaSEOAgent\Support\OpenGscConnector;
use AddressInEstoniaSEOAgent\Support\OpenGscDataMapper;
use AddressInEstoniaSEOAgent\Support\SearchConsoleRequestAdapter;

final class OpenGscConnectorPage
{
    private Logger $logger;
    private OpenGscConnector $connector;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $inventory = new ContentInventory();
        $crawl = new CrawlAudit($inventory);
        $settings = new ConnectorSettingsRepository();

        $this->connector = new OpenGscConnector(
            new OpenGscDataMapper($inventory, $crawl, $settings),
            new ConnectorSnapshotRepository(),
            new Ga4RequestAdapter(),
            new SearchConsoleRequestAdapter()
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        if (isset($_POST['aisea_refresh_opengsc_snapshot'])) {
            check_admin_referer('aisea_refresh_opengsc_snapshot');
            $this->connector->refresh_snapshot();
            $this->logger->log('OpenGSC local snapshot refreshed.');
            wp_safe_redirect(add_query_arg(['page' => 'aisea-opengsc-connector', 'refreshed' => '1'], admin_url('admin.php')));
            exit;
        }

        $summary = $this->connector->summary();
        $latest = $summary['latest'] ?? [];
        ?>
        <div class="wrap aisea-wrap">
            <h1>OpenGSC Connector Shell</h1>

            <div class="aisea-card">
                <p><strong>Status:</strong> <?php echo esc_html($summary['status']); ?></p>
                <p class="aisea-muted">Local-only connector shell. No live Google API calls are performed.</p>
                <form method="post">
                    <?php wp_nonce_field('aisea_refresh_opengsc_snapshot'); ?>
                    <button type="submit" class="button button-primary" name="aisea_refresh_opengsc_snapshot" value="1">Refresh local snapshot</button>
                </form>
            </div>

            <div class="aisea-grid">
                <div class="aisea-card">
                    <h2>Snapshot count</h2>
                    <p><strong><?php echo esc_html((string) ($summary['snapshot_count'] ?? 0)); ?></strong></p>
                </div>
                <div class="aisea-card">
                    <h2>Mode</h2>
                    <p><strong><?php echo esc_html($summary['mode'] ?? ''); ?></strong></p>
                </div>
                <div class="aisea-card">
                    <h2>Collection state</h2>
                    <p><strong><?php echo esc_html($latest['collection_state'] ?? 'scaffold'); ?></strong></p>
                </div>
            </div>

            <?php if (!empty($latest)): ?>
                <div class="aisea-card">
                    <h2>Latest snapshot</h2>
                    <p class="aisea-muted"><?php echo esc_html($latest['generated_at'] ?? ''); ?></p>
                    <p class="aisea-muted"><?php echo esc_html($latest['summary'] ?? ''); ?></p>
                </div>

                <div class="aisea-card">
                    <h2>Normalized metrics</h2>
                    <table class="aisea-table">
                        <thead>
                        <tr>
                            <th>Metric</th>
                            <th>Value</th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr>
                            <td>Content types</td>
                            <td><?php echo esc_html((string) ($latest['metrics']['content_types'] ?? 0)); ?></td>
                        </tr>
                        <tr>
                            <td>Recent content items</td>
                            <td><?php echo esc_html((string) ($latest['metrics']['recent_content_items'] ?? 0)); ?></td>
                        </tr>
                        <tr>
                            <td>Pricing signals</td>
                            <td><?php echo esc_html((string) ($latest['metrics']['revenue_page_signals']['pricing'] ?? 0)); ?></td>
                        </tr>
                        <tr>
                            <td>Checkout signals</td>
                            <td><?php echo esc_html((string) ($latest['metrics']['revenue_page_signals']['checkout'] ?? 0)); ?></td>
                        </tr>
                        <tr>
                            <td>Contact signals</td>
                            <td><?php echo esc_html((string) ($latest['metrics']['revenue_page_signals']['contact'] ?? 0)); ?></td>
                        </tr>
                        <tr>
                            <td>Missing title issues</td>
                            <td><?php echo esc_html((string) ($latest['metrics']['crawl_issues']['missing_title'] ?? 0)); ?></td>
                        </tr>
                        <tr>
                            <td>Thin content issues</td>
                            <td><?php echo esc_html((string) ($latest['metrics']['crawl_issues']['thin_content'] ?? 0)); ?></td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <div class="aisea-card">
                <h2>Guardrails</h2>
                <ul>
                    <?php foreach (($latest['guardrails'] ?? ['no live API calls', 'no write paths']) as $item): ?>
                        <li><?php echo esc_html($item); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="aisea-card">
                <h2>Request adapters</h2>
                <?php foreach (($latest['adapters'] ?? []) as $adapter_key => $adapter): ?>
                    <h3><?php echo esc_html($adapter['label'] ?? $adapter_key); ?></h3>
                    <p class="aisea-muted"><?php echo esc_html($adapter['mode'] ?? ''); ?></p>
                    <table class="aisea-table">
                        <thead>
                        <tr>
                            <th>Shape</th>
                            <th>Method</th>
                            <th>Purpose</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach (($adapter['request_shapes'] ?? []) as $shape): ?>
                            <tr>
                                <td><?php echo esc_html($shape['key'] ?? ''); ?></td>
                                <td><?php echo esc_html($shape['method'] ?? ''); ?></td>
                                <td><?php echo esc_html($shape['purpose'] ?? ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }
}

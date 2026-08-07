<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\AnalyticsBlueprint;
use AddressInEstoniaSEOAgent\Support\ConnectorRegistry;
use AddressInEstoniaSEOAgent\Support\ContentInventory;
use AddressInEstoniaSEOAgent\Support\CrawlAudit;
use AddressInEstoniaSEOAgent\Support\Health;

final class AnalyticsBlueprintPage
{
    private AnalyticsBlueprint $blueprint;
    private Logger $logger;

    public function __construct(Logger $logger, Health $health)
    {
        $this->logger = $logger;
        $inventory = new ContentInventory();
        $this->blueprint = new AnalyticsBlueprint(
            $health,
            new ConnectorRegistry(),
            $inventory,
            new CrawlAudit($inventory)
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $this->logger->log('Analytics blueprint screen viewed.');
        $report = $this->blueprint->build();
        ?>
        <div class="wrap aisea-wrap">
            <h1><?php echo esc_html($report['title']); ?></h1>

            <div class="aisea-card">
                <p><strong>Status:</strong> <?php echo esc_html($report['status']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['summary']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['gate']); ?></p>
            </div>

            <div class="aisea-grid">
                <?php foreach ($report['capabilities'] as $capability): ?>
                    <div class="aisea-card">
                        <h2><?php echo esc_html($capability['signal']); ?></h2>
                        <p><strong><?php echo esc_html($capability['status']); ?></strong></p>
                        <p class="aisea-muted"><?php echo esc_html($capability['family']); ?></p>
                        <p class="aisea-muted"><?php echo esc_html($capability['source']); ?></p>
                        <p class="aisea-muted"><?php echo esc_html($capability['note']); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="aisea-card">
                <h2>Local content inventory</h2>
                <?php if (!empty($report['inventory']['available'])): ?>
                    <table class="aisea-table">
                        <thead>
                        <tr>
                            <th>Post type</th>
                            <th>Published</th>
                            <th>Draft</th>
                            <th>Pending</th>
                            <th>Private</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($report['inventory']['post_types'] as $row): ?>
                            <tr>
                                <td><?php echo esc_html($row['label']); ?></td>
                                <td><?php echo esc_html((string) $row['publish']); ?></td>
                                <td><?php echo esc_html((string) $row['draft']); ?></td>
                                <td><?php echo esc_html((string) $row['pending']); ?></td>
                                <td><?php echo esc_html((string) $row['private']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <h3>Revenue page coverage</h3>
                    <table class="aisea-table">
                        <thead>
                        <tr>
                            <th>Signal</th>
                            <th>Matched pages</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($report['inventory']['revenue_pages'] as $signal => $pages): ?>
                            <tr>
                                <td><?php echo esc_html($signal); ?></td>
                                <td>
                                    <?php echo esc_html((string) count($pages)); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="aisea-muted"><?php echo esc_html($report['inventory']['reason'] ?? 'Inventory is unavailable.'); ?></p>
                <?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>Crawl audit</h2>
                <p><strong>Risk level:</strong> <?php echo esc_html($report['crawl_audit']['risk_level'] ?? 'unknown'); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['crawl_audit']['summary'] ?? ''); ?></p>

                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Issue</th>
                        <th>Count</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach (($report['crawl_audit']['issues'] ?? []) as $issue => $count): ?>
                        <tr>
                            <td><?php echo esc_html(str_replace('_', ' ', $issue)); ?></td>
                            <td><?php echo esc_html((string) $count); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="aisea-card">
                <h2>Connector context</h2>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Connector</th>
                        <th>Scope</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($report['connectors'] as $connector): ?>
                        <tr>
                            <td><?php echo esc_html($connector['label']); ?></td>
                            <td><?php echo esc_html($connector['scope']); ?></td>
                            <td><?php echo esc_html($connector['status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="aisea-card">
                <h2>Next step</h2>
                <p class="aisea-muted"><?php echo esc_html($report['next_step']); ?></p>
            </div>
        </div>
        <?php
    }
}

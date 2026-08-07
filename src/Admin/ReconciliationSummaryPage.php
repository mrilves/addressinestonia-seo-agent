<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorSnapshotRepository;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\ContentInventory;
use AddressInEstoniaSEOAgent\Support\CrawlAudit;
use AddressInEstoniaSEOAgent\Support\ReconciliationSummary;

final class ReconciliationSummaryPage
{
    private Logger $logger;
    private ReconciliationSummary $summary;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $inventory = new ContentInventory();
        $crawl = new CrawlAudit($inventory);
        $this->summary = new ReconciliationSummary(
            new ConnectorSettingsRepository(),
            new ConnectorSnapshotRepository(),
            $inventory,
            $crawl
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $this->logger->log('Reconciliation summary screen viewed.');
        $report = $this->summary->build();
        ?>
        <div class="wrap aisea-wrap">
            <h1><?php echo esc_html($report['title']); ?></h1>

            <div class="aisea-card">
                <p><strong>Status:</strong> <?php echo esc_html($report['status']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['summary']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['gate']); ?></p>
                <p class="aisea-muted"><strong>Window:</strong> <?php echo esc_html($report['window_rule']); ?></p>
                <p class="aisea-muted"><strong>Freshness:</strong> <?php echo esc_html($report['freshness_rule']); ?></p>
            </div>

            <div class="aisea-card">
                <h2>Source pairs</h2>
                <?php foreach ($report['source_pairs'] as $lane): ?>
                    <h3><?php echo esc_html($lane['label']); ?></h3>
                    <p><strong><?php echo esc_html($lane['status']); ?></strong></p>
                    <p class="aisea-muted"><?php echo esc_html($lane['purpose']); ?></p>
                    <p class="aisea-muted"><?php echo esc_html($lane['readiness']); ?></p>
                    <table class="aisea-table">
                        <thead>
                        <tr>
                            <th>Evidence field</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($lane['evidence_needed'] as $field): ?>
                            <tr>
                                <td><?php echo esc_html($field); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endforeach; ?>
            </div>

            <div class="aisea-grid">
                <div class="aisea-card">
                    <h2>Thresholds</h2>
                    <ul>
                        <?php foreach ($report['thresholds'] as $key => $value): ?>
                            <li><strong><?php echo esc_html($key); ?>:</strong> <?php echo esc_html($value); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="aisea-card">
                    <h2>Fallback metrics</h2>
                    <ul>
                        <?php foreach ($report['fallback_metrics'] as $metric): ?>
                            <li><?php echo esc_html($metric); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <div class="aisea-card">
                <h2>Evidence fields</h2>
                <ul>
                    <?php foreach ($report['evidence_fields'] as $field): ?>
                        <li><?php echo esc_html($field); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="aisea-card">
                <h2>Known risks</h2>
                <ul>
                    <?php foreach ($report['known_risks'] as $risk): ?>
                        <li><?php echo esc_html($risk); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="aisea-card">
                <h2>Next step</h2>
                <p class="aisea-muted"><?php echo esc_html($report['next_step']); ?></p>
            </div>
        </div>
        <?php
    }
}

<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorRegistry;
use AddressInEstoniaSEOAgent\Support\Health;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneChecklist;
use AddressInEstoniaSEOAgent\Support\TrackingHealthReport;

final class PhaseZeroReportPage
{
    private TrackingHealthReport $report;

    public function __construct(Logger $logger, Health $health)
    {
        $this->report = new TrackingHealthReport(
            $logger,
            $health,
            new TaskMinusOneChecklist(),
            new ConnectorRegistry()
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $report = $this->report->build();
        ?>
        <div class="wrap aisea-wrap">
            <h1><?php echo esc_html($report['title']); ?></h1>

            <div class="aisea-card">
                <p><strong>Status:</strong> <?php echo esc_html($report['status']); ?></p>
                <p><strong>Window:</strong> <?php echo esc_html($report['window']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['summary']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['gate']); ?></p>
            </div>

            <div class="aisea-grid">
                <div class="aisea-card">
                    <h2>Plugin state</h2>
                    <p><strong><?php echo esc_html($report['snapshot']['status_label'] ?? ''); ?></strong></p>
                    <p class="aisea-muted"><?php echo esc_html($report['snapshot']['status_detail'] ?? ''); ?></p>
                </div>
                <div class="aisea-card">
                    <h2>Local log count</h2>
                    <p><strong><?php echo esc_html((string) $report['log_count']); ?></strong></p>
                    <p class="aisea-muted">Counted from local plugin logs only.</p>
                </div>
                <div class="aisea-card">
                    <h2>Next step</h2>
                    <p class="aisea-muted"><?php echo esc_html($report['next_step']); ?></p>
                </div>
            </div>

            <div class="aisea-card">
                <h2>Connector registry</h2>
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
                <h2>Checklist sections</h2>
                <?php foreach ($report['checklist_sections'] as $section): ?>
                    <h3><?php echo esc_html($section['title']); ?></h3>
                    <?php if (!empty($section['note'])): ?>
                        <p class="aisea-muted"><?php echo esc_html($section['note']); ?></p>
                    <?php endif; ?>
                    <ul>
                        <?php foreach ($section['items'] as $item): ?>
                            <li><?php echo esc_html($item); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
            </div>

            <div class="aisea-card">
                <h2>Recent logs</h2>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Time</th>
                        <th>Message</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($report['recent_logs'] as $entry): ?>
                        <tr>
                            <td><?php echo esc_html($entry['time'] ?? ''); ?></td>
                            <td><?php echo esc_html($entry['message'] ?? ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }
}

<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\ConnectorSnapshotRepository;
use AddressInEstoniaSEOAgent\Support\ContentInventory;
use AddressInEstoniaSEOAgent\Support\CrawlAudit;
use AddressInEstoniaSEOAgent\Support\ReconciliationSummary;
use AddressInEstoniaSEOAgent\Support\ScheduledLocalReport;
use AddressInEstoniaSEOAgent\Support\ScheduledReportRepository;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneChecklist;
use AddressInEstoniaSEOAgent\Support\TrackingHealthReport;
use AddressInEstoniaSEOAgent\Support\ConnectorRegistry;
use AddressInEstoniaSEOAgent\Support\Health;

final class ScheduledReportPage
{
    private Logger $logger;
    private ScheduledReportRepository $repository;
    private ScheduledLocalReport $scheduled_report;

    public function __construct(Logger $logger, Health $health)
    {
        $this->logger = $logger;
        $this->repository = new ScheduledReportRepository();
        $inventory = new ContentInventory();
        $crawl = new CrawlAudit($inventory);
        $tracking = new TrackingHealthReport($logger, $health, new TaskMinusOneChecklist(), new ConnectorRegistry());
        $reconciliation = new ReconciliationSummary(
            new ConnectorSettingsRepository(),
            new ConnectorSnapshotRepository(),
            $inventory,
            $crawl
        );
        $this->scheduled_report = new ScheduledLocalReport($tracking, $reconciliation);
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        if (isset($_POST['aisea_generate_scheduled_report'])) {
            check_admin_referer('aisea_generate_scheduled_report');
            $report = $this->scheduled_report->build();
            $this->repository->save($report);
            $this->logger->log('Scheduled local report generated manually.');
            wp_safe_redirect(add_query_arg(['page' => 'aisea-scheduled-report', 'generated' => '1'], admin_url('admin.php')));
            exit;
        }

        $latest = $this->repository->latest();
        $history = $this->repository->history_rows();
        $export = $this->repository->export_markdown();
        ?>
        <div class="wrap aisea-wrap">
            <h1>Scheduled Local Report</h1>

            <div class="aisea-card">
                <p class="aisea-muted">Weekly local report generated from the tracking-health and reconciliation rule sets. No live APIs are connected.</p>
                <form method="post">
                    <?php wp_nonce_field('aisea_generate_scheduled_report'); ?>
                    <button type="submit" class="button button-primary" name="aisea_generate_scheduled_report" value="1">Generate local report now</button>
                </form>
            </div>

            <?php if (!empty($latest)): ?>
                <div class="aisea-card">
                    <h2><?php echo esc_html($latest['title'] ?? 'Latest report'); ?></h2>
                    <p><strong>Status:</strong> <?php echo esc_html($latest['status'] ?? ''); ?></p>
                    <p><strong>Window:</strong> <?php echo esc_html($latest['window'] ?? ''); ?></p>
                    <p class="aisea-muted"><?php echo esc_html($latest['summary'] ?? ''); ?></p>
                    <p class="aisea-muted"><?php echo esc_html($latest['gate'] ?? ''); ?></p>
                    <p class="aisea-muted"><strong>Saved at:</strong> <?php echo esc_html($latest['saved_at'] ?? ''); ?></p>
                </div>

                <div class="aisea-grid">
                    <div class="aisea-card">
                        <h2>Priority focus</h2>
                        <ul>
                            <?php foreach (($latest['priority_focus'] ?? []) as $item): ?>
                                <li><?php echo esc_html($item); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="aisea-card">
                        <h2>Reporting rules</h2>
                        <ul>
                            <?php foreach (($latest['reporting_rules'] ?? []) as $item): ?>
                                <li><?php echo esc_html($item); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php else: ?>
                <div class="aisea-card">
                    <p class="aisea-muted">No scheduled report has been generated yet.</p>
                </div>
            <?php endif; ?>

            <div class="aisea-card">
                <h2>Report history</h2>
                <?php if (!empty($history)): ?>
                    <table class="aisea-table">
                        <thead>
                        <tr>
                            <th>Saved at</th>
                            <th>Status</th>
                            <th>Window</th>
                            <th>Summary</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($history as $row): ?>
                            <tr>
                                <td><?php echo esc_html($row['saved_at']); ?></td>
                                <td><?php echo esc_html($row['status']); ?></td>
                                <td><?php echo esc_html($row['window']); ?></td>
                                <td><?php echo esc_html($row['summary']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="aisea-muted">No history available yet.</p>
                <?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>Export-friendly markdown</h2>
                <p class="aisea-muted">Copy this block into notes, docs, or a ticket without reformatting.</p>
                <textarea class="large-text code" rows="14" readonly><?php echo esc_textarea($export); ?></textarea>
            </div>
        </div>
        <?php
    }
}

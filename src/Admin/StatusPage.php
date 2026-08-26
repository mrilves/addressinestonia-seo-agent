<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\DashboardSummary;
use AddressInEstoniaSEOAgent\Support\Health;

final class StatusPage
{
    private Logger $logger;
    private Health $health;

    public function __construct(Logger $logger, Health $health)
    {
        $this->logger = $logger;
        $this->health = $health;
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $dashboard = (new DashboardSummary())->build();
        $logs = $this->logger->get_entries();
        $this->health->snapshot();
        ?>
        <div class="wrap aisea-wrap aisea-dashboard">
            <div class="aisea-page-header">
                <div>
                    <p class="aisea-eyebrow">Address in Estonia SEO Agent</p>
                    <h1><?php echo esc_html($dashboard['title']); ?></h1>
                    <p class="aisea-lead">A read-only view of visibility, buyer movement, revenue evidence, and the next worthwhile actions.</p>
                </div>
                <div class="aisea-header-actions">
                    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aisea-settings')); ?>">Connections</a>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('aisea_queue_full_refresh'); ?>
                        <input type="hidden" name="action" value="aisea_queue_full_refresh">
                        <button type="submit" class="button button-primary">Refresh all data</button>
                    </form>
                </div>
            </div>

            <?php $this->notice(); ?>

            <div class="aisea-status-strip">
                <?php $this->status_item('Project', (array) $dashboard['phase']); ?>
                <?php $this->status_item('System', (array) $dashboard['overall']); ?>
                <?php $this->status_item('Updates', (array) $dashboard['automatic_refresh']); ?>
            </div>

            <div class="aisea-metric-grid">
                <?php foreach ((array) $dashboard['metrics'] as $metric): ?>
                    <div class="aisea-metric-card aisea-accent-<?php echo esc_attr((string) ($metric['state'] ?? 'neutral')); ?>">
                        <p class="aisea-metric-label"><?php echo esc_html((string) ($metric['label'] ?? '')); ?></p>
                        <p class="aisea-metric-value"><?php echo esc_html((string) ($metric['value'] ?? '')); ?></p>
                        <p class="aisea-muted"><?php echo esc_html((string) ($metric['detail'] ?? '')); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="aisea-layout-main">
                <main>
                    <div class="aisea-card">
                        <div class="aisea-card-heading">
                            <div><p class="aisea-eyebrow">Owner review</p><h2>Top growth actions</h2></div>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=aisea-top-3-report')); ?>">Open full report →</a>
                        </div>
                        <?php if (empty($dashboard['top_actions'])): ?>
                            <div class="aisea-empty-state">No open actions for the current evidence. Continue monitoring.</div>
                        <?php else: ?>
                            <div class="aisea-action-list">
                                <?php foreach ((array) $dashboard['top_actions'] as $index => $action): ?>
                                    <article class="aisea-action-item">
                                        <div class="aisea-action-rank"><?php echo esc_html((string) ($index + 1)); ?></div>
                                        <div>
                                            <div class="aisea-action-meta">
                                                <span class="aisea-badge aisea-badge-<?php echo esc_attr($this->priority_state((string) ($action['priority'] ?? ''))); ?>"><?php echo esc_html(strtoupper((string) ($action['priority'] ?? 'review'))); ?></span>
                                                <span>Score <?php echo esc_html((string) ($action['priority_score'] ?? 0)); ?></span>
                                                <span><?php echo esc_html((string) ($action['effort'] ?? '')); ?> effort</span>
                                            </div>
                                            <h3><?php echo esc_html((string) ($action['target_keyword_query'] ?? 'Growth review')); ?></h3>
                                            <p><?php echo esc_html((string) ($action['reason'] ?? '')); ?></p>
                                            <p class="aisea-muted"><strong>Target:</strong> <?php echo esc_html((string) ($action['target_page'] ?? '')); ?></p>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="aisea-card">
                        <div class="aisea-card-heading">
                            <div><p class="aisea-eyebrow">Data pipeline</p><h2>Source freshness</h2></div>
                            <span class="aisea-muted">Recalculated after every saved snapshot</span>
                        </div>
                        <div class="aisea-source-list">
                            <?php foreach ((array) $dashboard['sources'] as $source): ?>
                                <a class="aisea-source-row" href="<?php echo esc_url(admin_url('admin.php?page=' . (string) ($source['page'] ?? 'aisea-dashboard'))); ?>">
                                    <span class="aisea-source-icon aisea-dot-<?php echo esc_attr((string) ($source['state'] ?? 'neutral')); ?>"></span>
                                    <span class="aisea-source-name"><?php echo esc_html((string) ($source['label'] ?? '')); ?></span>
                                    <span><span class="aisea-badge aisea-badge-<?php echo esc_attr((string) ($source['state'] ?? 'neutral')); ?>"><?php echo esc_html((string) ($source['state_label'] ?? '')); ?></span></span>
                                    <span class="aisea-source-time"><?php echo esc_html($this->freshness_text((array) $source)); ?></span>
                                    <span class="aisea-source-schedule"><?php echo esc_html((string) ($source['schedule'] ?? '')); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </main>

                <aside>
                    <div class="aisea-card aisea-automation-card">
                        <p class="aisea-eyebrow">Automation</p>
                        <h2><?php echo esc_html((string) ($dashboard['automatic_refresh']['label'] ?? '')); ?></h2>
                        <?php if (!empty($dashboard['automatic_refresh']['next_run_at'])): ?>
                            <p><strong>Next scheduled check</strong><br><?php echo esc_html((string) $dashboard['automatic_refresh']['next_run_at']); ?> UTC</p>
                        <?php endif; ?>
                        <ul class="aisea-compact-list">
                            <?php foreach ((array) ($dashboard['automatic_refresh']['cadence'] ?? []) as $source => $cadence): ?>
                                <li><span><?php echo esc_html((string) $source); ?></span><strong><?php echo esc_html((string) $cadence); ?></strong></li>
                            <?php endforeach; ?>
                        </ul>
                        <a class="button button-secondary" href="<?php echo esc_url(admin_url('admin.php?page=aisea-settings#automatic-updates')); ?>">Manage updates</a>
                    </div>

                    <div class="aisea-card">
                        <p class="aisea-eyebrow">Workflow</p>
                        <h2>Evidence → action</h2>
                        <ol class="aisea-flow-list">
                            <li><span>1</span>Collect read-only evidence</li>
                            <li><span>2</span>Rank the Top 3 opportunities</li>
                            <li><span>3</span>Owner reviews one action</li>
                            <li><span>4</span>Publish manually, then monitor</li>
                        </ol>
                    </div>
                </aside>
            </div>

            <div class="aisea-card aisea-guardrail"><span class="dashicons dashicons-shield"></span><p><?php echo esc_html((string) $dashboard['guardrail']); ?></p></div>

            <details class="aisea-card aisea-details">
                <summary>Recent system activity</summary>
                <table class="aisea-table">
                    <thead><tr><th>Time</th><th>Message</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice(array_reverse($logs), 0, 10) as $entry): ?>
                        <tr><td><?php echo esc_html((string) ($entry['time'] ?? '')); ?></td><td><?php echo esc_html((string) ($entry['message'] ?? '')); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
        </div>
        <?php
    }

    private function status_item(string $label, array $status): void
    {
        $state = (string) ($status['state'] ?? 'neutral');
        ?>
        <div class="aisea-status-item">
            <span class="aisea-status-icon aisea-dot-<?php echo esc_attr($state); ?>"></span>
            <div><span class="aisea-status-label"><?php echo esc_html($label); ?></span><strong><?php echo esc_html((string) ($status['label'] ?? '')); ?></strong><small><?php echo esc_html((string) ($status['detail'] ?? '')); ?></small></div>
        </div>
        <?php
    }

    private function freshness_text(array $source): string
    {
        if (empty($source['captured_at'])) {
            return 'No saved snapshot';
        }
        $seconds = $source['age_seconds'] ?? null;
        if (!is_numeric($seconds)) {
            return (string) $source['captured_at'];
        }
        if ((int) $seconds < HOUR_IN_SECONDS) {
            return max(1, (int) floor((int) $seconds / MINUTE_IN_SECONDS)) . ' min ago';
        }
        if ((int) $seconds < DAY_IN_SECONDS) {
            return (int) floor((int) $seconds / HOUR_IN_SECONDS) . ' hr ago';
        }

        return (int) floor((int) $seconds / DAY_IN_SECONDS) . ' d ago';
    }

    private function priority_state(string $priority): string
    {
        if (in_array($priority, ['critical', 'high'], true)) {
            return 'bad';
        }
        if ('medium' === $priority) {
            return 'warning';
        }

        return 'neutral';
    }

    private function notice(): void
    {
        if ('full_refresh_queued' !== sanitize_key($_GET['aisea_notice'] ?? '')) {
            return;
        }
        echo '<div class="notice notice-success is-dismissible"><p>Read-only refresh queued. WordPress will collect configured sources in the background; this dashboard updates from each saved snapshot.</p></div>';
    }
}

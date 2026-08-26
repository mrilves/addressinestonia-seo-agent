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
                <p><strong>Current phase:</strong> <?php echo esc_html($report['current_phase'] ?? ''); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['summary']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['gate']); ?></p>
            </div>

            <div class="aisea-card">
                <h2>Recorded phase gates</h2>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Gate</th>
                        <th>Status</th>
                        <th>Decision</th>
                        <th>Recorded</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach (['task_minus_one' => 'Task -1', 'phase_zero' => 'Phase 0'] as $key => $label): ?>
                        <?php $gate = (array) ($report['project_state'][$key] ?? []); ?>
                        <tr>
                            <td><?php echo esc_html($label); ?></td>
                            <td><?php echo esc_html((string) ($gate['status'] ?? 'attention-required')); ?></td>
                            <td><?php echo esc_html((string) ($gate['decision'] ?? 'not-recorded')); ?></td>
                            <td><?php echo esc_html((string) ($gate['recorded_at'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="aisea-card">
                <h2>Top actions</h2>
                <p class="aisea-muted">At most three actions are shown to protect owner time. Every action remains review-only.</p>
                <?php foreach ((array) ($report['top_actions'] ?? []) as $action): ?>
                    <div class="aisea-card">
                        <h3><?php echo esc_html(strtoupper((string) ($action['priority'] ?? 'review')) . ': ' . (string) ($action['target'] ?? 'Review')); ?></h3>
                        <p><strong>Reason:</strong> <?php echo esc_html((string) ($action['reason'] ?? '')); ?></p>
                        <p><strong>Expected impact:</strong> <?php echo esc_html((string) ($action['expected_impact'] ?? '')); ?></p>
                        <p><strong>Effort:</strong> <?php echo esc_html((string) ($action['effort'] ?? '')); ?> &nbsp; <strong>Approval:</strong> <?php echo esc_html((string) ($action['approval_status'] ?? '')); ?></p>
                        <p class="aisea-muted"><strong>Legal-risk warning:</strong> <?php echo esc_html((string) ($action['legal_risk_warning'] ?? '')); ?></p>
                        <p class="aisea-muted"><strong>Suggested next step:</strong> <?php echo esc_html((string) ($action['suggested_next_step'] ?? '')); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="aisea-card">
                <h2>Evidence sources</h2>
                <p class="aisea-muted">This table reads saved, sanitized connector state. Opening this page does not call Google or refresh WooCommerce evidence.</p>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Source</th>
                        <th>Role</th>
                        <th>State</th>
                        <th>Freshness</th>
                        <th>Captured</th>
                        <th>Next action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ((array) ($report['data_sources'] ?? []) as $source): ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html((string) ($source['label'] ?? '')); ?></strong><br>
                                <span class="aisea-muted"><?php echo esc_html((string) ($source['mode'] ?? '')); ?></span>
                            </td>
                            <td><?php echo esc_html((string) ($source['role'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($source['state'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($source['freshness'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($source['captured_at'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($source['next_action'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php $analytics = (array) ($report['analytics_report'] ?? []); ?>
            <div class="aisea-card">
                <h2>Current analytics snapshot</h2>
                <div class="aisea-grid">
                    <div>
                        <p><strong>Status</strong></p>
                        <p><?php echo esc_html((string) ($analytics['status'] ?? 'LOCAL-ONLY')); ?></p>
                    </div>
                    <div>
                        <p><strong>Page views</strong></p>
                        <p><?php echo esc_html((string) ($analytics['pageviews']['page_view_events'] ?? 0)); ?></p>
                    </div>
                    <div>
                        <p><strong>Pricing views</strong></p>
                        <p><?php echo esc_html((string) ($analytics['pageviews']['pricing_page_views'] ?? 0)); ?></p>
                    </div>
                    <div>
                        <p><strong>Sessions</strong></p>
                        <p><?php echo esc_html((string) ($analytics['pageviews']['sessions'] ?? 0)); ?></p>
                    </div>
                </div>
                <p class="aisea-muted"><strong>Window:</strong> <?php echo esc_html((string) ($analytics['window']['rule'] ?? 'waiting for a saved GA4 snapshot')); ?></p>
            </div>

            <div class="aisea-card">
                <h2>Implemented capability map</h2>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Capability</th>
                        <th>Status</th>
                        <th>Source</th>
                        <th>Boundary</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ((array) ($report['capabilities'] ?? []) as $capability): ?>
                        <tr>
                            <td><strong><?php echo esc_html((string) ($capability['signal'] ?? '')); ?></strong><br><span class="aisea-muted"><?php echo esc_html((string) ($capability['family'] ?? '')); ?></span></td>
                            <td><?php echo esc_html((string) ($capability['status'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($capability['source'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($capability['note'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="aisea-card">
                <h2>Local content inventory</h2>
                <?php if (!empty($report['inventory']['available'])): ?>
                    <p class="aisea-muted">Published counts remain visible for all public post types. Revenue coverage and crawl analysis include only posts, pages, and products, preventing builder and email templates from inflating business-page findings.</p>
                    <table class="aisea-table">
                        <thead>
                        <tr>
                            <th>Post type</th>
                            <th>Analysis scope</th>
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
                                <td><?php echo !empty($row['included_in_analysis']) ? 'business content' : 'count only'; ?></td>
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
                <?php $blocking_rows = (array) ($report['crawl_audit']['blocking_rows'] ?? []); ?>
                <?php $review_rows = array_values(array_filter((array) ($report['crawl_audit']['rows'] ?? []), static function (array $row): bool { return !empty($row['flags']); })); ?>
                <p class="aisea-muted"><strong>Discovery-page blockers:</strong> <?php echo esc_html((string) count($blocking_rows)); ?>. Thin-content, duplicate-title, and general noindex signals remain review prompts unless they affect a discovery page.</p>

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

                <?php if (!empty($review_rows)): ?>
                    <h3>Business-page review queue</h3>
                    <p class="aisea-muted">The first 12 flagged rows are shown. Review each page before changing a noindex setting or rewriting content.</p>
                    <table class="aisea-table">
                        <thead>
                        <tr>
                            <th>Page</th>
                            <th>Path</th>
                            <th>Signal</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach (array_slice($review_rows, 0, 12) as $row): ?>
                            <tr>
                                <td>
                                    <?php if (!empty($row['permalink'])): ?>
                                        <a href="<?php echo esc_url((string) $row['permalink']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html((string) ($row['title'] ?? '')); ?></a>
                                    <?php else: ?>
                                        <?php echo esc_html((string) ($row['title'] ?? '')); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html((string) ($row['slug'] ?? '')); ?></td>
                                <td><?php echo esc_html(implode(', ', (array) ($row['flags'] ?? []))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>Connector configuration summary</h2>
                <?php $connector_counts = (array) ($report['connector_summary']['counts'] ?? []); ?>
                <p><strong>Status:</strong> <?php echo esc_html((string) ($report['connector_summary']['status'] ?? 'unknown')); ?></p>
                <p><strong>Enabled:</strong> <?php echo esc_html((string) ($connector_counts['enabled'] ?? 0)); ?> &nbsp; <strong>Passed tests:</strong> <?php echo esc_html((string) ($connector_counts['passed'] ?? 0)); ?> &nbsp; <strong>Warnings:</strong> <?php echo esc_html((string) ($connector_counts['warnings'] ?? 0)); ?> &nbsp; <strong>Failures:</strong> <?php echo esc_html((string) ($connector_counts['failures'] ?? 0)); ?></p>
                <p class="aisea-muted">Counts contain no credentials and do not trigger connector tests.</p>
            </div>

            <div class="aisea-card">
                <h2>Next step</h2>
                <p class="aisea-muted"><?php echo esc_html($report['next_step']); ?></p>
            </div>
        </div>
        <?php
    }
}

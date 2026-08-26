<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorSnapshotRepository;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\ContentInventory;
use AddressInEstoniaSEOAgent\Support\CrawlAudit;
use AddressInEstoniaSEOAgent\Support\Ga4ReadOnlyAdapter;
use AddressInEstoniaSEOAgent\Support\ReconciliationSummary;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneDecisionRepository;
use AddressInEstoniaSEOAgent\Support\WooCommerceOrderAdapter;

final class ReconciliationSummaryPage
{
    private Logger $logger;
    private ReconciliationSummary $summary;
    private WooCommerceOrderAdapter $woocommerce_orders;
    private Ga4ReadOnlyAdapter $ga4;
    private TaskMinusOneDecisionRepository $decisions;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $inventory = new ContentInventory();
        $crawl = new CrawlAudit($inventory);
        $settings = new ConnectorSettingsRepository();
        $snapshots = new ConnectorSnapshotRepository();
        $this->woocommerce_orders = new WooCommerceOrderAdapter($settings, $snapshots);
        $this->ga4 = new Ga4ReadOnlyAdapter($settings, $snapshots);
        $this->decisions = new TaskMinusOneDecisionRepository();
        $this->summary = new ReconciliationSummary(
            $settings,
            $snapshots,
            $inventory,
            $crawl,
            $this->woocommerce_orders,
            $this->ga4
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $this->logger->log('Reconciliation summary screen viewed.');
        $report = $this->summary->build();
        $woocommerce = $report['woocommerce'] ?? $this->woocommerce_orders->summary();
        $ga4 = $report['ga4'] ?? $this->ga4->summary();
        $task_minus_one = $report['task_minus_one'] ?? [];
        $latest = $woocommerce['latest'] ?? [];
        $aggregates = $latest['aggregates'] ?? [];
        $ga4_latest = $ga4['latest'] ?? [];
        $ga4_funnel = $ga4_latest['funnel'] ?? [];
        $ga4_revenue = $ga4_latest['revenue'] ?? [];
        $ga4_quality = $report['ga4_evidence_quality'] ?? [];
        $search_console = $report['search_console'] ?? [];
        $diagnostics = $task_minus_one['diagnostics'] ?? [];
        $notice = sanitize_key($_GET['aisea_notice'] ?? '');
        $decision_history = $this->decisions->history_rows();
        ?>
        <div class="wrap aisea-wrap">
            <div class="aisea-page-header"><div><p class="aisea-eyebrow">Commerce evidence</p><h1>Tracking &amp; Revenue</h1><p class="aisea-lead">WooCommerce revenue truth reconciled with GA4 purchase and funnel evidence.</p></div><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aisea-dashboard')); ?>">← Overview</a></div>

            <?php if ('woocommerce_snapshot_available' === $notice): ?>
                <div class="notice notice-success is-dismissible"><p>WooCommerce local order snapshot refreshed.</p></div>
            <?php elseif ('woocommerce_snapshot_disabled' === $notice): ?>
                <div class="notice notice-warning is-dismissible"><p>WooCommerce snapshot was not refreshed because the connector is disabled.</p></div>
            <?php elseif ('woocommerce_snapshot_unavailable' === $notice || 'woocommerce_snapshot_error' === $notice): ?>
                <div class="notice notice-warning is-dismissible"><p>WooCommerce local order snapshot could not be refreshed in this WordPress runtime.</p></div>
            <?php elseif ('ga4_snapshot_available' === $notice): ?>
                <div class="notice notice-success is-dismissible"><p>GA4 read-only snapshot refreshed.</p></div>
            <?php elseif (in_array($notice, ['ga4_snapshot_disabled', 'ga4_snapshot_not-configured', 'ga4_snapshot_auth-failed', 'ga4_snapshot_auth-unavailable', 'ga4_snapshot_api-failed', 'ga4_snapshot_api-unavailable'], true)): ?>
                <div class="notice notice-warning is-dismissible"><p>GA4 snapshot was not available. Review the connector settings and test result.</p></div>
            <?php elseif ('search_console_snapshot_available' === $notice): ?>
                <div class="notice notice-success is-dismissible"><p>Search Console read-only snapshot refreshed.</p></div>
            <?php elseif (in_array($notice, ['search_console_snapshot_disabled', 'search_console_snapshot_not-configured', 'search_console_snapshot_auth-failed', 'search_console_snapshot_auth-unavailable', 'search_console_snapshot_api-failed', 'search_console_snapshot_api-unavailable'], true)): ?>
                <div class="notice notice-warning is-dismissible"><p>Search Console snapshot was not available. Review the connector settings and test result.</p></div>
            <?php elseif ('task_minus_one_decision_saved' === $notice): ?>
                <div class="notice notice-success is-dismissible"><p>Task -1 decision recorded for review.</p></div>
            <?php elseif ('task_minus_one_decision_blocked' === $notice): ?>
                <div class="notice notice-error is-dismissible"><p>GO was blocked: the threshold, currency, and GA4 evidence gates must all pass.</p></div>
            <?php elseif ('task_minus_one_decision_invalid' === $notice): ?>
                <div class="notice notice-error is-dismissible"><p>Choose GO, NO-GO, or HOLD before saving the Task -1 decision.</p></div>
            <?php endif; ?>

            <div class="aisea-card">
                <p><strong>Status:</strong> <?php echo esc_html($report['status']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['summary']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['gate']); ?></p>
                <p class="aisea-muted"><strong>Window:</strong> <?php echo esc_html($report['window_rule']); ?></p>
                <p class="aisea-muted"><strong>Freshness:</strong> <?php echo esc_html($report['freshness_rule']); ?></p>
            </div>

            <div class="aisea-card">
                <h2>WooCommerce paid-order snapshot</h2>
                <p><strong>Status:</strong> <?php echo esc_html($woocommerce['status'] ?? 'not-refreshed'); ?></p>
                <p class="aisea-muted">Read-only local order evidence for the <?php echo esc_html((string) ($report['window_rule'] ?? 'configured reconciliation window')); ?>. No order data is changed.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('aisea_refresh_woocommerce_snapshot'); ?>
                    <input type="hidden" name="action" value="aisea_refresh_woocommerce_snapshot">
                    <button type="submit" class="button button-primary">Refresh local WooCommerce snapshot</button>
                </form>

                <?php if (!empty($latest)): ?>
                    <p class="aisea-muted"><strong>Captured:</strong> <?php echo esc_html($latest['captured_at'] ?? ''); ?></p>
                    <div class="aisea-grid">
                        <div class="aisea-card">
                            <h3>Paid orders</h3>
                            <p><strong><?php echo esc_html((string) ($aggregates['paid_order_count'] ?? 0)); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>PayPal-method orders</h3>
                            <p><strong><?php echo esc_html((string) ($aggregates['paypal_order_count'] ?? 0)); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>Currencies</h3>
                            <p><strong><?php echo esc_html((string) count((array) ($aggregates['revenue_by_currency'] ?? []))); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>Countries</h3>
                            <p><strong><?php echo esc_html((string) count((array) ($aggregates['countries'] ?? []))); ?></strong></p>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="aisea-muted">No local WooCommerce snapshot has been captured yet.</p>
                <?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>GA4 purchase and funnel snapshot</h2>
                <p><strong>Status:</strong> <?php echo esc_html($ga4['status'] ?? 'not-refreshed'); ?></p>
                <p class="aisea-muted">Read-only GA4 Data API evidence for the same <?php echo esc_html((string) ($report['window_rule'] ?? 'configured reconciliation window')); ?>. The refresh exchanges an OAuth token but does not store it or change GA4.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('aisea_refresh_ga4_snapshot'); ?>
                    <input type="hidden" name="action" value="aisea_refresh_ga4_snapshot">
                    <button type="submit" class="button button-primary">Refresh GA4 read-only snapshot</button>
                </form>

                <?php if (!empty($ga4_latest)): ?>
                    <p class="aisea-muted"><strong>Captured:</strong> <?php echo esc_html($ga4_latest['captured_at'] ?? ''); ?></p>
                    <div class="aisea-grid">
                        <div class="aisea-card">
                            <h3>Pricing views</h3>
                            <p><strong><?php echo esc_html((string) ($ga4_funnel['pricing_page_view'] ?? 0)); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>Checkout starts</h3>
                            <p><strong><?php echo esc_html((string) ($ga4_funnel['checkout_started'] ?? 0)); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>Purchases</h3>
                            <p><strong><?php echo esc_html((string) ($ga4_funnel['purchase'] ?? 0)); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>Purchase revenue</h3>
                            <p><strong><?php echo esc_html((string) ($ga4_revenue['purchase_revenue'] ?? 0)); ?></strong></p>
                            <p class="aisea-muted"><?php echo esc_html($ga4_revenue['currency'] ?? ''); ?></p>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="aisea-muted">No GA4 snapshot has been captured yet.</p>
                <?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>Task -1 reconciliation decision</h2>
                <p><strong>Threshold result:</strong> <?php echo esc_html($task_minus_one['threshold_result']['label'] ?? 'NOT READY'); ?></p>
                <p><strong>Final decision:</strong> <?php echo esc_html($task_minus_one['final_decision'] ?? 'NOT-READY'); ?></p>
                <p class="aisea-muted">The final decision uses WooCommerce as the commerce source of truth; payment-method metadata is supporting context only.</p>
                <div class="aisea-grid">
                    <div class="aisea-card">
                        <h3>GA4 purchase coverage</h3>
                        <p><strong><?php echo esc_html((string) ($task_minus_one['match']['purchase_match_percentage'] ?? 'n/a')); ?><?php echo null !== ($task_minus_one['match']['purchase_match_percentage'] ?? null) ? '%' : ''; ?></strong></p>
                    </div>
                    <div class="aisea-card">
                        <h3>Matched transactions</h3>
                        <p><strong><?php echo esc_html((string) ($task_minus_one['match']['matched_transaction_count'] ?? 0)); ?></strong></p>
                    </div>
                    <div class="aisea-card">
                        <h3>Currency</h3>
                        <p><strong><?php echo esc_html($task_minus_one['currency']['status'] ?? 'not-verified'); ?></strong></p>
                    </div>
                </div>
                <p class="aisea-muted"><strong>Next step:</strong> <?php echo esc_html($task_minus_one['next_step'] ?? ''); ?></p>
            </div>

            <div class="aisea-card">
                <h2>GA4 evidence quality</h2>
                <p><strong>Status:</strong> <?php echo esc_html($ga4_quality['status'] ?? 'BLOCKED'); ?></p>
                <p class="aisea-muted"><?php echo esc_html($ga4_quality['next_step'] ?? ''); ?></p>
                <p><strong>Blocked checks:</strong> <?php echo esc_html((string) ($ga4_quality['blocked_count'] ?? 0)); ?> &nbsp; <strong>Warnings:</strong> <?php echo esc_html((string) ($ga4_quality['warning_count'] ?? 0)); ?></p>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Check</th>
                        <th>Status</th>
                        <th>Evidence</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ((array) ($ga4_quality['checks'] ?? []) as $check): ?>
                        <tr>
                            <td><?php echo esc_html($check['label'] ?? ''); ?></td>
                            <td><?php echo esc_html(strtoupper((string) ($check['status'] ?? 'blocked'))); ?></td>
                            <td><?php echo esc_html($check['evidence'] ?? ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="aisea-card">
                <h2>Sanitized purchase-match diagnostics</h2>
                <p class="aisea-muted">Aggregate-only investigation aid. It excludes customer data, order IDs, and transaction IDs.</p>
                <p><strong>Status:</strong> <?php echo esc_html($diagnostics['status'] ?? 'not-ready'); ?></p>
                <?php if ('available' === ($diagnostics['status'] ?? '')): ?>
                    <div class="aisea-grid">
                        <div class="aisea-card">
                            <h3>Unmatched paid orders</h3>
                            <p><strong><?php echo esc_html((string) ($diagnostics['unmatched_paid_orders'] ?? 0)); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>Orders missing transaction ID</h3>
                            <p><strong><?php echo esc_html((string) ($diagnostics['orders_without_transaction_id'] ?? 0)); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>GA4 purchases missing transaction ID</h3>
                            <p><strong><?php echo esc_html((string) ($diagnostics['ga4_purchases_without_transaction_id'] ?? 0)); ?></strong></p>
                        </div>
                    </div>
                    <?php if (!empty($diagnostics['groups'])): ?>
                        <table class="aisea-table">
                            <thead>
                            <tr>
                                <th>Date</th>
                                <th>Payment method</th>
                                <th>Currency</th>
                                <th>Transaction ID</th>
                                <th>Unmatched orders</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ((array) $diagnostics['groups'] as $group): ?>
                                <tr>
                                    <td><?php echo esc_html($group['date'] ?? ''); ?></td>
                                    <td><?php echo esc_html($group['payment_method'] ?? ''); ?></td>
                                    <td><?php echo esc_html($group['currency'] ?? ''); ?></td>
                                    <td><?php echo esc_html($group['transaction_id'] ?? ''); ?></td>
                                    <td><?php echo esc_html((string) ($group['unmatched_orders'] ?? 0)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="aisea-muted">No unmatched-order groups were found.</p>
                    <?php endif; ?>
                    <p class="aisea-muted"><?php echo esc_html($diagnostics['privacy_note'] ?? ''); ?></p>
                <?php else: ?>
                    <p class="aisea-muted"><?php echo esc_html($diagnostics['privacy_note'] ?? 'Refresh both snapshots first.'); ?></p>
                <?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>Search Console discovery snapshot</h2>
                <p><strong>Status:</strong> <?php echo esc_html($search_console['status'] ?? 'not-refreshed'); ?></p>
                <p class="aisea-muted">Read-only Search Analytics evidence for query, page, country, and device discovery patterns. This does not contain checkout or revenue truth.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('aisea_refresh_search_console_snapshot'); ?>
                    <input type="hidden" name="action" value="aisea_refresh_search_console_snapshot">
                    <button type="submit" class="button button-primary">Refresh Search Console read-only snapshot</button>
                </form>
                <?php if (!empty($search_console['latest'])): ?>
                    <?php $search_latest = $search_console['latest']; ?>
                    <p class="aisea-muted"><strong>Captured:</strong> <?php echo esc_html($search_latest['captured_at'] ?? ''); ?></p>
                    <div class="aisea-grid">
                        <div class="aisea-card">
                            <h3>Query rows</h3>
                            <p><strong><?php echo esc_html((string) ($search_latest['row_counts']['query_opportunity'] ?? 0)); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>Landing-page rows</h3>
                            <p><strong><?php echo esc_html((string) ($search_latest['row_counts']['landing_pages'] ?? 0)); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>Clicks</h3>
                            <p><strong><?php echo esc_html((string) ($search_latest['totals']['clicks'] ?? 0)); ?></strong></p>
                        </div>
                        <div class="aisea-card">
                            <h3>Impressions</h3>
                            <p><strong><?php echo esc_html((string) ($search_latest['totals']['impressions'] ?? 0)); ?></strong></p>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="aisea-muted">No Search Console snapshot has been captured yet.</p>
                <?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>Record human decision</h2>
                <p class="aisea-muted">This records an owner-reviewed decision only. GO is blocked until all acceptance gates pass.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('aisea_save_task_minus_one_decision'); ?>
                    <input type="hidden" name="action" value="aisea_save_task_minus_one_decision">
                    <p>
                        <label for="aisea-task-minus-one-decision"><strong>Decision</strong></label><br>
                        <select name="decision" id="aisea-task-minus-one-decision">
                            <option value="hold">HOLD</option>
                            <option value="no-go">NO-GO</option>
                            <option value="go">GO</option>
                        </select>
                    </p>
                    <p>
                        <label for="aisea-task-minus-one-notes"><strong>Review notes</strong></label><br>
                        <textarea name="notes" id="aisea-task-minus-one-notes" rows="4" class="large-text" placeholder="Evidence gaps, decision rationale, or follow-up notes"></textarea>
                    </p>
                    <p>
                        <label for="aisea-task-minus-one-next-action"><strong>Next action</strong></label><br>
                        <input type="text" name="next_action" id="aisea-task-minus-one-next-action" class="regular-text" value="<?php echo esc_attr($task_minus_one['next_step'] ?? ''); ?>">
                    </p>
                    <p><button type="submit" class="button button-primary">Record Task -1 decision</button></p>
                </form>
            </div>

            <div class="aisea-card">
                <h2>Decision history</h2>
                <?php if (empty($decision_history)): ?>
                    <p class="aisea-muted">No human decision has been recorded.</p>
                <?php else: ?>
                    <table class="aisea-table">
                        <thead>
                        <tr>
                            <th>Saved</th>
                            <th>Decision</th>
                            <th>Threshold</th>
                            <th>Match</th>
                            <th>Guardrail</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($decision_history as $decision): ?>
                            <tr>
                                <td><?php echo esc_html($decision['saved_at'] ?? ''); ?></td>
                                <td><?php echo esc_html($decision['decision'] ?? ''); ?></td>
                                <td><?php echo esc_html($decision['threshold_result'] ?? ''); ?></td>
                                <td><?php echo esc_html(null === ($decision['match_percentage'] ?? null) ? 'n/a' : (string) $decision['match_percentage'] . '%'); ?></td>
                                <td><?php echo esc_html($decision['guardrail_status'] ?? ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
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

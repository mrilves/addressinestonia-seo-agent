<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\TopThreeRevenueGrowthReport;

final class TopThreeReportPage
{
    private Logger $logger;
    private TopThreeRevenueGrowthReport $report;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->report = new TopThreeRevenueGrowthReport();
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $this->logger->log('Top 3 revenue growth report viewed.');
        $report = $this->report->build();
        ?>
        <div class="wrap aisea-wrap">
            <div class="aisea-page-header"><div><p class="aisea-eyebrow">Growth decisions</p><h1><?php echo esc_html($report['title']); ?></h1><p class="aisea-lead">Three evidence-backed actions, kept separate from implementation and publishing.</p></div><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aisea-dashboard')); ?>">← Overview</a></div>
            <?php $this->notice(); ?>
            <div class="aisea-card">
                <p><span class="aisea-badge aisea-badge-neutral"><?php echo esc_html($report['status']); ?></span> <span class="aisea-badge aisea-badge-<?php echo 'evidence-backed' === ($report['evidence_mode'] ?? '') ? 'good' : 'warning'; ?>"><?php echo esc_html($report['evidence_mode']); ?></span></p>
                <p class="aisea-muted"><?php echo esc_html($report['summary']); ?></p>
                <p class="aisea-muted"><strong>Window:</strong> <?php echo esc_html($report['window']); ?></p>
            </div>

            <?php $retention = (array) ($report['evidence_retention'] ?? []); ?>
            <div class="aisea-card aisea-observation-policy">
                <div class="aisea-card-heading"><div><p class="aisea-eyebrow">Change control</p><h2>Observe before changing again</h2></div><span class="aisea-badge aisea-badge-good">Manual changes only</span></div>
                <div class="aisea-policy-grid">
                    <div><strong>42 days</strong><span>SEO and page-performance actions</span></div>
                    <div><strong>84 days</strong><span>GEO, LLM, and AI-citation actions</span></div>
                    <div><strong><?php echo esc_html((string) ($retention['weekly_limit'] ?? 52)); ?> weeks</strong><span>compact weekly checkpoints</span></div>
                    <div><strong><?php echo esc_html((string) ($retention['monthly_limit'] ?? 24)); ?> months</strong><span>compact monthly checkpoints</span></div>
                </div>
                <p class="aisea-muted">Evidence continues refreshing automatically. Completed work is not reopened during its observation lock, and after the lock it returns for review only when a material quantitative threshold is crossed.</p>
            </div>

            <div class="aisea-card">
                <h2>Evidence inputs</h2>
                <table class="aisea-table">
                    <thead><tr><th>Input</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach (($report['inputs'] ?? []) as $input => $status): ?>
                        <tr><td><?php echo esc_html(str_replace('_', ' ', (string) $input)); ?></td><td><?php echo esc_html((string) $status); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php $clarity = (array) ($report['clarity_evidence'] ?? []); ?>
            <details class="aisea-card aisea-details">
                <summary>Clarity page-level UX evidence <span class="aisea-badge aisea-badge-<?php echo 'available' === ($clarity['status'] ?? '') ? 'good' : 'warning'; ?>"><?php echo esc_html((string) ($clarity['status'] ?? 'not-refreshed')); ?></span></summary>
                <p><strong>Status:</strong> <?php echo esc_html((string) ($clarity['status'] ?? 'not-refreshed')); ?></p>
                <p class="aisea-muted"><strong>Captured:</strong> <?php echo esc_html((string) ($clarity['captured_at'] ?? '')); ?><?php if (!empty($clarity['window']['rule'])): ?> &nbsp; <strong>Window:</strong> <?php echo esc_html((string) $clarity['window']['rule']); ?><?php endif; ?></p>
                <p class="aisea-muted">The displayed friction score is an internal weighted prioritisation signal. It is not a Microsoft metric and does not prove a defect, intent, conversion effect, or revenue impact.</p>
                <?php if (empty($clarity['top_page_signals'])): ?>
                    <p class="aisea-muted">No saved page-level Clarity evidence is available.</p>
                <?php else: ?>
                    <table class="aisea-table">
                        <thead><tr><th>Page</th><th>Page sessions</th><th>Internal score</th><th>Signal</th><th>Dead click</th><th>Rage click</th><th>Quick back</th><th>Script error</th></tr></thead>
                        <tbody>
                        <?php foreach ((array) $clarity['top_page_signals'] as $page): ?>
                            <tr>
                                <td><?php echo esc_html((string) ($page['path'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($page['page_session_observations'] ?? 0)); ?></td>
                                <td><?php echo esc_html(number_format_i18n((float) ($page['friction_score'] ?? 0), 2)); ?></td>
                                <td><?php echo esc_html((string) ($page['signal_level'] ?? '')); ?></td>
                                <td><?php echo esc_html($this->rate($page['dead_click_rate'] ?? null)); ?></td>
                                <td><?php echo esc_html($this->rate($page['rage_click_rate'] ?? null)); ?></td>
                                <td><?php echo esc_html($this->rate($page['quick_back_rate'] ?? null)); ?></td>
                                <td><?php echo esc_html($this->rate($page['script_error_rate'] ?? null)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </details>

            <details class="aisea-card aisea-details">
                <summary>Tracked buyer-intent keywords</summary>
                <?php $keywords = (array) ($report['keyword_tracking'] ?? []); ?>
                <p><strong>Status:</strong> <?php echo esc_html((string) ($keywords['status'] ?? 'awaiting-snapshot')); ?></p>
                <p class="aisea-muted"><?php echo esc_html((string) ($keywords['summary'] ?? '')); ?></p>
                <p class="aisea-muted"><strong>Latest captured:</strong> <?php echo esc_html((string) ($keywords['current_captured_at'] ?? '')); ?><?php if (!empty($keywords['previous_captured_at'])): ?> &nbsp; <strong>Compared with:</strong> <?php echo esc_html((string) $keywords['previous_captured_at']); ?><?php endif; ?></p>
                <?php if (empty($keywords['tracked_keywords'])): ?>
                    <p class="aisea-muted">No buyer-intent query/page pairs are available in the saved Search Console evidence yet.</p>
                <?php else: ?>
                    <table class="aisea-table">
                        <thead>
                        <tr><th>Keyword / query</th><th>Landing page</th><th>Clicks</th><th>Impressions</th><th>CTR</th><th>Avg. position</th><th>Opportunity</th><th>Change</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ((array) $keywords['tracked_keywords'] as $keyword): ?>
                            <tr>
                                <td><?php echo esc_html((string) ($keyword['query'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($keyword['target_page'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($keyword['clicks'] ?? 0)); ?></td>
                                <td><?php echo esc_html((string) ($keyword['impressions'] ?? 0)); ?></td>
                                <td><?php echo esc_html(number_format_i18n((float) ($keyword['ctr'] ?? 0), 2) . '%'); ?></td>
                                <td><?php echo esc_html(number_format_i18n((float) ($keyword['position'] ?? 0), 2)); ?></td>
                                <td><?php echo esc_html($this->opportunity((array) $keyword)); ?></td>
                                <td><?php echo esc_html($this->keyword_change((array) $keyword)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <p class="aisea-muted">Changes compare two saved rolling Search Console windows of the same length. They are monitoring signals, not next-day instructions. Positive position change means the average numeric position improved.</p>
            </details>

            <div class="aisea-card">
                <h2>Top 3 actions</h2>
                <p class="aisea-muted">Record work manually after it is approved and carried out. Completing an action freezes its baseline and starts the applicable 42- or 84-day observation lock.</p>
                <?php if (empty($report['top_actions'])): ?>
                    <p class="aisea-muted">No active actions remain for the current evidence. See the completed-action log below.</p>
                <?php else: ?>
                <table class="aisea-table">
                    <thead>
                    <tr><th>Score</th><th>Priority</th><th>Lifecycle</th><th>Reason</th><th>Target page</th><th>Query</th><th>Effort</th><th>Approval</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach (($report['top_actions'] ?? []) as $action): ?>
                        <tr>
                            <td><?php echo esc_html((string) ($action['priority_score'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($action['priority'] ?? '')); ?></td>
                            <td>
                                <?php echo esc_html((string) ($action['lifecycle']['status'] ?? 'open')); ?>
                                <?php if (!empty($action['lifecycle']['recorded_at'])): ?><br><span class="aisea-muted"><?php echo esc_html((string) $action['lifecycle']['recorded_at']); ?></span><?php endif; ?>
                                <?php $this->render_observation((array) ($action['lifecycle']['observation'] ?? [])); ?>
                            </td>
                            <td><?php echo esc_html((string) ($action['reason'] ?? '')); ?></td>
                            <td>
                                <?php if (!empty($action['target_page'])): ?><a href="<?php echo esc_url((string) $action['target_page']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html((string) $action['target_page']); ?></a><?php endif; ?>
                            </td>
                            <td><?php echo esc_html((string) ($action['target_keyword_query'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($action['effort'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($action['approval_status'] ?? '')); ?></td>
                        </tr>
                        <tr>
                            <td colspan="8" class="aisea-muted"><strong>Evidence:</strong> <?php echo esc_html((string) ($action['evidence'] ?? '')); ?> <strong>Impact:</strong> <?php echo esc_html((string) ($action['expected_impact'] ?? '')); ?> <strong>Next:</strong> <?php echo esc_html((string) ($action['suggested_next_step'] ?? '')); ?> <strong>Legal warning:</strong> <?php echo esc_html((string) ($action['legal_risk_warning'] ?? '')); ?></td>
                        </tr>
                        <?php if (!empty($action['keyword_tracking'])): ?>
                            <tr>
                                <td colspan="8" class="aisea-muted"><strong>Keyword movement:</strong> <?php echo esc_html($this->keyword_change((array) $action['keyword_tracking'])); ?></td>
                            </tr>
                        <?php endif; ?>
                        <tr>
                            <td colspan="8">
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <?php wp_nonce_field('aisea_save_top_three_action'); ?>
                                    <input type="hidden" name="action" value="aisea_save_top_three_action">
                                    <input type="hidden" name="action_key" value="<?php echo esc_attr((string) ($action['action_key'] ?? '')); ?>">
                                    <label>
                                        <strong>Record status</strong><br>
                                        <select name="status">
                                            <option value="in-progress">In progress</option>
                                            <option value="completed">Completed</option>
                                            <option value="monitor">Monitor</option>
                                            <option value="dismissed">Dismissed</option>
                                        </select>
                                    </label>
                                    <label>
                                        <strong>Observation type</strong><br>
                                        <select name="observation_kind">
                                            <option value="seo" <?php selected('seo', (string) ($action['observation_policy']['kind'] ?? 'seo')); ?>>SEO / page performance — 42 days</option>
                                            <option value="geo" <?php selected('geo', (string) ($action['observation_policy']['kind'] ?? 'seo')); ?>>GEO / LLM / AI visibility — 84 days</option>
                                        </select>
                                    </label>
                                    <label>
                                        <strong>What changed</strong><br>
                                        <textarea name="change_summary" rows="3" cols="50" maxlength="1200" placeholder="Required when marking completed or dismissed."></textarea>
                                    </label>
                                    <label>
                                        <strong>Validation note</strong><br>
                                        <textarea name="validation_note" rows="3" cols="50" maxlength="1200" placeholder="Optional: what you checked after the change."></textarea>
                                    </label>
                                    <p><button type="submit" class="button button-secondary">Save action update</button> <span class="aisea-muted">This records a note and freezes a compact baseline. It does not edit the page or refresh Google data.</span></p>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>Completed and monitored actions</h2>
                <?php if (empty($report['completed_actions'])): ?>
                    <p class="aisea-muted">No completed or monitored action is recorded for the current evidence.</p>
                <?php else: ?>
                    <table class="aisea-table">
                        <thead><tr><th>Status</th><th>Observation</th><th>Target</th><th>Query</th><th>Recorded</th><th>What changed</th><th>Validation</th></tr></thead>
                        <tbody>
                        <?php foreach ((array) $report['completed_actions'] as $action): ?>
                            <?php $lifecycle = (array) ($action['lifecycle'] ?? []); ?>
                            <tr>
                                <td><?php echo esc_html((string) ($lifecycle['status'] ?? '')); ?></td>
                                <td><?php $this->render_observation((array) ($lifecycle['observation'] ?? [])); ?></td>
                                <td><?php echo esc_html((string) ($action['target_page'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($action['target_keyword_query'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($lifecycle['recorded_at'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($lifecycle['change_summary'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($lifecycle['validation_note'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>Recorded action history</h2>
                <p class="aisea-muted">This permanent local log retains action notes even if the action is no longer in the current Top 3. Keyword movement is the latest saved Search Console comparison only; it does not prove that a recorded change caused a result.</p>
                <?php if (empty($report['action_history'])): ?>
                    <p class="aisea-muted">No action records have been saved yet.</p>
                <?php else: ?>
                    <table class="aisea-table">
                        <thead><tr><th>Recorded</th><th>Status</th><th>Observation</th><th>Target</th><th>Query</th><th>What changed</th><th>Validation</th><th>Current evidence</th><th>Latest keyword movement</th></tr></thead>
                        <tbody>
                        <?php foreach ((array) $report['action_history'] as $record): ?>
                            <tr>
                                <td><?php echo esc_html((string) ($record['recorded_at'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($record['status'] ?? '')); ?></td>
                                <td><?php $this->render_observation((array) ($record['observation'] ?? [])); ?></td>
                                <td><?php echo esc_html((string) ($record['target_page'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($record['target_keyword_query'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($record['change_summary'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($record['validation_note'] ?? '')); ?></td>
                                <td><?php echo esc_html($this->tracking_state((string) ($record['tracking_state'] ?? ''))); ?></td>
                                <td><?php echo esc_html($this->history_keyword_movement((array) ($record['keyword_tracking'] ?? []))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>Guardrails</h2>
                <ul>
                <?php foreach (($report['guardrails'] ?? []) as $guardrail): ?>
                    <li><?php echo esc_html((string) $guardrail); ?></li>
                <?php endforeach; ?>
                </ul>
                <p class="aisea-muted"><strong>Next step:</strong> <?php echo esc_html($report['next_step']); ?></p>
            </div>
        </div>
        <?php
    }

    private function keyword_change(array $keyword): string
    {
        $status = (string) ($keyword['change_status'] ?? 'not-compared');
        if ('not-compared' === $status) {
            return 'No comparable earlier saved Search Console snapshot yet.';
        }

        if ('new-in-latest-window' === $status) {
            return 'New in the latest saved window.';
        }

        return 'Clicks ' . $this->signed((float) ($keyword['clicks_change'] ?? 0), 0)
            . '; impressions ' . $this->signed((float) ($keyword['impressions_change'] ?? 0), 0)
            . '; CTR ' . $this->signed((float) ($keyword['ctr_change'] ?? 0), 2) . ' pp'
            . '; position ' . $this->signed((float) ($keyword['position_change'] ?? 0), 2) . '.';
    }

    private function opportunity(array $keyword): string
    {
        $score = (int) ($keyword['opportunity_score'] ?? 0);
        if ($score < 1) {
            return 'No high-confidence signal';
        }

        $flags = implode(', ', (array) ($keyword['opportunity_flags'] ?? []));
        return 'Score ' . $score . ($flags ? ': ' . $flags : '');
    }

    private function tracking_state(string $state): string
    {
        $labels = [
            'current-evidence-unchanged' => 'Current action; evidence unchanged',
            'current-evidence-changed' => 'Current action; evidence changed',
            'not-currently-prioritised' => 'Not in the current Top 3',
        ];

        return $labels[$state] ?? 'No current evidence match';
    }

    private function history_keyword_movement(array $keyword): string
    {
        if (empty($keyword)) {
            return 'No matching buyer-intent query/page pair in the latest saved Search Console evidence.';
        }

        return $this->keyword_change($keyword);
    }

    private function render_observation(array $observation): void
    {
        $state = (string) ($observation['state'] ?? 'not-started');
        if (in_array($state, ['not-started', 'not-applicable'], true)) {
            return;
        }

        $days = max(1, (int) ($observation['days'] ?? 42));
        $day = max(0, min($days, (int) ($observation['day'] ?? 0)));
        $percent = min(100, max(0, (int) round(($day / $days) * 100)));
        $badge = 'monitoring' === $state ? 'warning' : ('complete-material-change' === $state ? 'warning' : 'good');
        $label = 'monitoring' === $state
            ? 'Day ' . $day . ' of ' . $days
            : ('complete-material-change' === $state ? 'Material review due' : 'Observation complete');
        ?>
        <div class="aisea-observation-state">
            <span class="aisea-badge aisea-badge-<?php echo esc_attr($badge); ?>"><?php echo esc_html($label); ?></span>
            <div class="aisea-progress" aria-label="<?php echo esc_attr($label); ?>"><span style="width: <?php echo esc_attr((string) $percent); ?>%"></span></div>
            <small><?php echo esc_html((string) ($observation['label'] ?? 'SEO / page performance')); ?><?php if (!empty($observation['monitor_until'])): ?> · until <?php echo esc_html((string) $observation['monitor_until']); ?><?php endif; ?></small>
            <?php if ('complete-insufficient-baseline' === $state): ?><small>Legacy record: no frozen quantitative baseline is available, so it was not reopened automatically.</small><?php endif; ?>
            <?php if (!empty($observation['material_reasons'])): ?><small><?php echo esc_html(implode('; ', (array) $observation['material_reasons'])); ?></small><?php endif; ?>
        </div>
        <?php
    }

    private function rate($value): string
    {
        if (!is_numeric($value)) {
            return '—';
        }

        return number_format_i18n((float) $value, 2) . '%';
    }

    private function signed(float $value, int $decimals): string
    {
        $formatted = number_format_i18n(abs($value), $decimals);

        return ($value > 0 ? '+' : ($value < 0 ? '-' : '±')) . $formatted;
    }

    private function notice(): void
    {
        $code = sanitize_key($_GET['aisea_notice'] ?? '');
        $messages = [
            'top_three_action_saved' => ['success', 'Action update saved. Completed SEO work now observes 42 days and GEO / AI visibility work 84 days before material-change review.'],
            'top_three_action_summary_required' => ['error', 'Add a short “What changed” note before marking an action completed or dismissed.'],
            'top_three_action_missing' => ['error', 'The action is no longer present in the current evidence catalog. Refresh the report and review the current actions.'],
            'top_three_action_invalid' => ['error', 'The requested action update was not valid.'],
        ];

        if (!isset($messages[$code])) {
            return;
        }

        [$type, $message] = $messages[$code];
        printf('<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr($type), esc_html($message));
    }
}

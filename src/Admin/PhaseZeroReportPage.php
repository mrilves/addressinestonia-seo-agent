<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorRegistry;
use AddressInEstoniaSEOAgent\Support\Health;
use AddressInEstoniaSEOAgent\Support\PhaseZeroAnalyticsCleanup;
use AddressInEstoniaSEOAgent\Support\PhaseZeroDecisionRepository;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneChecklist;
use AddressInEstoniaSEOAgent\Support\TrackingHealthReport;

final class PhaseZeroReportPage
{
    private TrackingHealthReport $report;
    private PhaseZeroAnalyticsCleanup $cleanup;
    private PhaseZeroDecisionRepository $decisions;

    public function __construct(Logger $logger, Health $health)
    {
        $this->report = new TrackingHealthReport(
            $logger,
            $health,
            new TaskMinusOneChecklist(),
            new ConnectorRegistry()
        );
        $this->cleanup = new PhaseZeroAnalyticsCleanup();
        $this->decisions = new PhaseZeroDecisionRepository();
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $report = $this->report->build();
        $readiness = $report['phase_zero_readiness'] ?? [];
        $cleanup = $this->cleanup->build();
        $decision_history = $this->decisions->history_rows();
        $notice = sanitize_key($_GET['aisea_notice'] ?? '');
        ?>
        <div class="wrap aisea-wrap">
            <div class="aisea-page-header"><div><p class="aisea-eyebrow">Evidence and controls</p><h1>System Health</h1><p class="aisea-lead">Connector health, approved phase baselines, and the checks that protect revenue scoring.</p></div><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aisea-dashboard')); ?>">← Overview</a></div>

            <div class="aisea-card">
                <p><span class="aisea-badge aisea-badge-<?php echo 'Phase 1 active' === ($report['status'] ?? '') ? 'good' : 'warning'; ?>"><?php echo esc_html($report['status']); ?></span></p>
                <p><strong>Window:</strong> <?php echo esc_html($report['window']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['summary']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['gate']); ?></p>
            </div>

            <?php if ('phase_zero_decision_saved' === $notice): ?>
                <div class="notice notice-success is-dismissible"><p>Phase 0 decision recorded for review.</p></div>
            <?php elseif ('phase_zero_decision_blocked' === $notice): ?>
                <div class="notice notice-error is-dismissible"><p>Phase 0 COMPLETE was blocked because cleanup checks are not all passing.</p></div>
            <?php elseif ('phase_zero_decision_invalid' === $notice): ?>
                <div class="notice notice-error is-dismissible"><p>Choose COMPLETE or HOLD before saving the Phase 0 decision.</p></div>
            <?php endif; ?>

            <div class="aisea-card">
                <h2>Phase 0 readiness gate</h2>
                <p><strong><?php echo esc_html($readiness['status'] ?? 'NOT-READY'); ?></strong></p>
                <p class="aisea-muted"><?php echo esc_html($readiness['summary'] ?? 'Task -1 evidence has not been approved.'); ?></p>
                <p class="aisea-muted"><strong>Next allowed task:</strong> <?php echo esc_html($readiness['next_allowed_task'] ?? 'Task -1: Tracking Proof'); ?></p>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Check</th>
                        <th>Status</th>
                        <th>Evidence</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ((array) ($readiness['checks'] ?? []) as $check): ?>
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
                <h2>Phase 0 analytics cleanup</h2>
                <p><strong>Status:</strong> <?php echo esc_html($cleanup['status'] ?? 'BLOCKED-BY-TASK-MINUS-ONE'); ?></p>
                <p class="aisea-muted"><?php echo esc_html($cleanup['summary'] ?? ''); ?></p>
                <p class="aisea-muted"><strong>Next step:</strong> <?php echo esc_html($cleanup['next_step'] ?? ''); ?></p>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Check</th>
                        <th>Status</th>
                        <th>Evidence</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ((array) ($cleanup['checks'] ?? []) as $check): ?>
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
                <h2>Recorded Phase 0 completion</h2>
                <?php $completion = (array) ($cleanup['completion'] ?? []); ?>
                <p><strong><?php echo esc_html(!empty($completion['complete']) && empty($completion['stale']) ? 'COMPLETE' : (!empty($completion['stale']) ? 'STALE — REVIEW REQUIRED' : 'NOT RECORDED')); ?></strong></p>
                <p class="aisea-muted"><?php echo esc_html((string) ($completion['note'] ?? '')); ?></p>
                <?php if (!empty($completion['recorded_at'])): ?><p class="aisea-muted"><strong>Recorded:</strong> <?php echo esc_html((string) $completion['recorded_at']); ?></p><?php endif; ?>
                <?php if (!empty($completion['latest_evidence_at'])): ?><p class="aisea-muted"><strong>Latest saved evidence:</strong> <?php echo esc_html((string) $completion['latest_evidence_source'] . ' — ' . (string) $completion['latest_evidence_at']); ?></p><?php endif; ?>
            </div>

            <div class="aisea-card">
                <h2>Top Phase 0 actions</h2>
                <?php foreach ((array) ($cleanup['top_actions'] ?? []) as $action): ?>
                    <div class="aisea-card">
                        <p><strong><?php echo esc_html(strtoupper((string) ($action['priority'] ?? 'review'))); ?>:</strong> <?php echo esc_html($action['target'] ?? ''); ?></p>
                        <p class="aisea-muted"><strong>Reason:</strong> <?php echo esc_html($action['reason'] ?? ''); ?></p>
                        <p class="aisea-muted"><strong>Expected impact:</strong> <?php echo esc_html($action['expected_impact'] ?? ''); ?></p>
                        <p class="aisea-muted"><strong>Effort:</strong> <?php echo esc_html($action['effort'] ?? ''); ?> &nbsp; <strong>Approval:</strong> <?php echo esc_html($action['approval_status'] ?? ''); ?></p>
                        <p class="aisea-muted"><strong>Legal-risk warning:</strong> <?php echo esc_html($action['legal_risk_warning'] ?? ''); ?></p>
                        <p class="aisea-muted"><strong>Suggested next step:</strong> <?php echo esc_html($action['suggested_next_step'] ?? ''); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="aisea-card">
                <h2>Record Phase 0 decision</h2>
                <p class="aisea-muted">COMPLETE is blocked until all Phase 0 cleanup checks pass. A newer evidence snapshot requires a fresh human decision. HOLD may be recorded at any time for human review.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('aisea_save_phase_zero_decision'); ?>
                    <input type="hidden" name="action" value="aisea_save_phase_zero_decision">
                    <p>
                        <label for="aisea-phase-zero-decision"><strong>Decision</strong></label><br>
                        <select name="decision" id="aisea-phase-zero-decision">
                            <option value="hold">HOLD</option>
                            <option value="complete">COMPLETE</option>
                        </select>
                    </p>
                    <p>
                        <label for="aisea-phase-zero-notes"><strong>Review notes</strong></label><br>
                        <textarea name="notes" id="aisea-phase-zero-notes" rows="4" class="large-text" placeholder="Cleanup evidence, rationale, or follow-up notes"></textarea>
                    </p>
                    <p>
                        <label for="aisea-phase-zero-next-action"><strong>Next action</strong></label><br>
                        <input type="text" name="next_action" id="aisea-phase-zero-next-action" class="regular-text" value="<?php echo esc_attr($cleanup['next_step'] ?? ''); ?>">
                    </p>
                    <p><button type="submit" class="button button-primary">Record Phase 0 decision</button></p>
                </form>
            </div>

            <div class="aisea-card">
                <h2>Phase 0 decision history</h2>
                <?php if (empty($decision_history)): ?>
                    <p class="aisea-muted">No Phase 0 decision has been recorded.</p>
                <?php else: ?>
                    <table class="aisea-table">
                        <thead>
                        <tr><th>Saved</th><th>Decision</th><th>Guardrail</th><th>Blocking checks</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($decision_history as $decision): ?>
                            <tr>
                                <td><?php echo esc_html($decision['saved_at'] ?? ''); ?></td>
                                <td><?php echo esc_html($decision['decision'] ?? ''); ?></td>
                                <td><?php echo esc_html($decision['guardrail_status'] ?? ''); ?></td>
                                <td><?php echo esc_html((string) ($decision['blocking_checks'] ?? 0)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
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

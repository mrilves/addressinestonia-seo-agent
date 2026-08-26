<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\PhaseZeroAnalyticsCleanup;
use AddressInEstoniaSEOAgent\Support\PhaseZeroDecisionRepository;

final class PhaseZeroDecisionActions
{
    private Logger $logger;
    private PhaseZeroDecisionRepository $decisions;
    private PhaseZeroAnalyticsCleanup $cleanup;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->decisions = new PhaseZeroDecisionRepository();
        $this->cleanup = new PhaseZeroAnalyticsCleanup();
    }

    public function register(): void
    {
        add_action('admin_post_aisea_save_phase_zero_decision', [$this, 'save']);
    }

    public function save(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        check_admin_referer('aisea_save_phase_zero_decision');
        $decision = sanitize_key($_POST['decision'] ?? '');
        if (!in_array($decision, ['complete', 'hold'], true)) {
            $this->redirect('phase_zero_decision_invalid', 'error');
        }

        $report = $this->cleanup->build();
        $guardrail_status = 'complete' === $decision
            ? (!empty($report['phase_0_ready_for_completion']) ? 'passed' : 'blocked')
            : 'reviewer-recorded';

        if ('blocked' === $guardrail_status) {
            $this->logger->log('Phase 0 completion decision blocked by cleanup checks.');
            $this->redirect('phase_zero_decision_blocked', 'error');
        }

        $record = [
            'decision' => strtoupper($decision),
            'reviewer_id' => get_current_user_id(),
            'guardrail_status' => $guardrail_status,
            'blocking_checks' => count((array) ($report['blocking_checks'] ?? [])),
            'status_at_review' => (string) ($report['status'] ?? ''),
            'notes' => sanitize_textarea_field($_POST['notes'] ?? ''),
            'next_action' => sanitize_text_field($_POST['next_action'] ?? ($report['next_step'] ?? '')),
        ];

        $this->decisions->save($record);
        $this->logger->log('Phase 0 decision recorded.', [
            'decision' => $record['decision'],
            'guardrail_status' => $guardrail_status,
        ]);
        $this->redirect('phase_zero_decision_saved', 'success');
    }

    private function redirect(string $code, string $type): void
    {
        $url = add_query_arg([
            'page' => 'aisea-tracking-health',
            'aisea_notice' => $code,
            'aisea_notice_type' => $type,
        ], admin_url('admin.php'));

        wp_safe_redirect($url);
        exit;
    }
}

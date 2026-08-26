<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneDecisionRepository;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneReconciliation;

final class TaskMinusOneDecisionActions
{
    private Logger $logger;
    private TaskMinusOneDecisionRepository $decisions;
    private TaskMinusOneReconciliation $reconciliation;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->decisions = new TaskMinusOneDecisionRepository();
        $this->reconciliation = new TaskMinusOneReconciliation();
    }

    public function register(): void
    {
        add_action('admin_post_aisea_save_task_minus_one_decision', [$this, 'save']);
    }

    public function save(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        check_admin_referer('aisea_save_task_minus_one_decision');
        $decision = sanitize_key($_POST['decision'] ?? '');
        if (!in_array($decision, ['go', 'no-go', 'hold'], true)) {
            $this->redirect('task_minus_one_decision_invalid', 'error');
        }

        $report = $this->reconciliation->build();
        $guardrail_status = $this->guardrail_status($decision, $report);
        if ('blocked' === $guardrail_status) {
            $this->logger->log('Task -1 GO decision blocked by acceptance guardrails.');
            $this->redirect('task_minus_one_decision_blocked', 'error');
        }

        $record = [
            'decision' => strtoupper($decision),
            'reviewer_id' => get_current_user_id(),
            'reviewed_window' => (string) ($report['window_rule'] ?? ''),
            'threshold_result' => (string) ($report['threshold_result']['status'] ?? ''),
            'match_percentage' => $report['match']['purchase_match_percentage'] ?? null,
            'woocommerce_paid_orders' => (int) ($report['match']['woocommerce_paid_orders'] ?? 0),
            'ga4_purchase_events' => (int) ($report['match']['ga4_purchase_events'] ?? 0),
            'currency_status' => (string) ($report['currency']['status'] ?? ''),
            'guardrail_status' => $guardrail_status,
            'notes' => sanitize_textarea_field($_POST['notes'] ?? ''),
            'next_action' => sanitize_text_field($_POST['next_action'] ?? ($report['next_step'] ?? '')),
        ];

        $this->decisions->save($record);
        $this->logger->log('Task -1 decision recorded.', [
            'decision' => $record['decision'],
            'guardrail_status' => $guardrail_status,
        ]);
        $this->redirect('task_minus_one_decision_saved', 'success');
    }

    private function guardrail_status(string $decision, array $report): string
    {
        if ('go' !== $decision) {
            return 'reviewer-recorded';
        }

        if ('pass' !== ($report['threshold_result']['status'] ?? '')) {
            return 'blocked';
        }

        if ('aligned' !== ($report['currency']['status'] ?? '')) {
            return 'blocked';
        }

        return 'passed';
    }

    private function redirect(string $code, string $type): void
    {
        $url = add_query_arg([
            'page' => 'aisea-reconciliation-summary',
            'aisea_notice' => $code,
            'aisea_notice_type' => $type,
        ], admin_url('admin.php'));

        wp_safe_redirect($url);
        exit;
    }
}

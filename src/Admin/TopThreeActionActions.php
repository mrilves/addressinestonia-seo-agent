<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ActionObservationPolicy;
use AddressInEstoniaSEOAgent\Support\TopThreeActionRepository;
use AddressInEstoniaSEOAgent\Support\TopThreeRevenueGrowthReport;

final class TopThreeActionActions
{
    private Logger $logger;
    private TopThreeActionRepository $history;
    private TopThreeRevenueGrowthReport $report;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->history = new TopThreeActionRepository();
        $this->report = new TopThreeRevenueGrowthReport();
    }

    public function register(): void
    {
        add_action('admin_post_aisea_save_top_three_action', [$this, 'save']);
    }

    public function save(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to update this action.', 'addressinestonia-seo-agent'));
        }

        check_admin_referer('aisea_save_top_three_action');

        $action_key = sanitize_key($_POST['action_key'] ?? '');
        $status = sanitize_key($_POST['status'] ?? '');
        $allowed_statuses = ['in-progress', 'completed', 'monitor', 'dismissed'];
        if ('' === $action_key || !in_array($status, $allowed_statuses, true)) {
            $this->redirect('top_three_action_invalid', 'error');
        }

        $catalog = (array) ($this->report->build()['action_catalog'] ?? []);
        $action = $this->find_action($catalog, $action_key);
        if (empty($action)) {
            $this->redirect('top_three_action_missing', 'error');
        }

        $change_summary = $this->short_textarea($_POST['change_summary'] ?? '');
        $validation_note = $this->short_textarea($_POST['validation_note'] ?? '');
        $observation_kind = sanitize_key($_POST['observation_kind'] ?? '');
        if (!in_array($observation_kind, ['seo', 'geo'], true)) {
            $observation_kind = (string) ($action['observation_policy']['kind'] ?? 'seo');
        }
        $observation_days = 'geo' === $observation_kind
            ? ActionObservationPolicy::GEO_DAYS
            : ActionObservationPolicy::SEO_DAYS;
        if (in_array($status, ['completed', 'dismissed'], true) && '' === $change_summary) {
            $this->redirect('top_three_action_summary_required', 'error');
        }

        $record = $this->history->save([
            'action_key' => $action_key,
            'status' => $status,
            'target_page' => (string) ($action['target_page'] ?? ''),
            'target_keyword_query' => (string) ($action['target_keyword_query'] ?? ''),
            'action_type' => (string) ($action['action_type'] ?? ''),
            'evidence_fingerprint' => (string) ($action['evidence_fingerprint'] ?? ''),
            'observation_kind' => $observation_kind,
            'observation_days' => $observation_days,
            'measurement_baseline' => (array) ($action['measurement_baseline'] ?? []),
            'change_summary' => $change_summary,
            'validation_note' => $validation_note,
            'reviewer_id' => get_current_user_id(),
        ]);

        $this->logger->log('Top 3 action lifecycle updated.', [
            'action_key' => $action_key,
            'status' => $status,
            'recorded_at' => (string) ($record['recorded_at'] ?? ''),
        ]);
        $this->redirect('top_three_action_saved', 'success');
    }

    private function find_action(array $catalog, string $action_key): array
    {
        foreach ($catalog as $action) {
            if (is_array($action) && $action_key === (string) ($action['action_key'] ?? '')) {
                return $action;
            }
        }

        return [];
    }

    private function short_textarea($value): string
    {
        $value = sanitize_textarea_field((string) $value);

        return function_exists('mb_substr') ? mb_substr($value, 0, 1200) : substr($value, 0, 1200);
    }

    private function redirect(string $code, string $type): void
    {
        $url = add_query_arg([
            'page' => 'aisea-top-3-report',
            'aisea_notice' => $code,
            'aisea_notice_type' => $type,
        ], admin_url('admin.php'));

        wp_safe_redirect($url);
        exit;
    }
}

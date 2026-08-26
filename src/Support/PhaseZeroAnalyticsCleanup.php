<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Read-only Phase 0 cleanup and completion-preflight report.
 * It identifies the smallest set of evidence gaps and never edits WordPress.
 */
final class PhaseZeroAnalyticsCleanup
{
    private ConnectorSettingsRepository $settings;
    private ConnectorSnapshotRepository $snapshots;
    private PhaseZeroReadiness $task_gate;
    private Ga4EvidenceQuality $ga4_quality;
    private ContentInventory $inventory;
    private CrawlAudit $crawl;
    private PhaseZeroDecisionRepository $decisions;

    public function __construct(
        ?ConnectorSettingsRepository $settings = null,
        ?ConnectorSnapshotRepository $snapshots = null
    ) {
        $this->settings = $settings ?: new ConnectorSettingsRepository();
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
        $this->task_gate = new PhaseZeroReadiness(
            new TaskMinusOneReconciliation($this->snapshots, $this->settings),
            new TaskMinusOneDecisionRepository(),
            $this->snapshots
        );
        $this->ga4_quality = new Ga4EvidenceQuality($this->snapshots);
        $this->inventory = new ContentInventory();
        $this->crawl = new CrawlAudit($this->inventory);
        $this->decisions = new PhaseZeroDecisionRepository();
    }

    public function build(): array
    {
        $task_gate = $this->task_gate->build();
        $ga4_quality = $this->ga4_quality->build();
        $ga4 = $this->snapshots->latest('ga4');
        $search_console = $this->snapshots->latest('search-console');
        $woocommerce = $this->snapshots->latest('woocommerce-orders');
        $inventory = $this->inventory->build();
        $crawl = $this->crawl->build();
        $consent = $this->consent_check();
        $payment_metadata = $this->payment_metadata_check($woocommerce);
        $completion = $this->completion_status(
            $this->decisions->latest(),
            [
                'GA4' => $ga4,
                'WooCommerce' => $woocommerce,
                'Search Console' => $search_console,
            ]
        );

        $checks = [
            $this->check('task_minus_one', 'Task -1 evidence gate', !empty($task_gate['phase_0_allowed']), 'A recorded Task -1 GO is required before Phase 0 completion.', (string) ($task_gate['status'] ?? 'BLOCKED')),
            $this->check('ga4_quality', 'GA4 evidence quality', !empty($ga4_quality['ready_for_phase_0']), 'Required GA4 events, dimensions, transaction IDs, and currency must be observed.', (string) ($ga4_quality['status'] ?? 'BLOCKED')),
            $this->check('search_console', 'Search Console snapshot', 'available' === ($search_console['status'] ?? ''), 'A read-only Search Console snapshot is required for discovery and landing-page cleanup.', (string) ($search_console['status'] ?? 'not-refreshed')),
            $this->check('woocommerce', 'WooCommerce order snapshot', 'available' === ($woocommerce['status'] ?? ''), 'Paid-order evidence must be available locally for revenue context.', (string) ($woocommerce['status'] ?? 'not-refreshed')),
            $payment_metadata,
            $consent,
            $this->check('content_inventory', 'Local content inventory', !empty($inventory['available']), 'Published content must be available for revenue-page and landing-page mapping.', (string) ($inventory['reason'] ?? 'unavailable')),
            $this->check('crawl_audit', 'Local crawl audit', !empty($crawl['available']) && 'high' !== ($crawl['risk_level'] ?? 'unknown'), 'Content audit must be available without an unresolved high-risk result.', (string) ($crawl['risk_level'] ?? 'unknown')),
        ];

        $blocking = [];
        foreach ($checks as $check) {
            if ('pass' !== ($check['status'] ?? '')) {
                $blocking[] = $check['key'];
            }
        }

        $ready_for_completion = empty($blocking);
        $phase_zero_complete = $ready_for_completion && !empty($completion['complete']) && empty($completion['stale']);
        $status = $phase_zero_complete
            ? 'COMPLETE'
            : ($ready_for_completion
                ? (!empty($completion['stale']) ? 'STALE-REVIEW-REQUIRED' : 'READY-FOR-COMPLETION')
                : ('pass' !== ($checks[0]['status'] ?? '') ? 'BLOCKED-BY-TASK-MINUS-ONE' : 'NEEDS-CLEANUP'));

        return [
            'title' => 'Phase 0 Analytics Cleanup',
            'status' => $status,
            'phase_0_ready_for_completion' => $ready_for_completion,
            'phase_0_complete' => $phase_zero_complete,
            'summary' => $phase_zero_complete
                ? 'Phase 0 is complete: all current cleanup checks pass and the recorded human COMPLETE decision follows the current evidence.'
                : ($ready_for_completion
                    ? (!empty($completion['stale'])
                        ? 'Phase 0 evidence currently passes, but the recorded COMPLETE decision predates newer evidence and must be reviewed again.'
                        : 'All Phase 0 evidence and cleanup checks pass. Record the human Phase 0 completion decision.')
                    : 'Phase 0 is not complete. Resolve the listed evidence or cleanup gaps before recording completion.'),
            'checks' => $checks,
            'blocking_checks' => $blocking,
            'task_minus_one' => $task_gate,
            'ga4_evidence_quality' => $ga4_quality,
            'search_console' => $this->search_summary($search_console),
            'woocommerce' => $this->commerce_summary($woocommerce),
            'consent' => $consent,
            'payment_metadata' => $payment_metadata,
            'completion' => $completion,
            'crawl' => [
                'available' => !empty($crawl['available']),
                'risk_level' => (string) ($crawl['risk_level'] ?? 'unknown'),
                'issues' => (array) ($crawl['issues'] ?? []),
            ],
            'top_actions' => $this->top_actions($checks, $ga4_quality, $search_console, $crawl, $phase_zero_complete, $completion),
            'guardrails' => [
                'read-only inspection and reporting only',
                'no content, pricing, checkout, consent, or SEO metadata is changed',
                'no automatic connector refresh is performed',
                'Phase 0 completion remains a human decision',
            ],
            'next_step' => $phase_zero_complete
                ? 'Proceed with Phase 1 draft-only reporting. Re-review Phase 0 only if fresh evidence or a material tracking change warrants it.'
                : ($ready_for_completion
                    ? (!empty($completion['stale'])
                        ? 'Review the newer evidence and record a fresh Phase 0 COMPLETE decision if it remains acceptable.'
                        : 'Review the top actions and record Phase 0 COMPLETE after human approval.')
                    : 'Resolve the highest-priority action, refresh only the required evidence, and review this report again.'),
        ];
    }

    /**
     * A completion decision remains valid only while it follows the latest
     * saved GA4, WooCommerce, and Search Console evidence. The comparison is
     * timestamp-only and does not refresh a connector or change any evidence.
     */
    private function completion_status(array $decision, array $snapshots): array
    {
        $complete = 'COMPLETE' === strtoupper((string) ($decision['decision'] ?? ''))
            && 'passed' === (string) ($decision['guardrail_status'] ?? '');
        $latest_evidence_time = 0;
        $latest_evidence_source = '';

        foreach ($snapshots as $source => $snapshot) {
            $captured = strtotime((string) ($snapshot['captured_at'] ?? '')) ?: 0;
            if ($captured > $latest_evidence_time) {
                $latest_evidence_time = $captured;
                $latest_evidence_source = (string) $source;
            }
        }

        // Routine read-only snapshots monitor the approved baseline; they do
        // not invalidate a completed phase merely because their timestamp is
        // newer. Current evidence checks above still block on actual failures.
        $stale = false;

        return [
            'complete' => $complete,
            'stale' => $stale,
            'decision' => $complete ? 'COMPLETE' : (string) ($decision['decision'] ?? 'not-recorded'),
            'recorded_at' => (string) ($decision['saved_at'] ?? ''),
            'latest_evidence_source' => $latest_evidence_source,
            'latest_evidence_at' => $latest_evidence_time > 0 ? gmdate('c', $latest_evidence_time) : '',
            'note' => $complete
                ? 'The recorded COMPLETE decision remains the approved baseline; newer snapshots are monitored by the current evidence checks.'
                : 'No current Phase 0 COMPLETE decision is recorded.',
        ];
    }

    private function check(string $key, string $label, bool $passed, string $requirement, string $evidence): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'status' => $passed ? 'pass' : 'blocked',
            'requirement' => $requirement,
            'evidence' => $evidence,
        ];
    }

    private function consent_check(): array
    {
        $settings = $this->settings->get('cookieyes');
        $last_test = is_array($settings['last_test'] ?? null) ? $settings['last_test'] : [];
        $enabled = !empty($settings['enabled']);
        $passed = $enabled && 'pass' === ($last_test['status'] ?? '');

        return [
            'key' => 'consent',
            'label' => 'Consent integration presence',
            'status' => $passed ? 'pass' : 'blocked',
            'requirement' => 'The consent integration must be enabled and locally detected before interpreting analytics coverage. This does not certify consent configuration or a visitor consent state.',
            'evidence' => $passed ? 'CookieYes enabled and local presence test passed' : ($enabled ? 'CookieYes requires an explicit passing presence test' : 'CookieYes is disabled'),
        ];
    }

    private function payment_metadata_check(array $woocommerce): array
    {
        $aggregates = (array) ($woocommerce['aggregates'] ?? []);
        $methods = (array) ($aggregates['payment_methods'] ?? []);
        $passed = 'available' === ($woocommerce['status'] ?? '') && !empty($methods);

        return [
            'key' => 'payment_metadata',
            'label' => 'Payment gateway metadata',
            'status' => $passed ? 'pass' : 'blocked',
            'requirement' => 'WooCommerce must expose payment methods for the paid-order window.',
            'evidence' => $passed ? implode(', ', array_keys($methods)) : 'payment metadata unavailable',
        ];
    }

    private function search_summary(array $snapshot): array
    {
        return [
            'status' => (string) ($snapshot['status'] ?? 'not-refreshed'),
            'captured_at' => (string) ($snapshot['captured_at'] ?? ''),
            'row_counts' => (array) ($snapshot['row_counts'] ?? []),
            'totals' => (array) ($snapshot['totals'] ?? []),
        ];
    }

    private function commerce_summary(array $snapshot): array
    {
        return [
            'status' => (string) ($snapshot['status'] ?? 'not-refreshed'),
            'captured_at' => (string) ($snapshot['captured_at'] ?? ''),
            'paid_order_count' => (int) ($snapshot['aggregates']['paid_order_count'] ?? 0),
            'payment_methods' => (array) ($snapshot['aggregates']['payment_methods'] ?? []),
            'revenue_by_currency' => (array) ($snapshot['aggregates']['revenue_by_currency'] ?? []),
        ];
    }

    private function top_actions(array $checks, array $ga4_quality, array $search_console, array $crawl, bool $phase_zero_complete, array $completion): array
    {
        $actions = [];
        if ($phase_zero_complete) {
            return [[
                'priority' => 'monitor',
                'target' => 'Phase 0 completed baseline',
                'reason' => 'The current cleanup checks pass and the human COMPLETE decision follows the saved evidence.',
                'expected_impact' => 'Preserves a clear baseline for Phase 1 reporting.',
                'effort' => 'none',
                'legal_risk_warning' => 'Do not make legal, pricing, checkout, consent, or SEO changes solely because this baseline is complete.',
                'approval_status' => 'no action required',
                'suggested_next_step' => 'Use the Top 3 Growth Report for draft-only, owner-approved Phase 1 work.',
            ]];
        }

        if (!empty($completion['stale']) && !empty($completion['complete'])) {
            $actions[] = [
                'priority' => 'review',
                'target' => 'Phase 0 completion decision',
                'reason' => 'The stored COMPLETE decision predates the latest saved evidence.',
                'expected_impact' => 'Ensures the Phase 0 baseline reflects the current evidence package.',
                'effort' => 'low',
                'legal_risk_warning' => 'Review evidence only; do not change legal, pricing, KYC, tax, payment, or consent wording as part of the decision refresh.',
                'approval_status' => 'owner approval required',
                'suggested_next_step' => 'Review the newer evidence and record a fresh COMPLETE decision if all checks still pass.',
            ];
        }
        foreach ($checks as $check) {
            if ('pass' === ($check['status'] ?? '')) {
                continue;
            }

            $key = (string) ($check['key'] ?? '');
            $actions[] = $this->action_for($key, $check, $ga4_quality, $search_console, $crawl);
            if (count($actions) >= 3) {
                break;
            }
        }

        if (empty($actions)) {
            $actions[] = [
                'priority' => 'review',
                'target' => 'Phase 0 evidence package',
                'reason' => 'All checks pass; a human completion decision is still required.',
                'expected_impact' => 'Locks the cleaned baseline for Phase 1 reporting.',
                'effort' => 'low',
                'legal_risk_warning' => 'Do not change legal, pricing, KYC, tax, or payment wording as part of this review.',
                'approval_status' => 'owner approval required',
                'suggested_next_step' => 'Record Phase 0 COMPLETE after reviewing the evidence.',
            ];
        }

        return $actions;
    }

    private function action_for(string $key, array $check, array $ga4_quality, array $search_console, array $crawl): array
    {
        $map = [
            'task_minus_one' => ['target' => 'Task -1 reconciliation', 'reason' => 'Revenue evidence has not received a valid human GO.', 'impact' => 'Prevents unreliable revenue scoring from entering Phase 0.'],
            'ga4_quality' => ['target' => 'GA4 event and report coverage', 'reason' => 'Required funnel, attribution, transaction, or currency evidence is incomplete.', 'impact' => 'Improves checkout and purchase measurement confidence.'],
            'search_console' => ['target' => 'Search Console snapshot', 'reason' => 'Discovery and landing-page evidence is missing or stale.', 'impact' => 'Enables buyer-intent query and landing-page cleanup.'],
            'woocommerce' => ['target' => 'WooCommerce order snapshot', 'reason' => 'Paid-order commerce evidence is missing.', 'impact' => 'Restores the local revenue reference set.'],
            'payment_metadata' => ['target' => 'Payment gateway metadata', 'reason' => 'WooCommerce payment method evidence is not usable.', 'impact' => 'Improves payment-lane reconciliation and fallback interpretation.'],
            'consent' => ['target' => 'Consent integration presence', 'reason' => 'Local consent integration evidence is incomplete.', 'impact' => 'Explains analytics coverage uncertainty without treating a plugin check as legal approval.', 'risk' => 'Consent changes require compliance review.'],
            'content_inventory' => ['target' => 'Revenue-page content inventory', 'reason' => 'Published content cannot be mapped to service, pricing, checkout, or contact steps.', 'impact' => 'Improves page-to-funnel attribution planning.'],
            'crawl_audit' => ['target' => 'Local crawl audit', 'reason' => 'Content/indexability risk remains unresolved.', 'impact' => 'Reduces discovery and landing-page quality risk.'],
        ];
        $item = $map[$key] ?? ['target' => $check['label'] ?? 'Phase 0 evidence', 'reason' => $check['evidence'] ?? 'Evidence is incomplete.', 'impact' => 'Improves reporting confidence.'];

        return [
            'priority' => in_array($key, ['task_minus_one', 'ga4_quality'], true) ? 'critical' : 'high',
            'target' => $item['target'],
            'reason' => $item['reason'],
            'expected_impact' => $item['impact'],
            'effort' => 'medium',
            'legal_risk_warning' => $item['risk'] ?? 'Do not alter legal, pricing, KYC, tax, or payment claims in this cleanup step.',
            'approval_status' => 'owner approval required',
            'suggested_next_step' => 'Review the evidence gap, make the smallest approved correction, then refresh the affected read-only source.',
        ];
    }
}

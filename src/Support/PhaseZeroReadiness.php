<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Deterministic, read-only gate between Task -1 and Phase 0.
 *
 * This class never refreshes snapshots and never advances the project
 * automatically. A human-reviewed Task -1 GO is required before Phase 0 is
 * considered available.
 */
final class PhaseZeroReadiness
{
    private TaskMinusOneReconciliation $reconciliation;
    private TaskMinusOneDecisionRepository $decisions;
    private ConnectorSnapshotRepository $snapshots;
    private Ga4EvidenceQuality $ga4_quality;

    public function __construct(
        ?TaskMinusOneReconciliation $reconciliation = null,
        ?TaskMinusOneDecisionRepository $decisions = null,
        ?ConnectorSnapshotRepository $snapshots = null
    ) {
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
        $this->ga4_quality = new Ga4EvidenceQuality($this->snapshots);
        $this->reconciliation = $reconciliation ?: new TaskMinusOneReconciliation(
            $this->snapshots,
            new ConnectorSettingsRepository()
        );
        $this->decisions = $decisions ?: new TaskMinusOneDecisionRepository();
    }

    public function build(): array
    {
        $task_minus_one = $this->reconciliation->build();
        $ga4_quality = $this->ga4_quality->build();
        $decision = $this->decisions->latest();
        $checks = [
            $this->check_snapshot('woocommerce_snapshot', 'WooCommerce snapshot', 'woocommerce-orders', $task_minus_one['woocommerce'] ?? []),
            $this->check_snapshot('ga4_snapshot', 'GA4 snapshot', 'ga4', $task_minus_one['ga4'] ?? []),
            $this->check('purchase_threshold', 'GA4 purchase coverage threshold', 'pass' === ($task_minus_one['threshold_result']['status'] ?? ''), 'Task -1 GA4 purchase coverage must be at least 60%; WooCommerce remains the revenue source of truth.', (string) ($task_minus_one['threshold_result']['label'] ?? 'NOT READY')),
            $this->check('currency_alignment', 'Currency alignment', 'aligned' === ($task_minus_one['currency']['status'] ?? ''), 'WooCommerce and GA4 property currency must be aligned before comparative revenue review.', (string) ($task_minus_one['currency']['status'] ?? 'not-verified')),
            $this->check('freshness', 'Snapshot freshness', 'aligned-within-24-hours' === ($task_minus_one['freshness']['status'] ?? ''), 'The source snapshots must represent comparable windows captured within 24 hours.', (string) ($task_minus_one['freshness']['status'] ?? 'unknown')),
            $this->check('ga4_evidence_quality', 'GA4 evidence quality', !empty($ga4_quality['ready_for_phase_0']), 'GA4 must contain the required reports, dimensions, observed events, and confirmed currency.', (string) ($ga4_quality['status'] ?? 'BLOCKED')),
            $this->decision_check($decision),
            $this->decision_freshness_check($decision, $task_minus_one),
        ];

        $failed = array_values(array_filter($checks, static function (array $check): bool {
            return 'pass' !== ($check['status'] ?? '');
        }));
        $ready = empty($failed);

        return [
            'title' => 'Phase 0 Readiness Gate',
            'status' => $ready ? 'READY' : (empty($decision) ? 'NOT-READY' : 'BLOCKED'),
            'phase_0_allowed' => $ready,
            'summary' => $ready
                ? 'Task -1 evidence and the recorded human GO satisfy the gate for Phase 0 analytics cleanup.'
                : 'Phase 0 remains blocked. Resolve every failed check and record a fresh human Task -1 GO before proceeding.',
            'next_allowed_task' => $ready ? 'Phase 0: Analytics Cleanup' : 'Task -1: Tracking Proof',
            'checks' => $checks,
            'failed_checks' => array_values(array_map(static function (array $check): string {
                return (string) ($check['label'] ?? '');
            }, $failed)),
            'recorded_decision' => $this->safe_decision($decision),
            'task_minus_one' => $task_minus_one,
            'ga4_evidence_quality' => $ga4_quality,
            'guardrails' => [
                'read-only evaluation; no connector refresh is performed',
                'no automatic phase advance or publishing action',
                'a recorded human GO is mandatory',
                'fallback funnel metrics do not authorize revenue scoring when purchase reconciliation fails',
            ],
        ];
    }

    private function check_snapshot(string $key, string $label, string $snapshot_key, array $summary): array
    {
        $snapshot = $this->snapshots->latest($snapshot_key);
        $available = 'available' === ($snapshot['status'] ?? $summary['status'] ?? '');

        return $this->check(
            $key,
            $label,
            $available,
            'A successful read-only snapshot is required for the rolling 7-day evidence window.',
            $available ? (string) ($snapshot['captured_at'] ?? '') : (string) ($summary['status'] ?? 'not-refreshed')
        );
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

    private function decision_check(array $decision): array
    {
        $passed = 'GO' === strtoupper((string) ($decision['decision'] ?? ''))
            && 'passed' === (string) ($decision['guardrail_status'] ?? '');

        return $this->check(
            'human_decision',
            'Recorded human Task -1 decision',
            $passed,
            'The owner or authorized reviewer must record GO after reviewing the current evidence package.',
            empty($decision) ? 'no decision recorded' : (string) ($decision['decision'] ?? 'unknown')
        );
    }

    private function decision_freshness_check(array $decision, array $task_minus_one): array
    {
        $passed = 'GO' === strtoupper((string) ($decision['decision'] ?? ''))
            && 'passed' === (string) ($decision['guardrail_status'] ?? '');

        return $this->check(
            'decision_freshness',
            'Approved tracking baseline',
            $passed,
            'A recorded human GO remains the approved baseline while current reconciliation, freshness, currency, and GA4 quality checks continue to pass.',
            $passed ? 'GO baseline recorded; current evidence is evaluated by the checks above' : 'no valid GO baseline recorded'
        );
    }

    private function safe_decision(array $decision): array
    {
        if (empty($decision)) {
            return [];
        }

        return [
            'decision' => (string) ($decision['decision'] ?? ''),
            'saved_at' => (string) ($decision['saved_at'] ?? ''),
            'reviewer_id' => (int) ($decision['reviewer_id'] ?? 0),
            'guardrail_status' => (string) ($decision['guardrail_status'] ?? ''),
            'threshold_result' => (string) ($decision['threshold_result'] ?? ''),
            'match_percentage' => $decision['match_percentage'] ?? null,
        ];
    }
}

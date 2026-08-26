<?php

namespace AddressInEstoniaSEOAgent\Support;

final class AnalyticsBlueprint
{
    private Health $health;
    private ConnectorRegistry $connectors;
    private ContentInventory $inventory;
    private CrawlAudit $crawl_audit;
    private AnalyticsReport $analytics_report;
    private ConnectorConfigurationSummary $connector_configuration;
    private ConnectorSnapshotRepository $snapshots;
    private TaskMinusOneDecisionRepository $task_minus_one_decisions;
    private PhaseZeroDecisionRepository $phase_zero_decisions;

    public function __construct(
        Health $health,
        ConnectorRegistry $connectors,
        ContentInventory $inventory,
        CrawlAudit $crawl_audit,
        ?AnalyticsReport $analytics_report = null,
        ?ConnectorConfigurationSummary $connector_configuration = null,
        ?ConnectorSnapshotRepository $snapshots = null,
        ?TaskMinusOneDecisionRepository $task_minus_one_decisions = null,
        ?PhaseZeroDecisionRepository $phase_zero_decisions = null
    ) {
        $this->health = $health;
        $this->connectors = $connectors;
        $this->inventory = $inventory;
        $this->crawl_audit = $crawl_audit;
        $this->analytics_report = $analytics_report ?: new AnalyticsReport();
        $this->connector_configuration = $connector_configuration ?: new ConnectorConfigurationSummary();
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
        $this->task_minus_one_decisions = $task_minus_one_decisions ?: new TaskMinusOneDecisionRepository();
        $this->phase_zero_decisions = $phase_zero_decisions ?: new PhaseZeroDecisionRepository();
    }

    public function build(): array
    {
        $inventory = $this->inventory->build();
        $crawl = $this->crawl_audit->build();
        $analytics = $this->analytics_report->build();
        $configuration = $this->connector_configuration->build();
        $project_state = $this->project_state();
        $data_sources = $this->data_sources($configuration, $inventory);

        return [
            'title' => 'Analytics Blueprint',
            'status' => $project_state['status'],
            'current_phase' => $project_state['current_phase'],
            'summary' => 'The read-only analytics architecture is implemented. It combines saved GA4, Search Console, and Clarity evidence, local WooCommerce revenue truth, and a focused WordPress content audit for Phase 1 reporting.',
            'gate' => 'This screen never refreshes a connector, changes analytics settings, edits content, or publishes anything.',
            'project_state' => $project_state,
            'top_actions' => $this->top_actions($project_state, $data_sources, $crawl),
            'data_sources' => $data_sources,
            'capabilities' => $this->capabilities($analytics),
            'connectors' => (array) ($configuration['connectors'] ?? []),
            'connector_summary' => [
                'status' => (string) ($configuration['status'] ?? 'unknown'),
                'counts' => (array) ($configuration['counts'] ?? []),
                'mode' => (string) ($configuration['mode'] ?? 'local-configuration-only'),
            ],
            'inventory' => $inventory,
            'crawl_audit' => $crawl,
            'analytics_report' => $analytics,
            'next_step' => $project_state['phase_1_allowed']
                ? 'Use the Analytics Report and Top 3 Growth Report for the next owner review; keep all content output draft-only and manually approved.'
                : 'Resolve the current project gate before relying on this blueprint for the next phase.',
        ];
    }

    private function project_state(): array
    {
        $task_minus_one = $this->task_minus_one_decisions->latest();
        $phase_zero = $this->phase_zero_decisions->latest();
        $task_minus_one_complete = 'GO' === strtoupper((string) ($task_minus_one['decision'] ?? ''))
            && 'passed' === (string) ($task_minus_one['guardrail_status'] ?? '');
        $phase_zero_complete = 'COMPLETE' === strtoupper((string) ($phase_zero['decision'] ?? ''))
            && 'passed' === (string) ($phase_zero['guardrail_status'] ?? '');

        if ($phase_zero_complete) {
            $status = 'PHASE-1-READ-ONLY';
            $current_phase = 'Phase 1: reporting and draft-only recommendations';
        } elseif ($task_minus_one_complete) {
            $status = 'PHASE-0-IN-PROGRESS';
            $current_phase = 'Phase 0: analytics cleanup';
        } else {
            $status = 'TASK-MINUS-ONE-GATED';
            $current_phase = 'Task -1: tracking proof';
        }

        return [
            'status' => $status,
            'current_phase' => $current_phase,
            'phase_1_allowed' => $phase_zero_complete,
            'task_minus_one' => [
                'status' => $task_minus_one_complete ? 'complete' : 'attention-required',
                'decision' => (string) ($task_minus_one['decision'] ?? 'not-recorded'),
                'recorded_at' => (string) ($task_minus_one['saved_at'] ?? ''),
            ],
            'phase_zero' => [
                'status' => $phase_zero_complete ? 'complete' : 'attention-required',
                'decision' => (string) ($phase_zero['decision'] ?? 'not-recorded'),
                'recorded_at' => (string) ($phase_zero['saved_at'] ?? ''),
            ],
        ];
    }

    private function data_sources(array $configuration, array $inventory): array
    {
        $connector_rows = [];
        foreach ((array) ($configuration['connectors'] ?? []) as $connector) {
            $connector_rows[(string) ($connector['key'] ?? '')] = $connector;
        }

        return [
            $this->snapshot_source('ga4', 'Google Analytics 4', 'Behaviour and funnel evidence', 'ga4', $connector_rows['ga4'] ?? []),
            $this->snapshot_source('search-console', 'Google Search Console', 'Query and discovery evidence', 'search-console', $connector_rows['search-console'] ?? []),
            $this->snapshot_source('woocommerce', 'WooCommerce', 'Paid-order revenue truth', 'woocommerce-orders', $connector_rows['woocommerce'] ?? []),
            $this->snapshot_source('clarity', 'Microsoft Clarity', 'Aggregate page-level UX prioritisation evidence', 'clarity', $connector_rows['clarity'] ?? []),
            [
                'key' => 'wordpress-content',
                'label' => 'WordPress content',
                'role' => 'Business-page inventory and crawl review',
                'mode' => 'local read-only',
                'state' => !empty($inventory['available']) ? 'available' : 'unavailable',
                'test_status' => !empty($inventory['available']) ? 'pass' : 'blocked',
                'captured_at' => 'generated on page load',
                'freshness' => 'current',
                'next_action' => !empty($inventory['available']) ? 'No refresh required.' : 'Restore access to the local WordPress content APIs.',
            ],
        ];
    }

    private function snapshot_source(string $key, string $label, string $role, string $snapshot_key, array $connector): array
    {
        $snapshot = $this->snapshots->latest($snapshot_key);
        $available = 'available' === (string) ($snapshot['status'] ?? '');
        $enabled = !empty($connector['enabled']);
        $captured_at = (string) ($snapshot['captured_at'] ?? $snapshot['saved_at'] ?? '');
        $freshness = $this->freshness($captured_at);
        $state = $available ? 'available' : ($enabled ? 'refresh-required' : 'disabled');

        return [
            'key' => $key,
            'label' => $label,
            'role' => $role,
            'mode' => (string) ($connector['mode'] ?? ('woocommerce' === $key ? 'local' : 'read-only')),
            'state' => $state,
            'test_status' => (string) ($connector['test_status'] ?? 'not-tested'),
            'captured_at' => $captured_at,
            'freshness' => $available ? $freshness : 'not-available',
            'next_action' => $available && 'review' !== $freshness
                ? 'No immediate action.'
                : ($enabled ? 'Run the connector-specific read-only refresh and review the result.' : 'Enable only after its saved configuration and scope are reviewed.'),
        ];
    }

    private function freshness(string $captured_at): string
    {
        $captured = strtotime($captured_at);
        if (!$captured) {
            return 'unknown';
        }

        return (time() - $captured) <= (2 * 86400) ? 'current' : 'review';
    }

    private function top_actions(array $project_state, array $data_sources, array $crawl): array
    {
        $actions = [];

        if (empty($project_state['phase_1_allowed'])) {
            $actions[] = $this->action(
                'critical',
                'Project phase gate',
                'Task -1 or Phase 0 does not have a recorded passing completion decision.',
                'Prevents later recommendations from using an unapproved evidence baseline.',
                'low',
                'Review the gate evidence and record the required human decision.'
            );
        }

        foreach ($data_sources as $source) {
            if ('available' === ($source['state'] ?? '') && 'review' !== ($source['freshness'] ?? '')) {
                continue;
            }

            $actions[] = $this->action(
                'high',
                (string) ($source['label'] ?? 'Analytics evidence'),
                'The saved read-only evidence is missing, disabled, or old enough to review.',
                'Keeps Phase 1 recommendations tied to current measurement evidence.',
                'low',
                (string) ($source['next_action'] ?? 'Refresh the affected read-only evidence source.')
            );
            if (count($actions) >= 3) {
                return $actions;
            }
        }

        $blocking = (array) ($crawl['blocking_rows'] ?? []);
        $review_rows = $this->crawl_review_rows($crawl);
        if (!empty($blocking) || !empty($review_rows)) {
            $actions[] = $this->action(
                !empty($blocking) ? 'critical' : 'review',
                'WordPress crawl review',
                !empty($blocking)
                    ? count($blocking) . ' discovery-page blocker(s) require human review.'
                    : count($review_rows) . ' business-page audit row(s) contain non-blocking review signals.',
                'Reduces indexability, duplication, and weak-page risk without changing the site automatically.',
                'medium',
                'Review the listed pages individually; do not bulk-change noindex, legal, pricing, or checkout content.'
            );
        }

        if (count($actions) < 3 && !empty($project_state['phase_1_allowed'])) {
            $actions[] = $this->action(
                'review',
                'Top 3 Growth Report',
                'The tracking baseline is approved and the read-only analytics layer is available for prioritisation.',
                'Focuses owner time on the highest-value revenue, trust, and visibility actions.',
                'low',
                'Open Top 3 Growth Report and approve only a worthwhile draft action.'
            );
        }

        return array_slice($actions, 0, 3);
    }

    private function action(string $priority, string $target, string $reason, string $impact, string $effort, string $next_step): array
    {
        return [
            'priority' => $priority,
            'target' => $target,
            'reason' => $reason,
            'expected_impact' => $impact,
            'effort' => $effort,
            'legal_risk_warning' => 'Do not change legal, pricing, KYC, AML, tax, banking, timeline, or checkout claims from this screen.',
            'approval_status' => 'human review required',
            'suggested_next_step' => $next_step,
        ];
    }

    private function crawl_review_rows(array $crawl): array
    {
        return array_values(array_filter((array) ($crawl['rows'] ?? []), static function (array $row): bool {
            return !empty($row['flags']);
        }));
    }

    private function capabilities(array $analytics): array
    {
        $ga4_ready = 'available' === (string) ($analytics['source_status']['ga4'] ?? 'not-available');
        $clarity_ready = 'available' === (string) ($analytics['source_status']['clarity'] ?? 'not-available');

        return [
            [
                'family' => 'Koko-inspired analytics',
                'signal' => 'Pageviews and visitors',
                'source' => 'Saved read-only GA4 snapshot',
                'status' => $ga4_ready ? 'available' : 'awaiting-snapshot',
                'note' => $ga4_ready ? 'Read-only GA4 snapshot rollup is available; unique-person counts are not returned.' : 'Awaiting a saved read-only GA4 snapshot; live collection remains disabled.',
            ],
            [
                'family' => 'Koko-inspired analytics',
                'signal' => 'Top posts and pages',
                'source' => 'GA4 landing pages plus WordPress content inventory',
                'status' => $ga4_ready ? 'available' : 'ready-local-only',
                'note' => $ga4_ready ? 'Top landing pages are available from the GA4 snapshot and local content inventory.' : 'Local content inventory is available now; traffic ranking awaits a saved snapshot.',
            ],
            [
                'family' => 'Koko-inspired analytics',
                'signal' => 'Referrers and landing pages',
                'source' => 'Saved read-only GA4 snapshot',
                'status' => $ga4_ready ? 'available' : 'awaiting-snapshot',
                'note' => $ga4_ready ? 'Source-medium and landing-page rollups are available from saved GA4 evidence.' : 'No live traffic ingestion is enabled yet.',
            ],
            [
                'family' => 'Clarity-inspired UX evidence',
                'signal' => 'Page-level interaction-friction prioritisation',
                'source' => 'Saved read-only Microsoft Clarity aggregate snapshot',
                'status' => $clarity_ready ? 'available' : 'awaiting-snapshot',
                'note' => $clarity_ready ? 'Aggregate page signals can support a manual UX review; they do not prove defects or revenue impact.' : 'Awaiting an explicit Clarity aggregate refresh.',
            ],
            [
                'family' => 'Koko-inspired analytics',
                'signal' => 'Retention cleanup',
                'source' => 'WP-Cron rollups',
                'status' => 'available',
                'note' => 'Snapshot history is bounded to 20 entries per connector; older entries are dropped on save.',
            ],
            [
                'family' => 'CrawlSEO-inspired auditing',
                'signal' => 'Revenue page coverage',
                'source' => 'Published WordPress content',
                'status' => 'ready',
                'note' => 'Pricing, checkout, contact, service, and trust pages can be inventoried locally.',
            ],
            [
                'family' => 'CrawlSEO-inspired auditing',
                'signal' => 'Duplicate title / thin content risk',
                'source' => 'Published WordPress content',
                'status' => 'ready',
                'note' => 'Heuristics are local and read-only.',
            ],
            [
                'family' => 'CrawlSEO-inspired auditing',
                'signal' => 'Indexability hints',
                'source' => 'SEO plugin post meta',
                'status' => 'ready',
                'note' => 'Signals are inferred from local metadata only.',
            ],
            [
                'family' => 'Growth report scaffold',
                'signal' => 'Revenue-critical signal mapping',
                'source' => 'Approved tracking baseline plus local inventory',
                'status' => 'available',
                'note' => 'Feeds the Phase 1 Top 3 Growth Report and draft-only content suggestions.',
            ],
        ];
    }
}

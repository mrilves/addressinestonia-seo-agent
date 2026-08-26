<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Local, draft-only Phase 1 prioritisation report.
 *
 * This class reads saved connector snapshots and local WordPress metadata. It
 * never refreshes a connector, edits content, or publishes a recommendation.
 */
final class TopThreeRevenueGrowthReport
{
    private ConnectorSnapshotRepository $snapshots;
    private ContentInventory $inventory;
    private CrawlAudit $crawl;
    private CrawlLiteAudit $crawl_lite;
    private Ga4EvidenceQuality $ga4_quality;
    private TopThreeActionRepository $action_history;
    private KeywordTrackingSummary $keyword_tracking;
    private ActionObservationPolicy $observation_policy;
    private EvidenceSummaryRepository $evidence_summaries;

    public function __construct(
        ?ConnectorSnapshotRepository $snapshots = null,
        ?ContentInventory $inventory = null,
        ?TopThreeActionRepository $action_history = null,
        ?KeywordTrackingSummary $keyword_tracking = null
    ) {
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
        $this->inventory = $inventory ?: new ContentInventory();
        $this->crawl = new CrawlAudit($this->inventory);
        $this->crawl_lite = new CrawlLiteAudit($this->snapshots);
        $this->ga4_quality = new Ga4EvidenceQuality($this->snapshots);
        $this->action_history = $action_history ?: new TopThreeActionRepository();
        $this->keyword_tracking = $keyword_tracking ?: new KeywordTrackingSummary($this->snapshots);
        $this->observation_policy = new ActionObservationPolicy();
        $this->evidence_summaries = new EvidenceSummaryRepository();
    }

    public function build(): array
    {
        $woocommerce = $this->snapshots->latest('woocommerce-orders');
        $ga4 = $this->snapshots->latest('ga4');
        $search_console = $this->snapshots->latest('search-console');
        $clarity = $this->snapshots->latest('clarity');
        $inventory = $this->inventory->build();
        $crawl = $this->crawl->build();
        $ga4_quality = $this->ga4_quality->build();
        $keywords = $this->keyword_tracking->build();
        $crawl_lite = $this->crawl_lite->summary();
        $actions = $this->actions($ga4, $ga4_quality, $search_console, $clarity, $inventory, $crawl, $crawl_lite, $keywords);

        usort($actions, static function (array $left, array $right): int {
            return (int) ($right['priority_score'] ?? 0) <=> (int) ($left['priority_score'] ?? 0);
        });
        $catalog = $this->decorate_actions($actions, $keywords);
        $active_actions = array_values(array_filter($catalog, static function (array $action): bool {
            return !in_array((string) ($action['lifecycle']['status'] ?? 'open'), ['completed', 'monitor', 'dismissed'], true);
        }));
        $completed_actions = array_values(array_filter($catalog, static function (array $action): bool {
            return in_array((string) ($action['lifecycle']['status'] ?? ''), ['completed', 'monitor', 'dismissed'], true);
        }));
        $recorded_history = $this->recorded_history($this->action_history->history_rows(50), $catalog, $keywords);

        return [
            'title' => 'Top 3 Revenue Growth Report',
            'status' => 'DRAFT-ONLY',
            'evidence_mode' => !empty($ga4_quality['ready_for_phase_0']) ? 'evidence-backed' : 'provisional',
            'window' => 'rolling 7-day commerce and GA4 window; Search Console uses its saved discovery window; Clarity uses its saved 1–3 day aggregate window',
            'summary' => 'Prioritised actions for Visibility → Service Page → Pricing → Checkout → Revenue. This report suggests work only; it does not apply changes.',
            'commerce_truth' => 'WooCommerce paid-order snapshots remain the local commerce reference set.',
            'inputs' => [
                'woocommerce' => $this->input_status($woocommerce, 'paid orders'),
                'ga4' => $this->input_status($ga4, 'funnel and attribution'),
                'ga4_evidence_quality' => (string) ($ga4_quality['status'] ?? 'BLOCKED'),
                'search_console' => $this->input_status($search_console, 'discovery context'),
                'clarity' => $this->input_status($clarity, 'page-level UX context'),
                'content_inventory' => !empty($inventory['available']) ? 'available' : 'unavailable',
                'crawl_audit' => !empty($crawl['available']) ? (string) ($crawl['risk_level'] ?? 'unknown') : 'unavailable',
                'crawl_lite' => (string) ($crawl_lite['status'] ?? 'not-run'),
            ],
            'keyword_tracking' => $keywords,
            'clarity_evidence' => [
                'status' => (string) ($clarity['status'] ?? 'not-refreshed'),
                'captured_at' => (string) ($clarity['captured_at'] ?? ''),
                'window' => (array) ($clarity['window'] ?? []),
                'top_page_signals' => array_slice((array) ($clarity['page_evidence'] ?? []), 0, 10),
                'score_policy' => (array) ($clarity['score_policy'] ?? []),
            ],
            'action_catalog' => $catalog,
            'top_actions' => array_slice($active_actions, 0, 3),
            'completed_actions' => array_slice($completed_actions, 0, 10),
            'action_history' => $recorded_history,
            'evidence_retention' => $this->evidence_summaries->retention_summary(),
            'guardrails' => array_filter([
                'draft-only recommendations; no WordPress content, metadata, checkout, or publishing writes',
                'action lifecycle records are owner-reviewed notes, not proof that an implementation succeeded',
                'completed SEO actions observe a 42-day lock and GEO / AI visibility actions an 84-day lock before material-change review',
                'no pricing, checkout, legal, KYC, AML, tax, or payment wording is generated',
                'Clarity aggregate signals may prioritise a manual UX review but cannot prove a defect, user intent, causation, conversion, or revenue impact',
                !empty($ga4_quality['ready_for_phase_0'])
                    ? 'WooCommerce remains the commerce source of truth; GA4 supports attribution and funnel interpretation.'
                    : 'GA4 event gaps prevent revenue scoring from being treated as final evidence',
                'owner approval is required before any future implementation action',
            ]),
            'next_step' => empty($active_actions)
                ? 'Review the completed-action log and monitor for materially changed evidence before reopening work.'
                : (!empty($ga4_quality['ready_for_phase_0'])
                    ? 'Review the three active actions in the monthly owner review and record a lifecycle update after any approved work.'
                    : 'Review the active actions in the monthly owner review; keep revenue scoring provisional until GA4 event coverage is reliable.'),
        ];
    }

    private function input_status(array $snapshot, string $label): string
    {
        $status = (string) ($snapshot['status'] ?? 'not-refreshed');
        $captured = (string) ($snapshot['captured_at'] ?? '');

        return '' !== $captured ? $status . ' (' . $label . '; ' . $captured . ')' : $status . ' (' . $label . ')';
    }

    private function actions(array $ga4, array $ga4_quality, array $search_console, array $clarity, array $inventory, array $crawl, array $crawl_lite, array $keywords): array
    {
        $actions = [];

        if (empty($ga4_quality['ready_for_phase_0'])) {
            $actions[] = [
                'action_type' => 'measurement-evidence',
                'priority_score' => 100,
                'priority' => 'critical',
                'reason' => 'Required funnel events or evidence fields are incomplete, so checkout and revenue movement cannot be scored reliably.',
                'target_page' => '/estonia-virtual-office-pricing/',
                'target_keyword_query' => 'pricing → package selection → checkout → purchase',
                'expected_impact' => 'Restores confidence in the revenue path before optimisation decisions are made.',
                'effort' => 'low',
                'legal_risk_warning' => 'Do not change legal, KYC, tax, pricing, payment, or approval wording while repairing measurement.',
                'approval_status' => 'owner approval required',
                'suggested_next_step' => 'Purge the site/plugin cache, repeat the read-only canary, and refresh GA4 evidence before revenue scoring.',
                'evidence' => (string) ($ga4_quality['next_step'] ?? 'GA4 evidence quality is not ready.'),
            ];
        }

        $query_action = $this->query_opportunity_action($search_console, $keywords, $clarity);
        if (null !== $query_action) {
            $actions[] = $query_action;
        } else {
            $actions[] = [
                'action_type' => 'search-query-review',
                'priority_score' => 78,
                'priority' => 'high',
                'reason' => 'No saved Search Console row currently meets the buyer-intent filter for a query-to-page opportunity.',
                'target_page' => '/estonia-virtual-office-pricing/',
                'target_keyword_query' => 'Estonia legal address / virtual office pricing',
                'expected_impact' => 'Creates a focused buyer-intent landing-page review once discovery rows are refreshed.',
                'effort' => 'medium',
                'legal_risk_warning' => 'Any future copy proposal must use verified pricing and legally careful service language.',
                'approval_status' => 'owner approval required',
                'suggested_next_step' => 'Review the highest-impression saved rows manually and map only buyer-intent queries to the relevant service or pricing page.',
                'evidence' => (string) ($search_console['status'] ?? 'not-refreshed'),
            ];
        }

        $crawl_action = $this->crawl_action($crawl, $inventory);
        if (null !== $crawl_action) {
            $actions[] = $crawl_action;
        }

        $crawl_lite_action = $this->crawl_lite_action($crawl_lite);
        if (null !== $crawl_lite_action) {
            $actions[] = $crawl_lite_action;
        }

        $clarity_action = $this->clarity_ux_action(
            $clarity,
            is_array($query_action) ? (string) ($query_action['target_page'] ?? '') : ''
        );
        if (null !== $clarity_action) {
            $actions[] = $clarity_action;
        }

        if (count($actions) < 3) {
            $actions[] = [
                'action_type' => 'revenue-path-inventory',
                'priority_score' => 60,
                'priority' => 'medium',
                'reason' => 'Use the existing local inventory to confirm that the main service, pricing, and contact pages form a clear revenue path.',
                'target_page' => '/estonia-virtual-office-pricing/',
                'target_keyword_query' => 'legal address and contact person service Estonia',
                'expected_impact' => 'Improves review focus without creating new content or changing checkout.',
                'effort' => 'low',
                'legal_risk_warning' => 'No claims, deadlines, guarantees, or pricing should be inferred from page structure alone.',
                'approval_status' => 'owner approval required',
                'suggested_next_step' => 'Review the local revenue-page inventory during the monthly review.',
                'evidence' => 'local content inventory',
            ];
        }

        if (count($actions) < 3) {
            $actions[] = [
                'action_type' => 'attribution-review',
                'priority_score' => 55,
                'priority' => 'medium',
                'reason' => 'Saved GA4 source-medium and landing-page evidence is available for a focused attribution review of the service-to-pricing journey.',
                'target_page' => '/estonia-virtual-office-pricing/',
                'target_keyword_query' => 'source / medium → landing page → pricing page',
                'expected_impact' => 'Creates a repeatable evidence review without changing analytics or site content.',
                'effort' => 'low',
                'legal_risk_warning' => 'Analytics review only; do not infer legal, pricing, tax, banking, or approval claims from traffic data.',
                'approval_status' => 'owner approval required',
                'suggested_next_step' => 'Review the saved source-medium and landing-page rows, then prepare a draft-only measurement note if a clear pattern is found.',
                'evidence' => 'saved GA4 source-medium and landing-page reports',
            ];
        }

        return $actions;
    }

    private function query_opportunity_action(array $search_console, array $keywords, array $clarity): ?array
    {
        if ('available' !== ($search_console['status'] ?? '')) {
            return null;
        }
        $rows = array_values(array_filter((array) ($keywords['opportunities'] ?? []), static function (array $row): bool {
            return (int) ($row['opportunity_score'] ?? 0) > 0;
        }));
        if (empty($rows)) {
            return null;
        }

        usort($rows, static function (array $left, array $right): int {
            return (int) ($right['opportunity_score'] ?? 0) <=> (int) ($left['opportunity_score'] ?? 0);
        });

        $row = $rows[0];
        $query = (string) ($row['query'] ?? 'buyer-intent query');
        $page = (string) ($row['target_page'] ?? '/');
        $score = max(70, min(95, (int) ($row['opportunity_score'] ?? 70)));
        $clarity_page = $this->clarity_page($clarity, $page);
        $clarity_reason = '';
        $clarity_evidence = '';
        if (!empty($clarity_page['scorable']) && (float) ($clarity_page['friction_score'] ?? 0) > 0) {
            $boost = min(15, max(1, (int) round((float) $clarity_page['friction_score'] / 6)));
            $score = min(99, $score + $boost);
            $clarity_reason = ' Clarity also shows a page-level aggregate UX review signal, increasing review priority without proving a defect.';
            $clarity_evidence = '; ' . $this->clarity_evidence_text($clarity_page, $clarity);
        }

        return [
            'action_type' => 'search-query-opportunity',
            'priority_score' => $score,
            'priority' => 'high',
            'reason' => 'This buyer-intent query/page pair has the strongest saved Search Console opportunity score: ' . (string) ($row['opportunity_reason'] ?? 'review the saved evidence.') . $clarity_reason,
            'target_page' => '' !== $page ? $page : '/',
            'target_keyword_query' => $query,
            'expected_impact' => 'Focuses one buyer-intent landing-page review where existing discovery demand is already visible.',
            'effort' => 'medium',
            'legal_risk_warning' => 'Review wording for legal accuracy; do not invent timelines, guarantees, pricing, or tax claims.',
            'approval_status' => 'owner approval required',
            'suggested_next_step' => 'Review the page and query manually, then prepare a draft-only improvement brief.',
            'evidence' => 'Search Console saved buyer-intent query/page row; opportunity flags ' . implode(', ', (array) ($row['opportunity_flags'] ?? [])) . '; clicks ' . (int) ($row['clicks'] ?? 0) . ', impressions ' . (int) ($row['impressions'] ?? 0) . $clarity_evidence,
            'keyword_tracking' => $row,
            'clarity_evidence' => $clarity_page,
        ];
    }

    private function clarity_ux_action(array $clarity, string $excluded_page = ''): ?array
    {
        if ('available' !== ($clarity['status'] ?? '')) {
            return null;
        }

        $minimum_score = (float) ($clarity['score_policy']['minimum_friction_score'] ?? 10);
        foreach ((array) ($clarity['page_evidence'] ?? []) as $page) {
            if (empty($page['scorable']) || (float) ($page['friction_score'] ?? 0) < $minimum_score) {
                continue;
            }

            $path = (string) ($page['path'] ?? '');
            if (
                '' === $path
                || false !== strpos($path, '{id}')
                || 0 === strpos($path, '/wp-admin')
                || 0 === strpos($path, '/wp-login')
                || $this->normalized_path($path) === $this->normalized_path($excluded_page)
            ) {
                continue;
            }

            $friction_score = (float) ($page['friction_score'] ?? 0);
            $priority_score = min(92, 65 + (int) round(min(34.0, $friction_score) * 0.8));

            return [
                'action_type' => 'clarity-ux-review',
                'priority_score' => $priority_score,
                'priority' => $priority_score >= 80 ? 'high' : 'medium',
                'reason' => 'Microsoft Clarity aggregate evidence identifies this page as the strongest current UX-friction review signal. This prioritises inspection only and does not prove that the page is defective.',
                'target_page' => $path,
                'target_keyword_query' => 'page-level UX friction review',
                'expected_impact' => 'Directs limited review time to an existing page where aggregate interaction signals may be obstructing the buyer journey.',
                'effort' => 'low',
                'legal_risk_warning' => 'Do not change pricing, checkout, legal, KYC, AML, tax, payment, or service wording from behavioral evidence alone.',
                'approval_status' => 'owner approval required',
                'suggested_next_step' => 'Inspect the matching Clarity heatmap and a small recording sample, confirm the affected interface element, then prepare one reversible draft fix if evidence agrees.',
                'evidence' => $this->clarity_evidence_text($page, $clarity),
                'clarity_evidence' => $page,
            ];
        }

        return null;
    }

    private function clarity_page(array $clarity, string $target_page): array
    {
        $target = $this->normalized_path($target_page);
        if ('' === $target || 'available' !== ($clarity['status'] ?? '')) {
            return [];
        }

        foreach ((array) ($clarity['page_evidence'] ?? []) as $page) {
            if ($this->normalized_path((string) ($page['path'] ?? '')) === $target) {
                return $page;
            }
        }

        return [];
    }

    private function normalized_path(string $value): string
    {
        $value = trim($value);
        if ('' === $value) {
            return '';
        }

        if (false !== strpos($value, '://')) {
            $parsed = wp_parse_url($value);
            $value = (string) ($parsed['path'] ?? '/');
        } else {
            $value = (string) (wp_parse_url($value, PHP_URL_PATH) ?: $value);
        }

        return '/' === $value ? '/' : rtrim('/' . ltrim($value, '/'), '/');
    }

    private function clarity_evidence_text(array $page, array $clarity): string
    {
        $metrics = implode(', ', (array) ($page['metric_presence'] ?? []));
        $window_days = (int) ($clarity['window']['days'] ?? 0);

        return 'Clarity aggregate URL evidence: internal friction score '
            . number_format((float) ($page['friction_score'] ?? 0), 2)
            . ' from ' . (int) ($page['page_session_observations'] ?? 0)
            . ' page-session observations over ' . $window_days . ' day(s); observed metric families '
            . ('' !== $metrics ? $metrics : 'none') . '.';
    }

    private function crawl_lite_action(array $crawl_lite): ?array
    {
        $latest = (array) ($crawl_lite['latest'] ?? []);
        if ('available' !== ($latest['status'] ?? '') || !in_array((string) ($latest['risk_level'] ?? ''), ['high', 'medium'], true)) {
            return null;
        }
        $rows = array_values(array_filter((array) ($latest['rows'] ?? []), static function (array $row): bool {
            return !empty($row['flags']);
        }));
        if (empty($rows)) {
            return null;
        }
        $row = $rows[0];
        $high = 'high' === ($latest['risk_level'] ?? '');
        return [
            'action_type' => 'crawl-lite-review',
            'priority_score' => $high ? 90 : 72,
            'priority' => $high ? 'high' : 'medium',
            'reason' => 'A manual public-page crawl found a technical review signal. It is not an instruction to change indexability or page content automatically.',
            'target_page' => (string) ($row['url'] ?? '/'),
            'target_keyword_query' => 'technical crawl review',
            'expected_impact' => 'Focuses an owner-approved technical review on a concrete public-page signal.',
            'effort' => 'low',
            'legal_risk_warning' => 'Do not alter legal, pricing, service, or compliance wording as part of a technical crawl review.',
            'approval_status' => 'owner approval required',
            'suggested_next_step' => 'Inspect the exact page and flag manually before any separate, reversible technical fix is prepared.',
            'evidence' => 'manual CrawlSEO Lite snapshot; flags ' . implode(', ', (array) ($row['flags'] ?? [])),
        ];
    }

    private function crawl_action(array $crawl, array $inventory): ?array
    {
        $blocking_rows = (array) ($crawl['blocking_rows'] ?? []);
        if (empty($blocking_rows)) {
            return null;
        }

        $issues = (array) ($crawl['issues'] ?? []);
        arsort($issues);
        $issue = (string) (key($issues) ?: '');
        $count = (int) ($issues[$issue] ?? 0);

        if ('' === $issue || $count < 1) {
            return null;
        }

        return [
            'action_type' => 'crawl-review',
            'priority_score' => 'high' === ($crawl['risk_level'] ?? '') ? 88 : 70,
            'priority' => 'high' === ($crawl['risk_level'] ?? '') ? 'high' : 'medium',
            'reason' => 'The local crawl audit identifies ' . count($blocking_rows) . ' confirmed discovery-page blocker(s); review the exact page before any indexability change.',
            'target_page' => (string) ($blocking_rows[0]['permalink'] ?? $this->first_revenue_page($inventory)),
            'target_keyword_query' => 'service page → pricing page internal path',
            'expected_impact' => 'Reduces a structural discovery or conversion risk before drafting new content.',
            'effort' => 'low',
            'legal_risk_warning' => 'Keep any remediation technical and reversible; do not rewrite regulated service claims automatically.',
            'approval_status' => 'owner approval required',
            'suggested_next_step' => 'Inspect the flagged pages and prepare a small reversible fix specification.',
            'evidence' => 'local crawl audit; confirmed blocker count ' . count($blocking_rows),
        ];
    }

    private function decorate_actions(array $actions, array $keywords): array
    {
        $decorated = [];

        foreach ($actions as $action) {
            if (!is_array($action)) {
                continue;
            }

            $action['action_key'] = $this->action_key($action);
            $action['keyword_tracking'] = $action['keyword_tracking'] ?? $this->keyword_state(
                $keywords,
                (string) ($action['target_keyword_query'] ?? ''),
                (string) ($action['target_page'] ?? '')
            );
            $action['observation_policy'] = $this->observation_policy->policy_for($action);
            $action['measurement_baseline'] = $this->observation_policy->baseline($action);
            $action['evidence_fingerprint'] = $this->evidence_fingerprint($action);
            $action['lifecycle'] = $this->lifecycle($action);
            if (!empty($action['lifecycle']['recorded_at']) && !empty($action['lifecycle']['observation']['kind'])) {
                $action['observation_policy'] = [
                    'kind' => (string) $action['lifecycle']['observation']['kind'],
                    'label' => (string) ($action['lifecycle']['observation']['label'] ?? $action['observation_policy']['label']),
                    'days' => (int) ($action['lifecycle']['observation']['days'] ?? $action['observation_policy']['days']),
                ];
            }
            $decorated[] = $action;
        }

        return $decorated;
    }

    private function action_key(array $action): string
    {
        $basis = implode('|', [
            (string) ($action['action_type'] ?? 'review'),
            strtolower(trim((string) ($action['target_page'] ?? ''))),
            strtolower(trim((string) ($action['target_keyword_query'] ?? ''))),
        ]);

        return sanitize_key((string) ($action['action_type'] ?? 'review')) . '-' . substr(sha1($basis), 0, 16);
    }

    private function evidence_fingerprint(array $action): string
    {
        $basis = [
            'type' => (string) ($action['action_type'] ?? ''),
            'page' => (string) ($action['target_page'] ?? ''),
            'query' => (string) ($action['target_keyword_query'] ?? ''),
            'score' => (int) ($action['priority_score'] ?? 0),
            'evidence' => (string) ($action['evidence'] ?? ''),
            'keyword_tracking' => (array) ($action['keyword_tracking'] ?? []),
        ];

        return hash('sha256', (string) json_encode($basis));
    }

    private function lifecycle(array $action): array
    {
        $record = $this->action_history->latest((string) ($action['action_key'] ?? ''));
        if (empty($record)) {
            return [
                'status' => 'open',
                'recorded_at' => '',
                'change_summary' => '',
                'validation_note' => '',
                'evidence_changed' => false,
                'observation' => [
                    'state' => 'not-started',
                    'kind' => (string) ($action['observation_policy']['kind'] ?? 'seo'),
                    'label' => (string) ($action['observation_policy']['label'] ?? 'SEO / page performance'),
                    'days' => (int) ($action['observation_policy']['days'] ?? ActionObservationPolicy::SEO_DAYS),
                ],
            ];
        }

        $evidence_changed = !hash_equals(
            (string) ($record['evidence_fingerprint'] ?? ''),
            (string) ($action['evidence_fingerprint'] ?? '')
        );
        $status = (string) ($record['status'] ?? 'open');
        $observation = $this->observation_policy->evaluate($record, $action);
        if (
            in_array($status, ['completed', 'monitor'], true)
            && 'complete-material-change' === (string) ($observation['state'] ?? '')
        ) {
            $status = 'reopened-material-change';
        }

        return [
            'status' => $status,
            'recorded_at' => (string) ($record['recorded_at'] ?? ''),
            'change_summary' => (string) ($record['change_summary'] ?? ''),
            'validation_note' => (string) ($record['validation_note'] ?? ''),
            'evidence_changed' => $evidence_changed,
            'observation' => $observation,
        ];
    }

    private function keyword_state(array $keywords, string $query, string $page): array
    {
        foreach ((array) ($keywords['all_tracked_keywords'] ?? $keywords['tracked_keywords'] ?? []) as $row) {
            if (
                strtolower(trim((string) ($row['query'] ?? ''))) === strtolower(trim($query))
                && $this->same_page((string) ($row['target_page'] ?? ''), $page)
            ) {
                return $row;
            }
        }

        return [];
    }

    /**
     * Keep action notes visible even when an action drops out of the current
     * Top 3. Latest Search Console movement is adjacent evidence only; it is
     * never represented as proof that a recorded page change caused it.
     */
    private function recorded_history(array $history, array $catalog, array $keywords): array
    {
        $current = [];
        foreach ($catalog as $action) {
            if (is_array($action) && !empty($action['action_key'])) {
                $current[(string) $action['action_key']] = $action;
            }
        }

        foreach ($history as $index => $record) {
            $action_key = (string) ($record['action_key'] ?? '');
            $active = $current[$action_key] ?? [];
            $recorded_fingerprint = (string) ($record['evidence_fingerprint'] ?? '');
            $current_fingerprint = (string) ($active['evidence_fingerprint'] ?? '');
            if (empty($active)) {
                $tracking_state = 'not-currently-prioritised';
            } elseif ('' !== $recorded_fingerprint && hash_equals($recorded_fingerprint, $current_fingerprint)) {
                $tracking_state = 'current-evidence-unchanged';
            } else {
                $tracking_state = 'current-evidence-changed';
            }

            $history[$index]['tracking_state'] = $tracking_state;
            $history[$index]['keyword_tracking'] = $this->keyword_state(
                $keywords,
                (string) ($record['target_keyword_query'] ?? ''),
                (string) ($record['target_page'] ?? '')
            );
            $history[$index]['observation'] = $this->observation_policy->evaluate($record, $active);
        }

        return $history;
    }

    private function same_page(string $left, string $right): bool
    {
        $left = strtolower(trim($left));
        $right = strtolower(trim($right));
        if ($left === $right) {
            return true;
        }

        $left_path = (string) (wp_parse_url($left, PHP_URL_PATH) ?: $left);
        $right_path = (string) (wp_parse_url($right, PHP_URL_PATH) ?: $right);

        return rtrim($left_path, '/') === rtrim($right_path, '/');
    }

    private function first_revenue_page(array $inventory): string
    {
        foreach (['pricing', 'service', 'contact'] as $signal) {
            $pages = (array) ($inventory['revenue_pages'][$signal] ?? []);
            if (!empty($pages[0]['permalink'])) {
                return (string) $pages[0]['permalink'];
            }
        }

        return '/';
    }
}

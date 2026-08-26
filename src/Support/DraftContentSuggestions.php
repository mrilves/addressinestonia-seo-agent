<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Deterministic, draft-only briefs derived from the Top 3 report.
 *
 * This service never calls an AI provider, writes WordPress content, creates a
 * post draft, or publishes. It prepares review structure from saved evidence.
 */
final class DraftContentSuggestions
{
    private TopThreeRevenueGrowthReport $top_three;

    public function __construct(?TopThreeRevenueGrowthReport $top_three = null)
    {
        $this->top_three = $top_three ?: new TopThreeRevenueGrowthReport();
    }

    public function build(): array
    {
        return $this->build_from_report($this->top_three->build());
    }

    public function build_from_report(array $report): array
    {
        $suggestions = [];

        foreach (array_slice((array) ($report['top_actions'] ?? []), 0, 3) as $index => $action) {
            if (!is_array($action)) {
                continue;
            }

            $suggestions[] = $this->suggestion($action, $index + 1);
        }

        return [
            'title' => 'Draft-only Content Suggestions',
            'status' => 'DRAFT-ONLY',
            'evidence_mode' => (string) ($report['evidence_mode'] ?? 'provisional'),
            'summary' => 'Structured review briefs derived from the current Top 3 report. Nothing is written to WordPress and nothing can be published from this screen.',
            'suggestions' => $suggestions,
            'guardrails' => [
                'owner approval is required before implementation',
                'verify legal, KYC, AML, tax, pricing, banking, timeline, registry, and payment claims against approved sources',
                'do not create or modify a WordPress post, Elementor layout, checkout, or product price',
                'publishing remains manual',
            ],
            'next_step' => empty($suggestions)
                ? 'Refresh the Top 3 report evidence before preparing a draft brief.'
                : 'Review only the highest-priority brief, verify its facts, and approve a small reversible draft before implementation.',
        ];
    }

    private function suggestion(array $action, int $rank): array
    {
        $type = $this->suggestion_type($action);
        $target = (string) ($action['target_page'] ?? '/');
        $query = (string) ($action['target_keyword_query'] ?? 'buyer-intent query');

        return [
            'rank' => $rank,
            'priority_score' => (int) ($action['priority_score'] ?? 0),
            'priority' => (string) ($action['priority'] ?? 'review'),
            'type' => $type,
            'status' => 'OWNER REVIEW REQUIRED',
            'target_page' => $target,
            'target_keyword_query' => $query,
            'reason' => (string) ($action['reason'] ?? ''),
            'expected_impact' => (string) ($action['expected_impact'] ?? ''),
            'effort' => (string) ($action['effort'] ?? ''),
            'evidence' => (string) ($action['evidence'] ?? ''),
            'legal_risk_warning' => (string) ($action['legal_risk_warning'] ?? ''),
            'draft_scope' => $this->draft_scope($type, $query),
            'review_blocks' => $this->review_blocks($type),
            'approval_status' => 'not approved',
            'suggested_next_step' => (string) ($action['suggested_next_step'] ?? ''),
            'publishing' => 'manual only; unavailable from this report',
        ];
    }

    private function suggestion_type(array $action): string
    {
        $action_type = (string) ($action['action_type'] ?? '');
        if ('clarity-ux-review' === $action_type) {
            return 'ux-review-brief';
        }
        if ('search-query-opportunity' === $action_type) {
            return 'content-improvement-brief';
        }

        $haystack = strtolower(implode(' ', [
            (string) ($action['reason'] ?? ''),
            (string) ($action['target_keyword_query'] ?? ''),
            (string) ($action['suggested_next_step'] ?? ''),
            (string) ($action['evidence'] ?? ''),
        ]));

        foreach (['ga4', 'measurement', 'tracking', 'event coverage', 'checkout → purchase'] as $needle) {
            if (false !== strpos($haystack, $needle)) {
                return 'measurement-brief';
            }
        }

        foreach (['crawl audit', 'indexability', 'technical', 'fix specification'] as $needle) {
            if (false !== strpos($haystack, $needle)) {
                return 'technical-review-brief';
            }
        }

        foreach (['clarity', 'ux-friction', 'heatmap', 'recording sample', 'interaction-friction'] as $needle) {
            if (false !== strpos($haystack, $needle)) {
                return 'ux-review-brief';
            }
        }

        return 'content-improvement-brief';
    }

    private function draft_scope(string $type, string $query): string
    {
        if ('measurement-brief' === $type) {
            return 'Document the evidence gap for ' . $query . ' and the smallest safe validation step. Do not draft public copy.';
        }

        if ('technical-review-brief' === $type) {
            return 'Document the affected page, observed technical signal, expected result, rollback, and validation method. Do not rewrite regulated content.';
        }

        if ('ux-review-brief' === $type) {
            return 'Document the aggregate Clarity signal, manually confirmed interface element, smallest reversible UX hypothesis, rollback, and validation method. Do not infer user intent or draft public claims from behavioral data.';
        }

        return 'Prepare an answer-first improvement brief for ' . $query . ' using verified page facts, clear route selection, descriptive internal links, and one relevant manual-review CTA.';
    }

    private function review_blocks(string $type): array
    {
        if ('measurement-brief' === $type) {
            return [
                'Evidence window and missing event or dimension',
                'Read-only validation procedure',
                'Pass/fail threshold and fallback metric',
                'Owner decision required before scoring or implementation',
            ];
        }

        if ('technical-review-brief' === $type) {
            return [
                'Exact affected URL and observed signal',
                'Smallest reversible technical change',
                'Rollback and cache considerations',
                'Post-change crawl, indexability, and rendering checks',
            ];
        }


        if ('ux-review-brief' === $type) {
            return [
                'Aggregate page signal and evidence window',
                'Heatmap or small recording-sample confirmation',
                'Exact interface element and alternate explanations',
                'Smallest reversible UX hypothesis',
                'Post-change validation without pricing, legal, or checkout claims',
            ];
        }

        return [
            'Answer-first opening aligned with the verified query intent',
            'Service or route-fit explanation using approved operating facts',
            'Trust evidence and links to authoritative sources',
            'Descriptive internal links along the revenue path',
            'One clear CTA matching the approved offer',
            'Legal and accuracy review before any implementation',
        ];
    }
}

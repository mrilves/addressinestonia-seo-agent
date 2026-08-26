<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Builds a local, read-only buyer-intent keyword ledger from saved Search
 * Console snapshots. It compares two rolling windows only when their durations
 * match; it does not refresh Search Console or make keyword changes.
 */
final class KeywordTrackingSummary
{
    private ConnectorSnapshotRepository $snapshots;

    public function __construct(?ConnectorSnapshotRepository $snapshots = null)
    {
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
    }

    public function build(): array
    {
        $entries = array_values(array_filter($this->snapshots->get('search-console'), static function ($snapshot): bool {
            return is_array($snapshot) && 'available' === (string) ($snapshot['status'] ?? '');
        }));

        if (empty($entries)) {
            return $this->empty('awaiting-snapshot', 'No saved Search Console snapshot is available for keyword tracking.');
        }

        $current = $entries[count($entries) - 1];
        $previous = count($entries) > 1 ? $entries[count($entries) - 2] : [];
        $current_rows = $this->aggregate($current);
        $comparison_available = !empty($previous) && $this->comparable_windows($current, $previous);
        $previous_rows = $comparison_available ? $this->aggregate($previous) : [];
        $rows = [];

        foreach ($current_rows as $key => $row) {
            $before = $previous_rows[$key] ?? [];
            $rows[] = array_merge($row, $this->change($row, $before, $comparison_available));
        }

        $rows = $this->decorate_opportunities($rows);

        usort($rows, static function (array $left, array $right): int {
            $impressions = (int) ($right['impressions'] ?? 0) <=> (int) ($left['impressions'] ?? 0);

            return 0 !== $impressions ? $impressions : ((int) ($right['clicks'] ?? 0) <=> (int) ($left['clicks'] ?? 0));
        });

        $opportunities = $rows;
        usort($opportunities, static function (array $left, array $right): int {
            return (int) ($right['opportunity_score'] ?? 0) <=> (int) ($left['opportunity_score'] ?? 0);
        });

        return [
            'status' => $comparison_available ? 'available-with-comparison' : 'available-no-comparison',
            'summary' => $comparison_available
                ? 'Buyer-intent query/page pairs compare the latest saved Search Console rolling window with the previous comparable saved window.'
                : 'Buyer-intent query/page pairs are available. A second saved Search Console snapshot with the same window length is required for change values.',
            'current_captured_at' => (string) ($current['captured_at'] ?? $current['saved_at'] ?? ''),
            'previous_captured_at' => (string) ($previous['captured_at'] ?? $previous['saved_at'] ?? ''),
            'window' => (array) ($current['window'] ?? []),
            'comparison_window' => $comparison_available ? (array) ($previous['window'] ?? []) : [],
            'comparison_available' => $comparison_available,
            'tracked_keywords' => array_slice($rows, 0, 25),
            'all_tracked_keywords' => $rows,
            'tracked_keyword_count' => count($rows),
            'opportunities' => array_values(array_filter($opportunities, static function (array $row): bool {
                return (int) ($row['opportunity_score'] ?? 0) > 0;
            })),
            'limitations' => [
                'Search Console positions and counts are rolling-window discovery metrics, not revenue truth.',
                'The same query can appear on multiple landing pages; each query/page pair is tracked separately.',
                'Positive position change means a lower average numeric position, which is an improvement.',
                'No change is shown until two comparable saved snapshots exist.',
            ],
        ];
    }

    public static function is_buyer_intent_query(string $query): bool
    {
        $query = strtolower(trim($query));
        if ('' === $query) {
            return false;
        }

        foreach ([
            'e-resident',
            'eresident',
            'e-residency',
            'legal address',
            'contact person',
            'virtual office',
            'company formation',
            'annual report',
            'liquidation',
        ] as $needle) {
            if (false !== strpos($query, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function aggregate(array $snapshot): array
    {
        $rows = (array) ($snapshot['reports']['query_opportunity']['rows'] ?? []);
        $aggregates = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $query = trim((string) ($row['key_0'] ?? ''));
            $page = trim((string) ($row['key_1'] ?? ''));
            if (!self::is_buyer_intent_query($query)) {
                continue;
            }

            $key = $this->row_key($query, $page);
            if (!isset($aggregates[$key])) {
                $aggregates[$key] = [
                    'query' => $query,
                    'target_page' => '' !== $page ? $page : '/',
                    'clicks' => 0,
                    'impressions' => 0,
                    'position_weighted_total' => 0.0,
                    'position_weight' => 0,
                ];
            }

            $clicks = (int) ($row['clicks'] ?? 0);
            $impressions = (int) ($row['impressions'] ?? 0);
            $position_weight = max(1, $impressions);
            $aggregates[$key]['clicks'] += $clicks;
            $aggregates[$key]['impressions'] += $impressions;
            $aggregates[$key]['position_weighted_total'] += (float) ($row['position'] ?? 0) * $position_weight;
            $aggregates[$key]['position_weight'] += $position_weight;
        }

        foreach ($aggregates as $key => $row) {
            $impressions = (int) $row['impressions'];
            $aggregates[$key]['ctr'] = $impressions > 0 ? round(((int) $row['clicks'] / $impressions) * 100, 2) : 0.0;
            $aggregates[$key]['position'] = $row['position_weight'] > 0
                ? round($row['position_weighted_total'] / $row['position_weight'], 2)
                : 0.0;
            unset($aggregates[$key]['position_weighted_total'], $aggregates[$key]['position_weight']);
        }

        return $aggregates;
    }

    private function change(array $current, array $previous, bool $comparison_available): array
    {
        if (!$comparison_available) {
            return [
                'change_status' => 'not-compared',
                'clicks_change' => null,
                'impressions_change' => null,
                'ctr_change' => null,
                'position_change' => null,
            ];
        }

        if (empty($previous)) {
            return [
                'change_status' => 'new-in-latest-window',
                'clicks_change' => (int) ($current['clicks'] ?? 0),
                'impressions_change' => (int) ($current['impressions'] ?? 0),
                'ctr_change' => (float) ($current['ctr'] ?? 0),
                'position_change' => null,
            ];
        }

        return [
            'change_status' => 'compared',
            'clicks_change' => (int) ($current['clicks'] ?? 0) - (int) ($previous['clicks'] ?? 0),
            'impressions_change' => (int) ($current['impressions'] ?? 0) - (int) ($previous['impressions'] ?? 0),
            'ctr_change' => round((float) ($current['ctr'] ?? 0) - (float) ($previous['ctr'] ?? 0), 2),
            'position_change' => round((float) ($previous['position'] ?? 0) - (float) ($current['position'] ?? 0), 2),
        ];
    }

    /**
     * Classify only saved buyer-intent query/page evidence. These are review
     * prompts, not rank guarantees or automatic content recommendations.
     */
    private function decorate_opportunities(array $rows): array
    {
        $query_pages = [];
        foreach ($rows as $row) {
            $query = strtolower(trim((string) ($row['query'] ?? '')));
            if ('' !== $query) {
                $query_pages[$query][] = (string) ($row['target_page'] ?? '/');
            }
        }

        foreach ($rows as $index => $row) {
            $impressions = (int) ($row['impressions'] ?? 0);
            $clicks = (int) ($row['clicks'] ?? 0);
            $ctr = (float) ($row['ctr'] ?? 0);
            $position = (float) ($row['position'] ?? 0);
            $flags = [];
            $score = 0;

            if ($impressions >= 20 && $position > 0 && $position <= 20 && $ctr <= 3.0) {
                $flags[] = 'low-ctr';
                $score += min(35, 15 + (int) floor($impressions / 40));
            }
            if ($impressions >= 10 && $position >= 4 && $position <= 20) {
                $flags[] = 'striking-distance';
                $score += min(30, 10 + (int) floor((20 - $position) * 1.5));
            }
            if (
                'compared' === ($row['change_status'] ?? '')
                && $impressions >= 15
                && ((int) ($row['clicks_change'] ?? 0) < 0 || (float) ($row['position_change'] ?? 0) <= -2.0)
            ) {
                $flags[] = 'content-decay';
                $score += 25;
            }
            $query = strtolower(trim((string) ($row['query'] ?? '')));
            $pages = array_values(array_unique((array) ($query_pages[$query] ?? [])));
            if (count($pages) > 1) {
                $flags[] = 'possible-cannibalisation';
                $score += 20;
            }

            $rows[$index]['opportunity_flags'] = $flags;
            $rows[$index]['opportunity_score'] = min(95, $score);
            $rows[$index]['opportunity_reason'] = $this->opportunity_reason($flags, $impressions, $clicks, $ctr, $position);
        }

        return $rows;
    }

    private function opportunity_reason(array $flags, int $impressions, int $clicks, float $ctr, float $position): string
    {
        if (empty($flags)) {
            return 'No high-confidence opportunity pattern is present in the saved window.';
        }

        $labels = [
            'low-ctr' => 'low click-through rate',
            'striking-distance' => 'striking-distance position',
            'content-decay' => 'declining comparison signal',
            'possible-cannibalisation' => 'possible query-to-page overlap',
        ];
        $parts = [];
        foreach ($flags as $flag) {
            $parts[] = $labels[$flag] ?? $flag;
        }

        return implode(', ', $parts) . '; ' . $impressions . ' impressions, ' . $clicks . ' clicks, ' . number_format($ctr, 2) . '% CTR, average position ' . number_format($position, 2) . '.';
    }

    private function comparable_windows(array $current, array $previous): bool
    {
        $current_days = (int) ($current['window']['days'] ?? 0);
        $previous_days = (int) ($previous['window']['days'] ?? 0);

        return $current_days > 0 && $current_days === $previous_days;
    }

    private function row_key(string $query, string $page): string
    {
        return strtolower(trim($query)) . '|' . strtolower(trim($page));
    }

    private function empty(string $status, string $summary): array
    {
        return [
            'status' => $status,
            'summary' => $summary,
            'current_captured_at' => '',
            'previous_captured_at' => '',
            'window' => [],
            'comparison_window' => [],
            'comparison_available' => false,
            'tracked_keywords' => [],
            'all_tracked_keywords' => [],
            'tracked_keyword_count' => 0,
            'opportunities' => [],
            'limitations' => [],
        ];
    }
}

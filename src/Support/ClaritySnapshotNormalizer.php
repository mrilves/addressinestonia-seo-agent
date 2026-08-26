<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Convert Microsoft Clarity Data Export aggregates into privacy-minimised,
 * page-level evidence. Query strings and raw API rows are never retained.
 */
final class ClaritySnapshotNormalizer
{
    private const MAX_PAGE_ROWS = 200;

    private const FRICTION_METRICS = [
        'deadclickcount' => 'dead_click',
        'deadclick' => 'dead_click',
        'rageclickcount' => 'rage_click',
        'rageclick' => 'rage_click',
        'quickback' => 'quick_back',
        'quickbackcount' => 'quick_back',
        'quickbackclick' => 'quick_back',
        'quickbackclickcount' => 'quick_back',
        'scripterrorcount' => 'script_error',
        'scripterror' => 'script_error',
        'errorclickcount' => 'error_click',
        'errorclick' => 'error_click',
        'excessivescroll' => 'excessive_scroll',
        'excessivescrollcount' => 'excessive_scroll',
    ];

    private const FRICTION_WEIGHTS = [
        'dead_click' => 0.30,
        'rage_click' => 0.30,
        'quick_back' => 0.15,
        'script_error' => 0.15,
        'error_click' => 0.10,
        'excessive_scroll' => 0.05,
    ];

    public function normalize(
        array $payload,
        int $minimum_sessions = 5,
        float $minimum_friction_score = 10.0
    ): array {
        $minimum_sessions = max(1, $minimum_sessions);
        $minimum_friction_score = max(0.0, min(100.0, $minimum_friction_score));
        $pages = [];
        $metric_names = [];
        $api_row_count = 0;

        foreach ($payload as $metric_group) {
            if (!is_array($metric_group)) {
                continue;
            }

            $metric_name = trim((string) ($metric_group['metricName'] ?? ''));
            $metric_key = $this->key($metric_name);
            if ('' === $metric_key) {
                continue;
            }

            $metric_names[] = $metric_name;
            foreach ((array) ($metric_group['information'] ?? []) as $information) {
                if (!is_array($information)) {
                    continue;
                }

                $api_row_count++;
                $path = $this->path($this->string_value($information, ['URL', 'url', 'Page', 'page']));
                if ('' === $path) {
                    continue;
                }

                if (!isset($pages[$path])) {
                    $pages[$path] = $this->empty_page($path);
                }

                $this->apply_metric($pages[$path], $metric_key, $information);
            }
        }

        $rows = [];
        foreach ($pages as $page) {
            $page = $this->finalize_page($page, $minimum_sessions, $minimum_friction_score);
            $rows[] = $page;
        }

        usort($rows, static function (array $left, array $right): int {
            $score = (float) ($right['friction_score'] ?? 0) <=> (float) ($left['friction_score'] ?? 0);

            return 0 !== $score
                ? $score
                : (int) ($right['page_session_observations'] ?? 0) <=> (int) ($left['page_session_observations'] ?? 0);
        });
        $rows = array_slice($rows, 0, self::MAX_PAGE_ROWS);

        return [
            'metric_groups' => array_values(array_unique(array_filter($metric_names))),
            'metric_group_count' => count(array_unique(array_filter($metric_names))),
            'api_row_count' => $api_row_count,
            'page_evidence' => $rows,
            'totals' => [
                'page_count' => count($rows),
                'scorable_page_count' => count(array_filter($rows, static function (array $row): bool {
                    return !empty($row['scorable']);
                })),
                'medium_or_high_signal_pages' => count(array_filter($rows, static function (array $row): bool {
                    return in_array((string) ($row['signal_level'] ?? ''), ['medium', 'high'], true);
                })),
                'page_session_observations' => array_sum(array_map(static function (array $row): int {
                    return (int) ($row['page_session_observations'] ?? 0);
                }, $rows)),
            ],
            'score_policy' => [
                'minimum_page_session_observations' => $minimum_sessions,
                'minimum_friction_score' => $minimum_friction_score,
                'method' => 'Internal prioritisation score from Clarity aggregate affected-session percentages; it is not a Microsoft Clarity metric or proof of a defect.',
            ],
        ];
    }

    private function empty_page(string $path): array
    {
        return [
            'path' => $path,
            'page_session_observations' => 0,
            'distinct_users' => 0,
            'pages_per_session' => null,
            'average_scroll_depth' => null,
            'engagement_time' => null,
            'dead_click_sessions' => 0,
            'dead_click_rate' => null,
            'rage_click_sessions' => 0,
            'rage_click_rate' => null,
            'quick_back_sessions' => 0,
            'quick_back_rate' => null,
            'script_error_sessions' => 0,
            'script_error_rate' => null,
            'error_click_sessions' => 0,
            'error_click_rate' => null,
            'excessive_scroll_sessions' => 0,
            'excessive_scroll_rate' => null,
            'metric_presence' => [],
        ];
    }

    private function apply_metric(array &$page, string $metric_key, array $information): void
    {
        if ('traffic' === $metric_key) {
            $page['page_session_observations'] = (int) round($this->number_value($information, [
                'totalSessionCount',
                'sessionsCount',
                'sessionCount',
            ]) ?? 0);
            $page['distinct_users'] = (int) round($this->number_value($information, [
                'distinctUserCount',
                'distantUserCount',
                'uniqueUserCount',
            ]) ?? 0);
            $page['pages_per_session'] = $this->number_value($information, [
                'PagesPerSessionPercentage',
                'pagesPerSession',
            ]);

            return;
        }

        if ('scrolldepth' === $metric_key) {
            $page['average_scroll_depth'] = $this->number_value($information, [
                'averageScrollDepth',
                'scrollDepth',
                'scrollDepthPercentage',
            ]);

            return;
        }

        if ('engagementtime' === $metric_key) {
            $page['engagement_time'] = $this->string_value($information, [
                'activeTime',
                'engagementTime',
                'totalTime',
            ]);

            return;
        }

        if (!isset(self::FRICTION_METRICS[$metric_key])) {
            return;
        }

        $key = (string) self::FRICTION_METRICS[$metric_key];
        $page[$key . '_sessions'] = (int) round($this->number_value($information, [
            'sessionsCount',
            'sessionCount',
            'affectedSessionCount',
            $key . 'Count',
        ]) ?? 0);
        $page[$key . '_rate'] = $this->number_value($information, [
            'sessionsWithMetricPercentage',
            'sessionPercentage',
            'percentage',
            $key . 'Percentage',
        ]);
        $page['metric_presence'][$key] = true;
    }

    private function finalize_page(array $page, int $minimum_sessions, float $minimum_friction_score): array
    {
        $sessions = max(0, (int) ($page['page_session_observations'] ?? 0));
        $weighted_score = 0.0;
        $weight_total = 0.0;

        foreach (self::FRICTION_WEIGHTS as $key => $weight) {
            if (empty($page['metric_presence'][$key])) {
                continue;
            }

            $rate_key = $key . '_rate';
            $sessions_key = $key . '_sessions';
            $rate = $page[$rate_key] ?? null;
            if (!is_numeric($rate) && $sessions > 0) {
                $rate = min(100.0, ((int) ($page[$sessions_key] ?? 0) / $sessions) * 100);
                $page[$rate_key] = round($rate, 2);
            }

            if (!is_numeric($rate)) {
                continue;
            }

            $rate = max(0.0, min(100.0, (float) $rate));
            $weight = (float) $weight;
            $weighted_score += $rate * $weight;
            $weight_total += $weight;
        }

        $score = $weight_total > 0 ? round($weighted_score / $weight_total, 2) : 0.0;
        $page['metric_presence'] = array_values(array_keys(array_filter((array) $page['metric_presence'])));
        $page['scorable'] = $sessions >= $minimum_sessions && $weight_total > 0;
        $page['friction_score'] = !empty($page['scorable']) ? $score : 0.0;
        $high_threshold = min(100.0, max(25.0, $minimum_friction_score * 2));
        $page['signal_level'] = empty($page['scorable'])
            ? 'insufficient-evidence'
            : ($score >= $high_threshold
                ? 'high'
                : ($score >= $minimum_friction_score ? 'medium' : 'low'));

        return $page;
    }

    private function string_value(array $row, array $aliases): string
    {
        $index = $this->normalized_index($row);
        foreach ($aliases as $alias) {
            $key = $this->key((string) $alias);
            if (array_key_exists($key, $index) && is_scalar($index[$key])) {
                return trim((string) $index[$key]);
            }
        }

        return '';
    }

    private function number_value(array $row, array $aliases): ?float
    {
        $value = $this->string_value($row, $aliases);
        if ('' === $value) {
            return null;
        }

        $value = str_replace([',', '%'], ['', ''], $value);

        return is_numeric($value) ? (float) $value : null;
    }

    private function normalized_index(array $row): array
    {
        $index = [];
        foreach ($row as $key => $value) {
            $index[$this->key((string) $key)] = $value;
        }

        return $index;
    }

    private function key(string $value): string
    {
        $normalized = preg_replace('/[^a-z0-9]+/', '', strtolower($value));

        return is_string($normalized) ? $normalized : '';
    }

    private function path(string $url): string
    {
        $url = trim($url);
        if ('' === $url || in_array(strtolower($url), ['(not set)', 'unknown'], true)) {
            return '';
        }

        if ('/' === $url[0]) {
            $parsed = parse_url($url);

            return $this->clean_path((string) ($parsed['path'] ?? '/'));
        }

        if (false === strpos($url, '://')) {
            $url = 'https://' . ltrim($url, '/');
        }

        $parsed = parse_url($url);
        if (!is_array($parsed)) {
            return '';
        }

        return $this->clean_path((string) ($parsed['path'] ?? '/'));
    }

    private function clean_path(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        $path = preg_replace('#/+#', '/', $path);

        if (is_string($path)) {
            $segments = explode('/', $path);
            foreach ($segments as &$segment) {
                if (preg_match('/^\d{4,}$/', $segment) || preg_match('/^[a-f0-9-]{24,}$/i', $segment)) {
                    $segment = '{id}';
                }
            }
            unset($segment);
            $path = implode('/', $segments);
        }

        return is_string($path) && '' !== $path ? $path : '/';
    }
}

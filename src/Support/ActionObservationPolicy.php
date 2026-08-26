<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Applies a deliberate observation window to owner-recorded growth actions.
 *
 * Frequent evidence refreshes remain useful, but they must not cause daily
 * page-edit recommendations. This policy freezes a small baseline when work is
 * recorded and reopens review only after the observation window when a bounded,
 * quantitative material-change threshold is crossed.
 */
final class ActionObservationPolicy
{
    public const SEO_DAYS = 42;
    public const GEO_DAYS = 84;

    public function policy_for(array $action): array
    {
        $haystack = strtolower(implode(' ', [
            (string) ($action['action_type'] ?? ''),
            (string) ($action['target_keyword_query'] ?? ''),
        ]));
        $geo = false;

        foreach (['geo', 'llm', 'ai visibility', 'ai-visibility', 'citation', 'copilot'] as $needle) {
            if (false !== strpos($haystack, $needle)) {
                $geo = true;
                break;
            }
        }

        return [
            'kind' => $geo ? 'geo' : 'seo',
            'label' => $geo ? 'GEO / AI visibility' : 'SEO / page performance',
            'days' => $geo ? self::GEO_DAYS : self::SEO_DAYS,
        ];
    }

    /**
     * Keep only compact, non-identifying metrics required for before/after
     * review. Evidence text, raw rows, URLs with query strings, and user data
     * are intentionally excluded.
     */
    public function baseline(array $action): array
    {
        $keyword = (array) ($action['keyword_tracking'] ?? []);
        $clarity = (array) ($action['clarity_evidence'] ?? []);
        $baseline = [
            'priority_score' => (int) ($action['priority_score'] ?? 0),
        ];

        if (!empty($keyword)) {
            $baseline['keyword'] = [
                'clicks' => (int) ($keyword['clicks'] ?? 0),
                'impressions' => (int) ($keyword['impressions'] ?? 0),
                'ctr' => round((float) ($keyword['ctr'] ?? 0), 2),
                'position' => round((float) ($keyword['position'] ?? 0), 2),
            ];
        }

        if (!empty($clarity)) {
            $baseline['clarity'] = [
                'friction_score' => round((float) ($clarity['friction_score'] ?? 0), 2),
                'page_session_observations' => (int) ($clarity['page_session_observations'] ?? 0),
            ];
        }

        return $baseline;
    }

    public function evaluate(array $record, array $current_action = []): array
    {
        $status = (string) ($record['status'] ?? 'open');
        $policy = $this->record_policy($record, $current_action);
        $recorded_at = (string) ($record['recorded_at'] ?? '');
        $start = strtotime($recorded_at);
        $day_seconds = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;

        if (!in_array($status, ['completed', 'monitor'], true) || false === $start) {
            return [
                'state' => 'not-applicable',
                'kind' => $policy['kind'],
                'label' => $policy['label'],
                'days' => $policy['days'],
                'day' => 0,
                'days_remaining' => 0,
                'monitor_until' => '',
                'material_change' => false,
                'material_reasons' => [],
                'baseline_available' => !empty($record['measurement_baseline']),
            ];
        }

        $monitor_until = strtotime((string) ($record['monitor_until'] ?? ''));
        if (false === $monitor_until) {
            $monitor_until = $start + ((int) $policy['days'] * $day_seconds);
        }

        $now = time();
        $elapsed = max(0, (int) floor(($now - $start) / $day_seconds));
        $day = min((int) $policy['days'], $elapsed + 1);
        $remaining = max(0, (int) ceil(($monitor_until - $now) / $day_seconds));
        $baseline = (array) ($record['measurement_baseline'] ?? []);
        $current = !empty($current_action)
            ? (array) ($current_action['measurement_baseline'] ?? $this->baseline($current_action))
            : [];
        $material = $this->material_change($baseline, $current);

        if ($now < $monitor_until) {
            $state = 'monitoring';
        } elseif (empty($baseline) || empty($current)) {
            $state = 'complete-insufficient-baseline';
        } elseif (!empty($material['changed'])) {
            $state = 'complete-material-change';
        } else {
            $state = 'complete-no-material-change';
        }

        return [
            'state' => $state,
            'kind' => $policy['kind'],
            'label' => $policy['label'],
            'days' => (int) $policy['days'],
            'day' => $day,
            'days_remaining' => $remaining,
            'monitor_until' => gmdate('c', $monitor_until),
            'material_change' => !empty($material['changed']),
            'material_reasons' => (array) ($material['reasons'] ?? []),
            'baseline_available' => !empty($baseline),
        ];
    }

    private function record_policy(array $record, array $action): array
    {
        $fallback = $this->policy_for(!empty($action) ? $action : $record);
        $kind = in_array((string) ($record['observation_kind'] ?? ''), ['seo', 'geo'], true)
            ? (string) $record['observation_kind']
            : (string) $fallback['kind'];
        $default_days = 'geo' === $kind ? self::GEO_DAYS : self::SEO_DAYS;
        $days = (int) ($record['observation_days'] ?? $default_days);

        return [
            'kind' => $kind,
            'label' => 'geo' === $kind ? 'GEO / AI visibility' : 'SEO / page performance',
            'days' => max(1, min(365, $days)),
        ];
    }

    private function material_change(array $baseline, array $current): array
    {
        if (empty($baseline) || empty($current)) {
            return ['changed' => false, 'reasons' => []];
        }

        $reasons = [];
        $before_keyword = (array) ($baseline['keyword'] ?? []);
        $after_keyword = (array) ($current['keyword'] ?? []);

        if (!empty($before_keyword) && !empty($after_keyword)) {
            if (abs((float) ($after_keyword['position'] ?? 0) - (float) ($before_keyword['position'] ?? 0)) >= 2.0) {
                $reasons[] = 'average position changed by at least 2.0';
            }
            if (abs((float) ($after_keyword['ctr'] ?? 0) - (float) ($before_keyword['ctr'] ?? 0)) >= 1.0) {
                $reasons[] = 'CTR changed by at least 1.0 percentage point';
            }
            if ($this->material_count_change((int) ($before_keyword['clicks'] ?? 0), (int) ($after_keyword['clicks'] ?? 0), 3)) {
                $reasons[] = 'clicks changed by at least 20% and 3 clicks';
            }
            if ($this->material_count_change((int) ($before_keyword['impressions'] ?? 0), (int) ($after_keyword['impressions'] ?? 0), 10)) {
                $reasons[] = 'impressions changed by at least 20% and 10 impressions';
            }
        }

        $before_clarity = (array) ($baseline['clarity'] ?? []);
        $after_clarity = (array) ($current['clarity'] ?? []);
        if (
            !empty($before_clarity)
            && !empty($after_clarity)
            && abs((float) ($after_clarity['friction_score'] ?? 0) - (float) ($before_clarity['friction_score'] ?? 0)) >= 10.0
        ) {
            $reasons[] = 'Clarity internal friction score changed by at least 10 points';
        }

        if (abs((int) ($current['priority_score'] ?? 0) - (int) ($baseline['priority_score'] ?? 0)) >= 10) {
            $reasons[] = 'priority score changed by at least 10 points';
        }

        return ['changed' => !empty($reasons), 'reasons' => $reasons];
    }

    private function material_count_change(int $before, int $after, int $minimum_absolute): bool
    {
        $absolute = abs($after - $before);
        if ($absolute < $minimum_absolute) {
            return false;
        }

        return 0 === $before ? $after >= $minimum_absolute : ($absolute / max(1, $before)) >= 0.20;
    }
}

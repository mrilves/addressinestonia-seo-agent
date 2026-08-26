<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Stores human-reviewed lifecycle notes for Top 3 recommendations.
 *
 * These records describe work that an owner says was done; they never trigger
 * a WordPress, analytics, or publishing change. The evidence fingerprint lets
 * a completed recommendation reappear when its saved source evidence changes.
 */
final class TopThreeActionRepository
{
    private const OPTION_KEY = 'aisea_top_three_action_history';
    private const MAX_RECORDS = 100;

    public function all(): array
    {
        $records = Options::get_option(self::OPTION_KEY, []);

        return is_array($records) ? $records : [];
    }

    public function latest(string $action_key): array
    {
        foreach (array_reverse($this->all()) as $record) {
            if (is_array($record) && $action_key === (string) ($record['action_key'] ?? '')) {
                return $record;
            }
        }

        return [];
    }

    public function save(array $record): array
    {
        $records = $this->all();
        $record['recorded_at'] = gmdate('c');
        if (in_array((string) ($record['status'] ?? ''), ['completed', 'monitor'], true)) {
            $days = max(1, min(365, (int) ($record['observation_days'] ?? ActionObservationPolicy::SEO_DAYS)));
            $day_seconds = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
            $record['observation_days'] = $days;
            $record['monitor_until'] = gmdate('c', time() + ($days * $day_seconds));
        }
        $records[] = $record;
        $records = array_slice($records, -self::MAX_RECORDS);
        Options::update_option(self::OPTION_KEY, $records, false);

        return $record;
    }

    /**
     * Return one safe, latest record per action key for the administrator UI.
     */
    public function latest_rows(int $limit = 20): array
    {
        $rows = [];
        $seen = [];

        foreach (array_reverse($this->all()) as $record) {
            if (!is_array($record)) {
                continue;
            }

            $key = (string) ($record['action_key'] ?? '');
            if ('' === $key || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $rows[] = [
                'action_key' => $key,
                'status' => (string) ($record['status'] ?? 'open'),
                'target_page' => (string) ($record['target_page'] ?? ''),
                'target_keyword_query' => (string) ($record['target_keyword_query'] ?? ''),
                'change_summary' => (string) ($record['change_summary'] ?? ''),
                'validation_note' => (string) ($record['validation_note'] ?? ''),
                'recorded_at' => (string) ($record['recorded_at'] ?? ''),
                'evidence_fingerprint' => (string) ($record['evidence_fingerprint'] ?? ''),
                'action_type' => (string) ($record['action_type'] ?? ''),
                'observation_kind' => (string) ($record['observation_kind'] ?? ''),
                'observation_days' => (int) ($record['observation_days'] ?? 0),
                'monitor_until' => (string) ($record['monitor_until'] ?? ''),
                'measurement_baseline' => (array) ($record['measurement_baseline'] ?? []),
            ];

            if (count($rows) >= $limit) {
                break;
            }
        }

        return $rows;
    }

    /**
     * Return the full recent, safe lifecycle log in reverse chronological
     * order. Unlike latest_rows(), this intentionally keeps earlier notes for
     * the same action so an owner can audit what changed over time.
     */
    public function history_rows(int $limit = 50): array
    {
        $rows = [];
        foreach (array_reverse($this->all()) as $record) {
            if (!is_array($record)) {
                continue;
            }

            $key = (string) ($record['action_key'] ?? '');
            if ('' === $key) {
                continue;
            }

            $rows[] = [
                'action_key' => $key,
                'status' => (string) ($record['status'] ?? 'open'),
                'target_page' => (string) ($record['target_page'] ?? ''),
                'target_keyword_query' => (string) ($record['target_keyword_query'] ?? ''),
                'change_summary' => (string) ($record['change_summary'] ?? ''),
                'validation_note' => (string) ($record['validation_note'] ?? ''),
                'recorded_at' => (string) ($record['recorded_at'] ?? ''),
                'evidence_fingerprint' => (string) ($record['evidence_fingerprint'] ?? ''),
                'action_type' => (string) ($record['action_type'] ?? ''),
                'observation_kind' => (string) ($record['observation_kind'] ?? ''),
                'observation_days' => (int) ($record['observation_days'] ?? 0),
                'monitor_until' => (string) ($record['monitor_until'] ?? ''),
                'measurement_baseline' => (array) ($record['measurement_baseline'] ?? []),
            ];

            if (count($rows) >= max(1, $limit)) {
                break;
            }
        }

        return $rows;
    }
}

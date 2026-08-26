<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Stores compact period checkpoints without retaining additional raw rows.
 *
 * Raw connector snapshots remain bounded separately. One latest checkpoint per
 * source is retained for each ISO week (52) and calendar month (24), providing
 * long-term direction without expanding WordPress options with API payloads.
 */
final class EvidenceSummaryRepository
{
    public const OPTION_KEY = 'aisea_compact_evidence_summaries';
    private const MAX_WEEKS = 52;
    private const MAX_MONTHS = 24;

    public function record(string $source, array $snapshot): void
    {
        $captured_at = (string) ($snapshot['captured_at'] ?? $snapshot['saved_at'] ?? gmdate('c'));
        $timestamp = strtotime($captured_at);
        if (false === $timestamp) {
            $timestamp = time();
            $captured_at = gmdate('c', $timestamp);
        }

        $stored = $this->all();
        $entry = [
            'source' => sanitize_key($source),
            'status' => sanitize_key((string) ($snapshot['status'] ?? 'unknown')),
            'captured_at' => $captured_at,
            'window' => $this->compact_window((array) ($snapshot['window'] ?? [])),
            'metrics' => $this->metrics($source, $snapshot),
        ];

        $week = gmdate('o-\WW', $timestamp);
        $month = gmdate('Y-m', $timestamp);
        $stored['weekly'][$week][$source] = $entry;
        $stored['monthly'][$month][$source] = $entry;
        $stored['weekly'] = $this->trim_periods((array) $stored['weekly'], self::MAX_WEEKS);
        $stored['monthly'] = $this->trim_periods((array) $stored['monthly'], self::MAX_MONTHS);

        Options::update_option(self::OPTION_KEY, $stored, false);
    }

    public function all(): array
    {
        $stored = Options::get_option(self::OPTION_KEY, []);
        if (!is_array($stored)) {
            $stored = [];
        }

        return [
            'weekly' => is_array($stored['weekly'] ?? null) ? $stored['weekly'] : [],
            'monthly' => is_array($stored['monthly'] ?? null) ? $stored['monthly'] : [],
        ];
    }

    public function retention_summary(): array
    {
        $stored = $this->all();

        return [
            'weekly_periods' => count($stored['weekly']),
            'weekly_limit' => self::MAX_WEEKS,
            'monthly_periods' => count($stored['monthly']),
            'monthly_limit' => self::MAX_MONTHS,
            'policy' => 'Latest compact checkpoint per source; 52 ISO weeks and 24 calendar months.',
        ];
    }

    private function compact_window(array $window): array
    {
        return array_filter([
            'days' => isset($window['days']) ? (int) $window['days'] : null,
            'start_date' => isset($window['start_date']) ? (string) $window['start_date'] : null,
            'end_date' => isset($window['end_date']) ? (string) $window['end_date'] : null,
        ], static function ($value): bool {
            return null !== $value && '' !== $value;
        });
    }

    private function metrics(string $source, array $snapshot): array
    {
        if ('woocommerce-orders' === $source) {
            $aggregates = (array) ($snapshot['aggregates'] ?? []);
            return [
                'paid_order_count' => (int) ($aggregates['paid_order_count'] ?? 0),
                'revenue_by_currency' => $this->numeric_map((array) ($aggregates['revenue_by_currency'] ?? [])),
            ];
        }

        if ('ga4' === $source) {
            return [
                'funnel' => $this->numeric_map((array) ($snapshot['funnel'] ?? [])),
                'purchase_revenue' => round((float) ($snapshot['revenue']['purchase_revenue'] ?? 0), 2),
                'currency' => sanitize_text_field((string) ($snapshot['revenue']['currency'] ?? '')),
            ];
        }

        if ('search-console' === $source) {
            return [
                'clicks' => (int) ($snapshot['totals']['clicks'] ?? 0),
                'impressions' => (int) ($snapshot['totals']['impressions'] ?? 0),
                'row_counts' => $this->numeric_map((array) ($snapshot['row_counts'] ?? [])),
            ];
        }

        if ('clarity' === $source) {
            return $this->numeric_map((array) ($snapshot['totals'] ?? []));
        }

        if ('crawl-lite' === $source) {
            return [
                'risk_level' => sanitize_key((string) ($snapshot['risk_level'] ?? 'unknown')),
                'page_count' => count((array) ($snapshot['rows'] ?? [])),
            ];
        }

        return [];
    }

    private function numeric_map(array $values): array
    {
        $safe = [];
        foreach ($values as $key => $value) {
            if (is_numeric($value)) {
                $safe[sanitize_key((string) $key)] = round((float) $value, 2);
            }
        }

        return $safe;
    }

    private function trim_periods(array $periods, int $limit): array
    {
        ksort($periods);

        return array_slice($periods, -$limit, null, true);
    }
}

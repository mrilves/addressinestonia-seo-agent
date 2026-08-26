<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Explicit, read-only Search Console Search Analytics collector.
 * Access tokens are held in memory for one refresh and never persisted.
 */
final class SearchConsoleReadOnlyAdapter
{
    private const SNAPSHOT_KEY = 'search-console';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const QUERY_URL = 'https://www.googleapis.com/webmasters/v3/sites/%s/searchAnalytics/query';
    private const DEFAULT_WINDOW_DAYS = 28;
    private const ROW_LIMIT = 1000;

    private ConnectorSettingsRepository $settings;
    private ConnectorSnapshotRepository $snapshots;

    public function __construct(
        ?ConnectorSettingsRepository $settings = null,
        ?ConnectorSnapshotRepository $snapshots = null
    ) {
        $this->settings = $settings ?: new ConnectorSettingsRepository();
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
    }

    public function build_snapshot(int $window_days = self::DEFAULT_WINDOW_DAYS): array
    {
        $window_days = max(1, min(90, $window_days));
        $settings = $this->settings->get('search-console');
        $captured_at = gmdate('c');
        $day_seconds = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
        $end_date = gmdate('Y-m-d', time() - $day_seconds);
        $start_date = gmdate('Y-m-d', time() - (($window_days + 1) * $day_seconds));
        $base = [
            'source' => 'google-search-console-search-analytics',
            'connector' => 'search-console',
            'mode' => 'read-only-external',
            'captured_at' => $captured_at,
            'window' => [
                'days' => $window_days,
                'start_date' => $start_date,
                'end_date' => $end_date,
                'rule' => 'rolling Search Console window ending one day before capture',
            ],
            'guardrails' => [
                'read-only Search Analytics queries only',
                'access token is never stored',
                'no Search Console settings or sitemaps are changed',
                'no customer identity fields are requested',
            ],
        ];

        if (empty($settings['enabled'])) {
            return array_merge($base, [
                'status' => 'disabled',
                'summary' => 'Search Console collection is disabled in connector settings.',
                'reports' => [],
            ]);
        }

        $missing = $this->missing_fields($settings);
        if (!empty($missing)) {
            return array_merge($base, [
                'status' => 'not-configured',
                'summary' => 'Search Console settings are incomplete; no OAuth token exchange was attempted.',
                'missing_fields' => $missing,
                'reports' => [],
            ]);
        }

        if (!function_exists('wp_remote_post')) {
            return array_merge($base, [
                'status' => 'unavailable',
                'summary' => 'WordPress HTTP functions are not available in the current runtime.',
                'reports' => [],
            ]);
        }

        $token = $this->access_token($settings);
        if (empty($token['access_token'])) {
            return array_merge($base, [
                'status' => $token['status'] ?? 'auth-failed',
                'summary' => $token['summary'] ?? 'Search Console OAuth token exchange failed.',
                'http_status' => $token['http_status'] ?? 0,
                'reports' => [],
            ]);
        }

        $reports = [];
        foreach ($this->report_requests($start_date, $end_date) as $key => $request) {
            $report = $this->run_query((string) $settings['property_url'], $token['access_token'], $request);
            if ('available' !== ($report['status'] ?? '')) {
                return array_merge($base, [
                    'status' => $report['status'] ?? 'api-failed',
                    'summary' => $report['summary'] ?? 'Search Console Search Analytics query failed.',
                    'http_status' => $report['http_status'] ?? 0,
                    'failed_report' => $key,
                    'reports' => $reports,
                ]);
            }

            $reports[$key] = $report;
        }

        return array_merge($base, [
            'status' => 'available',
            'summary' => 'Read-only Search Console Search Analytics reports captured.',
            'property_url' => (string) $settings['property_url'],
            'reports' => $reports,
            'row_counts' => array_map(static function (array $report): int {
                return (int) ($report['row_count'] ?? 0);
            }, $reports),
            'totals' => $this->totals($reports),
            'limitations' => [
                'Search Console may return only the top rows within its internal data limits.',
                'Search Console data can be delayed; the window intentionally ends one day before capture.',
                'Search Console is discovery evidence and does not provide checkout or revenue truth.',
            ],
        ]);
    }

    public function refresh_snapshot(int $window_days = self::DEFAULT_WINDOW_DAYS): array
    {
        $snapshot = $this->build_snapshot($window_days);

        return $this->snapshots->save(self::SNAPSHOT_KEY, $snapshot);
    }

    public function latest_snapshot(): array
    {
        return $this->snapshots->latest(self::SNAPSHOT_KEY);
    }

    public function summary(): array
    {
        $settings = $this->settings->get('search-console');
        $latest = $this->latest_snapshot();

        return [
            'key' => self::SNAPSHOT_KEY,
            'label' => 'Google Search Console',
            'enabled' => !empty($settings['enabled']),
            'status' => $latest['status'] ?? (!empty($settings['enabled']) ? 'not-refreshed' : 'disabled'),
            'mode' => 'read-only-external',
            'snapshot_count' => count($this->snapshots->get(self::SNAPSHOT_KEY)),
            'latest' => $latest,
            'next_step' => 'Configure Search Console, run the explicit connector test, then refresh the read-only snapshot for Phase 0 discovery analysis.',
        ];
    }

    private function missing_fields(array $settings): array
    {
        $missing = [];
        foreach (['property_url', 'client_id', 'client_secret', 'refresh_token'] as $field) {
            if (empty($settings[$field])) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    private function access_token(array $settings): array
    {
        $response = wp_remote_post(self::TOKEN_URL, [
            'timeout' => 20,
            'body' => [
                'client_id' => (string) $settings['client_id'],
                'client_secret' => (string) $settings['client_secret'],
                'refresh_token' => (string) $settings['refresh_token'],
                'grant_type' => 'refresh_token',
            ],
        ]);

        if (function_exists('is_wp_error') && is_wp_error($response)) {
            return [
                'status' => 'auth-unavailable',
                'summary' => 'Google OAuth token endpoint could not be reached.',
            ];
        }

        $status = function_exists('wp_remote_retrieve_response_code')
            ? (int) wp_remote_retrieve_response_code($response)
            : 0;
        $body = function_exists('wp_remote_retrieve_body') ? wp_remote_retrieve_body($response) : '';
        $decoded = json_decode((string) $body, true);

        if ($status < 200 || $status >= 300 || !is_array($decoded) || empty($decoded['access_token'])) {
            return [
                'status' => 'auth-failed',
                'summary' => 'Google OAuth token endpoint rejected the configured Search Console credentials.',
                'http_status' => $status,
            ];
        }

        return [
            'status' => 'available',
            'access_token' => (string) $decoded['access_token'],
        ];
    }

    private function run_query(string $property_url, string $access_token, array $request): array
    {
        $url = sprintf(self::QUERY_URL, rawurlencode($property_url));
        $body = function_exists('wp_json_encode') ? wp_json_encode($request) : json_encode($request);
        $response = wp_remote_post($url, [
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json',
            ],
            'body' => $body,
        ]);

        if (function_exists('is_wp_error') && is_wp_error($response)) {
            return [
                'status' => 'api-unavailable',
                'summary' => 'Search Console API could not be reached.',
            ];
        }

        $status = function_exists('wp_remote_retrieve_response_code')
            ? (int) wp_remote_retrieve_response_code($response)
            : 0;
        $raw_body = function_exists('wp_remote_retrieve_body') ? wp_remote_retrieve_body($response) : '';
        $decoded = json_decode((string) $raw_body, true);

        if ($status < 200 || $status >= 300 || !is_array($decoded)) {
            return [
                'status' => 'api-failed',
                'summary' => 'Search Console API rejected a read-only Search Analytics query.',
                'http_status' => $status,
            ];
        }

        $rows = [];
        foreach ((array) ($decoded['rows'] ?? []) as $row) {
            $keys = array_values((array) ($row['keys'] ?? []));
            $normalized = [];
            foreach ($keys as $index => $value) {
                $normalized['key_' . $index] = (string) $value;
            }
            $normalized['clicks'] = (int) ($row['clicks'] ?? 0);
            $normalized['impressions'] = (int) ($row['impressions'] ?? 0);
            $normalized['ctr'] = (float) ($row['ctr'] ?? 0);
            $normalized['position'] = (float) ($row['position'] ?? 0);
            $rows[] = $normalized;
        }

        return [
            'status' => 'available',
            'row_count' => count($rows),
            'rows' => $rows,
        ];
    }

    private function report_requests(string $start_date, string $end_date): array
    {
        return [
            'query_opportunity' => $this->query_body($start_date, $end_date, ['query', 'page', 'country', 'device']),
            'landing_pages' => $this->query_body($start_date, $end_date, ['page', 'query', 'country', 'device']),
            'country_device' => $this->query_body($start_date, $end_date, ['country', 'device', 'page']),
        ];
    }

    private function query_body(string $start_date, string $end_date, array $dimensions): array
    {
        return [
            'startDate' => $start_date,
            'endDate' => $end_date,
            'dimensions' => $dimensions,
            'rowLimit' => self::ROW_LIMIT,
            'startRow' => 0,
            'type' => 'web',
        ];
    }

    private function totals(array $reports): array
    {
        $totals = [
            'clicks' => 0,
            'impressions' => 0,
        ];

        foreach ((array) ($reports['query_opportunity']['rows'] ?? []) as $row) {
            $totals['clicks'] += (int) ($row['clicks'] ?? 0);
            $totals['impressions'] += (int) ($row['impressions'] ?? 0);
        }

        return $totals;
    }
}

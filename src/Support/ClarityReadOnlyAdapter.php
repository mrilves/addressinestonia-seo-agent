<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ClarityReadOnlyAdapter
{
    private const SNAPSHOT_KEY = 'clarity';
    private const EXPORT_URL = 'https://www.clarity.ms/export-data/api/v1/project-live-insights';
    private const DEFAULT_LOOKBACK_DAYS = 3;
    private const SUCCESS_COOLDOWN_SECONDS = 10800;

    private ConnectorSettingsRepository $settings;
    private ConnectorSnapshotRepository $snapshots;
    private ClaritySnapshotNormalizer $normalizer;

    public function __construct(
        ?ConnectorSettingsRepository $settings = null,
        ?ConnectorSnapshotRepository $snapshots = null,
        ?ClaritySnapshotNormalizer $normalizer = null
    ) {
        $this->settings = $settings ?: new ConnectorSettingsRepository();
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
        $this->normalizer = $normalizer ?: new ClaritySnapshotNormalizer();
    }

    public function build_snapshot(): array
    {
        $settings = $this->settings->get('clarity');
        $lookback_days = max(1, min(3, (int) ($settings['lookback_days'] ?? self::DEFAULT_LOOKBACK_DAYS)));
        $captured_at = gmdate('c');
        $base = [
            'source' => 'microsoft-clarity-data-export-api',
            'connector' => self::SNAPSHOT_KEY,
            'mode' => 'read-only-external',
            'captured_at' => $captured_at,
            'project_id' => sanitize_key((string) ($settings['project_id'] ?? '')),
            'window' => [
                'days' => $lookback_days,
                'start' => gmdate('Y-m-d', time() - ($lookback_days * DAY_IN_SECONDS)),
                'end' => gmdate('Y-m-d'),
                'rule' => 'Microsoft Clarity rolling ' . $lookback_days . '-day export window (UTC)',
            ],
            'guardrails' => [
                'one URL-dimension aggregate request per explicit refresh',
                'API token is never returned in a snapshot, REST response, report, or log',
                'query strings and raw API rows are not retained',
                'no session recordings, visitor identifiers, form values, or customer-level data are requested',
                'Clarity is UX evidence only; WooCommerce remains revenue truth and GA4 remains attribution evidence',
            ],
        ];

        if (empty($settings['enabled'])) {
            return array_merge($base, [
                'status' => 'disabled',
                'summary' => 'Microsoft Clarity data collection is disabled in connector settings.',
                'page_evidence' => [],
            ]);
        }

        $token = $this->api_token($settings);
        if ('' === $token) {
            return array_merge($base, [
                'status' => 'not-configured',
                'summary' => 'Microsoft Clarity API token is missing; no request was attempted.',
                'missing_fields' => ['api_token or AISEA_CLARITY_API_TOKEN'],
                'page_evidence' => [],
            ]);
        }

        if (!function_exists('wp_remote_get')) {
            return array_merge($base, [
                'status' => 'unavailable',
                'summary' => 'WordPress HTTP functions are not available in the current runtime.',
                'page_evidence' => [],
            ]);
        }

        $url = add_query_arg([
            'numOfDays' => $lookback_days,
            'dimension1' => 'URL',
        ], self::EXPORT_URL);
        $response = wp_remote_get($url, [
            'timeout' => 30,
            'redirection' => 0,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ],
        ]);

        if (function_exists('is_wp_error') && is_wp_error($response)) {
            return array_merge($base, [
                'status' => 'api-unavailable',
                'summary' => 'Microsoft Clarity Data Export API could not be reached.',
                'page_evidence' => [],
            ]);
        }

        $http_status = function_exists('wp_remote_retrieve_response_code')
            ? (int) wp_remote_retrieve_response_code($response)
            : 0;
        $body = function_exists('wp_remote_retrieve_body') ? wp_remote_retrieve_body($response) : '';

        if ($http_status < 200 || $http_status >= 300) {
            return array_merge($base, [
                'status' => $this->error_status($http_status),
                'summary' => $this->error_summary($http_status),
                'http_status' => $http_status,
                'page_evidence' => [],
            ]);
        }

        $decoded = json_decode((string) $body, true);
        if (isset($decoded['data']) && is_array($decoded['data'])) {
            $decoded = $decoded['data'];
        }

        if (!is_array($decoded) || (!empty($decoded) && !isset($decoded[0]))) {
            return array_merge($base, [
                'status' => 'invalid-response',
                'summary' => 'Microsoft Clarity returned an unexpected response shape.',
                'http_status' => $http_status,
                'page_evidence' => [],
            ]);
        }

        $normalized = $this->normalizer->normalize(
            $decoded,
            max(1, (int) ($settings['minimum_sessions'] ?? 5)),
            max(0.0, min(100.0, (float) ($settings['minimum_friction_score'] ?? 10)))
        );

        return array_merge($base, $normalized, [
            'status' => 'available',
            'summary' => 'Microsoft Clarity aggregate URL evidence captured without retaining raw rows or visitor-level data.',
            'http_status' => $http_status,
            'limitations' => [
                'The documented export window is limited to the previous one to three days.',
                'The API is limited to ten requests per Clarity project per day and 1,000 rows without pagination.',
                'The weighted friction score is an internal review signal, not a Microsoft metric and not proof of causation.',
                'Citation and Bot Activity dashboards are separate evidence sources and are not represented by this export snapshot.',
            ],
        ]);
    }

    public function refresh_snapshot(bool $respect_cooldown = true): array
    {
        $latest = $this->latest_snapshot();
        if ($respect_cooldown && 'available' === ($latest['status'] ?? '') && !$this->cooldown_elapsed($latest)) {
            return [
                'status' => 'cooldown',
                'summary' => 'A successful Clarity snapshot already exists within the three-hour quota guard window.',
                'latest' => $latest,
                'next_refresh_at' => gmdate('c', strtotime((string) $latest['captured_at']) + self::SUCCESS_COOLDOWN_SECONDS),
            ];
        }

        return $this->snapshots->save(self::SNAPSHOT_KEY, $this->build_snapshot());
    }

    public function latest_snapshot(): array
    {
        return $this->snapshots->latest(self::SNAPSHOT_KEY);
    }

    public function summary(): array
    {
        $settings = $this->settings->get('clarity');
        $latest = $this->latest_snapshot();

        return [
            'key' => self::SNAPSHOT_KEY,
            'label' => 'Microsoft Clarity',
            'enabled' => !empty($settings['enabled']),
            'automatic_refresh' => !empty(Options::get_settings()['automatic_refresh_enabled']),
            'status' => $latest['status'] ?? (!empty($settings['enabled']) ? 'not-refreshed' : 'disabled'),
            'mode' => 'read-only-external',
            'snapshot_count' => count($this->snapshots->get(self::SNAPSHOT_KEY)),
            'latest' => $latest,
            'next_step' => 'Review URL-level aggregate UX signals alongside GA4, Search Console, and WooCommerce evidence; confirm any suspected issue manually before changing the site.',
        ];
    }

    private function api_token(array $settings): string
    {
        if (defined('AISEA_CLARITY_API_TOKEN')) {
            $constant_token = constant('AISEA_CLARITY_API_TOKEN');
            if (is_string($constant_token)) {
                return trim($constant_token);
            }
        }

        return trim((string) ($settings['api_token'] ?? ''));
    }

    private function cooldown_elapsed(array $snapshot): bool
    {
        $captured = strtotime((string) ($snapshot['captured_at'] ?? ''));

        return false === $captured || time() >= $captured + self::SUCCESS_COOLDOWN_SECONDS;
    }

    private function error_status(int $status): string
    {
        if (401 === $status) {
            return 'auth-failed';
        }
        if (403 === $status) {
            return 'access-denied';
        }
        if (429 === $status) {
            return 'rate-limited';
        }

        return 'api-failed';
    }

    private function error_summary(int $status): string
    {
        if (401 === $status) {
            return 'Microsoft Clarity rejected the configured API token.';
        }
        if (403 === $status) {
            return 'The configured Microsoft Clarity token is not authorized for this export.';
        }
        if (429 === $status) {
            return 'Microsoft Clarity rejected the request because the daily project quota was reached.';
        }

        return 'Microsoft Clarity Data Export API rejected the read-only request.';
    }
}

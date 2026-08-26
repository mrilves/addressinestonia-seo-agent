<?php

namespace AddressInEstoniaSEOAgent\Support;

final class Ga4ReadOnlyAdapter
{
    private const SNAPSHOT_KEY = 'ga4';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const REPORT_URL = 'https://analyticsdata.googleapis.com/v1beta/properties/%s:runReport';
    private const REALTIME_REPORT_URL = 'https://analyticsdata.googleapis.com/v1beta/properties/%s:runRealtimeReport';
    private const DEFAULT_WINDOW_DAYS = 7;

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
        $reporting_window = ReportingWindow::current($window_days);
        $settings = $this->settings->get('ga4');
        $captured_at = gmdate('c');
        $base = [
            'source' => 'ga4-data-api',
            'connector' => 'ga4',
            'mode' => 'read-only-external',
            'captured_at' => $captured_at,
            'window' => [
                'days' => $reporting_window['days'],
                'start' => $reporting_window['is_fixed'] ? $reporting_window['start_date'] : $reporting_window['days'] . 'daysAgo',
                'end' => $reporting_window['is_fixed'] ? $reporting_window['end_date'] : 'today',
                'start_date' => $reporting_window['start_date'],
                'end_date' => $reporting_window['end_date'],
                'rule' => $reporting_window['rule'],
            ],
            'guardrails' => [
                'read-only Data API reports only',
                'access token is never stored',
                'no GA4 configuration or events are changed',
                'no customer-level data is requested',
            ],
        ];

        if (empty($settings['enabled'])) {
            return array_merge($base, [
                'status' => 'disabled',
                'summary' => 'GA4 collection is disabled in connector settings.',
                'reports' => [],
            ]);
        }

        $missing = $this->missing_fields($settings);
        if (!empty($missing)) {
            return array_merge($base, [
                'status' => 'not-configured',
                'summary' => 'GA4 settings are incomplete; no OAuth token exchange was attempted.',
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
                'summary' => $token['summary'] ?? 'GA4 OAuth token exchange failed.',
                'http_status' => $token['http_status'] ?? 0,
                'reports' => [],
            ]);
        }

        $reports = [];
        foreach ($this->report_requests($reporting_window) as $key => $request) {
            $report = $this->run_report((string) $settings['property_id'], $token['access_token'], $request);
            if ('available' !== ($report['status'] ?? '')) {
                return array_merge($base, [
                    'status' => $report['status'] ?? 'api-failed',
                    'summary' => $report['summary'] ?? 'GA4 report request failed.',
                    'http_status' => $report['http_status'] ?? 0,
                    'failed_report' => $key,
                    'reports' => $reports,
                ]);
            }

            $reports[$key] = $report;
        }

        // Standard GA4 reports can lag a fresh canary. Capture a separate,
        // read-only realtime report so event instrumentation can be verified
        // immediately without mixing realtime counts into revenue matching.
        $realtime = $this->run_realtime_report((string) $settings['property_id'], $token['access_token']);
        if ('available' === ($realtime['status'] ?? '')) {
            $reports['realtime_event_funnel'] = $realtime;
        }

        return array_merge($base, [
            'status' => 'available',
            'summary' => 'Read-only GA4 Data API reports captured for the tracking-proof window.',
            'property_id' => (string) $settings['property_id'],
            'measurement_id' => (string) ($settings['measurement_id'] ?? ''),
            'reports' => $reports,
            'funnel' => $this->funnel_summary($reports['event_funnel']['rows'] ?? []),
            'realtime_funnel' => $this->funnel_summary($reports['realtime_event_funnel']['rows'] ?? []),
            'revenue' => $this->revenue_summary($reports['event_funnel']['rows'] ?? [], (string) ($settings['property_currency'] ?? '')),
            'purchase_transactions' => $reports['purchase_transactions']['rows'] ?? [],
            'limitations' => [
                'GA4 revenue is reported in the GA4 property currency; currency confirmation remains a separate evidence field.',
                'GA4 does not provide WooCommerce order status or refund truth.',
                'Attribution and funnel events are reported in aggregate; purchase transaction IDs are included only for order reconciliation.',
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
        $settings = $this->settings->get('ga4');
        $latest = $this->latest_snapshot();

        return [
            'key' => self::SNAPSHOT_KEY,
            'label' => 'Google Analytics 4',
            'enabled' => !empty($settings['enabled']),
            'status' => $latest['status'] ?? (!empty($settings['enabled']) ? 'not-refreshed' : 'disabled'),
            'mode' => 'read-only-external',
            'snapshot_count' => count($this->snapshots->get(self::SNAPSHOT_KEY)),
            'latest' => $latest,
            'next_step' => 'Confirm GA4 property currency and compare purchase events with the WooCommerce rolling 7-day snapshot.',
        ];
    }

    private function missing_fields(array $settings): array
    {
        $required = ['property_id', 'client_id', 'client_secret', 'refresh_token'];
        $missing = [];

        foreach ($required as $field) {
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
                'summary' => 'GA4 token endpoint could not be reached.',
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
                'summary' => 'GA4 token endpoint rejected the configured OAuth credentials.',
                'http_status' => $status,
            ];
        }

        return [
            'status' => 'available',
            'access_token' => (string) $decoded['access_token'],
        ];
    }

    private function run_report(string $property_id, string $access_token, array $request): array
    {
        $url = sprintf(self::REPORT_URL, rawurlencode($property_id));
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
                'summary' => 'GA4 Data API could not be reached.',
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
                'summary' => 'GA4 Data API rejected a read-only report request.',
                'http_status' => $status,
            ];
        }

        return [
            'status' => 'available',
            'row_count' => (int) ($decoded['rowCount'] ?? count((array) ($decoded['rows'] ?? []))),
            'dimension_headers' => array_values(array_map(static function (array $header): string {
                return (string) ($header['name'] ?? '');
            }, (array) ($decoded['dimensionHeaders'] ?? []))),
            'metric_headers' => array_values(array_map(static function (array $header): string {
                return (string) ($header['name'] ?? '');
            }, (array) ($decoded['metricHeaders'] ?? []))),
            'rows' => $this->normalize_rows($decoded),
        ];
    }

    private function run_realtime_report(string $property_id, string $access_token): array
    {
        $url = sprintf(self::REALTIME_REPORT_URL, rawurlencode($property_id));
        $request = [
            'dimensions' => [
                ['name' => 'eventName'],
            ],
            'metrics' => [
                ['name' => 'eventCount'],
            ],
            'dimensionFilter' => [
                'filter' => [
                    'fieldName' => 'eventName',
                    'inListFilter' => [
                        'values' => [
                            'page_view',
                            'pricing_page_view',
                            'package_select_click',
                            'checkout_started',
                            'purchase',
                            'contact_click',
                            'contact_form_submit',
                        ],
                    ],
                ],
            ],
        ];
        $body = function_exists('wp_json_encode') ? wp_json_encode($request) : json_encode($request);
        $response = wp_remote_post($url, [
            'timeout' => 20,
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json',
            ],
            'body' => $body,
        ]);

        if (function_exists('is_wp_error') && is_wp_error($response)) {
            return [
                'status' => 'api-unavailable',
                'summary' => 'GA4 realtime Data API could not be reached.',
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
                'summary' => 'GA4 realtime Data API rejected a read-only report request.',
                'http_status' => $status,
            ];
        }

        return [
            'status' => 'available',
            'window' => 'realtime active users window (approximately 30 minutes)',
            'row_count' => (int) ($decoded['rowCount'] ?? count((array) ($decoded['rows'] ?? []))),
            'dimension_headers' => array_values(array_map(static function (array $header): string {
                return (string) ($header['name'] ?? '');
            }, (array) ($decoded['dimensionHeaders'] ?? []))),
            'metric_headers' => array_values(array_map(static function (array $header): string {
                return (string) ($header['name'] ?? '');
            }, (array) ($decoded['metricHeaders'] ?? []))),
            'rows' => $this->normalize_rows($decoded),
        ];
    }

    private function normalize_rows(array $response): array
    {
        $dimensions = (array) ($response['dimensionHeaders'] ?? []);
        $metrics = (array) ($response['metricHeaders'] ?? []);
        $rows = [];

        foreach ((array) ($response['rows'] ?? []) as $row) {
            $normalized = [];
            foreach ((array) ($row['dimensionValues'] ?? []) as $index => $value) {
                $name = (string) ($dimensions[$index]['name'] ?? 'dimension_' . $index);
                $normalized[$name] = (string) ($value['value'] ?? '');
            }
            foreach ((array) ($row['metricValues'] ?? []) as $index => $value) {
                $name = (string) ($metrics[$index]['name'] ?? 'metric_' . $index);
                $normalized[$name] = $this->metric_value($value['value'] ?? '0');
            }
            $rows[] = $normalized;
        }

        return $rows;
    }

    private function metric_value($value)
    {
        $string = (string) $value;

        return false !== strpos($string, '.') ? (float) $string : (int) $string;
    }

    private function report_requests(array $reporting_window): array
    {
        $window_days = (int) ($reporting_window['days'] ?? self::DEFAULT_WINDOW_DAYS);
        $date_ranges = [[
            'startDate' => !empty($reporting_window['is_fixed'])
                ? (string) ($reporting_window['start_date'] ?? '')
                : max(1, $window_days) . 'daysAgo',
            'endDate' => !empty($reporting_window['is_fixed'])
                ? (string) ($reporting_window['end_date'] ?? gmdate('Y-m-d'))
                : 'today',
        ]];

        return [
            'event_funnel' => [
                'dateRanges' => $date_ranges,
                'dimensions' => [
                    ['name' => 'date'],
                    ['name' => 'eventName'],
                ],
                'metrics' => [
                    ['name' => 'eventCount'],
                    ['name' => 'totalRevenue'],
                ],
                'dimensionFilter' => [
                    'filter' => [
                        'fieldName' => 'eventName',
                        'inListFilter' => [
                            'values' => [
                                'page_view',
                                'pricing_page_view',
                                'package_select_click',
                                'checkout_started',
                                'purchase',
                                'contact_click',
                                'contact_form_submit',
                            ],
                        ],
                    ],
                ],
            ],
            'source_medium' => [
                'dateRanges' => $date_ranges,
                'dimensions' => [
                    ['name' => 'date'],
                    ['name' => 'sessionSourceMedium'],
                ],
                'metrics' => [
                    ['name' => 'sessions'],
                    ['name' => 'engagedSessions'],
                    ['name' => 'eventCount'],
                    ['name' => 'conversions'],
                ],
            ],
            'landing_pages' => [
                'dateRanges' => $date_ranges,
                'dimensions' => [
                    ['name' => 'date'],
                    ['name' => 'landingPagePlusQueryString'],
                    ['name' => 'country'],
                    ['name' => 'deviceCategory'],
                ],
                'metrics' => [
                    ['name' => 'sessions'],
                    ['name' => 'engagedSessions'],
                    ['name' => 'eventCount'],
                    ['name' => 'conversions'],
                ],
            ],
            'purchase_transactions' => [
                'dateRanges' => $date_ranges,
                'dimensions' => [
                    ['name' => 'date'],
                    ['name' => 'transactionId'],
                ],
                'metrics' => [
                    ['name' => 'eventCount'],
                    ['name' => 'totalRevenue'],
                ],
                'dimensionFilter' => [
                    'filter' => [
                        'fieldName' => 'eventName',
                        'inListFilter' => [
                            'values' => ['purchase'],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function funnel_summary(array $rows): array
    {
        $events = [
            'page_view' => 0,
            'pricing_page_view' => 0,
            'package_select_click' => 0,
            'checkout_started' => 0,
            'purchase' => 0,
            'contact_click' => 0,
            'contact_form_submit' => 0,
        ];

        foreach ($rows as $row) {
            $event = (string) ($row['eventName'] ?? '');
            if (array_key_exists($event, $events)) {
                $events[$event] += (int) ($row['eventCount'] ?? 0);
            }
        }

        return $events;
    }

    private function revenue_summary(array $rows, string $property_currency = ''): array
    {
        $total = 0.0;

        foreach ($rows as $row) {
            if ('purchase' === ($row['eventName'] ?? '')) {
                $total += (float) ($row['totalRevenue'] ?? 0);
            }
        }

        return [
            'purchase_revenue' => round($total, 2),
            'currency' => '' !== trim($property_currency) ? strtoupper(trim($property_currency)) : 'property-currency-not-confirmed',
        ];
    }
}

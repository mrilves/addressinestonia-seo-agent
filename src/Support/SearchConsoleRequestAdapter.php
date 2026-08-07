<?php

namespace AddressInEstoniaSEOAgent\Support;

final class SearchConsoleRequestAdapter
{
    public function build(array $settings = []): array
    {
        return [
            'connector' => 'search-console',
            'label' => 'Google Search Console',
            'mode' => 'read-only planned',
            'enabled' => !empty($settings['enabled']),
            'property_url' => (string) ($settings['property_url'] ?? ''),
            'live_calls_enabled' => false,
            'request_shapes' => $this->request_shapes(),
            'fields' => $this->fields(),
            'guardrails' => $this->guardrails(),
        ];
    }

    private function request_shapes(): array
    {
        return [
            [
                'key' => 'query_opportunity',
                'method' => 'searchanalytics.query',
                'date_ranges' => $this->date_ranges(),
                'dimensions' => ['query', 'page', 'country', 'device'],
                'metrics' => ['clicks', 'impressions', 'ctr', 'position'],
                'filters' => [],
                'purpose' => 'Find buyer-intent queries and the pages that earn them.',
            ],
            [
                'key' => 'landing_pages',
                'method' => 'searchanalytics.query',
                'date_ranges' => $this->date_ranges(),
                'dimensions' => ['page', 'query', 'country', 'device'],
                'metrics' => ['clicks', 'impressions', 'ctr', 'position'],
                'filters' => [
                    'page contains revenue-page pattern where available',
                ],
                'purpose' => 'Map landing pages to discovery performance.',
            ],
            [
                'key' => 'country_device',
                'method' => 'searchanalytics.query',
                'date_ranges' => $this->date_ranges(),
                'dimensions' => ['country', 'device', 'page'],
                'metrics' => ['clicks', 'impressions', 'ctr', 'position'],
                'filters' => [],
                'purpose' => 'Identify geography and device patterns.',
            ],
        ];
    }

    private function date_ranges(): array
    {
        return [
            ['name' => 'today', 'startDate' => 'today', 'endDate' => 'today'],
            ['name' => 'last_7_days', 'startDate' => '7daysAgo', 'endDate' => 'today'],
            ['name' => 'last_28_days', 'startDate' => '28daysAgo', 'endDate' => 'today'],
        ];
    }

    private function fields(): array
    {
        return [
            'property_url',
            'client_id',
            'client_secret',
            'refresh_token',
        ];
    }

    private function guardrails(): array
    {
        return [
            'do not call Search Console APIs yet',
            'do not exchange OAuth tokens yet',
            'keep request shapes local and inspectable',
            'treat all data as planned until live integration is approved',
        ];
    }
}

<?php

namespace AddressInEstoniaSEOAgent\Support;

final class Ga4RequestAdapter
{
    public function build(array $settings = []): array
    {
        return [
            'connector' => 'ga4',
            'label' => 'Google Analytics 4',
            'mode' => 'read-only request blueprint',
            'enabled' => !empty($settings['enabled']),
            'property_id' => (string) ($settings['property_id'] ?? ''),
            'measurement_id' => (string) ($settings['measurement_id'] ?? ''),
            'live_calls_enabled' => false,
            'live_adapter' => 'manual refresh uses Ga4ReadOnlyAdapter',
            'request_shapes' => $this->request_shapes(),
            'fields' => $this->fields(),
            'guardrails' => $this->guardrails(),
        ];
    }

    private function request_shapes(): array
    {
        return [
            [
                'key' => 'revenue_funnel',
                'method' => 'runReport',
                'date_ranges' => $this->date_ranges(),
                'dimensions' => ['date', 'sessionSourceMedium', 'landingPagePlusQueryString'],
                'metrics' => ['sessions', 'engagedSessions', 'eventCount', 'purchases', 'totalRevenue'],
                'filters' => [
                    'eventName in [pricing_page_view, package_select_click, checkout_started, purchase]',
                ],
                'purpose' => 'Track the core revenue funnel.',
            ],
            [
                'key' => 'source_medium',
                'method' => 'runReport',
                'date_ranges' => $this->date_ranges(),
                'dimensions' => ['sessionSourceMedium', 'date'],
                'metrics' => ['sessions', 'engagedSessions', 'eventCount', 'conversions'],
                'filters' => [],
                'purpose' => 'Separate traffic by source / medium.',
            ],
            [
                'key' => 'landing_pages',
                'method' => 'runReport',
                'date_ranges' => $this->date_ranges(),
                'dimensions' => ['landingPagePlusQueryString', 'date', 'country', 'deviceCategory'],
                'metrics' => ['sessions', 'engagedSessions', 'conversions'],
                'filters' => [],
                'purpose' => 'Map landing pages to buyer intent and device / country patterns.',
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
            'property_id',
            'measurement_id',
            'client_id',
            'client_secret',
            'refresh_token',
        ];
    }

    private function guardrails(): array
    {
        return [
            'live calls are isolated in Ga4ReadOnlyAdapter',
            'exchange OAuth tokens only on explicit administrator refresh',
            'keep request shapes local and inspectable',
            'treat all data as planned until live integration is approved',
        ];
    }
}

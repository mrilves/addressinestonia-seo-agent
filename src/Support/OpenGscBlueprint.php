<?php

namespace AddressInEstoniaSEOAgent\Support;

final class OpenGscBlueprint
{
    public function build(): array
    {
        return [
            'title' => 'OpenGSC Blueprint',
            'status' => 'planned',
            'summary' => 'This is the Step 1 connector and data-acquisition blueprint. It defines the future Google auth, data collection, and chart structure without making any live API calls.',
            'gate' => 'OpenGSC structure is ready for later implementation, but live connections remain blocked until explicitly approved.',
            'auth' => $this->auth_profile(),
            'sources' => $this->source_catalog(),
            'charts' => $this->chart_catalog(),
            'collection' => $this->collection_plan(),
            'storage' => $this->storage_plan(),
            'guardrails' => $this->guardrails(),
            'next_step' => 'Use this blueprint to implement the first read-only Google connector once the owner approves live integration work.',
        ];
    }

    private function auth_profile(): array
    {
        return [
            'provider' => 'Google OAuth',
            'mode' => 'read-only planned',
            'required_fields' => [
                'client_id',
                'client_secret',
                'redirect_uri',
                'property_id',
                'measurement_id',
                'search_console_property',
            ],
            'scopes' => [
                'https://www.googleapis.com/auth/analytics.readonly',
                'https://www.googleapis.com/auth/webmasters.readonly',
            ],
            'security_notes' => [
                'store tokens locally only',
                'do not write back to Google services',
                'do not enable publishing or content mutation',
                'keep the auth flow isolated behind connector classes',
            ],
        ];
    }

    private function source_catalog(): array
    {
        return [
            [
                'key' => 'ga4',
                'label' => 'Google Analytics 4',
                'role' => 'primary behavioral source',
                'signals' => [
                    'sessions',
                    'events',
                    'source / medium',
                    'landing page',
                    'checkout_started',
                    'purchase',
                ],
                'priority' => 'highest',
            ],
            [
                'key' => 'search-console',
                'label' => 'Google Search Console',
                'role' => 'primary discovery source',
                'signals' => [
                    'queries',
                    'clicks',
                    'impressions',
                    'landing pages',
                    'country',
                    'device',
                ],
                'priority' => 'highest',
            ],
            [
                'key' => 'woocommerce',
                'label' => 'WooCommerce',
                'role' => 'local commerce truth source',
                'signals' => [
                    'paid orders',
                    'refunds',
                    'currency',
                    'timestamps',
                    'checkout status',
                ],
                'priority' => 'supporting',
            ],
            [
                'key' => 'paypal',
                'label' => 'PayPal-backed WooCommerce payments',
                'role' => 'supporting payment source',
                'signals' => [
                    'captured payment',
                    'completed payment',
                    'currency',
                    'payment status',
                ],
                'priority' => 'supporting',
            ],
        ];
    }

    private function chart_catalog(): array
    {
        return [
            [
                'key' => 'revenue_funnel',
                'label' => 'Revenue funnel',
                'source' => 'GA4 + WooCommerce',
                'metrics' => [
                    'pricing_page_view',
                    'package_select_click',
                    'checkout_started',
                    'purchase',
                ],
                'purpose' => 'Show movement from interest to revenue.',
            ],
            [
                'key' => 'source_medium',
                'label' => 'Source / medium',
                'source' => 'GA4',
                'metrics' => [
                    'sessions',
                    'engaged_sessions',
                    'conversions',
                ],
                'purpose' => 'Separate search, direct, referral, and campaign traffic by business value.',
            ],
            [
                'key' => 'landing_pages',
                'label' => 'Landing pages',
                'source' => 'GA4 + Search Console',
                'metrics' => [
                    'landing_page',
                    'sessions',
                    'clicks',
                    'purchases',
                ],
                'purpose' => 'Map entry pages to buyer intent and conversion outcomes.',
            ],
            [
                'key' => 'geo_device',
                'label' => 'Country / device',
                'source' => 'GA4 + Search Console',
                'metrics' => [
                    'country',
                    'device',
                    'sessions',
                    'conversions',
                ],
                'purpose' => 'Identify where intent and conversion are strongest.',
            ],
            [
                'key' => 'query_opportunity',
                'label' => 'Query opportunity',
                'source' => 'Search Console',
                'metrics' => [
                    'queries',
                    'clicks',
                    'impressions',
                    'position',
                ],
                'purpose' => 'Prioritize search terms with buyer intent and low friction.',
            ],
        ];
    }

    private function collection_plan(): array
    {
        return [
            'cadence' => 'daily by default, with weekly review windows',
            'lookback_windows' => [
                'today',
                'last_7_days',
                'last_28_days',
            ],
            'dedupe_key' => 'source_system + event_name + date + page_or_query + order_or_session_id',
            'freshness_rule' => 'never compare partial-day data to full-day data without labeling the window',
            'reconciliation_window' => 'rolling 7-day order reconciliation',
            'priority_order' => [
                'WooCommerce paid orders',
                'PayPal completed payments',
                'GA4 purchase events',
                'GA4 revenue-adjacent funnel events',
            ],
        ];
    }

    private function storage_plan(): array
    {
        return [
            'model' => 'local plugin storage first, then optional external export later',
            'entities' => [
                'connector settings',
                'sync snapshots',
                'chart series definitions',
                'reconciliation summaries',
                'exception logs',
            ],
            'principles' => [
                'keep Google data read-only',
                'keep business scoring separate from acquisition',
                'keep write paths disabled until approved',
            ],
        ];
    }

    private function guardrails(): array
    {
        return [
            'no live API calls in this step',
            'no publishing automation',
            'no content rewrites',
            'no pricing or legal wording changes',
            'no dashboard complexity before tracking proof',
        ];
    }
}

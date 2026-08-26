<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ConnectorCatalog
{
    public static function all(): array
    {
        return [
            [
                'key' => 'ga4',
                'label' => 'Google Analytics 4',
                'scope' => 'analytics',
                'status' => 'implemented-read-only',
                'supports_event_tracking' => true,
            ],
            [
                'key' => 'search-console',
                'label' => 'Google Search Console',
                'scope' => 'attribution',
                'status' => 'implemented-read-only',
                'supports_source_medium' => true,
                'supports_landing_page' => true,
            ],
            [
                'key' => 'woocommerce',
                'label' => 'WooCommerce',
                'scope' => 'commerce',
                'status' => 'implemented-read-only',
                'supports_order_reconciliation' => true,
            ],
            [
                'key' => 'clarity',
                'label' => 'Microsoft Clarity',
                'scope' => 'analytics',
                'status' => 'implemented-read-only',
                'supports_page_aggregates' => true,
                'supports_ux_friction_signals' => true,
            ],
            [
                'key' => 'dataverse',
                'label' => 'Dataverse',
                'scope' => 'reporting',
                'status' => 'planned',
                'supports_snapshots' => true,
                'supports_rollups' => true,
            ],
        ];
    }
}

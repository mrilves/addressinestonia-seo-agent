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
                'status' => 'planned',
                'supports_event_tracking' => true,
            ],
            [
                'key' => 'search-console',
                'label' => 'Google Search Console',
                'scope' => 'attribution',
                'status' => 'planned',
                'supports_source_medium' => true,
                'supports_landing_page' => true,
            ],
            [
                'key' => 'woocommerce',
                'label' => 'WooCommerce',
                'scope' => 'commerce',
                'status' => 'planned',
                'supports_order_reconciliation' => true,
            ],
            [
                'key' => 'paypal',
                'label' => 'PayPal',
                'scope' => 'commerce',
                'status' => 'planned',
                'supports_order_reconciliation' => true,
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

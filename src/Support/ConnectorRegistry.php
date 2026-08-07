<?php

namespace AddressInEstoniaSEOAgent\Support;

use AddressInEstoniaSEOAgent\Connectors\Planned\DataverseConnector;
use AddressInEstoniaSEOAgent\Connectors\Planned\GoogleAnalytics4Connector;
use AddressInEstoniaSEOAgent\Connectors\Planned\PayPalConnector;
use AddressInEstoniaSEOAgent\Connectors\Planned\SearchConsoleConnector;
use AddressInEstoniaSEOAgent\Connectors\Planned\WooCommerceConnector;

final class ConnectorRegistry
{
    public function all(): array
    {
        return [
            new GoogleAnalytics4Connector(),
            new SearchConsoleConnector(),
            new WooCommerceConnector(),
            new PayPalConnector(),
            new DataverseConnector(),
        ];
    }

    public function as_array(): array
    {
        return array_map(static fn ($connector) => [
            'key' => $connector->key(),
            'label' => $connector->label(),
            'scope' => $connector->scope(),
            'status' => $connector->status(),
        ], $this->all());
    }
}

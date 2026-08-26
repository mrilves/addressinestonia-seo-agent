<?php

namespace AddressInEstoniaSEOAgent\Connectors\Planned;

use AddressInEstoniaSEOAgent\Contracts\CommerceConnectorInterface;

final class WooCommerceConnector extends AbstractPlannedConnector implements CommerceConnectorInterface
{
    public function key(): string
    {
        return 'woocommerce';
    }

    public function label(): string
    {
        return 'WooCommerce';
    }

    public function scope(): string
    {
        return 'commerce';
    }

    public function status(): string
    {
        return 'implemented-read-only';
    }

    public function supportsOrderReconciliation(): bool
    {
        return true;
    }
}

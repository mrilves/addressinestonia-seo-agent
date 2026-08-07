<?php

namespace AddressInEstoniaSEOAgent\Connectors\Planned;

use AddressInEstoniaSEOAgent\Contracts\CommerceConnectorInterface;

final class PayPalConnector extends AbstractPlannedConnector implements CommerceConnectorInterface
{
    public function key(): string
    {
        return 'paypal';
    }

    public function label(): string
    {
        return 'PayPal';
    }

    public function scope(): string
    {
        return 'commerce';
    }

    public function supportsOrderReconciliation(): bool
    {
        return true;
    }
}

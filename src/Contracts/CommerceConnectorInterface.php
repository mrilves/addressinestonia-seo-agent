<?php

namespace AddressInEstoniaSEOAgent\Contracts;

interface CommerceConnectorInterface extends ConnectorInterface
{
    public function supportsOrderReconciliation(): bool;
}

<?php

namespace AddressInEstoniaSEOAgent\Contracts;

interface AttributionConnectorInterface extends ConnectorInterface
{
    public function supportsSourceMedium(): bool;

    public function supportsLandingPage(): bool;
}
